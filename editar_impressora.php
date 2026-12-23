
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/conexao.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: impressora.php');
    exit;
}

try {
    if (
        empty($_SESSION['zebra_csrf']) ||
        !hash_equals(
            $_SESSION['zebra_csrf'],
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

    $ip = trim((string)($_POST['ip'] ?? ''));
    $equipamento = trim((string)($_POST['equipamento'] ?? ''));
    $setor = trim((string)($_POST['setor'] ?? ''));

    if (!$id) {
        throw new RuntimeException('Impressora inválida.');
    }

    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        throw new RuntimeException('Informe um IPv4 válido.');
    }

    if ($equipamento === '' || $setor === '') {
        throw new RuntimeException('Informe o equipamento e o setor.');
    }

    if (mb_strlen($equipamento) > 100 || mb_strlen($setor) > 100) {
        throw new RuntimeException('Equipamento e setor devem ter até 100 caracteres.');
    }

    // Verifica se a impressora existe.
    $stmt = $pdo->prepare(
        'SELECT ip FROM impressoras_zebra WHERE id = ?'
    );
    $stmt->execute([$id]);

    $ipOriginal = $stmt->fetchColumn();

    if ($ipOriginal === false) {
        throw new RuntimeException('Impressora não encontrada.');
    }

    // Impede IP duplicado.
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM impressoras_zebra
         WHERE ip = ? AND id <> ?'
    );
    $stmt->execute([$ip, $id]);

    if ((int)$stmt->fetchColumn() > 0) {
        throw new RuntimeException('Este IP já pertence a outra impressora.');
    }

    // Se alterar o IP, reinicia a verificação.
    $stmt = $pdo->prepare(
        "UPDATE impressoras_zebra
         SET ip = ?,
             equipamento = ?,
             setor = ?,
             status = CASE WHEN ip <> ? THEN 'PENDENTE' ELSE status END,
             ultima_verificacao = CASE WHEN ip <> ? THEN NULL ELSE ultima_verificacao END
         WHERE id = ?"
    );

    $stmt->execute([
        $ip,
        $equipamento,
        $setor,
        $ip,
        $ip,
        $id
    ]);

    $_SESSION['zebra_flash'] = 'Impressora atualizada com sucesso.';

} catch (Throwable $e) {
    $_SESSION['zebra_flash_erro'] =
        'Erro ao atualizar impressora: ' . $e->getMessage();
}

header('Location: impressora.php', true, 303);
exit;
