<?php
require_once 'config/conexao.php';
exigirPostSeguro('tablets.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = intval($_POST['id'] ?? 0);
    $colaborador = trim($_POST['colaborador'] ?? '');
    $numero_serie = trim($_POST['numero_serie'] ?? '');
    $setor = trim($_POST['setor'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $imei1 = trim($_POST['imei1'] ?? '');
    $imei2 = trim($_POST['imei2'] ?? '');
    $modelo = trim($_POST['modelo'] ?? '');
    $status = trim($_POST['status'] ?? '');

    try {

        // Verifica se o número de série já está cadastrado em outro tablet
        $check_numero = $pdo->prepare("
            SELECT id
            FROM tablets
            WHERE numero_serie = ?
            AND id != ?
            LIMIT 1
        ");

        $check_numero->execute([$numero_serie, $id]);

        if ($check_numero->fetch()) {
            echo "
                <script>
                    alert('Erro: Este número de série já está cadastrado em outro tablet!');
                    window.history.back();
                </script>
            ";
            exit;
        }

        // Atualiza o tablet
        $sql = "
            UPDATE tablets
            SET
                colaborador = ?,
                numero_serie = ?,
                setor = ?,
                email = ?,
                imei1 = ?,
                imei2 = ?,
                modelo = ?,
                status = ?
            WHERE id = ?
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            $colaborador,
            $numero_serie,
            $setor,
            $email,
            $imei1,
            $imei2,
            $modelo,
            $status,
            $id
        ]);

        header("Location: tablets.php");
        exit;

    } catch (PDOException $e) {
        falhaBanco($e);
    }
}
?>