<?php
// Monitoramento/actions/salvar/salvar_dispositivo.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../config/conexao.php';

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

    $ip          = trim((string)($_POST['ip'] ?? ''));
    $equipamento = trim((string)($_POST['equipamento'] ?? ''));
    $setor       = trim((string)($_POST['setor'] ?? ''));
    $modelo      = trim((string)($_POST['modelo'] ?? ''));
    $firmware    = trim((string)($_POST['firmware'] ?? ''));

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

    // Verifica se já existe outro dispositivo com o mesmo IP.
    $check = $pdo->prepare('
        SELECT id
        FROM dispositivos
        WHERE ip = ?
        LIMIT 1
    ');
    $check->execute([$ip]);

    if ($check->fetch()) {
        throw new RuntimeException('Este IP já está cadastrado!');
    }

    // Todo dispositivo novo começa PENDENTE até a primeira varredura do robô.
    $stmt = $pdo->prepare("
        INSERT INTO dispositivos (
            ip,
            equipamento,
            setor,
            modelo,
            firmware,
            status
        )
        VALUES (?, ?, ?, ?, ?, 'PENDENTE')
    ");

    $stmt->execute([
        $ip,
        $equipamento,
        $setor,
        $modelo,
        $firmware
    ]);

    $_SESSION['disp_flash'] = 'Dispositivo cadastrado. Aguardando primeira varredura do robô.';

} catch (Throwable $e) {
    $_SESSION['disp_flash_erro'] =
        'Erro ao cadastrar dispositivo: ' . $e->getMessage();
}

header('Location: ../../dispositivos.php', true, 303);
exit;