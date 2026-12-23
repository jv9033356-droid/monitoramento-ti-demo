<?php
// actions/excluir/excluir_email.php
require_once '../../config/conexao.php';
exigirPostSeguro('../../emails.php');

if (isset($_POST['id'])) {
    $id = intval($_POST['id']);

    try {
        // 🔥 Garanta que o DELETE esteja apontando para a tabela exata: emails_corp
        $sql = "DELETE FROM emails_corp WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id]);

        // ==============================================================================
        // 🚀 O PULO DO GATO: Volta duas pastas e joga o usuário de volta pro painel
        // ==============================================================================
        header("Location: ../../emails.php");
        exit;

    } catch (PDOException $e) {
        falhaBanco($e);
    }
} else {
    // Se tentarem acessar o arquivo sem passar o ID na URL, volta pro painel
    header("Location: ../../emails.php");
    exit;
}