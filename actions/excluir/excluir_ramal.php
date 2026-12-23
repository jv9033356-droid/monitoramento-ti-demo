<?php
// Monitoramento/actions/excluir/excluir_ramal.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 2) . '/config/conexao.php';

// Só aceita POST (evita exclusão por link/GET acidental).
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../ramais.php');
    exit;
}

try {
    if (
        empty($_SESSION['ramal_csrf']) ||
        !hash_equals($_SESSION['ramal_csrf'], (string)($_POST['csrf'] ?? ''))
    ) {
        throw new RuntimeException('Sessão expirada. Atualize a página.');
    }

    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if (!$id) {
        throw new RuntimeException('Ramal inválido.');
    }

    $stmt = $pdo->prepare('DELETE FROM ramais WHERE id = ?');
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('Ramal não encontrado.');
    }

    $_SESSION['ramal_flash'] = 'Ramal removido com sucesso.';

} catch (Throwable $e) {
    $_SESSION['ramal_flash_erro'] = 'Erro ao excluir ramal: ' . $e->getMessage();
}

header('Location: ../../ramais.php', true, 303);
exit;