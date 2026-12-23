<?php
/** Painel de Dispositivos (controladores de acesso) — baseado na página das Impressoras Zebra.
 * Tabela: dispositivos
 * A atualização do status ONLINE/OFFLINE é responsabilidade do robô Python (coletor_dispositivos.py).
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/config/conexao.php';
function disp_e($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
if (empty($_SESSION['disp_csrf'])) { $_SESSION['disp_csrf'] = bin2hex(random_bytes(32)); }

function disp_listar(PDO $pdo): array {
    return $pdo->query('SELECT id, ip, equipamento, setor, modelo, firmware, status, ultima_verificacao, criado_em FROM `dispositivos` ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
}
function disp_resumo(array $dados): array {
    $r = ['total'=>count($dados), 'ONLINE'=>0, 'OFFLINE'=>0, 'PENDENTE'=>0];
    foreach ($dados as $d) { $s = strtoupper(trim((string)$d['status'])); if (isset($r[$s])) { $r[$s]++; } }
    return $r;
}

// Endpoint para atualização automática da lista sem recarregar a página.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['ajax'] ?? '') === 'status') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    try {
        $dados = disp_listar($pdo);
        echo json_encode(['ok'=>true, 'dados'=>$dados, 'resumo'=>disp_resumo($dados)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $ex) {
        http_response_code(500);
        echo json_encode(['ok'=>false, 'erro'=>'Não foi possível consultar os dispositivos.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$erro = '';

if (!empty($_SESSION['disp_flash_erro'])) {
    $erro = $_SESSION['disp_flash_erro'];
    unset($_SESSION['disp_flash_erro']);
}

$mensagem = $_SESSION['disp_flash'] ?? '';
unset($_SESSION['disp_flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['disp_csrf'], (string)($_POST['csrf'] ?? ''))) { throw new RuntimeException('Sessão expirada. Atualize a página.'); }
        $acao = (string)($_POST['acao'] ?? '');
        if (!in_array($acao, ['adicionar','editar','excluir'], true)) { throw new RuntimeException('Ação inválida.'); }
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($acao !== 'adicionar' && !$id) { throw new RuntimeException('Registro inválido.'); }
        if ($acao === 'excluir') {
            $stmt = $pdo->prepare('DELETE FROM `dispositivos` WHERE id = ?');
            $stmt->execute([$id]);
            $_SESSION['disp_flash'] = 'Dispositivo removido com sucesso.';
        } else {
            $ip = trim((string)($_POST['ip'] ?? ''));
            $equipamento = trim((string)($_POST['equipamento'] ?? ''));
            $setor = trim((string)($_POST['setor'] ?? ''));
            $modelo = trim((string)($_POST['modelo'] ?? ''));
            $firmware = trim((string)($_POST['firmware'] ?? ''));
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) { throw new RuntimeException('Informe um IPv4 válido.'); }
            if ($equipamento === '' || $setor === '') { throw new RuntimeException('Informe o nome do dispositivo e o setor.'); }
            if (mb_strlen($equipamento) > 100 || mb_strlen($setor) > 100) { throw new RuntimeException('Nome e setor devem ter até 100 caracteres.'); }
            if (mb_strlen($modelo) > 50) { throw new RuntimeException('O modelo deve ter até 50 caracteres.'); }
            if (mb_strlen($firmware) > 30) { throw new RuntimeException('O firmware deve ter até 30 caracteres.'); }
            $modelo = $modelo === '' ? null : $modelo;
            $firmware = $firmware === '' ? null : $firmware;
            $verifica = $pdo->prepare('SELECT id FROM `dispositivos` WHERE ip = ? LIMIT 1');
            $verifica->execute([$ip]);
            $jaExiste = $verifica->fetchColumn();
            if ($jaExiste && ($acao === 'adicionar' || (int)$jaExiste !== (int)$id)) { throw new RuntimeException('Esse IP já está cadastrado.'); }
            if ($acao === 'adicionar') {
                $stmt = $pdo->prepare('INSERT INTO `dispositivos` (ip, equipamento, setor, modelo, firmware, status) VALUES (?, ?, ?, ?, ?, \'PENDENTE\')');
                $stmt->execute([$ip, $equipamento, $setor, $modelo, $firmware]);
                $_SESSION['disp_flash'] = 'Dispositivo cadastrado. Aguardando primeira varredura do robô.';
            } else {
                // Se o IP mudar, exige nova varredura; não reaproveita status do endereço antigo.
                $stmt = $pdo->prepare('UPDATE `dispositivos` SET status = CASE WHEN ip <> ? THEN \'PENDENTE\' ELSE status END, ultima_verificacao = CASE WHEN ip <> ? THEN NULL ELSE ultima_verificacao END, ip = ?, equipamento = ?, setor = ?, modelo = ?, firmware = ? WHERE id = ?');
                $stmt->execute([$ip, $ip, $ip, $equipamento, $setor, $modelo, $firmware, $id]);
                $_SESSION['disp_flash'] = 'Dispositivo atualizado com sucesso.';
            }
        }
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'), true, 303);
        exit;
    } catch (Throwable $ex) { $erro = $ex->getMessage(); }
}
try { $dispositivos = disp_listar($pdo); }
catch (Throwable $ex) { http_response_code(500); die('Erro ao consultar dispositivos: ' . disp_e($ex->getMessage())); }
$resumo = disp_resumo($dispositivos);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Monitoramento TI - Dispositivos</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<style>

body { overflow-x:hidden; }
.card-header-custom { background:#0d3b66; color:white; }
.status-online,.status-offline,.status-pendente { color:#fff; font-weight:700; font-size:.8rem; min-width:91px; text-align:center; border-radius:5px; }
.status-online { background:#00b84a; border:1px solid #00ff66; box-shadow:0 0 7px #00ff6699; }
.status-offline { background:#dc2438; border:1px solid #ff3b4f; box-shadow:0 0 7px #ff3b4f99; }
.status-pendente { background:#d89c12; border:1px solid #eac255; }
.card-clicavel { cursor:pointer; transition:transform .2s ease; }
.card-clicavel:hover { transform:translateY(-2px); }
.tabela-rolagem-vertical { max-height:720px; overflow-y:auto; }
.tabela-rolagem-vertical thead th { position:sticky; top:0; z-index:1; white-space:nowrap; }
.table td { vertical-align:middle; }
.atualizacao { font-size:.83rem; color:#e7eff8; }
.badge-modelo { background:#e9eef5; color:#0d3b66; font-weight:600; font-size:.78rem; }
.logo-disp { width:70px; height:22px; object-fit:contain; object-position:center; vertical-align:middle; margin-left:0; margin-right:6px; filter:brightness(1.4) drop-shadow(0 0 4px #42e3a055); }
/* Coluna Modelo: selos do mesmo tamanho, texto centralizado */
#tabela-disp td:nth-child(5), .table thead th:nth-child(5) { text-align:center; white-space:nowrap; }
#tabela-disp td:nth-child(5) .badge-modelo { display:inline-block; width:96px; text-align:center; font-size:.72rem; vertical-align:middle; }
.firmware { font-family:SFMono-Regular,Consolas,monospace; font-size:.85rem; }

</style>
</head>
<body class="bg-light">
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="main-content-wrapper p-3"><div class="container-fluid p-0">
<?php if ($mensagem): ?><div class="alert alert-success"><?= disp_e($mensagem) ?></div><?php endif; ?>
<?php if ($erro): ?><div class="alert alert-danger"><?= disp_e($erro) ?></div><?php endif; ?>
<div class="row mb-4">
  <div class="col-md-3 mb-3"><div class="card shadow-sm border-left border-primary h-100 card-clicavel" data-card-status=""><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">Total cadastrados</h6><h2 class="font-weight-bold text-primary mb-0" id="kpi-total"><?= $resumo['total'] ?></h2><span class="text-muted small">Controladores faciais</span></div><i class="fas fa-fingerprint fa-3x text-muted" style="opacity:.3"></i></div></div></div>
  <div class="col-md-3 mb-3"><div class="card shadow-sm border-left border-success h-100 card-clicavel" data-card-status="ONLINE"><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">Online</h6><h2 class="font-weight-bold text-success mb-0" id="kpi-online"><?= $resumo['ONLINE'] ?></h2><span class="text-muted small">Respondendo ao ping</span></div><i class="fas fa-check-circle fa-3x text-success"></i></div></div></div>
  <div class="col-md-3 mb-3"><div class="card shadow-sm border-left border-danger h-100 card-clicavel" data-card-status="OFFLINE"><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">Offline</h6><h2 class="font-weight-bold text-danger mb-0" id="kpi-offline"><?= $resumo['OFFLINE'] ?></h2><span class="text-muted small">Sem resposta ao ping</span></div><i class="fas fa-exclamation-triangle fa-3x text-danger"></i></div></div></div>
  <div class="col-md-3 mb-3"><div class="card shadow-sm border-left border-warning h-100 card-clicavel" data-card-status="PENDENTE"><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">Pendente</h6><h2 class="font-weight-bold text-warning mb-0" id="kpi-pendente"><?= $resumo['PENDENTE'] ?></h2><span class="text-muted small">Ainda não verificados</span></div><i class="fas fa-clock fa-3x text-warning"></i></div></div></div>
</div>
<div class="card shadow-sm mb-5">
  <div class="card-header card-header-custom d-flex flex-wrap justify-content-between align-items-center" style="gap:10px">
    <div><h5 class="mb-1"><i class="fas fa-fingerprint mr-2"></i>Monitoramento de Dispositivos</h5><div class="atualizacao"><i class="fas fa-sync-alt mr-1"></i><span id="contador">Atualiza em 15 segundos</span> <span id="erro-atualizacao" class="text-warning ml-2" role="status"></span></div></div>
    <div class="d-flex flex-wrap align-items-end" style="gap:8px">
      <div><label class="text-white mb-0 font-weight-bold small" for="filtro-setor">SETOR</label><select id="filtro-setor" class="form-control form-control-sm" style="min-width:145px"><option value="">Todos os setores</option></select></div>
      <div><label class="text-white mb-0 font-weight-bold small" for="filtro-modelo">MODELO</label><select id="filtro-modelo" class="form-control form-control-sm" style="min-width:140px"><option value="">Todos os modelos</option></select></div>
      <div><label class="text-white mb-0 font-weight-bold small" for="filtro-status">STATUS</label><select id="filtro-status" class="form-control form-control-sm" style="min-width:140px"><option value="">Todos</option><option>ONLINE</option><option>OFFLINE</option><option>PENDENTE</option></select></div>
      <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#modalNovoDisp"><i class="fas fa-plus mr-1"></i>Adicionar Dispositivo</button>
    </div>
  </div>
  <div class="card-body p-0"><div class="table-responsive tabela-rolagem-vertical">
    <table class="table table-hover table-striped mb-0"><thead class="thead-light"><tr><th>ID</th><th>Setor</th><th>Dispositivo</th><th>IP</th><th>Modelo</th><th>Firmware</th><th>Status</th><th>Última verificação</th><th class="text-center">Ações</th></tr></thead><tbody id="tabela-disp"></tbody></table>
  </div></div>
  <div class="card-footer small text-muted"><span id="quantidade-filtrada"></span> · Os estados são atualizados pelo robô Python. A página somente consulta os resultados a cada 15 segundos.</div>
</div>
</div></div>
<?php foreach (['novo'=>'Cadastrar Dispositivo', 'editar'=>'Editar Dispositivo'] as $tipo=>$titulo): $edit = $tipo === 'editar'; ?>
<div class="modal fade" id="<?= $edit ? 'modalEditarDisp' : 'modalNovoDisp' ?>" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><div class="modal-header <?= $edit ? 'bg-primary' : 'bg-success' ?> text-white"><h5 class="modal-title"><?= $titulo ?></h5><button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button></div>
<form method="POST" action="<?= $edit ? 'editar_dispositivo.php' : 'actions/salvar/salvar_dispositivo.php' ?>"><input type="hidden" name="csrf" value="<?= disp_e($_SESSION['disp_csrf']) ?>"><input type="hidden" name="acao" value="<?= $edit ? 'editar' : 'adicionar' ?>"><?php if ($edit): ?><input type="hidden" name="id" id="editar-id"><?php endif; ?>
<div class="modal-body">
  <div class="form-group"><label for="<?= $tipo ?>-ip">Endereço IP</label><input required class="form-control" name="ip" id="<?= $tipo ?>-ip" placeholder="192.0.2.50"></div>
  <div class="form-group"><label for="<?= $tipo ?>-equipamento">Nome do dispositivo</label><input required maxlength="100" class="form-control" name="equipamento" id="<?= $tipo ?>-equipamento" placeholder="Ex.: Recepcao Entrada"></div>
  <div class="form-group"><label for="<?= $tipo ?>-setor">Setor</label><input required maxlength="100" class="form-control" name="setor" id="<?= $tipo ?>-setor" placeholder="Ex.: Recepcao"></div>
  <div class="form-row">
    <div class="form-group col-md-6"><label for="<?= $tipo ?>-modelo">Modelo</label><input maxlength="50" class="form-control" name="modelo" id="<?= $tipo ?>-modelo" placeholder="CTRL-100"></div>
    <div class="form-group col-md-6"><label for="<?= $tipo ?>-firmware">Firmware</label><input maxlength="30" class="form-control" name="firmware" id="<?= $tipo ?>-firmware" placeholder="R.2026.7.16"></div>
  </div>
  <div class="small text-muted">O status é definido automaticamente pelo robô Python. Dispositivos novos começam como PENDENTE.</div>
</div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button><button type="submit" class="btn <?= $edit ? 'btn-primary' : 'btn-success' ?>"><?= $edit ? 'Salvar alterações' : 'Cadastrar' ?></button></div>
</form></div></div></div>
<?php endforeach; ?>
<form id="form-excluir" method="POST" action="actions/excluir/excluir_dispositivo.php" class="d-none"><input type="hidden" name="csrf" value="<?= disp_e($_SESSION['disp_csrf']) ?>"><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" id="excluir-id"></form>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
'use strict';
let dados = <?= json_encode($dispositivos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
let segundos = 15;
let carregando = false;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const textoData = s => s ? esc(s) : '<span class="text-muted">Nunca</span>';
const vazio = '<span class="text-muted">—</span>';

function preencherFiltro(seletor, campo, rotuloTodos) {
  const atual = $(seletor).val() || '';
  const valores = [...new Set(dados.map(x => String(x[campo] || '')).filter(Boolean))].sort((a,b)=>a.localeCompare(b,'pt-BR'));
  $(seletor).empty().append(new Option(rotuloTodos,''));
  valores.forEach(v => $(seletor).append(new Option(v,v)));
  $(seletor).val(valores.includes(atual) ? atual : '');
}

function desenhar() {
  preencherFiltro('#filtro-setor', 'setor', 'Todos os setores');
  preencherFiltro('#filtro-modelo', 'modelo', 'Todos os modelos');
  const status = $('#filtro-status').val();
  const setor = $('#filtro-setor').val();
  const modelo = $('#filtro-modelo').val();
  const visiveis = dados.filter(x => (!status || x.status === status) && (!setor || x.setor === setor) && (!modelo || x.modelo === modelo));
  const corpo = $('#tabela-disp').empty();
  if (!visiveis.length) corpo.append('<tr><td colspan="9" class="text-center text-muted py-4">Nenhum dispositivo encontrado.</td></tr>');
  visiveis.forEach(x => {
    const st = ['ONLINE','OFFLINE','PENDENTE'].includes(x.status) ? x.status : 'PENDENTE';
    const cls = 'status-' + st.toLowerCase();
    const tr = $('<tr>');
    tr.append(
      '<td>'+esc(x.id)+'</td>'+
      '<td class="font-weight-bold">'+esc(x.setor)+'</td>'+
      '<td>'+esc(x.equipamento)+'</td>'+
      '<td class="font-weight-bold text-info">'+esc(x.ip)+'</td>'+
      '<td class="text-nowrap">'+(x.modelo ? '<span class="badge badge-modelo px-2 py-1">'+esc(x.modelo)+'</span>' : vazio)+'</td>'+
      '<td class="firmware">'+(x.firmware ? esc(x.firmware) : vazio)+'</td>'+
      '<td><span class="badge px-3 py-2 '+cls+'">'+esc(st)+'</span></td>'+
      '<td>'+textoData(x.ultima_verificacao)+'</td>'
    );
    const celula = $('<td class="text-center text-nowrap">');
    $('<button type="button" class="btn btn-primary btn-sm mx-1" title="Editar"><i class="fas fa-edit"></i></button>').on('click', () => {
      $('#editar-id').val(x.id); $('#editar-ip').val(x.ip); $('#editar-equipamento').val(x.equipamento); $('#editar-setor').val(x.setor);
      $('#editar-modelo').val(x.modelo || ''); $('#editar-firmware').val(x.firmware || '');
      $('#modalEditarDisp').modal('show');
    }).appendTo(celula);
    $('<button type="button" class="btn btn-danger btn-sm mx-1" title="Excluir"><i class="fas fa-trash"></i></button>').on('click', () => {
      if (confirm('Excluir o dispositivo ' + x.equipamento + ' (' + x.ip + ')? Essa ação remove o cadastro.')) { $('#excluir-id').val(x.id); $('#form-excluir').trigger('submit'); }
    }).appendTo(celula);
    tr.append(celula); corpo.append(tr);
  });
  $('#quantidade-filtrada').text('Exibindo '+visiveis.length+' de '+dados.length+' dispositivos');
  $('#kpi-total').text(dados.length);
  ['ONLINE','OFFLINE','PENDENTE'].forEach(st => $('#kpi-'+st.toLowerCase()).text(dados.filter(x => x.status === st).length));
}
async function atualizar() {
  if (carregando) return;
  carregando = true;
  try {
    const resposta = await fetch(window.location.pathname + '?ajax=status', {credentials:'same-origin', cache:'no-store'});
    if (!resposta.ok) throw new Error('HTTP '+resposta.status);
    const json = await resposta.json();
    if (!json.ok || !Array.isArray(json.dados)) throw new Error('Resposta inválida');
    dados = json.dados; desenhar(); $('#erro-atualizacao').text('');
  } catch (err) { $('#erro-atualizacao').text('Falha ao atualizar. Nova tentativa em 15s.'); }
  finally { segundos=15; carregando=false; $('#contador').text('Atualiza em '+segundos+' segundos'); }
}
$('#filtro-status,#filtro-setor,#filtro-modelo').on('change', desenhar);
$('.card-clicavel').on('click', function () { $('#filtro-status').val($(this).attr('data-card-status')).trigger('change'); });
setInterval(() => { if (carregando) return; segundos--; if (segundos <= 0) atualizar(); else $('#contador').text('Atualiza em '+segundos+' segundos'); }, 1000);
desenhar();
})();
</script>
</body></html>