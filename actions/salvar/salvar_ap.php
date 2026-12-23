<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 2) . '/config/conexao.php';

$destino = '../../aps.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $destino);
    exit;
}

try {
    // Confere o token enviado pelo formulário atual de aps.php.
    if (empty($_SESSION['aps_csrf']) ||
        !hash_equals($_SESSION['aps_csrf'], (string)($_POST['csrf'] ?? ''))) {
        throw new RuntimeException('Sessão expirada. Atualize a página e tente novamente.');
    }

    $local       = trim((string)($_POST['local'] ?? ''));
    $localFisico = trim((string)($_POST['local_fisico2'] ?? ''));
    $wifi        = trim((string)($_POST['wifi'] ?? ''));
    $ip          = trim((string)($_POST['ip'] ?? ''));
    $mac         = trim((string)($_POST['mac'] ?? ''));
    $login       = trim((string)($_POST['login'] ?? ''));
    $modelo      = trim((string)($_POST['modelo'] ?? ''));
    $status      = strtoupper(trim((string)($_POST['status'] ?? 'OFFLINE')));

    if ($local === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
        throw new RuntimeException('Informe o local e um IP válido.');
    }
    if (!in_array($status, ['ONLINE', 'OFFLINE', 'DESATIVADO'], true)) {
        throw new RuntimeException('Status inválido.');
    }

    // Verifica duplicidade pelo IP, pois a tabela aps não tem coluna id.
    $verifica = $pdo->prepare('SELECT COUNT(*) FROM `aps` WHERE `IP` = ?');
    $verifica->execute([$ip]);
    if ((int)$verifica->fetchColumn() > 0) {
        throw new RuntimeException('Este AP já está cadastrado com o IP informado.');
    }

    $sql = 'INSERT INTO `aps` (`LOCAL`, `LOCAL FISICO2`, `NOME DO WI-FI`, `IP`, `MAC`, `LOGIN`, `MODELO`, `STATUS`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$local, $localFisico, $wifi, $ip, $mac, $login, $modelo, $status]);

    $_SESSION['aps_flash'] = 'AP cadastrado com sucesso.';
} catch (RuntimeException $e) {
    $_SESSION['aps_flash_erro'] = $e->getMessage();
} catch (PDOException $e) {
    error_log('Erro ao cadastrar AP: ' . $e->getMessage());
    $_SESSION['aps_flash_erro'] = 'Erro ao cadastrar AP. Verifique o log do servidor.';
}

header('Location: ' . $destino);
exit;
