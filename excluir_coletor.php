<?php
// excluir_coletor.php
require_once 'config/conexao.php';
exigirPostSeguro('coletores.php');

// Verifica se o ID foi passado via URL
if (isset($_POST['id']) && !empty($_POST['id'])) {
    $id = intval($_POST['id']);

    try {
        // Prepara o SQL para deletar da tabela de coletores
        $sql = "DELETE FROM coletores WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id]);

        // Redireciona de volta para a listagem
        header("Location: coletores.php");
        exit;

    } catch (PDOException $e) {
        falhaBanco($e);
    }
} else {
    // Se não tiver ID, volta para a lista
    header("Location: coletores.php");
    exit;
}
?> 