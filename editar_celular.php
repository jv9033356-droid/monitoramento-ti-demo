<?php
// editar_celular.php
require_once 'config/conexao.php';
exigirPostSeguro('celulares.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id']);
    $colaborador = $_POST['colaborador'];
    $numero = $_POST['numero'];
    $setor = $_POST['setor'];
    $email = $_POST['email'];
    $imei1 = $_POST['imei1'];
    $imei2 = $_POST['imei2'];
    $modelo = $_POST['modelo'];
    $status = $_POST['status'];

    try { 
            // Validação: impedir duplicidade apenas de números de telefone
            $numero = trim($numero);

            // Remove espaços e caracteres comuns de formatação telefônica
            $numero_limpo = preg_replace('/[\s().-]/', '', $numero);

            // Verifica se o valor representa um telefone brasileiro
            // Aceita 10 ou 11 dígitos, com DDD
            $eh_telefone = preg_match('/^\d{10,11}$/', $numero_limpo) === 1;

            if ($eh_telefone) {

                // Busca outros aparelhos para comparar números normalizados
                $check_numero = $pdo->prepare(
                    "SELECT id, numero FROM celulares WHERE id != ?"
                );

                $check_numero->execute([$id]);

                while ($celular = $check_numero->fetch(PDO::FETCH_ASSOC)) {

                    $numero_existente = preg_replace(
                        '/[\s().-]/',
                        '',
                        trim($celular['numero'] ?? '')
                    );

                    if ($numero_limpo === $numero_existente) {

                        echo "<script>
                            alert('❌ Erro: Este número já está cadastrado em outro dispositivo!');
                            window.history.back();
                        </script>";

                        exit;
                    }
                }
            }


        // 1. Puxa os dados atuais ANTES de alterar para salvar no histórico
        $stmt_atual = $pdo->prepare("SELECT colaborador, numero, setor, email FROM celulares WHERE id = ?");
        $stmt_atual->execute([$id]);
        $celular_atual = $stmt_atual->fetch(PDO::FETCH_ASSOC);

        if ($celular_atual) {
            $sql_historico = "INSERT INTO historico_celulares (celular_id, colaborador_anterior, numero_anterior, setor_anterior, email_anterior) VALUES (?, ?, ?, ?, ?)";
            $pdo->prepare($sql_historico)->execute([
                $id,
                $celular_atual['colaborador'],
                $celular_atual['numero'],
                $celular_atual['setor'],
                $celular_atual['email']
            ]);
        }

        // 2. Executa o Update com os dados novos
        $sql = "UPDATE celulares SET colaborador = ?, numero = ?, setor = ?, email = ?, imei1 = ?, imei2 = ?, modelo = ?, status = ? WHERE id = ?";
        $pdo->prepare($sql)->execute([$colaborador, $numero, $setor, $email, $imei1, $imei2, $modelo, $status, $id]);

        $caminho_retorno = "celulares.php";
        header("Location: " . $caminho_retorno);
        exit();
        
    } catch (PDOException $e) {
        falhaBanco($e);
    }
}
?>