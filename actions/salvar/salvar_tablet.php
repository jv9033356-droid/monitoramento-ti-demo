<?php
require_once '../../config/conexao.php';
exigirPostSeguro('../../tablets.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $colaborador = trim($_POST['colaborador'] ?? '');
    $numero_serie = trim($_POST['numero_serie'] ?? '');
    $setor = trim($_POST['setor'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $imei1 = trim($_POST['imei1'] ?? '');
    $imei2 = trim($_POST['imei2'] ?? '');
    $modelo = trim($_POST['modelo'] ?? '');
    $status = trim($_POST['status'] ?? 'ATIVO');

    try {

        if ($numero_serie === '') {
            echo "
                <script>
                    alert('Informe o número de série do tablet.');
                    window.history.back();
                </script>
            ";
            exit;
        }

        // Verifica se já existe outro tablet com o mesmo número de série
        $check = $pdo->prepare("
            SELECT id
            FROM tablets
            WHERE numero_serie = ?
            LIMIT 1
        ");

        $check->execute([$numero_serie]);

        if ($check->fetch()) {
            echo "
                <script>
                    alert('Este número de série já está cadastrado!');
                    window.history.back();
                </script>
            ";
            exit;
        }

        $sql = "
            INSERT INTO tablets (
                colaborador,
                numero_serie,
                setor,
                email,
                imei1,
                imei2,
                modelo,
                status
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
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
            $status
        ]);

        header("Location: ../../tablets.php");
        exit;

    } catch (PDOException $e) {
        falhaBanco($e);
    }
}
?>