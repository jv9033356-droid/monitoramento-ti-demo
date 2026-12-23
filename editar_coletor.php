<?php
// processa_coletor.php
require_once 'config/conexao.php';
exigirPostSeguro('coletores.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id']);
    $numero_coletor      = $_POST['numero_coletor'];
    $status              = $_POST['status'];
    $sistema_operacional = $_POST['sistema_operacional'];
    $ip                  = $_POST['ip'];
    $mac                 = $_POST['mac'];
    $versao_coletor      = $_POST['versao_coletor'];
    $setor               = $_POST['setor'];
    $observacao          = $_POST['observacao'];

    try {
        $sql = "UPDATE coletores SET 
                numero_coletor = ?, 
                status = ?, 
                sistema_operacional = ?, 
                ip = ?, 
                mac = ?, 
                versao_coletor = ?, 
                setor = ?, 
                observacao = ? 
                WHERE id = ?";
        
        $pdo->prepare($sql)->execute([
            $numero_coletor, $status, $sistema_operacional, 
            $ip, $mac, $versao_coletor, $setor, $observacao, $id
        ]);
        
        // Redireciona de volta para a listagem após salvar
        header("Location: coletores.php");
        exit();
    } catch (PDOException $e) {
        falhaBanco($e);
    }
}
?> 