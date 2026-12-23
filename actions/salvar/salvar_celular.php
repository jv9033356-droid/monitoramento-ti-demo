<?php
// 1. Inclui o arquivo de conexão.
// Certifique-se de que o caminho abaixo realmente existe no seu computador.
require_once dirname(__DIR__, 2) . '/config/conexao.php';
exigirPostSeguro('../../celulares.php');

// 2. Verifica se o formulário foi enviado via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Captura e limpa os dados do formulário
    $colaborador = trim($_POST['colaborador'] ?? '');
    $numero      = trim($_POST['numero'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $imei1       = trim($_POST['imei1'] ?? '');
    $imei2       = trim($_POST['imei2'] ?? '');
    $modelo      = trim($_POST['modelo'] ?? '');
    $setor       = trim($_POST['setor'] ?? '');
    $status      = trim($_POST['status'] ?? 'ATIVO');

    // Valida campos obrigatórios
    if (!empty($colaborador) && !empty($numero)) {
        try {
            // 3. Verifica se o número já existe no banco
            $check_celular = $pdo->prepare("SELECT id FROM celulares WHERE numero = ?");
            $check_celular->execute([$numero]);
            
            if ($check_celular->fetch()) {
                echo "<script>
                        alert('❌ Erro: Este número de celular já está cadastrado no sistema!'); 
                        window.history.back();
                      </script>";
                exit;
            }

            // 4. Prepara e insere os dados
            $sql = "INSERT INTO celulares (colaborador, numero, email, imei1, imei2, modelo, setor, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $colaborador, 
                $numero, 
                $email,
                $imei1, 
                $imei2, 
                $modelo, 
                $setor, 
                $status
            ]);

            // 5. Sucesso: Redireciona para a página de listagem
            header("Location: ../../celulares.php");
            exit(); 

        } catch (PDOException $e) {
            // Em caso de erro no banco, mostra a mensagem
            falhaBanco($e);
        }
    } else {
        // Caso faltem campos obrigatórios
        echo "<script>
                alert('❌ Erro: Colaborador e Número são obrigatórios!'); 
                window.history.back();
              </script>";
        exit;
    }
} else {
    // Se tentarem acessar o arquivo direto pelo navegador sem enviar o formulário
    header("Location: ../../celulares.php"); 
    exit;
}
?> 