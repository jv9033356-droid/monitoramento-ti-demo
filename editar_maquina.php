<?php
require_once 'config/conexao.php';
exigirPostSeguro('maquinas.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id']); 
    
    // Lista de campos para atualizar
    $colaborador     = $_POST['colaborador'];
    $login_maquina   = $_POST['login_maquina'];
    $nome_maquina    = $_POST['nome_maquina'];
    $setor           = $_POST['setor'];
    $ip_maquina      = $_POST['ip_maquina'];
    $mac_maquina     = $_POST['mac_maquina'];
    $modelo          = $_POST['modelo'];
    $socket_placa    = $_POST['socket_placa'];
    $gb_ddr          = $_POST['gb_ddr'];
    $vel_memoria     = $_POST['vel_memoria'];
    $tipo_armazenamento    = $_POST['tipo_armazenamento'];
    $tamanho_armazenamento = $_POST['tamanho_armazenamento'];
    $tem_placa_video = $_POST['tem_placa_video'];
    $modelo_monitor  = $_POST['modelo_monitor'];
    $teclado_mouse   = $_POST['teclado_mouse'];
    $nobreak         = $_POST['nobreak'];
    $email_maquina   = $_POST['email_maquina'];

    try {
    // Busca os dados atuais da máquina antes de alterar
    $stmtAtual = $pdo->prepare("
        SELECT 
            nome_maquina,
            colaborador,
            setor,
            login_maquina,
            ip_maquina
        FROM maquinas
        WHERE id = ?
    ");

    $stmtAtual->execute([$id]);

    $dadosAntigos = $stmtAtual->fetch(PDO::FETCH_ASSOC);

        $sql = "UPDATE maquinas SET 
                colaborador = ?, login_maquina = ?, nome_maquina = ?, setor = ?,
                ip_maquina = ?, mac_maquina = ?, modelo = ?, socket_placa = ?,
                gb_ddr = ?, vel_memoria = ?, tipo_armazenamento = ?, 
                tamanho_armazenamento = ?, tem_placa_video = ?, modelo_monitor = ?,
                teclado_mouse = ?, nobreak = ?, email_maquina = ?
                WHERE id = ?";
        
        $pdo->prepare($sql)->execute([
            $colaborador, $login_maquina, $nome_maquina, $setor,
            $ip_maquina, $mac_maquina, $modelo, $socket_placa,
            $gb_ddr, $vel_memoria, $tipo_armazenamento, 
            $tamanho_armazenamento, $tem_placa_video, $modelo_monitor,
            $teclado_mouse, $nobreak, $email_maquina, $id
        ]);

        // Verifica se algum campo acompanhado pelo histórico foi alterado
            if (
                $dadosAntigos &&
                (
                    (string)$dadosAntigos['nome_maquina'] !== (string)$nome_maquina ||
                    (string)$dadosAntigos['colaborador'] !== (string)$colaborador ||
                    (string)$dadosAntigos['setor'] !== (string)$setor ||
                    (string)$dadosAntigos['login_maquina'] !== (string)$login_maquina ||
                    (string)$dadosAntigos['ip_maquina'] !== (string)$ip_maquina
                )
            ) {

                $stmtHistorico = $pdo->prepare("
                    INSERT INTO historico_maquinas
                    (
                        maquina_id,
                        nome_maquina,
                        colaborador_anterior,
                        setor_anterior,
                        login_maquina_anterior,
                        ip_maquina_anterior,
                        data_registro
                    )
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");

                $stmtHistorico->execute([
                    $id,
                    $dadosAntigos['nome_maquina'],
                    $dadosAntigos['colaborador'],
                    $dadosAntigos['setor'],
                    $dadosAntigos['login_maquina'],
                    $dadosAntigos['ip_maquina']
                ]);
            }
        
        header("Location: maquinas.php");
        exit();
    } catch (PDOException $e) {
        falhaBanco($e);
    }
}
?>