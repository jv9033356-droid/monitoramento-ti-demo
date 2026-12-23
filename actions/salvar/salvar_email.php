<?php
// actions/salvar/salvar_email.php
require_once '../../config/conexao.php';
exigirPostSeguro('../../emails.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 🟢 CORREÇÃO: Pegando os atributos "name" exatos que vêm do formulário do emails.php
    $empresa          = trim($_POST['empresa'] ?? '');
    $setor            = trim($_POST['setor'] ?? '');
    $nome_colaborador = trim($_POST['nome_colaborador'] ?? ''); 
    $email_corp       = trim($_POST['email_corporativo'] ?? '');
    $status           = trim($_POST['status'] ?? 'ATIVO');

    // Segurança básica: impede salvar se os campos essenciais vierem vazios por falha de envio
    if (empty($email_corp) || empty($nome_colaborador)) {
        echo "<script>alert('❌ Erro: Nome do colaborador ou E-mail não foram preenchidos corretamente.'); window.history.back();</script>";
        exit;
    }

    try {
        // Validação Real: Agora sim verifica se o e-mail digitado de verdade já existe na tabela
        $check = $pdo->prepare("SELECT id FROM emails_corp WHERE email_corporativo = ?");
        $check->execute([$email_corp]);
        if ($check->fetch()) {
            echo "<script>alert('❌ Erro: Este endereço de e-mail já está cadastrado!'); window.history.back();</script>";
            exit;
        }

        // Grava na tabela emails_corp usando a lista exata de colunas do seu banco
        $sql = "INSERT INTO emails_corp (nome_colaborador, email_corporativo, setor, empresa, status) 
                VALUES (?, ?, ?, ?, ?)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $nome_colaborador, 
            $email_corp,
            $setor,
            $empresa, 
            $status
        ]);

        // Retorna duas pastas para trás e atualiza a listagem na raiz
        header("Location: ../../emails.php");
        exit;

    } catch (PDOException $e) {
        falhaBanco($e);
    }
} else {
    header("Location: ../../emails.php");
    exit;
}