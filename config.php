<?php
/* config.php */

// --- Configurações do Banco de Dados MySQL ---
// Altere estes valores para corresponder ao seu ambiente de desenvolvimento.
define('DB_HOST', '127.0.0.1');   // Servidor do banco de dados (use '127.0.0.1' em vez de 'localhost' para evitar problemas de DNS)
define('DB_NAME', 'atenas');  // O nome do banco de dados que você criou
define('DB_USER', 'root');        // Seu usuário do MySQL
define('DB_PASS', '');            // Sua senha do MySQL

// --- Configurações de Diretório ---
// Define o diretório onde os arquivos de upload serão armazenados.
$UPLOAD_DIR = __DIR__ . '/uploads';

// Cria o diretório de uploads se ele não existir.
if (!is_dir($UPLOAD_DIR)) {
    mkdir($UPLOAD_DIR, 0777, true);
}