<?php // api.php
require __DIR__.'/bootstrap.php';

try {
    $method = $_GET['m'] ?? '';
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    
    // O endpoint principal para entrar no chat sem senha
    if ($method === 'get_or_create_user') {
        $name = trim($input['name'] ?? '');
        if (empty($name)) json(['ok' => false, 'error' => 'Nome não pode ser vazio.'], 400);

        // Verifica se o usuário já existe
        $stmt = $db->prepare('SELECT id, name FROM users WHERE name = ?');
        $stmt->execute([$name]);
        $user = $stmt->fetch();

        if ($user) {
            // Se existir, usa os dados dele
            $_SESSION['uid'] = (int)$user['id'];
            $_SESSION['name'] = $user['name'];
            json(['ok' => true, 'user' => ['id' => (int)$user['id'], 'name' => $user['name']]]);
        } else {
            // Se não existir, cria um novo usuário (sem senha)
            $stmt = $db->prepare('INSERT INTO users(name, last_seen) VALUES(?, UNIX_TIMESTAMP())');
            $stmt->execute([$name]);
            $newId = (int)$db->lastInsertId();
            $_SESSION['uid'] = $newId;
            $_SESSION['name'] = $name;
            json(['ok' => true, 'user' => ['id' => $newId, 'name' => $name]]);
        }
        exit;
    }

    // --- A partir daqui, todas as rotas exigem uma sessão ativa ---
    $uid = user_id();
    if (!$uid) {
        json(['ok' => false, 'error' => 'Sessão inválida. Por favor, recarregue a página.'], 401);
    }
    
    switch($method) {
        case 'channels':
            $stmt = $db->query('SELECT id, name, is_dm FROM channels ORDER BY is_dm, name');
            json(['ok' => true, 'channels' => $stmt->fetchAll()]);
            break;
    
        case 'newChannel':
            $name = trim($input['name'] ?? '');
            if ($name === '') json(['ok' => false, 'error' => 'Nome do canal não pode ser vazio.'], 400);
            $db->prepare('INSERT INTO channels(name, is_dm) VALUES(?, 0)')->execute([$name]);
            json(['ok' => true]);
            break;
    
        case 'history':
            $cid = (int)($_GET['cid'] ?? 0);
            $after = (int)($_GET['after'] ?? 0);
            $q = trim($_GET['q'] ?? '');

            $sql = "SELECT m.id, m.content, m.attachment, m.created_at, u.name AS author FROM messages m JOIN users u ON u.id=m.user_id WHERE m.channel_id = ? AND m.id > ?";
            $params = [$cid, $after];

            if ($q !== '') {
                $sql .= ' AND m.content LIKE ?';
                $params[] = '%' . $q . '%';
            }
            $sql .= ' ORDER BY m.id ASC LIMIT 200';
            
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            $reactionsStmt = $db->prepare('SELECT emoji, COUNT(*) as c FROM reactions WHERE message_id = ? GROUP BY emoji');
            foreach ($rows as &$r) {
                $reactionsStmt->execute([$r['id']]);
                $r['reactions'] = $reactionsStmt->fetchAll();
            }
            json(['ok' => true, 'items' => $rows]);
            break;
    
        case 'send':
            $cid = (int)($_POST['channel_id'] ?? 0);
            $content = trim($_POST['content'] ?? '');
            $att = null;

            if (empty($content) && empty($_FILES['file'])) json(['ok' => false, 'error' => 'Mensagem vazia.'], 400);

            if (!empty($_FILES['file']['name'])) {
                if ($_FILES['file']['error'] !== UPLOAD_ERR_OK) json(['ok' => false, 'error' => 'Falha no upload.'], 500);
                $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'pdf', 'txt'])) json(['ok' => false, 'error' => 'Tipo de arquivo inválido.'], 400);
                $fname = uniqid('f_') . '.' . $ext;
                move_uploaded_file($_FILES['file']['tmp_name'], $UPLOAD_DIR . '/' . $fname);
                $att = 'uploads/' . $fname;
            }
            $now = time();
            $stmt = $db->prepare('INSERT INTO messages(channel_id, user_id, content, attachment, created_at, updated_at) VALUES(?, ?, ?, ?, ?, ?)');
            $stmt->execute([$cid, $uid, $content, $att, $now, $now]);
            json(['ok' => true]);
            break;
            
        case 'react':
            $msgId = (int)($input['message_id'] ?? 0);
            $emoji = $input['emoji'] ?? '👍';
            $db->prepare('INSERT IGNORE INTO reactions (message_id, user_id, emoji) VALUES (?, ?, ?)')->execute([$msgId, $uid, $emoji]);
            json(['ok' => true]);
            break;

        case 'pin':
            $msgId = (int)($input['message_id'] ?? 0);
            $cid = (int)($input['channel_id'] ?? 0);
            $db->prepare('INSERT IGNORE INTO pins (channel_id, message_id) VALUES (?, ?)')->execute([$cid, $msgId]);
            json(['ok' => true]);
            break;

        case 'edit':
            $msgId = (int)($input['id'] ?? 0);
            $content = trim($input['content'] ?? '');
            $stmt = $db->prepare('UPDATE messages SET content = ?, updated_at = UNIX_TIMESTAMP() WHERE id = ? AND user_id = ?');
            $stmt->execute([$content, $msgId, $uid]);
            json(['ok' => $stmt->rowCount() > 0]);
            break;

        case 'del':
            $msgId = (int)($input['id'] ?? 0);
            $stmt = $db->prepare('DELETE FROM messages WHERE id = ? AND user_id = ?');
            $stmt->execute([$msgId, $uid]);
            json(['ok' => $stmt->rowCount() > 0]);
            break;

        case 'pins':
            $cid = (int)($_GET['cid'] ?? 0);
            $sql = "SELECT m.content, u.name as author FROM messages m JOIN pins p ON m.id = p.message_id JOIN users u ON m.user_id = u.id WHERE p.channel_id = ? ORDER BY m.id DESC";
            $stmt = $db->prepare($sql);
            $stmt->execute([$cid]);
            json(['ok' => true, 'items' => $stmt->fetchAll()]);
            break;
            
        default:
            json(['ok' => false, 'error' => 'Método não encontrado.'], 404);
            break;
    }

} catch (Throwable $e) {
    error_log($e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    json(['ok' => false, 'error' => 'Ocorreu um erro interno no servidor.'], 500);
}