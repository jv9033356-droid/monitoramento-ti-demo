<?php

// Monitoramento — visão geral, somente leitura.
date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Cache-Control: no-store');
function e($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function dur($s) {
    $s=max(0,(int)$s);
    return sprintf('%02dh %02dm %02ds', intdiv($s,3600), intdiv($s%3600,60), $s%60);
}
function envLocal($path) {
    if (!is_readable($path)) {
        throw new RuntimeException('Arquivo .env indisponivel.');
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException('Falha ao ler o arquivo .env.');
    }
    $out=[];
    foreach ($lines as $line) {
        $line=trim(preg_replace('/^\xEF\xBB\xBF/', '', $line));
        if ($line==='' || $line[0]==='#' || strpos($line,'=')===false) continue;
        [$k,$v]=explode('=',$line,2);
        $out[trim($k)]=trim(trim($v),"\"'");
    }
    return $out;
}
try {
    $env=envLocal(dirname(__DIR__).'/.env');
    foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $k) if (!array_key_exists($k,$env)) throw new RuntimeException('Configuração incompleta');
    $pdo = new PDO(
        'mysql:host='.$env['DB_HOST'].';port='.$env['DB_PORT'].';dbname='.$env['DB_NAME'].';charset=utf8mb4',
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
    $now=strtotime($pdo->query('SELECT NOW()')->fetchColumn());
    $hojeIni=strtotime(date('Y-m-d 00:00:00',$now));
    // Filtro de data: ?dia=AAAA-MM-DD (padrão: hoje). Não aceita datas futuras.
    $diaPedido=(string)($_GET['dia'] ?? '');
    $start=$hojeIni;
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/',$diaPedido)) {
        $t=strtotime($diaPedido.' 00:00:00');
        if ($t!==false && $t<=$hojeIni) $start=$t;
    }
    $ehHoje=($start===$hojeIni);
    // Fim do período: agora (se for hoje) ou 23:59:59 do dia escolhido.
    $fim=$ehHoje ? $now : $start+86399;
    $primeiroDia=$pdo->query('SELECT MIN(data_hora) FROM historico_monitoramento')->fetchColumn();
    $primeiroDia=$primeiroDia ? date('Y-m-d',strtotime($primeiroDia)) : date('Y-m-d',$now);
    // Consultas separadas evitam conflito de collation entre tabelas.
    $devices = [];
    $consultas = [
    "SELECT 'AP' AS categoria, `IP` AS ip,
                COALESCE(NULLIF(`LOCAL FISICO2`, ''), `LOCAL`) AS equipamento,
                `LOCAL` AS setor, `STATUS` AS status
         FROM `aps`",
    "SELECT 'COLETOR' AS categoria, `ip`,
                CONCAT('Coletor ', COALESCE(`numero_coletor`, '')) AS equipamento,
                `setor`, `status`
         FROM `coletores`",
    "SELECT 'ZEBRA' AS categoria, `ip`, `equipamento`, `setor`, `status`,
                `ultima_verificacao`
         FROM `impressoras_zebra`",
    "SELECT 'DISPOSITIVO' AS categoria, `ip`, `equipamento`, `setor`, `status`,
                `ultima_verificacao`
         FROM `dispositivos`",
    "SELECT 'RAMAL' AS categoria, `ip`,
                CONCAT('Ramal ', `ramal`, COALESCE(CONCAT(' · ', NULLIF(`usuario`, '')), '')) AS equipamento,
                `setor`, `status`, `ultima_verificacao`
         FROM `ramais`
         WHERE `tipo` = 'IP'"
    ];
    foreach ($consultas as $consulta) {
        $devices = array_merge($devices, $pdo->query($consulta)->fetchAll());
    }
    $controls=[];
    foreach($pdo->query('SELECT categoria, ultima_coleta FROM controle_monitoramento') as $r) $controls[$r['categoria']]=strtotime($r['ultima_coleta']);
    // Último evento antes do dia + eventos de hoje, sem carregar todo o histórico.
    $q = $pdo->prepare("
        SELECT h.id, h.categoria, h.ip, h.status, h.data_hora
        FROM historico_monitoramento h
        WHERE h.data_hora < ?
          AND h.id = (
              SELECT p.id FROM historico_monitoramento p
              WHERE p.categoria = h.categoria AND p.ip = h.ip
                AND p.data_hora < ?
              ORDER BY p.data_hora DESC, p.id DESC LIMIT 1
          )
        UNION ALL
        SELECT id, categoria, ip, status, data_hora
        FROM historico_monitoramento
        WHERE data_hora >= ? AND data_hora <= ?
        ORDER BY data_hora, id
    ");
    $q->execute([date('Y-m-d H:i:s',$start),date('Y-m-d H:i:s',$start),date('Y-m-d H:i:s',$start),date('Y-m-d H:i:s',$fim)]);
    $events=[];
    foreach($q as $r) $events[$r['categoria'].'|'.trim($r['ip'])][]=$r;
    $labels=[
        'AP'=>'Access Points',
        'COLETOR'=>'Coletores',
        'ZEBRA'=>'Impressoras Zebra',
        'DISPOSITIVO'=>'Dispositivos',
        'RAMAL'=>'Ramais'
    ];
    // Limites provisórios: pausa + duração da varredura sequencial.
    $limits=[
        'AP'=>480,
        'COLETOR'=>540,
        'ZEBRA'=>150,
        'DISPOSITIVO'=>150,
        'RAMAL'=>150
    ];
    $counts=[
        'ONLINE'=>0,
        'OFFLINE'=>0,
        'SEM COLETA'=>0,
        'DESATIVADO'=>0,
        'PENDENTE'=>0
    ];
    $cats=[];
    foreach($labels as $k=>$v) $cats[$k]=['total'=>0,'ONLINE'=>0,'OFFLINE'=>0,'SEM COLETA'=>0,'DESATIVADO'=>0,'PENDENTE'=>0];
    $hours=array_fill(0,24,0);
    $unstable=0;
    $drops=0;
    $rows=[];
    foreach($devices as $d) {
        $cat=$d['categoria'];
        $ip=trim((string)$d['ip']);
        $raw=strtoupper(trim((string)$d['status']));
        $fresh=isset($controls[$cat]) && $now-$controls[$cat]>=0 && $now-$controls[$cat]<=$limits[$cat];
        // Zebra e Dispositivos também possuem verificação individual no cadastro.
            if (in_array($cat, ['ZEBRA', 'DISPOSITIVO', 'RAMAL'], true)) {
            $ultima = strtotime((string)($d['ultima_verificacao'] ?? ''));
            $fresh = $fresh && $ultima !== false && $now >= $ultima && $now - $ultima <= $limits[$cat];
        }
        $status=$raw==='DESATIVADO'?'DESATIVADO':(!$fresh || !filter_var($ip,FILTER_VALIDATE_IP)?'SEM COLETA':(in_array($raw,['ONLINE','OFFLINE'],true)?$raw:'PENDENTE'));
        $cats[$cat]['total']++;
        $cats[$cat][$status]++;
        $counts[$status]++;
        $list=$events[$cat.'|'.$ip]??[];
        $prev=null;
        $at=null;
        $last=null;
        $offline=0;
        $n=0;
        $lastDrop=null;
        $deviceHours=array_fill(0,24,0);
        // Não extrapola o último ciclo concluído, nem conta o estado inicial como queda.
        $end=$ehHoje ? min($now,$controls[$cat]??$start) : $fim;
        foreach($list as $r) {
            $t=strtotime($r['data_hora']);
            if($t>$end) break;
            if($prev==='OFFLINE' && $at!==null) $offline+=max(0,$t-max($start,$at));
            if($prev==='ONLINE' && $r['status']==='OFFLINE' && $t>=$start) {
                $n++;
                $lastDrop=$t;
                $hours[(int)date('G',$t)]++;
                $deviceHours[(int)date('G',$t)]++;
            }
            if($prev!==$r['status']) $last=$t;
            $prev=$r['status'];
            $at=$t;
        }
        if($prev==='OFFLINE' && $at!==null) $offline+=max(0,$end-max($start,$at));
        $osc=$n>=3 && $status!=='DESATIVADO';
        if($osc)$unstable++;
        $drops+=$n;
        $rows[]=[
            'categoria'=>$cat,
            'ip'=>$ip,
            'equipamento'=>$d['equipamento']?:$labels[$cat],
            'setor'=>$d['setor']??'',
            'status'=>$status,
            'quedas'=>$n,
            'offline'=>$prev===null?null:$offline,
            'desde'=>$last?date('d/m H:i:s',$last):null,
            'ultima_queda'=>$lastDrop?date('H:i:s',$lastDrop):null,
            'osc'=>$osc,
            'hours'=>$deviceHours
        ];
    }
    usort($rows,function($a,$b) {
        $rank=[
            'OFFLINE'=>0,
            'SEM COLETA'=>1,
            'PENDENTE'=>2,
            'ONLINE'=>3,
            'DESATIVADO'=>4
        ];
        return ($rank[$a['status']]<=>$rank[$b['status']]) ?: ($b['quedas']<=>$a['quedas']) ?: strcmp($a['equipamento'],$b['equipamento']);
    });
    $mon=[];
    foreach($labels as $k=>$v) {
        $age=isset($controls[$k])?$now-$controls[$k]:null;
        $mon[$k]=[
            'idade'=>$age,
            'ativo'=>$age!==null&&$age>=0&&$age<=$limits[$k],
            'hora'=>isset($controls[$k])?date('H:i:s',$controls[$k]):null
        ];
    }
    $data=[
        'total'=>count($devices),
        'counts'=>$counts,
        'cats'=>$cats,
        'labels'=>$labels,
        'rows'=>$rows,
        'hours'=>$hours,
        'unstable'=>$unstable,
        'drops'=>$drops,
        'mon'=>$mon,
        'hora'=>date('H:i:s',$now),
        'dia'=>date('d/m/Y',$start),
        'dia_iso'=>date('Y-m-d',$start),
        'hoje'=>$ehHoje,
        'hoje_iso'=>date('Y-m-d',$now),
        'primeiro_dia'=>$primeiroDia
    ];
    $pdo->commit();
} catch(Throwable $ex) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Dashboard monitoramento: '.$ex->getMessage());
    http_response_code(500);
    if(isset($_GET['dados'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo '{"erro":"Falha ao consultar monitoramento"}';
    } else echo 'Falha ao consultar o monitoramento. Verifique o log do PHP.';
    exit;
}
if(isset($_GET['dados'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data,JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
?>
<!doctype html>
<html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>Monitoramento</title>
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

            * {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                background: var(--bg);
                color: #e9f0f8;
                font: 15px system-ui,Segoe UI,Arial,sans-serif;
            }

            main {
                width: 100%;
                margin: auto;
                padding: 22px 30px;
            }

            header,.line,.nav {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                flex-wrap: wrap;
            }

            header {
                border-left: 4px solid var(--blue);
                padding-left: 15px;
            }

            h1 {
                font-size: 25px;
                margin: 0 0 5px;
                letter-spacing: .3px;
            }

            h2 {
                font-size: 18px;
                margin: 0;
            }

            small,.muted {
                color: var(--muted);
                font-size: 13px;
            }

            .nav {
                border-block: 1px solid var(--border);
                padding: 12px 0;
                margin: 18px 0;
            }

            .nav > div {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 14px;
            }

            .nav-equipment {
                display: inline-flex;
                align-items: center;
                padding: 8px 14px;
                border: 1px solid var(--blue);
                border-radius: 6px;
                background: #123354;
                color: #e2e8f0;
                font-weight: 600;
                text-decoration: none;
                transition: background .15s ease;
            }

            .nav-equipment:hover,
            .nav-equipment:focus-visible {
                background: #1d4d78;
            }

            .back {
                color: var(--blue);
                text-decoration: none;
            }

            .grid {
                display: grid;
                gap: 12px;
                margin-bottom: 14px;
            }

            .kpis {
                grid-template-columns: repeat(6,minmax(0,1fr));
            }

            .categories {
                grid-template-columns: repeat(5,minmax(0,1fr));
            }

            .card,.panel {
                background: linear-gradient(120deg,#162232,#111a27);
                border: 1px solid var(--border);
                border-radius: 10px;
                padding: 16px;
            }

            .card strong {
                display: block;
                font-size: 32px;
                line-height: 1.15;
                margin: 9px 0;
                font-variant-numeric: tabular-nums;
            }

            .card-head {
                display: flex;
                align-items: center;
                gap: 10px;
            }

            .ico {
                display: inline-grid;
                place-items: center;
                width: 34px;
                height: 34px;
                background: #203349;
                border-radius: 8px;
                color: var(--blue);
                flex: none;
            }

            .ico svg {
                width: 20px;
                height: 20px;
                fill: none;
                stroke: currentColor;
                stroke-width: 1.7;
                stroke-linecap: round;
                stroke-linejoin: round;
            }

            .green {
                color: var(--green);
            }

            .red {
                color: var(--red);
            }

            .amber {
                color: var(--amber);
            }

            .gray {
                color: var(--muted);
            }

            .bar {
                height: 8px;
                display: flex;
                overflow: hidden;
                border-radius: 8px;
                background: #344153;
                margin: 12px 0;
            }

            .panel {
                margin-bottom: 14px;
            }

            .chart {
                height: 180px;
                display: flex;
                align-items: end;
                gap: 5px;
                padding: 15px 0 0;
                border-bottom: 1px solid var(--border);
                background: repeating-linear-gradient(to top,transparent 0,transparent 38px,#2b3c504d 39px,#2b3c504d 40px);
            }

            .hour {
                border: 0;
                background: transparent;
                color: inherit;
                flex: 1;
                min-width: 0;
                display: flex;
                flex-direction: column;
                justify-content: end;
                align-items: center;
                height: 100%;
                gap: 4px;
                cursor: pointer;
                padding: 4px 0;
            }

            .hour i {
                display: block;
                width: 72%;
                background: var(--red);
                border-radius: 4px 4px 0 0;
                min-height: 0;
            }

            .hour span {
                font-size: 11px;
                color: var(--muted);
            }

            .hour:hover,.hour.selected {
                background: #63b7ff20;
                border-radius: 5px;
            }

            .hour.selected i {
                background: var(--blue);
            }

            .filters {
                display: flex;
                gap: 10px;
                margin: 14px 0;
                flex-wrap: wrap;
            }

            input,select,button.action {
                background: #0e1723;
                border: 1px solid #35475c;
                border-radius: 7px;
                padding: 10px;
                color: #e9f0f8;
                font: inherit;
            }

            button.action {
                cursor: pointer;
            }

            input {
                flex: 1;
                min-width: 220px;
            }

            .tablewrap {
                overflow: auto;
                max-height: 440px;
                border: 1px solid var(--border);
                border-radius: 7px;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                white-space: nowrap;
                text-align: left;
            }

            th,td {
                padding: 12px 14px;
                border-bottom: 1px solid #263548;
            }

            th {
                position: sticky;
                top: 0;
                background: #1b2a3d;
                color: #c4d0df;
                font-size: 13px;
                z-index: 1;
            }

            td small {
                display: block;
                margin-top: 4px;
            }

            tbody tr:nth-child(even) {
                background: #ffffff03;
            }

            tbody tr:hover {
                background: #203349;
            }

            .badge {
                border: 1px solid currentColor;
                border-radius: 20px;
                padding: 6px 11px;
                font-size: 13px;
            }

            .monitors {
                display: grid;
                grid-template-columns: repeat(5,1fr);
                gap: 12px;
                margin-top: 12px;
            }

            .monitors .card {
                padding: 12px 16px;
            }

            .monitors p {
                margin: 8px 0;
            }

            .notice {
                font-size: 12px;
                color: var(--muted);
                line-height: 1.5;
                margin: 10px 0;
            }

            .tag {
                display: inline-block;
                color: var(--amber);
                font-size: 11px;
                margin-left: 8px;
                border: 1px solid #8b722d;
                padding: 3px 6px;
                border-radius: 5px;
            }

            .card.clickable {
                cursor: pointer;
                text-align: left;
                color: inherit;
                font: inherit;
                width: 100%;
            }

            .card.clickable:hover,.card.active {
                border-color: var(--blue);
                background: #192d43;
            }

            .status-pill {
                display: inline-block;
                padding: 4px 8px;
                border-radius: 6px;
                background: #ffffff08;
                font-weight: 600;
                font-size: 12px;
            }

            .device-link {
                background: none;
                border: 0;
                color: var(--blue);
                font: inherit;
                font-weight: 650;
                padding: 0;
                text-align: left;
                cursor: pointer;
            }

            .device-link:hover {
                text-decoration: underline;
            }

            button:focus-visible,input:focus-visible,select:focus-visible {
                outline: 2px solid var(--blue);
                outline-offset: 2px;
            }

            dialog {
                width: min(640px,94vw);
                background: #131e2c;
                border: 1px solid var(--border);
                border-radius: 12px;
                color: #e9f0f8;
                padding: 24px;
            }

            dialog::backdrop {
                background: #0009;
            }

            .details {
                display: grid;
                grid-template-columns: repeat(2,1fr);
                gap: 12px;
                margin-top: 18px;
            }

            .details strong {
                font-size: 22px;
            }

            .selection {
                color: var(--blue);
                font-size: 13px;
            }

            .section-note {
                display: flex;
                align-items: center;
                gap: 10px;
                flex-wrap: wrap;
            }

            @media (min-width:1600px) {
                main {
                    padding: 26px 38px;
                }
            }

            @media (max-width:1100px) {
                .kpis {
                    grid-template-columns: repeat(3,1fr);
                }
                .categories,.monitors {
                    grid-template-columns: repeat(2,1fr);
                }
                main {
                    padding: 18px;
                }
            }

            @media (max-width:650px) {
                main {
                    padding: 12px;
                }
                .kpis {
                    grid-template-columns: repeat(2,1fr);
                }
                .categories,.monitors {
                    grid-template-columns: 1fr;
                }
                .chart {
                    overflow-x: auto;
                }
                .hour {
                    min-width: 22px;
                }
                .hour span {
                    font-size: 9px;
                }
                h1 {
                    font-size: 20px;
                }
                .details {
                    grid-template-columns: 1fr;
                }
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

        /* Visão geral: indicadores, categorias e atividade. */
        .kpis, .categories {
            gap: 14px;
            margin-bottom: 20px;
        }
        .kpis .card {
            --accent: #62c8ff;
            position: relative;
            overflow: hidden;
            border-top: 3px solid var(--accent);
            min-height: 148px;
            background: radial-gradient(ellipse at 100% 0%, color-mix(in srgb, var(--accent) 12%, transparent), transparent 72%), #111e2f;
        }
        .kpis .card[data-status="ONLINE"] {
            --accent: var(--green);
        }
        .kpis .card[data-status="OFFLINE"] {
            --accent: var(--red);
        }
        .kpis .card[data-status="OSCILANDO"] {
            --accent: var(--amber);
        }
        .kpis .card[data-status="SEM COLETA"], .kpis .card[data-status="OUTROS"] {
            --accent: #95a7bd;
        }
        .kpis .card .ico {
            color: var(--accent);
            background: color-mix(in srgb, var(--accent) 12%, transparent);
            border: 1px solid color-mix(in srgb, var(--accent) 25%, transparent);
        }
        .kpis .card strong {
            font-size: clamp(30px, 3vw, 43px);
            margin: 13px 0 7px;
            letter-spacing: -1.2px;
        }
        .kpis .card-head small {
            font-size: 13px;
            color: #c4d3e4;
            font-weight: 600;
        }
        .card.clickable {
            transition: border-color .16s, background .16s, box-shadow .16s;
        }
        .card.clickable:hover, .card.active {
            border-color: #62c8ff;
            box-shadow: 0 0 0 1px #62c8ff55, 0 6px 20px #0004;
        }
        .categories .card {
            min-height: 146px;
            padding: 18px 20px;
        }
        .categories .card strong {
            font-size: 31px;
            margin: 10px 0;
        }
        .categories .bar {
            height: 10px;
            box-shadow: inset 0 1px 3px #0005;
        }
        .activity-grid {
            display: grid;
            grid-template-columns: minmax(0, 2.5fr) minmax(240px, 1fr);
            gap: 18px;
        }
        .activity-grid > .panel {
            min-width: 0;
        }
        .chart {
            height: 220px;
            margin-top: 12px;
            background: repeating-linear-gradient(to top, transparent 0, transparent 43px, #35506b55 44px, #35506b55 45px);
        }
        .hour i {
            background: linear-gradient(0deg, #bb405a, #ff8791);
            border-top: 1px solid #ffb2b8;
            border-radius: 5px 5px 0 0;
        }
        .hour i[style="height:0%"] {
            border: 0;
        }
        .hour.selected i {
            background: linear-gradient(0deg, #2676bd, #79dbff);
        }
        .hour small {
            color: #d7e6f6;
            font-variant-numeric: tabular-nums;
        }
        .snapshot {
            display: grid;
            grid-template-columns: 110px minmax(0, 1fr);
            gap: 16px;
            align-items: center;
            margin: 20px 0;
        }
        .snapshot-ring {
            width: 110px;
            aspect-ratio: 1;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: conic-gradient(var(--green) 0%, #31465b 0%);
        }
        .snapshot-ring > div {
            background: #122133;
            width: 84px;
            aspect-ratio: 1;
            border-radius: 50%;
            display: grid;
            place-content: center;
            text-align: center;
        }
        .snapshot-ring strong {
            font-size: 23px;
        }
        .snapshot-ring small {
            font-size: 10px;
        }
        .snapshot-legend {
            display: grid;
            gap: 9px;
        }
        .snapshot-legend div {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            font-size: 12px;
        }
        .snapshot-legend b {
            font-variant-numeric: tabular-nums;
        }
        .peak {
            border-top: 1px solid var(--border);
            padding-top: 13px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }
        .peak strong {
            font-size: 21px;
            color: var(--amber);
        }
        #day, #shown {
            padding: 5px 9px;
            border-radius: 6px;
            background: #24384e;
            color: #d8e9fa;
        }
        .device-link {
            color: #d9edff;
            display: inline-flex;
            gap: 7px;
            align-items: center;
        }
        .device-link::after {
            content: '↗';
            color: var(--blue);
            font-size: 12px;
        }
        .tablewrap {
            max-height: 520px;
        }
        .monitors .card {
            border-left: 3px solid #506b86;
        }
        .monitors .card:has(p.green) {
            border-left-color: var(--green);
        }
        .monitors .card:has(p.red) {
            border-left-color: var(--red);
        }
        .detail-action {
            display: inline-block;
            background: #235981;
            color: white;
            border: 1px solid #4b99cb;
            padding: 11px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 650;
            margin-top: 12px;
        }
        .detail-action:hover {
            background: #3178a5;
        }
        @media (max-width: 1050px) {
            .activity-grid {
                grid-template-columns: 1fr;
            }
        }
        @media (max-width: 650px) {
            .kpis .card {
                min-height: 126px;
            }
            .categories .card {
                min-height: 120px;
            }
        }

        /* Infraestrutura por categoria: anel de saúde + faixa lateral + selo */
        .categories .cat-card {
            border-left: 4px solid var(--cor);
            background: linear-gradient(90deg, color-mix(in srgb, var(--cor) 11%, transparent), transparent 55%), linear-gradient(145deg, #16273a, #101b2a 75%);
            box-shadow: -4px 0 14px -6px var(--cor);
            padding: 18px 20px;
            min-height: 0;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
        }
        .categories .cat-card:hover, .categories .cat-card.active {
            border-left-color: var(--cor);
            box-shadow: 0 0 0 1px var(--cor), -4px 0 14px -6px var(--cor);
        }
        .cat-topo { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 14px; }
        .cat-nome { display: flex; align-items: center; gap: 8px; min-width: 0; }
        .cat-nome b { font-size: 18px; white-space: nowrap; }
        .cat-card .ico { width: 40px; height: 40px; color: var(--cor); background: color-mix(in srgb, var(--cor) 14%, transparent); border: 1px solid color-mix(in srgb, var(--cor) 35%, transparent); }
        .cat-selo { font-size: 13px; font-weight: 800; letter-spacing: .4px; border: 1px solid currentColor; border-radius: 14px; padding: 4px 11px; white-space: nowrap; }
        .cat-selo.red { color: var(--red); box-shadow: 0 0 6px #ff737e55; }
        .cat-selo.green { color: var(--green); }
        .cat-selo.gray { color: #95a7bd; }
        .cat-corpo { display: flex; align-items: center; gap: 18px; margin-top: auto; }
        .cat-anel { width: 104px; height: 104px; flex: none; }
        .cat-anel circle { fill: none; stroke-width: 6; }
        .cat-anel .fundo { stroke: #263a50; }
        .cat-anel .valor { stroke-linecap: round; transform: rotate(-90deg); transform-origin: 34px 34px; }
        .cat-anel text { fill: #fff; font-size: 15px; font-weight: 800; text-anchor: middle; }
        .categories .cat-card strong { font-size: 52px; margin: 0; line-height: 1; }
        .cat-card small { display: grid; gap: 4px; margin-top: 10px; font-size: 18px !important; color: #9fb3c8; white-space: nowrap; }

        /* ===== Ocorrências / Panorama / Tabela — modelo A2 (cores vivas, sem neon) ===== */
        .chart-top { align-items: flex-start; }
        .chart-top #day { display: block; padding: 0; margin-top: 3px; background: none; color: #8a9bb0; font-size: 12px; }
        .chart-stats { display: flex; gap: 22px; align-items: flex-end; text-align: right; }
        .chart-stats small { display: block; font-size: 11.5px; color: #8a9bb0; }
        .chart-stats b { font-size: 24px; font-weight: 750; color: #f1f5fa; font-variant-numeric: tabular-nums; }
        .chart-stats .stat-media { color: #5fb4ff; }
        .chart-stats .stat-pico { color: #ffa52e; }
        .chart { position: relative; }
        .hour i { background: linear-gradient(0deg, #d62e4a, #ff6b5b) !important; border: 0 !important; border-radius: 5px 5px 0 0 !important; }
        .hour.pico i { background: linear-gradient(0deg, #f57c00, #ffc046) !important; }
        .hour.agora i { background: linear-gradient(0deg, #1f6fe0, #5cb3ff) !important; }
        .hour.agora span { color: #fff; font-weight: 700; }
        .hour.futura { cursor: default; pointer-events: none; }
        .hour.futura i { background: transparent !important; border: 1px dashed #33465f !important; border-bottom: 0 !important; }
        .hour.selected i { background: linear-gradient(0deg, #1f6fe0, #5cb3ff) !important; outline: 2px solid #9fd2ff; outline-offset: 1px; }
        .hour small { font-weight: 650; color: #e8eef6 !important; }
        .linha-media { position: absolute; left: 0; right: 0; border-top: 2px dashed #5fb4ff; opacity: .85; pointer-events: none; }
        .linha-media span { position: absolute; right: 0; top: -17px; font-size: 11px; font-weight: 700; color: #5fb4ff; }
        .leg-agora { color: #2f8fff; }
        .pano-grande { margin: 16px 0 4px; }
        .pano-grande strong { font-size: 44px; font-weight: 750; letter-spacing: -1px; }
        .pano-grande span { font-size: 13px; color: #8a9bb0; margin-left: 6px; }
        .pano-barra { height: 14px; border-radius: 7px; margin: 10px 0 14px; background: #31465b; }
        .pano-legenda > div { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid #1c2a3c; font-size: 14px; }
        .pano-legenda i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 9px; }
        .pano-legenda b { font-size: 15px; font-variant-numeric: tabular-nums; }
        .status-pill { padding: 5px 11px !important; border-radius: 5px !important; border: 0 !important; font-size: 11.5px !important; font-weight: 750 !important; letter-spacing: .3px; color: #fff !important; }
        .status-pill.red { background: #e23d50 !important; }
        .status-pill.green { background: #22a85f !important; }
        .status-pill.amber { background: #e89a12 !important; }
        .status-pill.gray { background: #3a4a5e !important; }
        .tag { background: #e89a12 !important; color: #fff !important; border: 0 !important; border-radius: 5px !important; padding: 5px 11px !important; font-size: 11.5px !important; font-weight: 750; }
        tbody tr td:first-child { box-shadow: inset 4px 0 0 transparent; }
        tbody tr.linha-red td:first-child { box-shadow: inset 4px 0 0 #f0465a; }
        tbody tr.linha-green td:first-child { box-shadow: inset 4px 0 0 #2ecc71; }
        tbody tr.linha-amber td:first-child { box-shadow: inset 4px 0 0 #ffa52e; }
        tbody tr.linha-gray td:first-child { box-shadow: inset 4px 0 0 #5b6b7f; }

        /* Filtro de data no gráfico de ocorrências */
        .filtro-dia { text-align: left; }
        .filtro-dia > div { display: flex; align-items: center; gap: 6px; }
        .filtro-dia input[type=date] { min-height: 36px; padding: 6px 10px; flex: none; min-width: 0; width: 150px; color-scheme: dark; }
        .dia-nav, .dia-hoje { min-height: 36px; border-radius: 8px; border: 1px solid #354d68; background: #0b1625; color: #e8eef6; cursor: pointer; font: inherit; }
        .dia-nav { width: 34px; font-size: 18px; line-height: 1; }
        .dia-hoje { padding: 0 12px; font-weight: 650; background: #1f6fe0; border-color: #1f6fe0; }
        .dia-nav:hover:not(:disabled), .dia-hoje:hover { filter: brightness(1.2); }
        .dia-nav:disabled { opacity: .35; cursor: default; }
        .aviso-dia { color: #ffc04d !important; margin-bottom: 0; }

        /* Cards de categoria se adaptam à largura (tela menor / zoom) */
        .categories .cat-card { container-type: inline-size; }
        .cat-corpo > div { min-width: 0; }
        @container (max-width: 300px) {
            .cat-anel { width: 64px; height: 64px; }
            .cat-corpo { gap: 10px; }
            .categories .cat-card .cat-corpo strong { font-size: 34px; }
            .cat-card .cat-corpo small { font-size: 13px !important; }
            .cat-nome b { font-size: 15px; white-space: normal; line-height: 1.15; }
            .cat-card .ico { width: 32px; height: 32px; }
        }
        @container (max-width: 165px) {
            .cat-corpo { flex-direction: column; align-items: flex-start; }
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
                <span id="health" class="badge gray">Consultando</span>
            </header>
            <div class="nav">
                <div>
                    <b>Visão geral</b>
                    <a class="nav-equipment" href="dashboard_equipamento.php">
                        Análise de equipamentos
                    </a>
                    <a class="back" href="../central.php">Voltar à central</a>
                </div>
                <small id="refresh">Atualização: 15s</small>
            </div>
            <div class="section-heading">
                <h2>Visão operacional</h2>
                <small>Estado atual dos equipamentos</small>
            </div>
            <div id="kpis" class="grid kpis">
            </div>
            <div class="section-heading">
                <h2>Infraestrutura por categoria</h2>
                <small>Clique nos cards para filtrar</small>
            </div>
            <div id="categories" class="grid categories">
            </div>
            <div class="activity-grid">
            <section class="panel">
                <div class="line chart-top">
                    <div>
                        <h2>Ocorrências de indisponibilidade</h2>
                        <small id="day"></small>
                    </div>
                    <div class="chart-stats">
                        <button class="action" id="clearHour" hidden>Limpar horário</button>
                        <div class="filtro-dia">
                            <small>Dia</small>
                            <div>
                                <button type="button" class="dia-nav" id="diaAnterior" title="Dia anterior">‹</button>
                                <input type="date" id="filtroDia">
                                <button type="button" class="dia-nav" id="diaProximo" title="Próximo dia">›</button>
                                <button type="button" class="dia-hoje" id="diaHoje">Hoje</button>
                            </div>
                        </div>
                        <div><small id="statTotalLabel">Total hoje</small><b id="statTotal">—</b></div>
                        <div><small>Média/hora</small><b id="statMedia" class="stat-media">—</b></div>
                        <div><small>Pico</small><b id="statPico" class="stat-pico">—</b></div>
                    </div>
                </div>
                <div id="chart" class="chart" aria-label="Quedas detectadas por hora">
                </div>
                <div class="notice aviso-dia" id="avisoDia" hidden>Você está vendo um dia anterior: o gráfico e a tabela são desse dia; os cards de cima e o panorama continuam mostrando o estado de agora.</div>
                <div class="notice">Tracejado = horas que ainda não chegaram · <span class="leg-agora">■</span> hora atual · clique em uma coluna para filtrar os equipamentos que caíram naquele horário. O estado inicial não conta como queda.</div>
            </section>
            <section class="panel">
                <h2>Panorama da rede</h2>
                <small id="panoSub">Estado atual dos cadastrados</small>
                <div class="pano-grande"><strong id="snapshotPercent">—</strong><span>online agora</span></div>
                <div class="pano-barra" id="snapshotRing"></div>
                <div class="pano-legenda" id="snapshotLegend"></div>
                <p class="notice">Status de resposta ao ping, não disponibilidade histórica.</p>
            </section>
            </div>
            <section class="panel">
                <div class="line">
                    <h2>Equipamentos monitorados</h2>
                    <div class="section-note">
                        <span id="hourFilter" class="selection">
                        </span>
                        <small id="shown">
                        </small>
                    </div>
                </div>
                <div class="filters">
                    <input id="search" placeholder="Pesquisar equipamento, setor ou IP...">
                    <select id="category">
                        <option value="">Todas as categorias</option>
                        <option value="AP">Access Points</option>
                        <option value="COLETOR">Coletores</option>
                        <option value="ZEBRA">Impressoras Zebra</option>
                        <option value="DISPOSITIVO">Dispositivos</option>
                        <option value="RAMAL">Ramais</option>
                    </select>
                    <select id="status">
                        <option value="">Todos os status</option>
                        <option>ONLINE</option>
                        <option>OFFLINE</option>
                        <option>SEM COLETA</option>
                        <option>DESATIVADO</option>
                        <option>PENDENTE</option>
                        <option>OSCILANDO</option>
                        <option value="OUTROS">OUTROS</option>
                    </select>
                </div>
                <div class="tablewrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Equipamento / IP</th>
                                <th>Categoria / Setor</th>
                                <th>Status atual</th>
                                <th id="dropsHead">Quedas no dia</th>
                                <th>Offline no dia (estimado)</th>
                                <th>Última queda no dia</th>
                                <th>Último estado registrado</th>
                            </tr>
                        </thead>
                        <tbody id="body">
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="panel">
                <h2>Controle dos monitores Python</h2>
                <div id="monitors" class="monitors">
                </div>
                <p class="notice">Limites provisórios de atraso: AP 480s, coletor 540s, Zebra 150s, Dispositivos 150s, Ramais 150s A pausa de 30s ocorre após cada varredura. *Oscilação é um indicador adicional, não somado ao total de equipamentos: três ou mais quedas detectadas hoje, independentemente do status atual.</p>
            </section>
            <p class="notice">Dados de demonstração · Histórico disponível somente desde o primeiro registro. Os tempos offline são estimativas até o último ciclo concluído; interrupções antigas dos robôs não foram armazenadas e podem afetar os cálculos. Não representam disponibilidade Wi-Fi ou de serviços, apenas resposta ao ping.</p>
        </main>
        <dialog id="detail">
            <div class="line">
                <h2 id="detailTitle">
                </h2>
                <button class="action" id="closeDetail">Fechar</button>
            </div>
            <p id="detailSub" class="muted">
            </p>
            <div class="details" id="detailBody">
            </div>
            <a class="detail-action" id="fullDetail" href="dashboard_equipamento.php">Abrir histórico completo ↗</a>
            <p class="notice">Resumo do dia · consulte outros períodos na análise individual.</p>
        </dialog>
        <script>
            let data = <?=json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;
            const $ = id => document.getElementById(id);
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                '\'': '&#39;'
            }[c]));
            const colors = {
                'ONLINE': '#38e58c',
                'OFFLINE': '#ff626d',
                'SEM COLETA': '#8495a9',
                'DESATIVADO': '#586779',
                'PENDENTE': '#f7c344'
            };
            const cls = s => s === 'ONLINE' ? 'green' : s === 'OFFLINE' ? 'red' : s === 'PENDENTE' ? 'amber' : 'gray';
            const duration = s => s === null ? '—' : `${Math.floor(s / 3600)}h ${String(Math.floor(s % 3600 / 60)).padStart(2, '0')}m ${String(s % 60).padStart(2, '0')}s`;
            let selectedHour = null, selectedDevice = null;
            const paths = {
                total: '<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01"/>',
                online: '<rect x="3" y="3" width="18" height="14" rx="2"/><path d="M8 21h8M12 17v4M8 10l3 3 5-6"/>',
                offline: '<rect x="3" y="3" width="18" height="14" rx="2"/><path d="M8 21h8M12 17v4M9 7l6 6m0-6-6 6"/>',
                wave: '<path d="M2 12h5l3-8 4 16 3-8h5"/>',
                clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
                other: '<circle cx="12" cy="12" r="9"/><path d="M12 8v4m0 4h.01"/>',
                AP: '<path d="M2 8a16 16 0 0 1 20 0M5 12a11 11 0 0 1 14 0M9 16a5 5 0 0 1 6 0M12 20h.01"/>',
                COLETOR: '<path d="M3 5v14M7 5v14M11 5v14M16 5v14M21 5v14"/>',
                ZEBRA: '<path d="M6 8V3h12v5M6 17H3V8h18v9h-3M6 14h12v7H6zM17 11h1"/>',
                RAMAL: '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
                DISPOSITIVO: '<path d="M7 3H5a2 2 0 0 0-2 2v2M17 3h2a2 2 0 0 1 2 2v2M7 21H5a2 2 0 0 1-2-2v-2M17 21h2a2 2 0 0 0 2-2v-2M9 9.5h.01M15 9.5h.01M9 15.5a4 4 0 0 0 6 0"/>'
            };
            const icon = k => `<span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">${paths[k]}</svg></span>`;
            function table() {
                const search = $('search').value.toLowerCase(), cat = $('category').value, st = $('status').value;
                const rows = data.rows.filter(r => (!cat || r.categoria === cat) && (!st || (st === 'OSCILANDO' ? r.osc : st === 'OUTROS' ? [
                    'DESATIVADO',
                    'PENDENTE'
                ].includes(r.status) : r.status === st)) && (selectedHour === null || r.hours[selectedHour] > 0) && [
                    r.ip,
                    r.equipamento,
                    r.setor
                ].join(' ').toLowerCase().includes(search));
                $('shown').textContent = `${rows.length} de ${data.total} equipamentos`;
                $('hourFilter').textContent = selectedHour === null ? '' : `Quedas às ${String(selectedHour).padStart(2, '0')}h`;
                $('dropsHead').textContent = selectedHour === null ? 'Quedas no dia' : 'Quedas no horário';
                $('body').innerHTML = rows.map(r => `<tr class="linha-${cls(r.status)}"><td><button class="device-link" data-device="${esc(r.categoria + '|' + r.ip)}">${esc(r.equipamento)}</button><small>${esc(r.ip)}</small></td><td>${esc(data.labels[r.categoria])}<small>${esc(r.setor)}</small></td><td><span class="status-pill ${cls(r.status)}">${esc(r.status)}</span>${r.osc ? '<span class="tag">OSCILANDO</span>' : ''}</td><td><b>${selectedHour === null ? r.quedas : r.hours[selectedHour]}</b></td><td>${duration(r.offline)}</td><td>${esc(r.ultima_queda ?? '—')}</td><td>${esc(r.desde ?? '—')}</td></tr>`).join('') || '<tr><td colspan="7" class="muted">Nenhum equipamento encontrado.</td></tr>';
            }
            function detail() {
                const r = data.rows.find(r => r.categoria + '|' + r.ip === selectedDevice);
                if (!r) {
                    if ($('detail').open)
                        $('detail').close();
                    return;
                }
                $('detailTitle').textContent = r.equipamento;
                $('fullDetail').href = 'dashboard_equipamento.php?dispositivo=' + encodeURIComponent(r.categoria + '|' + r.ip);
                $('detailSub').textContent = `${r.ip} · ${data.labels[r.categoria]} · ${r.setor}`;
                $('detailBody').innerHTML = [
                    [
                        'Status atual',
                        r.status,
                        cls(r.status)
                    ],
                    [
                        data.hoje ? 'Quedas hoje' : 'Quedas no dia',
                        r.quedas,
                        'red'
                    ],
                    [
                        data.hoje ? 'Offline hoje (estimado)' : 'Offline no dia (estimado)',
                        duration(r.offline),
                        'red'
                    ],
                    [
                        data.hoje ? 'Última queda hoje' : 'Última queda no dia',
                        r.ultima_queda ?? '—',
                        ''
                    ],
                    [
                        'Último estado registrado',
                        r.desde ?? '—',
                        ''
                    ],
                    [
                        data.hoje ? 'Oscilação hoje' : 'Oscilação no dia',
                        r.osc ? 'Sim' : 'Não',
                        r.osc ? 'amber' : ''
                    ]
                ].map(([l, v, c]) => `<div class="card"><small>${l}</small><strong class="${c}">${esc(v)}</strong></div>`).join('');
            }
            function render() {
                const c = data.counts;
                const k = [
                    [
                        'Equipamentos',
                        data.total,
                        '',
                        'total',
                        ''
                    ],
                    [
                        'Online',
                        c.ONLINE,
                        'green',
                        'online',
                        'ONLINE'
                    ],
                    [
                        'Offline',
                        c.OFFLINE,
                        'red',
                        'offline',
                        'OFFLINE'
                    ],
                    [
                        data.hoje ? 'Oscilando hoje*' : 'Oscilou no dia*',
                        data.unstable,
                        'amber',
                        'wave',
                        'OSCILANDO'
                    ],
                    [
                        'Sem coleta',
                        c['SEM COLETA'],
                        'gray',
                        'clock',
                        'SEM COLETA'
                    ],
                    [
                        'Outros',
                        c.DESATIVADO + c.PENDENTE,
                        'gray',
                        'other',
                        'OUTROS'
                    ]
                ];
                $('kpis').innerHTML = k.map(([l, v, t, i, f]) => `<button class="card clickable" data-status="${f}"><div class="card-head">${icon(i)}<small>${l}</small></div><strong class="${t}">${v}</strong><small>${data.total ? (v / data.total * 100).toLocaleString('pt-BR', {
                    maximumFractionDigits: 1
                }) : 0}% dos cadastrados</small></button>`).join('');
                // Cards de categoria: anel de saúde + faixa da cor do módulo + selo de alerta
                const catCores = {AP: '#38d9e8', COLETOR: '#62a8ff', ZEBRA: '#b18cff', DISPOSITIVO: '#42e3a0', RAMAL: '#ffb454'};
                $('categories').innerHTML = Object.entries(data.cats).map(([key, v]) => {
                    const cor = catCores[key] || '#62c8ff';
                    const pct = v.total ? v.ONLINE / v.total * 100 : 0;
                    const anel = pct >= 90 ? cor : pct >= 60 ? '#ffcb66' : '#ff737e';
                    const raio = 27, volta = 2 * Math.PI * raio;
                    const outros = v['SEM COLETA'] + v.DESATIVADO + v.PENDENTE;
                    const selo = v.OFFLINE
                        ? `<span class="cat-selo red">${v.OFFLINE} OFFLINE</span>`
                        : v['SEM COLETA']
                            ? `<span class="cat-selo gray">${v['SEM COLETA']} SEM COLETA</span>`
                            : '<span class="cat-selo green">TUDO OK</span>';
                    return `<button class="card clickable cat-card" data-category="${key}" style="--cor:${cor}">
                        <div class="cat-topo"><span class="cat-nome">${icon(key)}<b>${esc(data.labels[key])}</b></span>${selo}</div>
                        <div class="cat-corpo">
                            <svg class="cat-anel" viewBox="0 0 68 68" aria-hidden="true">
                                <circle cx="34" cy="34" r="${raio}" class="fundo"/>
                                <circle cx="34" cy="34" r="${raio}" class="valor" style="stroke:${anel};stroke-dasharray:${volta * pct / 100} ${volta};filter:drop-shadow(0 0 4px ${anel})"/>
                                <text x="34" y="39">${Math.round(pct)}%</text>
                            </svg>
                            <div><strong>${v.total}</strong><small><span><b class="green">● ${v.ONLINE}</b> online</span><span><b class="${v.OFFLINE ? 'red' : 'gray'}">● ${v.OFFLINE}</b> offline</span>${outros ? `<span><b class="gray">● ${outros}</b> outros</span>` : ''}</small></div>
                        </div>
                    </button>`;
                }).join('');
                // Panorama instantâneo: oscilação não é uma categoria exclusiva.
                const total = Number(data.total) || 0;
                let pos = 0;
                const stops = Object.entries(colors).map(([status, color]) => {
                    const start = pos;
                    pos += total ? Number(c[status] || 0) / total * 100 : 0;
                    return `${color} ${start}% ${pos}%`;
                });
                $('snapshotRing').style.background = total
                    ? `linear-gradient(90deg, ${stops.join(', ')})`
                    : '#31465b';
                $('snapshotPercent').textContent = total
                    ? (100 * c.ONLINE / total).toLocaleString('pt-BR', {maximumFractionDigits: 1}) + '%'
                    : '—';
                $('panoSub').textContent = `Estado atual dos ${total} cadastrados`;
                $('snapshotLegend').innerHTML = [
                    ['Online', c.ONLINE, colors.ONLINE],
                    ['Offline', c.OFFLINE, colors.OFFLINE],
                    ['Sem coleta', c['SEM COLETA'], colors['SEM COLETA']],
                    ['Outros', c.DESATIVADO + c.PENDENTE, colors.DESATIVADO]
                ].map(([label, value, cor]) => `<div><span><i style="background:${cor}"></i>${label}</span><b style="color:${value ? cor : '#e8eef6'}">${value}</b></div>`).join('');
                const peak = Math.max(0, ...data.hours);
                // Dia anterior: todas as 24 horas já passaram.
                const horaAgora = data.hoje ? parseInt(data.hora, 10) : 23;
                const horasPassadas = data.hours.slice(0, horaAgora + 1);
                const media = horasPassadas.length ? horasPassadas.reduce((a, b) => a + b, 0) / horasPassadas.length : 0;
                $('statTotal').textContent = data.drops;
                $('statMedia').textContent = media.toLocaleString('pt-BR', {maximumFractionDigits: media < 10 ? 1 : 0});
                $('statPico').textContent = peak ? `${String(data.hours.indexOf(peak)).padStart(2, '0')}h · ${peak}` : '—';
                const max = Math.max(1, ...data.hours);
                $('chart').innerHTML = data.hours.map((n, h) => `<button type="button" class="hour ${selectedHour === h ? 'selected' : ''} ${h > horaAgora ? 'futura' : ''} ${data.hoje && h === horaAgora ? 'agora' : ''} ${peak && n === peak ? 'pico' : ''}" data-hour="${h}" aria-pressed="${selectedHour === h}" title="${String(h).padStart(2, '0')}h: ${n} quedas" aria-label="Filtrar ${h} horas, ${n} quedas"><small>${h > horaAgora ? '' : (n || '')}</small><i style="height:${h > horaAgora ? 75 : n / max * 75}%"></i><span>${String(h).padStart(2, '0')}h</span></button>`).join('');
                $('clearHour').hidden = selectedHour === null;
                $('day').textContent = data.hoje ? `Quedas por hora · hoje ${data.dia}` : `Quedas por hora · ${data.dia} (dia encerrado)`;
                $('avisoDia').hidden = data.hoje;
                $('statTotalLabel').textContent = data.hoje ? 'Total hoje' : 'Total no dia';
                $('filtroDia').value = data.dia_iso;
                $('filtroDia').max = data.hoje_iso;
                $('filtroDia').min = data.primeiro_dia;
                $('diaProximo').disabled = data.hoje;
                $('diaAnterior').disabled = data.dia_iso <= data.primeiro_dia;
                $('diaHoje').hidden = data.hoje;
                // Linha da média: posicionada pela altura real das barras
                const barra = $('chart').querySelector('.hour i');
                if (barra && media > 0) {
                    const btn = barra.parentElement;
                    const base = barra.getBoundingClientRect().bottom - $('chart').getBoundingClientRect().top;
                    const alturaTotal = btn.clientHeight - 8;
                    const y = base - (media / max) * 0.75 * alturaTotal;
                    $('chart').insertAdjacentHTML('beforeend', `<div class="linha-media" style="top:${y}px"><span>média ${media.toLocaleString('pt-BR', {maximumFractionDigits: media < 10 ? 1 : 0})}</span></div>`);
                }
                $('monitors').innerHTML = Object.entries(data.mon).map(([k, v]) => `<div class="card"><div class="card-head">${icon(k)}<b>${esc(data.labels[k])}</b></div><p class="${v.ativo ? 'green' : 'red'}">● ${v.ativo ? 'Coleta ativa' : 'Coleta atrasada / ausente'}</p><small>Último ciclo: ${esc(v.hora ?? '—')} · ${v.idade === null ? '—' : v.idade + 's atrás'}</small></div>`).join('');
                const ok = Object.values(data.mon).every(m => m.ativo);
                $('health').className = 'badge ' + (ok ? 'green' : 'amber');
                $('health').textContent = ok ? '● Coleta ativa' : '● Atenção à coleta';
                $('refresh').textContent = `Atualização: 15s · ${data.hora}`;
                table();
                if ($('detail').open)
                    detail();
            }
            $('kpis').addEventListener('click', ev => {
                const b = ev.target.closest('[data-status]');
                if (b) {
                    $('status').value = b.dataset.status;
                    table();
                }
            });
            $('categories').addEventListener('click', ev => {
                const b = ev.target.closest('[data-category]');
                if (b) {
                    $('category').value = $('category').value === b.dataset.category ? '' : b.dataset.category;
                    table();
                }
            });
            $('chart').addEventListener('click', ev => {
                const b = ev.target.closest('[data-hour]');
                if (b) {
                    const h = Number(b.dataset.hour);
                    selectedHour = selectedHour === h ? null : h;
                    render();
                }
            });
            $('clearHour').addEventListener('click', () => {
                selectedHour = null;
                render();
            });
            $('body').addEventListener('click', ev => {
                const b = ev.target.closest('[data-device]');
                if (b) {
                    selectedDevice = b.dataset.device;
                    detail();
                    $('detail').showModal();
                }
            });
            $('closeDetail').addEventListener('click', () => $('detail').close());
            // Filtro de data: recarrega a página com ?dia=AAAA-MM-DD
            function irParaDia(iso) {
                const u = new URL(location.href);
                if (!iso || iso >= data.hoje_iso) u.searchParams.delete('dia');
                else u.searchParams.set('dia', iso);
                u.searchParams.delete('dados');
                location.href = u.toString();
            }
            function somarDias(iso, n) {
                const d = new Date(iso + 'T12:00:00');
                d.setDate(d.getDate() + n);
                return d.toISOString().slice(0, 10);
            }
            $('filtroDia').addEventListener('change', ev => irParaDia(ev.target.value));
            $('diaAnterior').addEventListener('click', () => irParaDia(somarDias(data.dia_iso, -1)));
            $('diaProximo').addEventListener('click', () => irParaDia(somarDias(data.dia_iso, 1)));
            $('diaHoje').addEventListener('click', () => irParaDia(''));
            for (const id of [
                'search',
                'category',
                'status'
            ])
                $(id).addEventListener(id === 'search' ? 'input' : 'change', table);
            render();
            let busy = false;
            async function refresh() {
                if (busy)
                    return;
                busy = true;
                try {
                    const u = new URL(location.href);
                    u.searchParams.set('dados', '1');
                    const r = await fetch(u, {
                        cache: 'no-store',
                        signal: AbortSignal.timeout(12000)
                    });
                    if (!r.ok)
                        throw Error();
                    data = await r.json();
                    render();
                }
                catch (err) {
                    $('health').className = 'badge red';
                    $('health').textContent = '● Falha na atualização';
                    $('refresh').textContent = 'Dados anteriores · nova tentativa em 15s';
                }
                finally {
                    busy = false;
                }
            }
            setInterval(refresh, 15000);
        </script>
    </body>
</html>