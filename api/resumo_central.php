<?php
// Monitoramento/api/resumo_central.php
// Resumo para os cards da Central: total, online e offline de cada módulo.
// Somente leitura. Usado pelo central.php a cada 15 segundos.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once dirname(__DIR__) . '/config/conexao.php';

// Cada módulo: tabela, coluna de status e filtro opcional.
$modulos = [
    'coletores'    => ['tabela' => 'coletores',         'status' => 'status', 'onde' => ''],
    'aps'          => ['tabela' => 'aps',               'status' => 'STATUS', 'onde' => ''],
    'impressoras'  => ['tabela' => 'impressoras_zebra', 'status' => 'status', 'onde' => ''],
    'dispositivos' => ['tabela' => 'dispositivos',      'status' => 'status', 'onde' => ''],
    // Ramais: só os que têm IP (os que o robô pinga).
    'ramais'       => ['tabela' => 'ramais',            'status' => 'status', 'onde' => "WHERE tipo = 'IP'"],
];

$resumo = [];

foreach ($modulos as $chave => $m) {
    // Consulta separada por módulo: se uma tabela falhar, as outras continuam.
    try {
        $sql = "SELECT COUNT(*) AS total,
                       COALESCE(SUM(UPPER(TRIM(`{$m['status']}`)) = 'ONLINE'), 0)  AS online,
                       COALESCE(SUM(UPPER(TRIM(`{$m['status']}`)) = 'OFFLINE'), 0) AS offline
                FROM `{$m['tabela']}` {$m['onde']}";
        $linha = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
        $resumo[$chave] = [
            'total'   => (int)$linha['total'],
            'online'  => (int)$linha['online'],
            'offline' => (int)$linha['offline'],
        ];
    } catch (Throwable $e) {
        error_log('resumo_central (' . $chave . '): ' . $e->getMessage());
        $resumo[$chave] = null;
    }
}

echo json_encode(['ok' => true, 'resumo' => $resumo], JSON_UNESCAPED_UNICODE);