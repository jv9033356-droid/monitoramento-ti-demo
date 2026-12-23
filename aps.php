<?php
// Página adaptada de coletores.php para a tabela aps.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/conexao.php';

function e($valor) { return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }


if (empty($_SESSION['aps_csrf'])) { $_SESSION['aps_csrf'] = bin2hex(random_bytes(32)); }
$erro = '';
$mensagem = $_SESSION['aps_flash'] ?? '';
unset($_SESSION['aps_flash']);

if (!empty($_SESSION['aps_flash_erro'])) {
    $erro = $_SESSION['aps_flash_erro'];
    unset($_SESSION['aps_flash_erro']);
}

// As operações ficam neste próprio arquivo: não dependem de scripts de coletores.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['aps_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Sessão expirada. Atualize a página e tente novamente.');
        }
        $acao = (string)($_POST['acao'] ?? '');
        if (!in_array($acao, ['adicionar', 'editar', 'excluir'], true)) {
            throw new RuntimeException('Ação inválida.');
        }
        $ipOriginal = trim((string)($_POST['ip_original'] ?? ''));
        if ($acao === 'excluir') {
            if (!filter_var($ipOriginal, FILTER_VALIDATE_IP)) { throw new RuntimeException('IP inválido.'); }
            $stmt = $pdo->prepare('DELETE FROM `aps` WHERE `IP` = ?');
            $stmt->execute([$ipOriginal]);
            $_SESSION['aps_flash'] = 'AP excluído com sucesso.';
        } else {
            $campos = [
                'LOCAL' => trim((string)($_POST['local'] ?? '')),
                'LOCAL FISICO2' => trim((string)($_POST['local_fisico2'] ?? '')),
                'NOME DO WI-FI' => trim((string)($_POST['wifi'] ?? '')),
                'IP' => trim((string)($_POST['ip'] ?? '')),
                'MAC' => trim((string)($_POST['mac'] ?? '')),
                'LOGIN' => trim((string)($_POST['login'] ?? '')),
                'MODELO' => trim((string)($_POST['modelo'] ?? '')),
                'STATUS' => strtoupper(trim((string)($_POST['status'] ?? 'OFFLINE'))),
            ];
            if (!filter_var($campos['IP'], FILTER_VALIDATE_IP)) { throw new RuntimeException('Informe um IP válido.'); }
            if (!in_array($campos['STATUS'], ['ONLINE', 'OFFLINE', 'DESATIVADO'], true)) { throw new RuntimeException('Status inválido.'); }
            if ($acao === 'editar' && !filter_var($ipOriginal, FILTER_VALIDATE_IP)) { throw new RuntimeException('IP original inválido.'); }

            $verifica = $pdo->prepare('SELECT COUNT(*) FROM `aps` WHERE `IP` = ?');
            $verifica->execute([$campos['IP']]);
            if ((int)$verifica->fetchColumn() > 0 && ($acao === 'adicionar' || $campos['IP'] !== $ipOriginal)) {
                throw new RuntimeException('Já existe um AP com este IP.');
            }
            if ($acao === 'adicionar') {
                $stmt = $pdo->prepare('INSERT INTO `aps` (`LOCAL`,`LOCAL FISICO2`,`NOME DO WI-FI`,`IP`,`MAC`,`LOGIN`,`MODELO`,`STATUS`) VALUES (?,?,?,?,?,?,?,?)');
                $stmt->execute(array_values($campos));
                $_SESSION['aps_flash'] = 'AP cadastrado com sucesso.';
            } else {
                $stmt = $pdo->prepare('UPDATE `aps` SET `LOCAL`=?,`LOCAL FISICO2`=?,`NOME DO WI-FI`=?,`IP`=?,`MAC`=?,`LOGIN`=?,`MODELO`=?,`STATUS`=? WHERE `IP`=?');
                $stmt->execute([$campos['LOCAL'],$campos['LOCAL FISICO2'],$campos['NOME DO WI-FI'],$campos['IP'],$campos['MAC'],$campos['LOGIN'],$campos['MODELO'],$campos['STATUS'],$ipOriginal]);
                $_SESSION['aps_flash'] = 'AP atualizado com sucesso.';
            }
        }
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
    } catch (Throwable $ex) {
        $erro = $ex->getMessage();
    }
}

// Consulta AJAX para atualização automática dos APs
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['ajax'] ?? '') === 'status') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    try {
        $stmt = $pdo->query("SELECT `IP`, `STATUS` FROM `aps`");
        echo json_encode([
            'ok' => true,
            'dados' => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false]);
    }

    exit;
}

try {
    $aps = $pdo->query('SELECT `LOCAL`,`LOCAL FISICO2`,`NOME DO WI-FI`,`IP`,`MAC`,`LOGIN`,`MODELO`,`STATUS` FROM `aps` ORDER BY `LOCAL` ASC, `IP` ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    http_response_code(500);
    die('Erro ao buscar APs: ' . e($ex->getMessage()));
}
$total = count($aps);
$online = count(array_filter($aps, fn($ap) => strtoupper(trim((string)$ap['STATUS'])) === 'ONLINE'));
$offline = count(array_filter($aps, fn($ap) => strtoupper(trim((string)$ap['STATUS'])) === 'OFFLINE'));
$desativados = $total - $online - $offline;
$locais = array_values(array_unique(array_filter(array_map(fn($ap) => trim((string)$ap['LOCAL']), $aps))));
$modelos = array_values(array_unique(array_filter(array_map(fn($ap) => trim((string)$ap['MODELO']), $aps))));
sort($locais, SORT_NATURAL | SORT_FLAG_CASE);
sort($modelos, SORT_NATURAL | SORT_FLAG_CASE);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Monitoramento TI - APs</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<style>

body { overflow-x: hidden; }
.card-header-custom { background-color: #0d3b66; color: white; }
.status-online,.status-offline,.status-desativado { color:#fff; font-weight:700; font-size:.85rem; letter-spacing:.3px; min-width:88px; text-align:center; border-radius:5px; }
.status-online { background:#00b84a; border:1px solid #00ff66; box-shadow:0 0 4px rgba(0,255,102,.9),0 0 9px rgba(0,255,102,.6),0 0 15px rgba(0,255,102,.3); }
.status-offline { background:#dc2438; border:1px solid #ff3b4f; box-shadow:0 0 4px rgba(255,59,79,.9),0 0 9px rgba(255,59,79,.6),0 0 15px rgba(255,59,79,.3); }
.status-desativado { background:#6c757d; border:1px solid #9ca3af; }
.card-clicavel { opacity:0; animation:fadeInUp .6s ease-out forwards; transition:transform .2s ease; cursor:pointer; }
.card-clicavel:hover { transform:scale(1.02); }
#card-1 {animation-delay:.1s;} #card-2 {animation-delay:.2s;} #card-3 {animation-delay:.3s;}
@keyframes fadeInUp { from {opacity:0;transform:translateY(20px);} to {opacity:1;transform:translateY(0);} }
.tabela-rolagem-vertical { max-height:720px; overflow-y:auto; }
.tabela-rolagem-vertical thead th { position:sticky; top:0; z-index:1; white-space:nowrap; }
.table td { vertical-align:middle; }
/* Logo da marca na coluna Modelo */
</style>
</head>
<body class="bg-light">
<?php include 'includes/sidebar.php'; ?>
<div class="main-content-wrapper p-3">
<div class="container-fluid p-0">
<?php if ($mensagem): ?><div class="alert alert-success"><?= e($mensagem) ?></div><?php endif; ?>
<?php if ($erro): ?><div class="alert alert-danger"><?= e($erro) ?></div><?php endif; ?>
<div class="row mb-4">
<div class="col-md-4 mb-3 mb-md-0"><div id="card-1" class="card shadow-sm border-left border-primary h-100 card-clicavel" data-card-status=""><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">Capacidade Total</h6><h2 id="aps-total" class="font-weight-bold text-primary mb-0"><?= $total ?></h2><span class="text-muted small">Access Points cadastrados</span></div><i class="fas fa-wifi fa-3x" style="color:#62c8ff; filter:drop-shadow(0 0 8px #62c8ff88);"></i></div></div></div>
<div class="col-md-4 mb-3 mb-md-0"><div id="card-2" class="card shadow-sm border-left border-success h-100 card-clicavel" data-card-status="ONLINE"><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">APs Online</h6><h2 id="aps-online" class="font-weight-bold text-success mb-0"><?= $online ?></h2><span class="text-muted small">Status cadastrado: ONLINE</span></div><i class="fas fa-signal fa-3x text-success"></i></div></div></div>
<div class="col-md-4"><div id="card-3" class="card shadow-sm border-left border-danger h-100 card-clicavel" data-card-status="OFFLINE"><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">APs Offline</h6><h2 id="aps-offline" class="font-weight-bold text-danger mb-0"><?= $offline ?></h2><span class="text-muted small">Desativados: <span id="aps-desativados"><?= $desativados ?></span></span></div><i class="fas fa-exclamation-triangle fa-3x text-danger"></i></div></div></div>
</div>
<div class="card shadow-sm mb-5">
<div class="card-header card-header-custom d-flex flex-wrap justify-content-between align-items-center">
<div><h5 class="mb-0"><i class="fas fa-list mr-2"></i> Lista de APs</h5><small class="text-white-50" id="aps-sync" role="status">Atualização automática a cada 15 segundos</small></div>

<div class="d-flex flex-wrap align-items-end my-2 my-md-0" style="gap:8px">
    <div>
    <label for="filtro-pesquisa"
           class="text-white mb-0 font-weight-bold small text-uppercase">
        Pesquisar:
    </label>

    <input type="search"
           id="filtro-pesquisa"
           class="form-control form-control-sm"
           placeholder="Pesquisar..."
           autocomplete="off"
           style="width: 160px;">
</div>

<div><label class="text-white mb-0 font-weight-bold small text-uppercase" for="filtro-local">Local:</label><select id="filtro-local" class="form-control form-control-sm filtro-tabela" style="width:170px"><option value="">Todos os locais</option><?php foreach ($locais as $opcao): ?><option value="<?= e($opcao) ?>"><?= e($opcao) ?></option><?php endforeach; ?></select></div>
<div><label class="text-white mb-0 font-weight-bold small text-uppercase" for="filtro-modelo">Modelo:</label><select id="filtro-modelo" class="form-control form-control-sm filtro-tabela" style="width:165px"><option value="">Todos os modelos</option><?php foreach ($modelos as $opcao): ?><option value="<?= e($opcao) ?>"><?= e($opcao) ?></option><?php endforeach; ?></select></div>
<div><label class="text-white mb-0 font-weight-bold small text-uppercase" for="filtro-status">Status:</label><select id="filtro-status" class="form-control form-control-sm filtro-tabela" style="width:130px"><option value="">Todos</option><option>ONLINE</option><option>OFFLINE</option><option>DESATIVADO</option></select></div>
</div>
<button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#modalNovoAP"><i class="fas fa-plus mr-1"></i> Adicionar Novo AP</button>
</div>
<div class="card-body p-0" style="width:100%;overflow:hidden"><div class="table-responsive tabela-rolagem-vertical">
<table class="table table-hover table-striped mb-0" style="width:1450px;min-width:100%"><thead class="thead-light"><tr><th>Local</th><th>Local Físico</th><th>Nome do Wi-Fi</th><th>IP</th><th>MAC</th><th>Login</th><th>Modelo</th><th>Status</th><th class="text-center">Ações</th></tr></thead><tbody>
<?php if (!$aps): ?><tr><td colspan="9" class="text-center text-muted py-4">Nenhum AP cadastrado.</td></tr><?php endif; ?>
<?php foreach ($aps as $ap): $status = strtoupper(trim((string)$ap['STATUS'])); $classe = $status === 'ONLINE' ? 'status-online' : ($status === 'OFFLINE' ? 'status-offline' : 'status-desativado'); ?>
<tr class="linha-ap" data-ip="<?= e($ap['IP']) ?>" data-local="<?= e($ap['LOCAL']) ?>" data-modelo="<?= e($ap['MODELO']) ?>" data-status="<?= e($status) ?>">
<td class="font-weight-bold"><?= e($ap['LOCAL']) ?></td><td><?= e($ap['LOCAL FISICO2']) ?></td><td><?= e($ap['NOME DO WI-FI']) ?></td><td class="font-weight-bold text-info"><?= e($ap['IP']) ?></td><td class="text-muted small"><?= e($ap['MAC']) ?></td><td><?= e($ap['LOGIN']) ?></td><td class="text-nowrap"><?= e($ap['MODELO']) ?></td><td><span class="badge px-3 py-2 badge-ap-status <?= $classe ?>"><?= e($status) ?></span></td>
<td class="text-center text-nowrap"><button type="button" class="btn btn-primary btn-sm mx-1 btn-editar" title="Editar" data-toggle="modal" data-target="#modalEditarAP" data-ip="<?= e($ap['IP']) ?>" data-local="<?= e($ap['LOCAL']) ?>" data-local-fisico="<?= e($ap['LOCAL FISICO2']) ?>" data-wifi="<?= e($ap['NOME DO WI-FI']) ?>" data-mac="<?= e($ap['MAC']) ?>" data-login="<?= e($ap['LOGIN']) ?>" data-modelo="<?= e($ap['MODELO']) ?>" data-status="<?= e($status) ?>"><i class="fas fa-edit"></i></button>
<button type="button" class="btn btn-danger btn-sm mx-1 btn-excluir" title="Excluir" data-ip="<?= e($ap['IP']) ?>"><i class="fas fa-trash"></i></button></td>
</tr><?php endforeach; ?>
</tbody></table></div></div></div>
</div></div>
<?php foreach (['novo'=>'Cadastrar Novo AP', 'editar'=>'Editar AP'] as $tipo=>$titulo): $isEditar = $tipo === 'editar'; ?>
<div class="modal fade" id="<?= $isEditar ? 'modalEditarAP' : 'modalNovoAP' ?>" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header <?= $isEditar ? 'bg-primary' : 'bg-success' ?> text-white"><h5 class="modal-title"><i class="fas <?= $isEditar ? 'fa-edit' : 'fa-wifi' ?> mr-2"></i><?= $titulo ?></h5><button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button></div>
<form action="<?= $isEditar ? '' : 'actions/salvar/salvar_ap.php' ?>" method="POST"><input type="hidden" name="csrf" value="<?= e($_SESSION['aps_csrf']) ?>"><input type="hidden" name="acao" value="<?= $isEditar ? 'editar' : 'adicionar' ?>"><?php if ($isEditar): ?><input type="hidden" name="ip_original" id="edit-ip-original"><?php endif; ?>
<div class="modal-body"><div class="row">
<?php $camposForm = [['local','Local',true],['local_fisico2','Local Físico',false],['wifi','Nome do Wi-Fi',false],['ip','IP',true],['mac','MAC Address',false],['login','Login',false],['modelo','Modelo',false]]; foreach ($camposForm as [$nome,$rotulo,$obrigatorio]): ?>
<div class="col-md-6 form-group"><label class="font-weight-bold small text-uppercase" for="<?= $tipo . '-' . $nome ?>"><?= e($rotulo) ?>:</label><input class="form-control" type="text" name="<?= $nome ?>" id="<?= $tipo . '-' . $nome ?>" <?= $obrigatorio ? 'required' : '' ?>></div>
<?php endforeach; ?>
<div class="col-md-12 form-group"><label class="font-weight-bold small text-uppercase" for="<?= $tipo ?>-status">Status:</label><select class="form-control" name="status" id="<?= $tipo ?>-status" required><option value="ONLINE">ONLINE</option><option value="OFFLINE">OFFLINE</option><option value="DESATIVADO">DESATIVADO</option></select></div>
</div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button><button type="submit" class="btn <?= $isEditar ? 'btn-primary' : 'btn-success' ?>"><?= $isEditar ? 'Salvar Alterações' : 'Salvar AP' ?></button></div>
</form></div></div></div>
<?php endforeach; ?>
<form id="form-excluir" method="POST" class="d-none"><input type="hidden" name="csrf" value="<?= e($_SESSION['aps_csrf']) ?>"><input type="hidden" name="acao" value="excluir"><input type="hidden" name="ip_original" id="excluir-ip"></form>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script>

$(function () {

    $('.btn-editar').on('click', function () {
        const b = $(this);
        $('#edit-ip-original').val(b.attr('data-ip'));
        $('#editar-local').val(b.attr('data-local'));
        $('#editar-local_fisico2').val(b.attr('data-local-fisico'));
        $('#editar-wifi').val(b.attr('data-wifi'));
        $('#editar-ip').val(b.attr('data-ip'));
        $('#editar-mac').val(b.attr('data-mac'));
        $('#editar-login').val(b.attr('data-login'));
        $('#editar-modelo').val(b.attr('data-modelo'));
        $('#editar-status').val(b.attr('data-status'));
    });
    $('.btn-excluir').on('click', function () {
        const ip = $(this).attr('data-ip');
        if (confirm('Tem certeza que deseja apagar o AP ' + ip + '?')) {
            $('#excluir-ip').val(ip);
            $('#form-excluir').trigger('submit');
        }
    });
    $('.card-clicavel').on('click', function () {
        $('#filtro-status').val($(this).attr('data-card-status')).trigger('change');
    });
   function filtrarAPs() {

    const pesquisa = $('#filtro-pesquisa').val().toUpperCase().trim();

    const local = $('#filtro-local').val().toUpperCase();
    const modelo = $('#filtro-modelo').val().toUpperCase();
    const status = $('#filtro-status').val().toUpperCase();

    $('.linha-ap').each(function () {

        const l = $(this);

        const textoLinha = l.children('td')
            .filter(function(i) {
                return [0, 1, 2, 3, 4, 6, 7].includes(i);
            })
            .map(function() {
                return $(this).text().trim();
            })
            .get()
            .join(' ')
            .toUpperCase();

        const batePesquisa = !pesquisa || textoLinha.includes(pesquisa);

        const bateLocal = !local || l.attr('data-local').toUpperCase() === local;

        const bateModelo = !modelo || l.attr('data-modelo').toUpperCase() === modelo;

        const bateStatus = !status || l.attr('data-status').toUpperCase() === status;

        l.toggle(batePesquisa && bateLocal && bateModelo && bateStatus);
    });
}

$('.filtro-tabela').on('change', filtrarAPs);

$('#filtro-pesquisa').on('input', filtrarAPs);

    // Status e KPIs atualizados sem F5, inclusive dentro da Central (iframe).
    let atualizandoAPs = false;
    async function atualizarStatusAPs() {
        if (atualizandoAPs || document.hidden) return;
        atualizandoAPs = true;
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('ajax', 'status');
            const resposta = await fetch(url.toString(), { credentials: 'same-origin', cache: 'no-store' });
            if (!resposta.ok) throw new Error('HTTP ' + resposta.status);
            const resultado = await resposta.json();
            if (!resultado.ok || !Array.isArray(resultado.dados)) throw new Error('JSON inválido');

            const statusPorIp = new Map();
            resultado.dados.forEach(ap => {
                statusPorIp.set(String(ap.IP || '').trim(), String(ap.STATUS || '').trim().toUpperCase());
            });

            let online = 0, offline = 0, desativados = 0;
            $('.linha-ap').each(function () {
                const linha = $(this);
                const ip = linha.attr('data-ip');
                if (!statusPorIp.has(ip)) return;
                const status = statusPorIp.get(ip);
                if (status === 'ONLINE') online++;
                else if (status === 'OFFLINE') offline++;
                else desativados++;

                linha.attr('data-status', status);
                const badge = linha.find('.badge-ap-status');
                badge.removeClass('status-online status-offline status-desativado')
                     .addClass(status === 'ONLINE' ? 'status-online' : status === 'OFFLINE' ? 'status-offline' : 'status-desativado')
                     .text(status);
                linha.find('.btn-editar').attr('data-status', status);
            });

            $('#aps-total').text(resultado.dados.length);
            $('#aps-online').text(online);
            $('#aps-offline').text(offline);
            $('#aps-desativados').text(desativados);
            $('.filtro-tabela').first().trigger('change');
            $('#aps-sync').text('Status sincronizados às ' + new Date().toLocaleTimeString('pt-BR') + ' · atualização a cada 15s');
        } catch (erro) {
            $('#aps-sync').text('Falha na atualização automática · nova tentativa em 15s');
            console.error('[APs] Falha ao consultar status:', erro);
        } finally {
            atualizandoAPs = false;
        }
    }
    setInterval(atualizarStatusAPs, 15000);
    // Consulta inicial para evitar aguardar o primeiro intervalo.
    atualizarStatusAPs();
});
</script>
</body>
</html>
