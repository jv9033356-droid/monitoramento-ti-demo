<?php
// Proteção CSRF usada pelos formulários de inventário.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function campoCsrf(): string
{
    $_SESSION['inventario_csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . $_SESSION['inventario_csrf'] . '">';
}

function exigirPostSeguro(string $retorno): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . $retorno);
        exit;
    }
    if (!hash_equals($_SESSION['inventario_csrf'] ?? '-', (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Sessão expirada. Volte, atualize a página e tente novamente.');
    }
}

function falhaBanco(Throwable $e): never
{
    error_log('[Monitoramento] ' . $e->getMessage());
    http_response_code(500);
    exit('Não foi possível concluir a operação. Consulte o log do servidor.');
}
