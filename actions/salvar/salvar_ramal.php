<?php
// Monitoramento/actions/salvar/salvar_ramal.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../config/conexao.php';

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

    $ramal   = trim((string)($_POST['ramal'] ?? ''));
    $tipo    = strtoupper(trim((string)($_POST['tipo'] ?? 'IP')));
    $ip      = trim((string)($_POST['ip'] ?? ''));
    $usuario = preg_replace('/\s+/', ' ', trim((string)($_POST['usuario'] ?? '')));
    $setor   = preg_replace('/\s+/', ' ', trim((string)($_POST['setor'] ?? '')));

    if (!preg_match('/^[0-9]{1,10}$/', $ramal)) {
        throw new RuntimeException('Informe o ramal só com números (até 10 dígitos).');
    }

    if (!in_array($tipo, ['IP', 'EXTERNO', 'VIRTUAL', 'SOFTPHONE', 'LIVRE'], true)) {
        throw new RuntimeException('Tipo inválido.');
    }

    if ($tipo === 'IP') {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new RuntimeException('Informe um IPv4 válido para ramal do tipo IP.');
        }
    } else {
        $ip = null; // Só ramal do tipo IP tem endereço para pingar.
    }

    if (mb_strlen($usuario) > 100 || mb_strlen($setor) > 100) {
        throw new RuntimeException('Usuário e setor devem ter até 100 caracteres.');
    }

    $usuario = $usuario === '' ? null : $usuario;
    $setor   = $setor === '' ? null : $setor;

    // Impede ramal duplicado.
    $check = $pdo->prepare('SELECT id FROM ramais WHERE ramal = ? LIMIT 1');
    $check->execute([$ramal]);
    if ($check->fetch()) {
        throw new RuntimeException('Este ramal já está cadastrado!');
    }

    // Impede o mesmo IP em dois ramais.
    if ($ip !== null) {
        $check = $pdo->prepare('SELECT ramal FROM ramais WHERE ip = ? LIMIT 1');
        $check->execute([$ip]);
        $outro = $check->fetchColumn();
        if ($outro !== false) {
            throw new RuntimeException("Este IP já pertence ao ramal {$outro}.");
        }
    }

    // Todo ramal novo começa PENDENTE até a primeira varredura do robô.
    $stmt = $pdo->prepare("
        INSERT INTO ramais (ramal, ip, tipo, usuario, setor, status)
        VALUES (?, ?, ?, ?, ?, 'PENDENTE')
    ");
    $stmt->execute([$ramal, $ip, $tipo, $usuario, $setor]);

    $_SESSION['ramal_flash'] = $tipo === 'IP'
        ? 'Ramal cadastrado. Aguardando primeira varredura do robô.'
        : 'Ramal cadastrado.';

} catch (Throwable $e) {
    $_SESSION['ramal_flash_erro'] = 'Erro ao cadastrar ramal: ' . $e->getMessage();
}

header('Location: ../../ramais.php', true, 303);
exit;