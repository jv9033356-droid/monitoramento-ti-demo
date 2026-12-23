<?php
/**
 * Monitoramento — análise individual por equipamento.
 * Instalação: Monitoramento/dashboard/dashboard_equipamento.php
 * Consultas somente leitura. Não requer bibliotecas externas.
 */

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Cache-Control: no-store');

// =========================================================
// FUNÇÕES AUXILIARES
// =========================================================

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dur(?int $segundos): string
{
    if ($segundos === null) {
        return '—';
    }

    $segundos = max(0, $segundos);

    return sprintf(
        '%02dh %02dm %02ds',
        intdiv($segundos, 3600),
        intdiv($segundos % 3600, 60),
        $segundos % 60
    );
}

function hora(?int $timestamp): string
{
    return $timestamp === null ? '—' : date('d/m/Y H:i:s', $timestamp);
}

function parametro(string $nome, string $padrao = ''): string
{
    return isset($_GET[$nome]) && is_string($_GET[$nome])
        ? trim($_GET[$nome]) : $padrao;
}

function dataValida(string $valor): bool
{
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);

    return $data !== false && $data->format('Y-m-d') === $valor;
}

function carregarEnv(string $caminho): array
{
    if (!is_readable($caminho)) {
        throw new RuntimeException('Arquivo .env indisponível.');
    }

    $linhas = file($caminho, FILE_IGNORE_NEW_LINES);

    if ($linhas === false) {
        throw new RuntimeException('Falha ao ler .env.');
    }

    $env = [];

    foreach ($linhas as $linha) {
        $linha = trim(preg_replace('/^\xEF\xBB\xBF/', '', $linha));

        if ($linha === '' || $linha[0] === '#' || strpos($linha, '=') === false) {
            continue;
        }

        [$chave, $valor] = explode('=', $linha, 2);
        $env[trim($chave)] = trim(trim($valor), "\"'");
    }

    foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $chave) {
        if (!array_key_exists($chave, $env)) {
            throw new RuntimeException('Configuração do banco incompleta.');
        }
    }

    return $env;
}

function classeStatus(string $status): string
{
    return ['ONLINE' => 'green', 'OFFLINE' => 'red', 'PENDENTE' => 'amber'][$status] ?? 'gray';
}

// =========================================================
// CONEXÃO E CONSULTA DO CADASTRO
// =========================================================

$labels = [
    'AP' => 'Access Points',
    'COLETOR' => 'Coletores',
    'ZEBRA' => 'Impressoras Zebra',
    'DISPOSITIVO' => 'Dispositivos',
    'RAMAL' => 'Ramais'
];

// Mesmos limites provisórios do dashboard geral.
$limites = ['AP' => 480, 'COLETOR' => 540, 'ZEBRA' => 150, 'DISPOSITIVO' => 150, 'RAMAL' => 150];

try {
    $env = carregarEnv(dirname(__DIR__) . '/.env');

    $pdo = new PDO(
        'mysql:host=' . $env['DB_HOST'] . ';port=' . $env['DB_PORT'] .
        ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4',
        $env['DB_USER'],
        $env['DB_PASS'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

    $pdo->exec("SET time_zone = '-03:00'");
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();

    $agora = strtotime($pdo->query('SELECT NOW()')->fetchColumn());
    $hoje = date('Y-m-d', $agora);

    // Consultas independentes evitam conflitos de collation.
    $consultas = [
        "SELECT 'AP' AS categoria, IP AS ip,
                COALESCE(NULLIF(`LOCAL FISICO2`, ''), `LOCAL`) AS equipamento,
                `LOCAL` AS setor, STATUS AS status, MODELO AS modelo
         FROM aps",
        "SELECT 'COLETOR' AS categoria, ip,
                CONCAT('Coletor ', COALESCE(numero_coletor, '')) AS equipamento,
                setor, status, versao_coletor AS modelo
         FROM coletores",
        "SELECT 'ZEBRA' AS categoria, ip, equipamento, setor, status,
                ultima_verificacao
         FROM impressoras_zebra",
        "SELECT 'DISPOSITIVO' AS categoria, ip, equipamento, setor, status,
                CONCAT_WS(' · ', modelo, firmware) AS modelo,
                ultima_verificacao
         FROM dispositivos",
         "SELECT 'RAMAL' AS categoria, ip,
                CONCAT('Ramal ', ramal, COALESCE(CONCAT(' · ', NULLIF(usuario, '')), '')) AS equipamento,
                setor, status,
                CONCAT('Ramal ', ramal, ' (telefone IP)') AS modelo,
                ultima_verificacao
         FROM ramais
         WHERE tipo = 'IP'"
    ];

    $equipamentos = [];

    foreach ($consultas as $sql) {
        foreach ($pdo->query($sql) as $item) {
            $item['ip'] = trim((string) $item['ip']);

            if (filter_var($item['ip'], FILTER_VALIDATE_IP)) {
                $equipamentos[$item['categoria'] . '|' . $item['ip']] = $item;
            }
        }
    }

    uasort($equipamentos, static function ($a, $b) {
        return strcmp($a['categoria'], $b['categoria'])
            ?: strnatcasecmp((string) $a['equipamento'], (string) $b['equipamento']);
    });

    // Aceita acesso direto por categoria + IP, ou pelo seletor da tela.
    $chave = parametro('dispositivo');

    if ($chave === '' && parametro('ip') !== '') {
        $chave = strtoupper(parametro('categoria')) . '|' . parametro('ip');
    }

    $equipamento = $equipamentos[$chave] ?? null;
    $avisoSelecao = $chave !== '' && $equipamento === null;

    // =========================================================
    // PERÍODO DE ANÁLISE (máximo de 366 dias)
    // =========================================================

    $periodo = parametro('periodo', 'hoje');
    $inicioDia = $hoje;
    $fimDia = $hoje;
    $avisoPeriodo = '';

    switch ($periodo) {
        case 'ontem':
            $inicioDia = $fimDia = date('Y-m-d', strtotime('-1 day', strtotime($hoje)));
            break;
        case '7':
            $inicioDia = date('Y-m-d', strtotime('-6 days', strtotime($hoje)));
            break;
        case '30':
            $inicioDia = date('Y-m-d', strtotime('-29 days', strtotime($hoje)));
            break;
        case 'personalizado':
            $inicioDia = parametro('inicio', $hoje);
            $fimDia = parametro('fim', $hoje);
            break;
        default:
            $periodo = 'hoje';
    }

    if (!dataValida($inicioDia) || !dataValida($fimDia) || $inicioDia > $fimDia
        || $fimDia > $hoje || strtotime($fimDia) - strtotime($inicioDia) > 365 * 86400) {
        $avisoPeriodo = 'Período inválido. Foi selecionado o dia de hoje (limite de 366 dias).';
        $periodo = 'hoje';
        $inicioDia = $fimDia = $hoje;
    }

    $inicio = strtotime($inicioDia . ' 00:00:00');
    $fim = min($agora, strtotime($fimDia . ' +1 day'));
    $janela = max(0, $fim - $inicio);
    $segmentos = [];
    $ocorrencias = [];
    $online = $offline = $quedas = $retornos = $maior = 0;
    $ultimoEvento = null;
    $primeiroEvento = null;
    $ultimaColeta = null;
    $status = 'SEM COLETA';
    $coletaAtiva = false;

    if ($equipamento !== null) {
        $categoria = $equipamento['categoria'];
        $ip = $equipamento['ip'];
        $consulta = $pdo->prepare('SELECT ultima_coleta FROM controle_monitoramento WHERE categoria = ?');
        $consulta->execute([$categoria]);
        $valor = $consulta->fetchColumn();
        $ultimaColeta = $valor ? strtotime($valor) : null;
        $coletaAtiva = $ultimaColeta !== null && $agora >= $ultimaColeta
            && $agora - $ultimaColeta <= $limites[$categoria];

        // Zebra e Dispositivos também possuem verificação individual no cadastro.
            if (in_array($categoria, ['ZEBRA', 'DISPOSITIVO', 'RAMAL'], true)) {
            $verificacao = strtotime((string) ($equipamento['ultima_verificacao'] ?? ''));
            $coletaAtiva = $coletaAtiva && $verificacao !== false
                && $agora >= $verificacao && $agora - $verificacao <= $limites[$categoria];
        }

        $raw = strtoupper(trim((string) $equipamento['status']));
        $status = $raw === 'DESATIVADO' ? $raw
            : (!$coletaAtiva ? 'SEM COLETA' : (in_array($raw, ['ONLINE', 'OFFLINE'], true) ? $raw : 'PENDENTE'));

        // Não extrapola o último ciclo concluído.
        $fimObservado = min($fim, $ultimaColeta ?? $inicio);

        $consulta = $pdo->prepare(
            'SELECT MIN(data_hora) FROM historico_monitoramento WHERE categoria = ? AND ip = ?'
        );
        $consulta->execute([$categoria, $ip]);
        $valor = $consulta->fetchColumn();
        $primeiroEvento = $valor ? strtotime($valor) : null;

        $consulta = $pdo->prepare(
            'SELECT status, data_hora FROM historico_monitoramento
             WHERE categoria = ? AND ip = ? AND data_hora <= ?
             ORDER BY data_hora DESC, id DESC LIMIT 1'
        );
        $consulta->execute([$categoria, $ip, date('Y-m-d H:i:s', $ultimaColeta ?? $inicio)]);
        $ultimoEvento = $consulta->fetch() ?: null;

        // Estado imediatamente anterior à janela + eventos da janela.
        $eventos = [];

        if ($fimObservado >= $inicio) {
            $consulta = $pdo->prepare(
                'SELECT id, status, data_hora FROM historico_monitoramento
                 WHERE categoria = ? AND ip = ? AND data_hora < ?
                 ORDER BY data_hora DESC, id DESC LIMIT 1'
            );
            $consulta->execute([$categoria, $ip, date('Y-m-d H:i:s', $inicio)]);
            $anterior = $consulta->fetch();

            if ($anterior) {
                $eventos[] = $anterior;
            }

            $consulta = $pdo->prepare(
                'SELECT id, status, data_hora FROM historico_monitoramento
                 WHERE categoria = ? AND ip = ? AND data_hora >= ? AND data_hora <= ?
                 ORDER BY data_hora, id'
            );
            $consulta->execute([
                $categoria, $ip,
                date('Y-m-d H:i:s', $inicio),
                date('Y-m-d H:i:s', $fimObservado)
            ]);
            $eventos = array_merge($eventos, $consulta->fetchAll());
        }

        // =========================================================
        // CÁLCULO DOS INTERVALOS E OCORRÊNCIAS
        // =========================================================

        $estado = null;
        $desde = null;
        $quedaConfirmada = false;
        $cursorTempo = $inicio;

        $adicionarSegmento = static function ($a, $b, $tipo) use (&$segmentos, &$online, &$offline) {
            if ($b <= $a) {
                return;
            }
            $segmentos[] = ['inicio' => $a, 'fim' => $b, 'status' => $tipo];
            if ($tipo === 'ONLINE') {
                $online += $b - $a;
            } elseif ($tipo === 'OFFLINE') {
                $offline += $b - $a;
            }
        };

        $adicionarOcorrencia = static function ($a, $b, $confirmada, $retorno) use (&$ocorrencias, &$maior, $inicio) {
            $duracao = max(0, $b - max($inicio, $a));
            $maior = max($maior, $duracao);
            $ocorrencias[] = [
                'inicio' => $a,
                'fim' => $retorno ? $b : null,
                'duracao' => $duracao,
                'confirmada' => $confirmada,
                'anterior' => $a < $inicio
            ];
        };

        foreach ($eventos as $evento) {
            $t = strtotime($evento['data_hora']);
            $novo = $evento['status'];

            if ($novo === $estado) {
                continue;
            }

            if ($t >= $inicio) {
                $adicionarSegmento($cursorTempo, $t, $estado ?? 'DESCONHECIDO');
                $cursorTempo = $t;
            }

            if ($estado === 'OFFLINE' && $novo === 'ONLINE') {
                if ($t >= $inicio) {
                    $retornos++;
                    $adicionarOcorrencia($desde, $t, $quedaConfirmada, true);
                }
            }

            if ($novo === 'OFFLINE') {
                $quedaConfirmada = $estado === 'ONLINE';
                if ($quedaConfirmada && $t >= $inicio) {
                    $quedas++;
                }
            }

            $estado = $novo;
            $desde = $t;
        }

        $limite = max($inicio, $fimObservado);
        $adicionarSegmento($cursorTempo, $limite, $estado ?? 'DESCONHECIDO');

        if ($estado === 'OFFLINE' && $desde !== null) {
            $adicionarOcorrencia($desde, $limite, $quedaConfirmada, false);
        }

        $adicionarSegmento($limite, $fim, 'DESCONHECIDO');
        $ocorrencias = array_reverse($ocorrencias);
    }

    $pdo->commit();
} catch (Throwable $erro) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Dashboard equipamento: ' . $erro->getMessage());
    http_response_code(500);
    exit('Falha ao consultar o monitoramento. Verifique o log do PHP.');
}

$conhecido = $online + $offline;
$desconhecido = max(0, $janela - $conhecido);
$disponibilidade = $conhecido > 0 ? 100 * $online / $conhecido : null;
$percentual = static fn ($valor) => number_format($valor, 2, ',', '.') . '%';
$cores = ['ONLINE' => '#38e58c', 'OFFLINE' => '#ff626d', 'DESCONHECIDO' => '#536276'];
$onlinePct = $janela > 0 ? 100 * $online / $janela : 0;
$offlinePct = $janela > 0 ? 100 * $offline / $janela : 0;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Análise de equipamento</title>
    <style>
        :root {
            color-scheme: dark;
            --bg: #0b111b;
            --panel: #131e2c;
            --border: #2b3c50;
            --muted: #a7b6c9;
            --green: #38e58c;
            --red: #ff626d;
            --amber: #f7c344;
            --blue: #63b7ff;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg);
            color: #e9f0f8;
            font: 15px system-ui, Segoe UI, Arial, sans-serif;
        }
        main { width: 100%; padding: 22px 30px; }
        header, .line, nav {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }
        header { padding-bottom: 16px; border-bottom: 1px solid var(--border); }
        h1 { font-size: 23px; margin: 0 0 3px; }
        h2 { font-size: 17px; margin: 0; }
        h3 { margin: 0; font-size: 15px; }
        small, .muted { color: var(--muted); }
        a { color: var(--blue); text-decoration: none; }
        a:hover { text-decoration: underline; }
        nav { padding: 13px 0; margin-bottom: 12px; border-bottom: 1px solid var(--border); }
        nav .links { display: flex; gap: 20px; flex-wrap: wrap; }
        .active { color: #fff; font-weight: 700; }
        .panel, .metric {
            background: linear-gradient(145deg, #162231, var(--panel));
            border: 1px solid var(--border);
            border-radius: 11px;
            padding: 18px;
        }
        .panel { margin-bottom: 14px; }
        .filters {
            display: flex;
            align-items: end;
            gap: 12px;
            flex-wrap: wrap;
        }
        .field { display: flex; flex-direction: column; gap: 6px; }
        .field.grow { flex: 1; min-width: 240px; }
        label { color: var(--muted); font-size: 12px; }
        input, select, button {
            font: inherit;
            color: #e9f0f8;
            background: #0e1723;
            border: 1px solid #3a4d65;
            padding: 10px 12px;
            border-radius: 7px;
            min-height: 40px;
        }
        button { cursor: pointer; }
        button.primary { background: #174b75; border-color: #286b9f; font-weight: 600; }
        button:hover { border-color: var(--blue); }
        .identity { display: flex; align-items: center; gap: 15px; }
        .symbol {
            display: grid;
            place-items: center;
            width: 55px;
            height: 55px;
            background: #1e344a;
            color: var(--blue);
            border-radius: 12px;
            font-size: 23px;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 12px;
            font-weight: 700;
            border: 1px solid currentColor;
            border-radius: 20px;
            padding: 5px 11px;
        }
        .green { color: var(--green); }
        .red { color: var(--red); }
        .amber { color: var(--amber); }
        .gray { color: var(--muted); }
        .blue { color: var(--blue); }
        .metrics { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
        .metric strong { display: block; font-size: clamp(19px, 2vw, 29px); margin-top: 9px; font-variant-numeric: tabular-nums; }
        .metric small { font-size: 12px; }
        .charts { display: grid; grid-template-columns: minmax(290px, 1fr) minmax(0, 2fr); gap: 14px; }
        .ringwrap { display: flex; gap: 22px; align-items: center; justify-content: center; margin: 22px 0 12px; flex-wrap: wrap; }
        .ring {
            width: 156px;
            aspect-ratio: 1;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: var(--ring);
        }
        .ringcenter { width: 122px; aspect-ratio: 1; border-radius: 50%; background: #131e2c; display: grid; place-content: center; text-align: center; }
        .ringcenter strong { font-size: 25px; }
        .legend { display: grid; gap: 12px; }
        .legend div { display: flex; gap: 9px; align-items: center; }
        .dot { display: inline-block; width: 10px; height: 10px; border-radius: 3px; flex: 0 0 auto; }
        .timeline {
            display: flex;
            height: 36px;
            overflow: hidden;
            border-radius: 6px;
            background: #536276;
            margin: 35px 0 10px;
        }
        .segment { height: 100%; min-width: 0; flex-shrink: 0; }
        .segment:hover { filter: brightness(1.4); }
        .axis { display: flex; justify-content: space-between; gap: 3px; font-size: 11px; color: var(--muted); }
        .timeline-info { margin-top: 20px; font-size: 12px; color: var(--muted); min-height: 28px; }
        .lower { display: grid; grid-template-columns: minmax(0, 2fr) minmax(290px, 1fr); gap: 14px; }
        .tablewrap { overflow: auto; max-height: 470px; margin-top: 16px; }
        table { border-collapse: collapse; width: 100%; text-align: left; font-size: 13px; }
        th, td { padding: 13px 12px; border-bottom: 1px solid #2a394c; white-space: nowrap; }
        th { background: #1a283a; position: sticky; top: 0; color: var(--muted); font-size: 12px; }
        tbody tr:hover { background: #1a2b3d; }
        .info { display: grid; gap: 0; margin: 12px 0 0; }
        .info div { display: flex; justify-content: space-between; gap: 12px; padding: 12px 0; border-bottom: 1px solid #2a394c; }
        .info dt { color: var(--muted); font-size: 12px; }
        .info dd { margin: 0; text-align: right; overflow-wrap: anywhere; }
        .note { color: var(--muted); font-size: 12px; line-height: 1.6; }
        .warning { border-left: 3px solid var(--amber); }
        .empty { padding: 45px 18px; text-align: center; }
        [hidden] { display: none !important; }
        @media (max-width: 1200px) {
            .metrics { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .charts, .lower { grid-template-columns: 1fr; }
        }
        @media (max-width: 620px) {
            main { padding: 14px; }
            .metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .field { flex: 1 1 100%; }
            .axis span:nth-child(even) { display: none; }
        }
    

        /* =========================================================
           IDENTIDADE VISUAL — MONITORAMENTO
           ========================================================= */
        :root {
            --bg: #080f1b;
            --panel: #111e2f;
            --border: #263b52;
            --muted: #a6b8cf;
            --blue: #62c8ff;
            --green: #42e3a0;
            --red: #ff737e;
            --amber: #ffcb66;
        }
        body {
            background: radial-gradient(ellipse at 12% 0%, #152c46 0%, transparent 42%), #080f1b;
            font: 14px system-ui, "Segoe UI", Arial, sans-serif;
            color: #edf4ff;
            scrollbar-color: #425b76 #101a28;
        }
        main {
            max-width: 1920px;
            margin: auto;
            padding: 24px clamp(16px, 2.4vw, 38px);
        }
        header {
            position: relative;
            background: linear-gradient(110deg, #183b58, #111e30 58%, #0e1929);
            border: 1px solid #31516d;
            border-left: 4px solid #50c7ff;
            padding: 20px 24px;
            border-radius: 15px;
            box-shadow: 0 10px 30px #0003;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .brand-mark {
            width: 52px;
            height: 52px;
            display: grid;
            place-items: center;
            background: #55c5ff16;
            border: 1px solid #55c5ff55;
            border-radius: 13px;
            color: #7ed8ff;
            flex: none;
        }
        .brand-mark svg {
            width: 30px;
            height: 30px;
            fill: none;
            stroke: currentColor;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
        .eyebrow {
            font-size: 10px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: 2px;
            color: #80c6ed;
            margin-bottom: 5px;
        }
        header h1 {
            font-size: clamp(19px, 2vw, 28px);
            letter-spacing: -.6px;
            margin-bottom: 5px;
        }
        header small {
            font-size: 13px;
        }
        .nav, nav {
            border: 1px solid var(--border);
            border-radius: 11px;
            background: #101b2a;
            padding: 8px 12px;
            margin: 14px 0 22px;
        }
        .nav > div, nav .links {
            display: flex;
            align-items: center;
            gap: 7px;
            flex-wrap: wrap;
        }
        .nav > div > b, .nav a, nav .links a, nav .active {
            padding: 10px 15px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 650;
            border: 1px solid transparent;
            background: transparent;
            color: #b9cce0;
        }
        .nav > div > b, nav .active {
            color: #dff4ff;
            background: #1c4162;
            border-color: #3978a5;
            box-shadow: inset 0 -2px #62c8ff;
        }
        .nav a:hover, nav .links a:hover {
            background: #20354a;
            color: #fff;
            text-decoration: none;
        }
        .panel, .card, .metric {
            background: linear-gradient(145deg, #16273a, #101b2a 75%);
            border: 1px solid var(--border);
            border-radius: 13px;
            box-shadow: 0 6px 22px #0002;
        }
        .panel {
            padding: 20px;
            margin-bottom: 18px;
            min-width: 0;
        }
        h2 {
            font-size: 17px;
            letter-spacing: -.2px;
            color: #eff6ff;
        }
        .panel h2::before {
            content: '';
            display: inline-block;
            width: 4px;
            height: 16px;
            border-radius: 3px;
            background: var(--blue);
            vertical-align: -2px;
            margin-right: 10px;
        }
        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 10px;
            margin: 20px 0 11px;
            flex-wrap: wrap;
        }
        .section-heading h2 {
            font-size: 16px;
        }
        .section-heading small {
            font-size: 12px;
        }
        .badge.green, .status-pill.green {
            background: #42e3a013;
            border: 1px solid #42e3a044;
        }
        .badge.red, .status-pill.red {
            background: #ff737e16;
            border: 1px solid #ff737e55;
        }
        .badge.amber, .status-pill.amber {
            background: #ffcb6616;
            border: 1px solid #ffcb6655;
        }
        .badge.gray, .status-pill.gray {
            background: #94a3b814;
            border: 1px solid #94a3b844;
        }
        .badge, .status-pill {
            font-weight: 700;
            letter-spacing: .15px;
        }
        input, select, button.action {
            border-radius: 8px;
            background: #0b1625;
            border-color: #354d68;
            min-height: 43px;
        }
        input:focus-visible, select:focus-visible, button:focus-visible, a:focus-visible, .segment:focus-visible {
            outline: 2px solid #69ceff;
            outline-offset: 3px;
        }
        .tablewrap {
            border: 1px solid #2b4058;
            border-radius: 9px;
            background: #0d1827;
        }
        table {
            font-size: 13px;
            font-variant-numeric: tabular-nums;
        }
        th {
            background: #203349;
            color: #c6d7ea;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .5px;
        }
        th, td {
            padding: 14px 15px;
            border-bottom-color: #263a50;
        }
        tbody tr:nth-child(even) {
            background: #ffffff03;
        }
        tbody tr:hover {
            background: #1c3045;
        }
        .notice, .note {
            color: #a6b8cf;
            font-size: 12px;
            line-height: 1.6;
        }
        @media (max-width: 650px) {
            main {
                padding: 12px;
            }
            header {
                padding: 15px;
            }
            .brand {
                gap: 10px;
            }
            .brand-mark {
                width: 40px;
                height: 40px;
            }
            .brand-mark svg {
                width: 24px;
                height: 24px;
            }
            .panel {
                padding: 14px;
            }
            .nav a, .nav > div > b, nav .links a, nav .active {
                padding: 8px 10px;
            }
        }

        /* Análise individual: diagnóstico e disponibilidade. */
        .filters {
            padding: 19px 20px;
            border-left: 3px solid #62c8ff;
        }
        .field label {
            font-weight: 650;
            font-size: 12px;
            color: #c3d4e8;
        }
        .field select, .field input {
            min-height: 45px;
        }
        button.primary {
            min-height: 45px;
            background: linear-gradient(135deg, #22669a, #194771);
            border: 1px solid #4997cc;
            padding-inline: 20px;
            box-shadow: 0 3px 10px #0003;
        }
        button.primary:hover {
            background: #2d79aa;
        }
        .identity-panel {
            background: linear-gradient(115deg, #1a3d55, #14263b 70%);
            border-color: #385973;
            padding: 22px;
        }
        .identity-panel h1 {
            font-size: clamp(20px, 2.2vw, 30px);
        }
        .symbol {
            width: 58px;
            height: 58px;
            border: 1px solid #4da8d655;
            background: #203f58;
        }
        .symbol svg {
            width: 32px;
            height: 32px;
            stroke: currentColor;
            fill: none;
            stroke-width: 1.7;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
        .metrics {
            gap: 14px;
            margin-bottom: 20px;
        }
        .metric {
            --accent: #62c8ff;
            position: relative;
            min-height: 135px;
            border-top: 3px solid var(--accent);
            background: radial-gradient(ellipse at 100% 0%, color-mix(in srgb, var(--accent) 11%, transparent), transparent 80%), #111e2f;
        }
        .metric:nth-child(2) {
            --accent: var(--green);
        }
        .metric:nth-child(3) {
            --accent: var(--red);
        }
        .metric:nth-child(4) {
            --accent: var(--amber);
        }
        .metric:nth-child(6) {
            --accent: #98a8bf;
        }
        .metric strong {
            font-size: clamp(17px, 1.7vw, 29px);
            line-height: 1.3;
            letter-spacing: -.6px;
            overflow-wrap: anywhere;
            margin: 13px 0 8px;
        }
        .metric small:first-child {
            color: #c6d7ea;
            font-weight: 650;
        }
        .charts, .lower {
            gap: 18px;
        }
        .charts {
            grid-template-columns: minmax(340px, 1fr) minmax(0, 1.65fr);
        }
        .ringwrap {
            min-height: 200px;
            gap: 20px;
        }
        .ring {
            width: 170px;
            box-shadow: 0 0 24px #42e3a012;
        }
        .ringcenter {
            width: 133px;
            background: #122133;
            box-shadow: inset 0 0 15px #0004;
        }
        .ringcenter strong {
            font-size: 28px;
            letter-spacing: -.8px;
        }
        .legend {
            gap: 14px;
        }
        .legend strong {
            font-variant-numeric: tabular-nums;
        }
        .timeline {
            height: 52px;
            border-radius: 9px;
            border: 1px solid #64819b;
            box-shadow: 0 8px 18px #0004;
            margin-top: 36px;
        }
        .segment {
            position: relative;
        }
        .segment:hover, .segment:focus-visible {
            z-index: 1;
            box-shadow: inset 0 0 0 2px #fff;
        }
        .axis {
            font-size: 12px;
            font-variant-numeric: tabular-nums;
        }
        .timeline-info {
            border: 1px solid #304862;
            background: #0d1928;
            padding: 14px;
            border-radius: 8px;
            min-height: 50px;
            color: #c9def3;
        }
        .info div {
            padding: 14px 0;
        }
        .info dd {
            font-weight: 550;
            font-size: 13px;
        }
        .empty {
            min-height: 260px;
            display: grid;
            place-content: center;
            justify-items: center;
            border: 1px dashed #395873;
        }
        .empty h2::before {
            display: none;
        }
        .empty .empty-icon {
            font-size: 30px;
            color: var(--blue);
            margin-bottom: 15px;
        }
        @media (max-width: 1200px) {
            .charts, .lower {
                grid-template-columns: 1fr;
            }
        }

        /* Informativo flutuante da timeline */
        .interval-tooltip {
            position: fixed;
            z-index: 10000;
            width: 310px;
            max-width: calc(100vw - 24px);
            padding: 16px;
            border: 1px solid #37516a;
            border-top: 3px solid var(--interval-color, #94a3b8);
            border-radius: 12px;
            background: #101d2d;
            color: #e2e8f0;
            box-shadow: 0 12px 36px #0009;
            pointer-events: none;
            font-size: 13px;
            box-sizing: border-box;
        }
        .interval-tooltip[hidden] {
            display: none;
        }
        .interval-tooltip-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 13px;
        }
        .interval-tooltip-header small {
            color: #a6b8cc;
            font-size: 10px;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .interval-tooltip-status {
            color: var(--interval-color);
            font-weight: 700;
            font-size: 12px;
        }
        .interval-tooltip-status::before {
            content: '';
            display: inline-block;
            width: 8px;
            height: 8px;
            margin-right: 6px;
            border-radius: 50%;
            background: currentColor;
        }
        .interval-tooltip-duration {
            padding: 12px;
            background: #0a1421;
            border-radius: 8px;
            margin-bottom: 12px;
        }
        .interval-tooltip-duration span {
            display: block;
            color: #a6b8cc;
            font-size: 11px;
            margin-bottom: 5px;
        }
        .interval-tooltip-duration strong {
            color: var(--interval-color);
            font-size: 23px;
            font-variant-numeric: tabular-nums;
        }
        .interval-tooltip-row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            padding: 8px 0;
            border-top: 1px solid #26394e;
            font-variant-numeric: tabular-nums;
        }
        .interval-tooltip-row span {
            color: #a6b8cc;
        }
        .interval-tooltip-row strong {
            font-size: 12px;
            text-align: right;
        }

        /* =========================================================
        PESQUISA INTERATIVA DE EQUIPAMENTOS
        ========================================================= */

        .pesquisa-equipamento {
            position: relative;
            width: 100%;
            min-width: 0;
        }

        .pesquisa-equipamento label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: 600;
            color: #cbd5e1;
        }

        #buscaEquipamento {
            width: 100%;
            height: 44px;
            padding: 12px 16px;
            background: #0c1726;
            border: 1px solid #36516b;
            border-radius: 8px;
            color: #f1f5f9;
            font-size: 14px;
            outline: none;
            transition: border-color .2s, box-shadow .2s;
        }

        #buscaEquipamento:focus {
            border-color: #38bdf8;
            box-shadow: 0 0 0 3px rgba(56, 189, 248, .12);
        }

        .sugestoes-equipamentos {
            position: absolute;
            top: calc(100% + 6px);
            left: 0;
            right: 0;
            z-index: 1000;
            max-height: 300px;
            overflow-y: auto;
            background: #142233;
            border: 1px solid #36516b;
            border-radius: 8px;
            box-shadow: 0 12px 30px rgba(0, 0, 0, .4);
        }

        .sugestoes-equipamentos[hidden] {
            display: none !important;
        }

        .sugestoes-equipamentos .sugestao-item {
            display: block;
            width: 100%;
            padding: 14px 16px;
            text-align: left;
            background: transparent;
            color: #e2e8f0;
            font-size: 13px;
            border: none;
            border-bottom: 1px solid #26384b;
            border-radius: 0;
            cursor: pointer;
            transition: background .15s;
        }

        .sugestoes-equipamentos .sugestao-item:hover,
        .sugestoes-equipamentos .sugestao-item:focus-visible {
            background: #1c3d57;
            color: #67d1ff;
        }

        .sugestao-item:last-child {
            border-bottom: none;
        }

        .sugestao-vazia {
            padding: 16px;
            color: #94a3b8;
            font-size: 13px;
            text-align: center;
        }

        /* =========================================================
        OCULTA O SELETOR ANTIGO DE EQUIPAMENTOS
        ========================================================= */

        label[for="dispositivo"],
        #dispositivo {
            display: none !important;
        }

    </style>
</head>
<body>
<main>
    <header>
        <div class="brand">
                    <span class="brand-mark" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <rect x="2" y="3" width="20" height="18" rx="4"/>
                            <path d="M4 12h4l2-5 4 10 2-5h4"/>
                        </svg>
                    </span>
                    <div>
                        <div class="eyebrow">Infraestrutura · TI</div>
                        <h1>MONITORAMENTO</h1>
                        <small>Central de disponibilidade de infraestrutura</small>
                    </div>
                </div>
        <span class="muted" id="refreshStatus">Atualizado às <?= e(date('H:i:s', $agora)) ?></span>
    </header>
    <nav>
        <div class="links">
            <a href="dashboard_monitoramento.php">Visão geral</a>
            <span class="active">Análise de equipamento</span>
            <a href="../central.php">Voltar à central</a>
        </div>
        <small>Atualização automática: 30s</small>
    </nav>
    <form method="get" class="panel filters" id="filtros">
        <div class="field grow">
            <div class="pesquisa-equipamento">

                <label for="buscaEquipamento">
                    Equipamento / IP
                </label>

                <input
                    type="search"
                    id="buscaEquipamento"
                    placeholder="Pesquisar por nome, IP ou setor..."
                    autocomplete="off"
                >

                <div
                    id="sugestoesEquipamentos"
                    class="sugestoes-equipamentos"
                    hidden
                ></div>

            </div>
            <label for="dispositivo">Equipamento / IP</label>
            <select name="dispositivo" id="dispositivo" required>
                <option value="">Selecione um equipamento</option>
                <?php foreach ($labels as $cat => $label): ?>
                    <optgroup label="<?= e($label) ?>">
                        <?php foreach ($equipamentos as $key => $item): ?>
                            <?php if ($item['categoria'] !== $cat) continue; ?>
                            <option value="<?= e($key) ?>" <?= $key === $chave ? 'selected' : '' ?>>
                                <?= e($item['equipamento'] . ' — ' . $item['ip']) ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="periodo">Período de análise</label>
            <select name="periodo" id="periodo">
                <?php foreach (['hoje'=>'Hoje','ontem'=>'Ontem','7'=>'Últimos 7 dias','30'=>'Últimos 30 dias','personalizado'=>'Personalizado'] as $v => $l): ?>
                    <option value="<?= e($v) ?>" <?= $periodo === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field datefield" <?= $periodo !== 'personalizado' ? 'hidden' : '' ?>>
            <label for="inicio">Data inicial</label>
            <input type="date" name="inicio" id="inicio" value="<?= e($inicioDia) ?>" max="<?= e($hoje) ?>">
        </div>
        <div class="field datefield" <?= $periodo !== 'personalizado' ? 'hidden' : '' ?>>
            <label for="fim">Data final</label>
            <input type="date" name="fim" id="fim" value="<?= e($fimDia) ?>" max="<?= e($hoje) ?>">
        </div>
        <button type="submit" class="primary">Aplicar filtros</button>
    </form>
    <div id="conteudo">
        <?php if ($avisoPeriodo !== ''): ?>
            <div class="panel warning"><?= e($avisoPeriodo) ?></div>
        <?php endif; ?>
        <?php if ($equipamento === null): ?>
            <section class="panel empty">
                <div class="empty-icon" aria-hidden="true">⌁</div>
                <h2><?= $avisoSelecao ? 'Equipamento não encontrado' : 'Selecione um equipamento para analisar' ?></h2>
                <p class="muted">Consulte a disponibilidade e as ocorrências de qualquer IP cadastrado.</p>
            </section>
        <?php else: ?>
            <section class="panel line identity-panel">
                <div class="identity">
                    <div class="symbol" aria-hidden="true"><svg viewBox="0 0 24 24">
                            <?php if ($categoria === 'AP'): ?>
                                <path d="M2 8a16 16 0 0 1 20 0M5 12a11 11 0 0 1 14 0M9 16a5 5 0 0 1 6 0M12 20h.01"/>
                            <?php elseif ($categoria === 'COLETOR'): ?>
                                <path d="M3 5v14M7 5v14M11 5v14M16 5v14M21 5v14"/>
                                                        <?php elseif ($categoria === 'RAMAL'): ?>
                                <path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>
                            <?php elseif ($categoria === 'DISPOSITIVO'): ?>
                                <path d="M7 3H5a2 2 0 0 0-2 2v2M17 3h2a2 2 0 0 1 2 2v2M7 21H5a2 2 0 0 1-2-2v-2M17 21h2a2 2 0 0 0 2-2v-2M9 9.5h.01M15 9.5h.01M9 15.5a4 4 0 0 0 6 0"/>
                            <?php else: ?>
                                <path d="M6 8V3h12v5M6 17H3V8h18v9h-3M6 14h12v7H6zM17 11h1"/>
                            <?php endif; ?>
                        </svg></div>
                    <div>
                        <h1><?= e($equipamento['equipamento'] ?: $labels[$categoria]) ?></h1>
                        <small><?= e($ip . ' · ' . $labels[$categoria] . ' · ' . ($equipamento['setor'] ?? '')) ?></small>
                    </div>
                    <span class="badge <?= e(classeStatus($status)) ?>">● <?= e($status) ?></span>
                </div>
                <div>
                    <small>Período selecionado</small><br>
                    <strong><?= e(date('d/m/Y', $inicio)) ?> — <?= e(date('d/m/Y', strtotime($fimDia))) ?></strong>
                </div>
            </section>
            <?php if (!$coletaAtiva || $status === 'DESATIVADO'): ?>
                <section class="panel warning">Status atual: <?= e($status) ?>. Os cálculos não extrapolam a última coleta registrada; períodos de desativação não possuem histórico próprio.</section>
            <?php endif; ?>
            <div class="section-heading">
                <h2>Indicadores do período</h2>
                <small>Baseados nos estados registrados</small>
            </div>
            <div class="metrics">
                <div class="metric"><small>Disponibilidade estimada</small><strong class="green"><?= $disponibilidade === null ? '—' : e($percentual($disponibilidade)) ?></strong><small>Sobre o tempo com estado registrado</small></div>
                <div class="metric"><small>Tempo online estimado</small><strong class="green"><?= e(dur($online)) ?></strong></div>
                <div class="metric"><small>Tempo offline estimado</small><strong class="red"><?= e(dur($offline)) ?></strong></div>
                <div class="metric"><small>Quedas detectadas</small><strong class="<?= $quedas >= 3 ? 'amber' : 'red' ?>"><?= $quedas ?></strong><small><?= $quedas >= 3 ? '3 ou mais quedas no período' : 'Transições ONLINE → OFFLINE' ?></small></div>
                <div class="metric"><small>Maior período offline</small><strong><?= e(dur($maior)) ?></strong><small>Dentro da janela selecionada</small></div>
                <div class="metric"><small>Tempo sem estado conhecido</small><strong class="gray"><?= e(dur($desconhecido)) ?></strong></div>
            </div>
            <div class="charts">
                <section class="panel">
                    <h2>Disponibilidade acumulada</h2>
                    <small>Distribuição do período selecionado</small>
                    <div class="ringwrap">
                        <div class="ring" style="--ring: conic-gradient(#38e58c 0% <?= e($onlinePct) ?>%, #ff626d <?= e($onlinePct) ?>% <?= e($onlinePct + $offlinePct) ?>%, #536276 <?= e($onlinePct + $offlinePct) ?>% 100%);">
                            <div class="ringcenter"><strong><?= $disponibilidade === null ? '—' : e($percentual($disponibilidade)) ?></strong><small>Disponibilidade*</small></div>
                        </div>
                        <div class="legend">
                            <div><span class="dot" style="background:#38e58c"></span><span>Online<br><strong><?= e(dur($online)) ?></strong></span></div>
                            <div><span class="dot" style="background:#ff626d"></span><span>Offline<br><strong><?= e(dur($offline)) ?></strong></span></div>
                            <div><span class="dot" style="background:#536276"></span><span>Desconhecido<br><strong><?= e(dur($desconhecido)) ?></strong></span></div>
                        </div>
                    </div>
                    <p class="note">*Percentual calculado somente sobre online + offline. A rosca representa toda a janela.</p>
                </section>
                <section class="panel">
                    <div class="line"><h2>Timeline de disponibilidade</h2><small>Tempo proporcional</small></div>
                    <p class="note">Passe o mouse sobre um intervalo para consultar os horários.</p>
                    <div class="timeline" aria-label="Timeline de disponibilidade">
                        <?php foreach ($segmentos as $s): ?>
                            <?php $descricao = $s['status'] . ' · ' . hora($s['inicio']) . ' até ' . hora($s['fim']) . ' · ' . dur($s['fim'] - $s['inicio']); ?>
                            <div class="segment" tabindex="0" aria-label="<?= e($descricao) ?>" data-info="<?= e($descricao) ?>" data-status="<?= e($s['status']) ?>" data-inicio="<?= e(hora($s['inicio'])) ?>" data-fim="<?= e(hora($s['fim'])) ?>" data-duracao="<?= e(dur($s['fim'] - $s['inicio'])) ?>" style="width:<?= e($janela ? 100 * ($s['fim'] - $s['inicio']) / $janela : 0) ?>%;background:<?= e($cores[$s['status']] ?? '#536276') ?>"></div>
                        <?php endforeach; ?>
                    </div>
                    <div class="axis">
                        <?php for ($i = 0; $i <= 6; $i++): ?>
                            <span><?= e(date($janela <= 86400 ? 'H:i' : 'd/m H:i', (int) round($inicio + $janela * $i / 6))) ?></span>
                        <?php endfor; ?>
                    </div>
                    <div class="timeline-info" id="timelineInfo">Verde: online · Vermelho: offline · Cinza: estado desconhecido</div>
                    <p class="note">O período de hoje termina no horário atual, não inclui horas futuras.</p>
                </section>
            </div>
            <div class="lower">
                <section class="panel">
                    <div class="line"><h2>Histórico de indisponibilidades</h2><small><?= count($ocorrencias) ?> intervalos · <?= $retornos ?> retornos</small></div>
                    <div class="tablewrap">
                        <table>
                            <thead><tr><th>Início detectado / estado inicial</th><th>Restabelecimento</th><th>Duração no período</th><th>Situação</th></tr></thead>
                            <tbody>
                            <?php foreach ($ocorrencias as $o): ?>
                                <tr>
                                    <td class="red"><?= e(hora($o['inicio'])) ?><br><small><?= $o['anterior'] ? 'Anterior ao período' : ($o['confirmada'] ? 'Queda detectada' : 'Estado offline inicial') ?></small></td>
                                    <td class="green"><?= e(hora($o['fim'])) ?></td>
                                    <td><strong><?= e(dur($o['duracao'])) ?></strong></td>
                                    <td><span class="badge <?= $o['fim'] !== null ? 'green' : 'amber' ?>"><?= $o['fim'] !== null ? 'Restabelecido' : 'Sem retorno até o corte' ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$ocorrencias): ?><tr><td colspan="4" class="muted">Nenhum intervalo offline registrado no período.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="note">O primeiro estado OFFLINE não é contado como queda. A duração é limitada à janela selecionada.</p>
                </section>
                <section class="panel">
                    <h2>Informações técnicas</h2>
                    <dl class="info">
                        <div><dt>Endereço IP</dt><dd class="blue"><?= e($ip) ?></dd></div>
                        <div><dt>Categoria</dt><dd><?= e($labels[$categoria]) ?></dd></div>
                        <div><dt>Setor</dt><dd><?= e($equipamento['setor'] ?? '—') ?></dd></div>
                        <div><dt>Modelo / versão</dt><dd><?= e($equipamento['modelo'] ?? '—') ?></dd></div>
                        <div><dt>Monitor Python</dt><dd class="<?= $coletaAtiva ? 'green' : 'amber' ?>"><?= $coletaAtiva ? 'Coleta ativa' : 'Coleta atrasada' ?></dd></div>
                        <div><dt>Último ciclo da categoria</dt><dd><?= e(hora($ultimaColeta)) ?></dd></div>
                        <?php if (in_array($categoria, ['ZEBRA', 'DISPOSITIVO', 'RAMAL'], true)): ?><div><dt>Última verificação individual</dt><dd><?= e($equipamento['ultima_verificacao'] ?? '—') ?></dd></div><?php endif; ?>
                        <div><dt>Primeiro registro histórico</dt><dd><?= e(hora($primeiroEvento)) ?></dd></div>
                        <div><dt>Último estado registrado</dt><dd><?= e($ultimoEvento ? $ultimoEvento['status'] : '—') ?><br><small><?= e($ultimoEvento['data_hora'] ?? '') ?></small></dd></div>
                    </dl>
                </section>
            </div>
            <p class="note">Dados de demonstração. Disponibilidade estimada por resposta ao ping, não por funcionamento de serviços. Interrupções históricas dos monitores e desativações não são armazenadas pelas tabelas atuais; podem afetar os cálculos. O cinza identifica apenas os intervalos desconhecidos que conseguimos determinar.</p>
        <?php endif; ?>
    </div>
</main>
<div id="intervalTooltip" class="interval-tooltip" role="tooltip" hidden>
    <div class="interval-tooltip-header">
        <small>Intervalo monitorado</small>
        <strong class="interval-tooltip-status" id="intervalStatus"></strong>
    </div>
    <div class="interval-tooltip-duration">
        <span>Duração do intervalo</span>
        <strong id="intervalDuration"></strong>
    </div>
    <div class="interval-tooltip-row">
        <span>Início</span>
        <strong id="intervalStart"></strong>
    </div>
    <div class="interval-tooltip-row">
        <span>Fim</span>
        <strong id="intervalEnd"></strong>
    </div>
</div>
<script>

    
    // =====================================================
    // LIMPA A SELECAO AO RECARREGAR MANUALMENTE A PAGINA
    // =====================================================

    const navegacao = performance.getEntriesByType('navigation')[0];

    if (
        navegacao?.type === 'reload' &&
        window.location.search !== ''
    ) {
        window.location.replace(window.location.pathname);
    }


    const form = document.getElementById('filtros');
    const periodo = document.getElementById('periodo');
    let filtrosAlterados = false;
    let atualizando = false;

    periodo.addEventListener('change', () => {
        document.querySelectorAll('.datefield').forEach(campo => {
            campo.hidden = periodo.value !== 'personalizado';
        });
    });

    form.addEventListener('change', () => {
        filtrosAlterados = true;
    });

        // =====================================================
        // PESQUISA INTERATIVA DE EQUIPAMENTOS
        // =====================================================

        const campoBusca = document.getElementById('buscaEquipamento');
        const listaEquipamentos = document.getElementById('dispositivo');
        const sugestoes = document.getElementById('sugestoesEquipamentos');

        if (campoBusca && listaEquipamentos && sugestoes) {

            // Armazena as opcoes cadastradas na lista original.
            const equipamentos = Array.from(listaEquipamentos.options)
                .filter(opcao => opcao.value !== '');

            // Exibe os equipamentos correspondentes a pesquisa.
            function exibirSugestoes() {

                const pesquisa = campoBusca.value.trim().toLowerCase();

                sugestoes.innerHTML = '';

                const resultados = equipamentos.filter(opcao =>
                    opcao.textContent.toLowerCase().includes(pesquisa)
                );

                if (resultados.length === 0) {

                    const mensagem = document.createElement('div');

                    mensagem.className = 'sugestao-vazia';
                    mensagem.textContent = 'Nenhum equipamento encontrado.';

                    sugestoes.appendChild(mensagem);

                } else {

                    resultados.forEach(opcao => {

                        const item = document.createElement('button');

                        item.type = 'button';
                        item.className = 'sugestao-item';
                        item.textContent = opcao.textContent.trim();

                        item.addEventListener('click', () => {

                            campoBusca.value = opcao.textContent.trim();

                            listaEquipamentos.value = opcao.value;

                            filtrosAlterados = true;

                            sugestoes.hidden = true;

                        });

                        sugestoes.appendChild(item);

                    });

                }

                sugestoes.hidden = false;

            }

            // Pesquisa conforme o usuario digita.
            campoBusca.addEventListener('input', () => {

                filtrosAlterados = true;

                listaEquipamentos.value = '';

                exibirSugestoes();

            });

            // Exibe as opcoes ao clicar no campo.
            campoBusca.addEventListener('focus', exibirSugestoes);

            // Fecha as sugestoes ao clicar fora.
            document.addEventListener('click', evento => {

                if (!evento.target.closest('.pesquisa-equipamento')) {

                    sugestoes.hidden = true;

                }

            });

            // Fecha as sugestoes ao pressionar ESC.
            campoBusca.addEventListener('keydown', evento => {

                if (evento.key === 'Escape') {

                    sugestoes.hidden = true;

                }

            });

           // Inicia a pesquisa com o campo vazio.
            campoBusca.value = '';
            sugestoes.hidden = true;

            }

      

    const tooltip = document.getElementById('intervalTooltip');
    let segmentoAtivo = null;

    function posicionarTooltip(x, y) {
        const margem = 12;
        const largura = tooltip.offsetWidth;
        const altura = tooltip.offsetHeight;
        const esquerda = Math.max(margem, Math.min(x + 14, window.innerWidth - largura - margem));
        const abaixo = y + 16;
        const topo = abaixo + altura + margem <= window.innerHeight
            ? abaixo
            : Math.max(margem, y - altura - 16);

        tooltip.style.left = esquerda + 'px';
        tooltip.style.top = topo + 'px';
    }

    function ocultarTooltip() {
        tooltip.hidden = true;
        segmentoAtivo = null;
    }

    function exibirIntervalo(evento) {
        const segmento = evento.target.closest('.segment');
        const info = document.getElementById('timelineInfo');

        if (!segmento) return;

        segmentoAtivo = segmento;
        if (info) info.textContent = segmento.dataset.info;

        const cores = {
            ONLINE: '#38e58c',
            OFFLINE: '#ff626d',
            DESCONHECIDO: '#a6b8cc'
        };

        tooltip.style.setProperty('--interval-color', cores[segmento.dataset.status] || '#a6b8cc');
        document.getElementById('intervalStatus').textContent = segmento.dataset.status;
        document.getElementById('intervalDuration').textContent = segmento.dataset.duracao;
        document.getElementById('intervalStart').textContent = segmento.dataset.inicio;
        document.getElementById('intervalEnd').textContent = segmento.dataset.fim;
        tooltip.hidden = false;

        const rect = segmento.getBoundingClientRect();
        const teclado = evento.type === 'focusin';
        posicionarTooltip(teclado ? rect.left + rect.width / 2 : evento.clientX,
            teclado ? rect.bottom : evento.clientY);
    }

    document.addEventListener('mouseover', exibirIntervalo);
    document.addEventListener('focusin', exibirIntervalo);
    document.addEventListener('mousemove', evento => {
        if (segmentoAtivo && evento.target.closest('.segment') === segmentoAtivo) {
            posicionarTooltip(evento.clientX, evento.clientY);
        }
    });
    document.addEventListener('mouseout', evento => {
        if (segmentoAtivo && evento.target.closest('.segment') === segmentoAtivo) ocultarTooltip();
    });
    document.addEventListener('focusout', evento => {
        if (evento.target.closest('.segment')) ocultarTooltip();
    });
    document.addEventListener('keydown', evento => {
        if (evento.key === 'Escape') ocultarTooltip();
    });
    window.addEventListener('resize', ocultarTooltip);
    window.addEventListener('scroll', ocultarTooltip, true);

    // Atualiza somente os resultados, mantendo os filtros e a página.
    async function atualizar() {
        if (atualizando || filtrosAlterados || document.hidden || form.contains(document.activeElement)) {
            return;
        }
        atualizando = true;
        try {
            const resposta = await fetch(location.href, {cache: 'no-store'});
            if (!resposta.ok) {
                throw new Error('Falha na consulta');
            }
            const html = new DOMParser().parseFromString(await resposta.text(), 'text/html');
            const novo = html.getElementById('conteudo');
            const horario = html.getElementById('refreshStatus');
            if (!novo || !horario) {
                throw new Error('Resposta inválida');
            }
            if (!filtrosAlterados) {
                const tabela = document.querySelector('.tablewrap');
                const scroll = tabela ? tabela.scrollTop : 0;
                ocultarTooltip();
                document.getElementById('conteudo').replaceWith(novo);
                const novaTabela = document.querySelector('.tablewrap');
                if (novaTabela) novaTabela.scrollTop = scroll;
                document.getElementById('refreshStatus').textContent = horario.textContent;
            }
        } catch (erro) {
            document.getElementById('refreshStatus').textContent = 'Falha na atualização — exibindo última consulta';
        } finally {
            atualizando = false;
        }
    }

    setInterval(atualizar, 30000);
</script>
</body>
</html>