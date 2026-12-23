<?php
// Monitoramento/actions/excluir/excluir_dispositivo.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 2) . '/config/conexao.php';

// Só aceita POST (evita exclusão por link/GET acidental).
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../dispositivos.php');
    exit;
}

try {
    if (
        empty($_SESSION['disp_csrf']) ||
        !hash_equals(
            $_SESSION['disp_csrf'],
            (string)($_POST['csrf'] ?? '')
        )
    ) {
        throw new RuntimeException('Sessão expirada. Atualize a página.');
    }

    $id = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$id) {
        throw new RuntimeException('Dispositivo inválido.');
    }

    $stmt = $pdo->prepare(
        'DELETE FROM dispositivos WHERE id = ?'
    );
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('Dispositivo não encontrado.');
    }

    $_SESSION['disp_flash'] = 'Dispositivo removido com sucesso.';

} catch (Throwable $e) {
    $_SESSION['disp_flash_erro'] =
        'Erro ao excluir dispositivo: ' . $e->getMessage();
}

header('Location: ../../dispositivos.php', true, 303);
exit;