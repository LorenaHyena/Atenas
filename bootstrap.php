<?php
// bootstrap.php

// Define um manipulador de erros para converter todos os erros do PHP em exceções.
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Verifica se a extensão PDO para MySQL está disponível.
if (!extension_loaded('pdo_mysql')) {
    http_response_code(500);
    die('{"ok":false, "error":"Erro de servidor: A extensão pdo_mysql do PHP não está ativada."}');
}

// Inclui o arquivo de configuração.
require __DIR__ . '/config.php';

try {
    // String de Conexão (DSN) para o MySQL.
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    
    // Opções de configuração do PDO para um comportamento robusto.
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Lança exceções em caso de erro.
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Retorna arrays associativos.
        PDO::ATTR_EMULATE_PREPARES   => false,                  // Usa prepared statements nativos.
    ];

    // Cria a instância de conexão com o banco de dados.
    $db = new PDO($dsn, DB_USER, DB_PASS, $options);

} catch (PDOException $e) {
    // Em caso de falha na conexão, retorna um erro genérico para não expor detalhes.
    http_response_code(500);
    error_log($e->getMessage()); // Registra o erro real no log do servidor.
    die('{"ok":false, "error":"Falha ao conectar ao banco de dados."}');
}

// Inicia a sessão para gerenciamento de autenticação.
session_start();

/**
 * Função auxiliar para retornar respostas JSON padronizadas.
 * @param mixed $data Os dados a serem codificados em JSON.
 * @param int $statusCode O código de status HTTP da resposta.
 */
function json($data, $statusCode = 200) { 
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/**
 * Função auxiliar para obter o ID do usuário logado.
 * @return int Retorna o ID do usuário ou 0 se não estiver logado.
 */
function user_id() {
    return $_SESSION['uid'] ?? 0;
}