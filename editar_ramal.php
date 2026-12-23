<?php
// Monitoramento/editar_ramal.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/conexao.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ramais.php');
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

    $ramal   = trim((string)($_POST['ramal'] ?? ''));
    $tipo    = strtoupper(trim((string)($_POST['tipo'] ?? 'IP')));
    $ip      = trim((string)($_POST['ip'] ?? ''));
    $usuario = preg_replace('/\s+/', ' ', trim((string)($_POST['usuario'] ?? '')));
    $setor   = preg_replace('/\s+/', ' ', trim((string)($_POST['setor'] ?? '')));

    if (!$id) {
        throw new RuntimeException('Ramal inválido.');
    }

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
        $ip = null;
    }

    if (mb_strlen($usuario) > 100 || mb_strlen($setor) > 100) {
        throw new RuntimeException('Usuário e setor devem ter até 100 caracteres.');
    }

    $usuario = $usuario === '' ? null : $usuario;
    $setor   = $setor === '' ? null : $setor;

    // Verifica se o ramal existe.
    $stmt = $pdo->prepare('SELECT id FROM ramais WHERE id = ?');
    $stmt->execute([$id]);
    if ($stmt->fetchColumn() === false) {
        throw new RuntimeException('Ramal não encontrado.');
    }

    // Impede número de ramal duplicado.
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM ramais WHERE ramal = ? AND id <> ?');
    $stmt->execute([$ramal, $id]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new RuntimeException('Este número de ramal já pertence a outro cadastro.');
    }

    // Impede o mesmo IP em dois ramais.
    if ($ip !== null) {
        $stmt = $pdo->prepare('SELECT ramal FROM ramais WHERE ip = ? AND id <> ? LIMIT 1');
        $stmt->execute([$ip, $id]);
        $outro = $stmt->fetchColumn();
        if ($outro !== false) {
            throw new RuntimeException("Este IP já pertence ao ramal {$outro}.");
        }
    }

    // Se mudar o IP ou o tipo, reinicia a verificação.
    // IMPORTANTE: status e ultima_verificacao vêm ANTES de ip e tipo no SET,
    // porque o MySQL aplica da esquerda para a direita.
    // O operador <=> compara tratando NULL corretamente.
    $stmt = $pdo->prepare("
        UPDATE ramais
        SET status = CASE WHEN NOT (ip <=> ?) OR tipo <> ? THEN 'PENDENTE' ELSE status END,
            ultima_verificacao = CASE WHEN NOT (ip <=> ?) OR tipo <> ? THEN NULL ELSE ultima_verificacao END,
            ramal = ?,
            ip = ?,
            tipo = ?,
            usuario = ?,
            setor = ?
        WHERE id = ?
    ");
    $stmt->execute([$ip, $tipo, $ip, $tipo, $ramal, $ip, $tipo, $usuario, $setor, $id]);

    $_SESSION['ramal_flash'] = 'Ramal atualizado com sucesso.';

} catch (Throwable $e) {
    $_SESSION['ramal_flash_erro'] = 'Erro ao atualizar ramal: ' . $e->getMessage();
}

header('Location: ramais.php', true, 303);
exit;