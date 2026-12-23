<?php
// editar_dispositivo.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/conexao.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dispositivos.php');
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

    $ip          = trim((string)($_POST['ip'] ?? ''));
    $equipamento = trim((string)($_POST['equipamento'] ?? ''));
    $setor       = trim((string)($_POST['setor'] ?? ''));
    $modelo      = trim((string)($_POST['modelo'] ?? ''));
    $firmware    = trim((string)($_POST['firmware'] ?? ''));

    if (!$id) {
        throw new RuntimeException('Dispositivo inválido.');
    }

    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        throw new RuntimeException('Informe um IPv4 válido.');
    }

    if ($equipamento === '' || $setor === '') {
        throw new RuntimeException('Informe o nome do dispositivo e o setor.');
    }

    if (mb_strlen($equipamento) > 100 || mb_strlen($setor) > 100) {
        throw new RuntimeException('Nome e setor devem ter até 100 caracteres.');
    }

    if (mb_strlen($modelo) > 50) {
        throw new RuntimeException('O modelo deve ter até 50 caracteres.');
    }

    if (mb_strlen($firmware) > 30) {
        throw new RuntimeException('O firmware deve ter até 30 caracteres.');
    }

    // Campos opcionais vazios ficam NULL no banco.
    $modelo   = $modelo === '' ? null : $modelo;
    $firmware = $firmware === '' ? null : $firmware;

    // Verifica se o dispositivo existe.
    $stmt = $pdo->prepare(
        'SELECT ip FROM dispositivos WHERE id = ?'
    );
    $stmt->execute([$id]);

    $ipOriginal = $stmt->fetchColumn();

    if ($ipOriginal === false) {
        throw new RuntimeException('Dispositivo não encontrado.');
    }

    // Impede IP duplicado.
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM dispositivos
         WHERE ip = ? AND id <> ?'
    );
    $stmt->execute([$ip, $id]);

    if ((int)$stmt->fetchColumn() > 0) {
        throw new RuntimeException('Este IP já pertence a outro dispositivo.');
    }

    // Se alterar o IP, reinicia a verificação.
    // IMPORTANTE: status e ultima_verificacao vêm ANTES de ip no SET,
    // porque o MySQL aplica da esquerda para a direita. Se ip viesse
    // primeiro, o CASE já compararia com o IP novo e nunca resetaria.
    $stmt = $pdo->prepare(
        "UPDATE dispositivos
         SET status = CASE WHEN ip <> ? THEN 'PENDENTE' ELSE status END,
             ultima_verificacao = CASE WHEN ip <> ? THEN NULL ELSE ultima_verificacao END,
             ip = ?,
             equipamento = ?,
             setor = ?,
             modelo = ?,
             firmware = ?
         WHERE id = ?"
    );

    $stmt->execute([
        $ip,
        $ip,
        $ip,
        $equipamento,
        $setor,
        $modelo,
        $firmware,
        $id
    ]);

    $_SESSION['disp_flash'] = 'Dispositivo atualizado com sucesso.';

} catch (Throwable $e) {
    $_SESSION['disp_flash_erro'] =
        'Erro ao atualizar dispositivo: ' . $e->getMessage();
}

header('Location: dispositivos.php', true, 303);
exit;