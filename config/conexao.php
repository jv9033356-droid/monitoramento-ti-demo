<?php
require_once __DIR__ . '/seguranca.php';
date_default_timezone_set('America/Sao_Paulo');
// config/conexao.php

function carregarEnv($diretorioRaiz) {
    $caminhoEnv = $diretorioRaiz . '/.env';
    
    if (!file_exists($caminhoEnv)) {
        die("❌ Erro crítico: O arquivo .env não foi encontrado na raiz do projeto.");
    }

    $linhas = file($caminhoEnv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($linhas as $linha) {
        // Ignora linhas que são comentários
        if (strpos(trim($linha), '#') === 0) {
            continue;
        }

        // Divide a linha no primeiro sinal de '='
        if (strpos($linha, '=') !== false) {
            list($chave, $valor) = explode('=', $linha, 2);
            $chave = trim($chave);
            $valor = trim($valor);

            // Define a variável global de ambiente no PHP
            putenv(sprintf('%s=%s', $chave, $valor));
            $_ENV[$chave] = $valor;
        }
    }
}

$caminhoRaiz = realpath(__DIR__ . '/..');

if ($caminhoRaiz === false) {
    die("❌ Erro: Não foi possível determinar o diretório raiz do projeto.");
}

carregarEnv($caminhoRaiz);

// Valida as configuracoes obrigatorias do arquivo .env
foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $chave) {
    if (!isset($_ENV[$chave]) || $_ENV[$chave] === '') {
        die("Erro: Configuracao obrigatoria ausente: " . $chave);
    }
}

// Coleta exclusivamente as configuracoes do .env
$host   = $_ENV['DB_HOST'];
$port   = $_ENV['DB_PORT'];
$dbname = $_ENV['DB_NAME'];
$user   = $_ENV['DB_USER'];
$pass   = $_ENV['DB_PASS'];

try {
    // Monta a conexão PDO usando as variáveis seguras
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '-03:00'");
} catch (PDOException $e) {
    falhaBanco($e);
}