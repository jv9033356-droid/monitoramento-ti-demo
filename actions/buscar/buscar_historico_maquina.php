<?php
// Sobe duas pastas para encontrar a raiz e entrar em config/conexao.php
require_once '../../config/conexao.php';

header('Content-Type: application/json');

if (isset($_GET['id'])) {
    $maquina_id = intval($_GET['id']);

    try {
        $stmt = $pdo->prepare("
            SELECT *
            FROM historico_maquinas
            WHERE maquina_id = ?
            ORDER BY data_registro DESC
        ");

        $stmt->execute([$maquina_id]);

        $historico = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode($historico);

    } catch (PDOException $e) {
        echo json_encode([
            'erro' => 'Falha ao consultar o histórico.'
        ]);
    }
}
?>