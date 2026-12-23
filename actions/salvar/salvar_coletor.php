<?php
require_once dirname(__DIR__, 2) . '/config/conexao.php';
exigirPostSeguro('../../coletores.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Captura os dados
    $numero_coletor      = trim($_POST['numero_coletor'] ?? '');
    $status              = trim($_POST['status'] ?? 'ONLINE');
    $ip                  = trim($_POST['ip'] ?? '');
    $mac                 = trim($_POST['mac'] ?? '');
    $versao_coletor      = trim($_POST['versao_coletor'] ?? '');
    $setor               = trim($_POST['setor'] ?? '');
    $sistema_operacional = trim($_POST['sistema_operacional'] ?? '');
    $observacao          = trim($_POST['observacao'] ?? '');

    if (!empty($numero_coletor)) {
        try {
            // 1. Verifica duplicidade
            $check_coletor = $pdo->prepare("SELECT id FROM coletores WHERE numero_coletor = ?");
            $check_coletor->execute([$numero_coletor]);
            
            if ($check_coletor->fetch()) {
                echo "<script>alert('❌ Erro: Este coletor já está cadastrado!'); window.location.href='../../coletores.php';</script>";
                exit; // O EXIT É O MAIS IMPORTANTE AQUI
            }

            // 2. Insere no banco
            $sql = "INSERT INTO coletores (numero_coletor, status, ip, mac, versao_coletor, setor, sistema_operacional, observacao) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$numero_coletor, $status, $ip, $mac, $versao_coletor, $setor, $sistema_operacional, $observacao]);

            // 3. Redirecionamento limpo
            header("Location: ../../coletores.php");
            exit; // PARA A EXECUÇÃO IMEDIATAMENTE

        } catch (PDOException $e) {
            falhaBanco($e);
        }
    }
}

// Se alguém acessar o arquivo diretamente sem ser via POST, volta pra tela principal
header("Location: ../../coletores.php");
exit;
?> 