<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once dirname(__DIR__) . '/config/conexao.php';

try {

    $sql = "
        SELECT
            id,
            status
        FROM coletores
        ORDER BY id ASC
    ";

    $stmt = $pdo->query($sql);

    $coletores = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'ok' => true,
        'coletores' => $coletores
    ]);

} catch (PDOException $e) {

    http_response_code(500);

    echo json_encode([
        'ok' => false,
        'erro' => 'Erro ao consultar status dos coletores.'
    ]);
}