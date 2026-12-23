<?php
// salvar_maquina.php
require_once '../../config/conexao.php';
exigirPostSeguro('../../maquinas.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $colaborador           = trim($_POST['colaborador'] ?? '');
    $login_maquina         = trim($_POST['login_maquina'] ?? '');
    $nome_maquina          = trim($_POST['nome_maquina'] ?? '');
    $setor                 = trim($_POST['setor'] ?? '');
    $ip_maquina            = trim($_POST['ip_maquina'] ?? '');
    $mac_maquina           = trim($_POST['mac_maquina'] ?? '');
    $modelo                = trim($_POST['modelo'] ?? '');
    $socket_placa          = trim($_POST['socket_placa'] ?? '');
    $gb_ddr                = trim($_POST['gb_ddr'] ?? '');
    $vel_memoria           = trim($_POST['vel_memoria'] ?? '');
    $tipo_armazenamento    = trim($_POST['tipo_armazenamento'] ?? '');
    $tamanho_armazenamento = trim($_POST['tamanho_armazenamento'] ?? '');
    $tem_placa_video       = trim($_POST['tem_placa_video'] ?? '');
    $modelo_monitor        = trim($_POST['modelo_monitor'] ?? '');
    $teclado_mouse         = trim($_POST['teclado_mouse'] ?? '');
    $nobreak               = trim($_POST['nobreak'] ?? '');
    $email_maquina         = trim($_POST['email_maquina'] ?? '');

    if (!empty($nome_maquina)) {
        try {
            
            $check_maquina = $pdo->prepare("SELECT id FROM maquinas WHERE nome_maquina = ?");
            $check_maquina->execute([$nome_maquina]);
            
            if ($check_maquina->fetch()) {
                echo "<script>
                        alert('❌ Erro: O nome desta máquina já está cadastrado!'); 
                        window.history.back();
                      </script>";
                exit;
            }
            
            $sql = "INSERT INTO maquinas (colaborador, login_maquina, nome_maquina, setor, ip_maquina, mac_maquina, modelo, socket_placa, gb_ddr, vel_memoria, tipo_armazenamento, tamanho_armazenamento, tem_placa_video, modelo_monitor, teclado_mouse, nobreak, email_maquina) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $colaborador, 
                $login_maquina, 
                $nome_maquina, 
                $setor, 
                $ip_maquina, 
                $mac_maquina, 
                $modelo, 
                $socket_placa, 
                $gb_ddr, 
                $vel_memoria, 
                $tipo_armazenamento, 
                $tamanho_armazenamento, 
                $tem_placa_video, 
                $modelo_monitor, 
                $teclado_mouse, 
                $nobreak, 
                $email_maquina
            ]);

           header("Location: ../../maquinas.php");
           exit();

        } catch (PDOException $e) {
            falhaBanco($e);
        }
    } else {
        echo "<script>alert('❌ Erro: O Nome da Máquina é obrigatório!'); window.history.back();</script>";
        exit;
    }
} else {
    header("Location: ../../maquinas.php");
    exit();
} 