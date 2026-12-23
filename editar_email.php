<?php
// processa_email.php
require_once 'config/conexao.php';
exigirPostSeguro('emails.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id']);
    $nome = $_POST['nome_colaborador'];
    $email_corp = $_POST['email_corporativo'];
    $setor = $_POST['setor'];
    $empresa = $_POST['empresa'];
    $status = $_POST['status'];

    try {
        $sql = "UPDATE emails_corp SET nome_colaborador = ?, email_corporativo = ?, setor = ?, empresa = ?, status = ? WHERE id = ?";
        $pdo->prepare($sql)->execute([$nome, $email_corp, $setor, $empresa, $status, $id]);
        
        header("Location: emails.php");
        exit();
    } catch (PDOException $e) {
        falhaBanco($e);
    }
}
?> 