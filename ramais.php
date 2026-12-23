<?php
/** Painel de Ramais (PABX) — mesmo padrão da página de Dispositivos.
 * Tabela: ramais
 * A atualização do status ONLINE/OFFLINE é responsabilidade do robô Python (monitor_ramais.py).
 * Só os ramais com tipo = 'IP' são pingados. EXTERNO, VIRTUAL, SOFTPHONE e LIVRE aparecem como "Sem IP".
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/config/conexao.php';
function ramal_e($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
if (empty($_SESSION['ramal_csrf'])) { $_SESSION['ramal_csrf'] = bin2hex(random_bytes(32)); }

function ramal_listar(PDO $pdo): array {
    return $pdo->query('SELECT id, ramal, ip, tipo, usuario, setor, status, ultima_verificacao FROM `ramais` ORDER BY CAST(ramal AS UNSIGNED), ramal')->fetchAll(PDO::FETCH_ASSOC);
}
// Estado exibido: ramais sem IP não entram em ONLINE/OFFLINE/PENDENTE.
function ramal_estado(array $r): string {
    if (($r['tipo'] ?? 'IP') !== 'IP') { return 'SEM IP'; }
    $s = strtoupper(trim((string)$r['status']));
    return in_array($s, ['ONLINE', 'OFFLINE', 'PENDENTE'], true) ? $s : 'PENDENTE';
}
function ramal_preparar(array $dados): array {
    foreach ($dados as &$d) { $d['estado'] = ramal_estado($d); }
    return $dados;
}
function ramal_resumo(array $dados): array {
    $r = ['total'=>count($dados), 'ONLINE'=>0, 'OFFLINE'=>0, 'PENDENTE'=>0, 'SEM IP'=>0];
    foreach ($dados as $d) { $r[$d['estado']]++; }
    return $r;
}

// Endpoint para atualização automática da lista sem recarregar a página.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['ajax'] ?? '') === 'status') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    try {
        $dados = ramal_preparar(ramal_listar($pdo));
        echo json_encode(['ok'=>true, 'dados'=>$dados, 'resumo'=>ramal_resumo($dados)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $ex) {
        http_response_code(500);
        echo json_encode(['ok'=>false, 'erro'=>'Não foi possível consultar os ramais.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$erro = $_SESSION['ramal_flash_erro'] ?? '';
$mensagem = $_SESSION['ramal_flash'] ?? '';
unset($_SESSION['ramal_flash_erro'], $_SESSION['ramal_flash']);

try { $ramais = ramal_preparar(ramal_listar($pdo)); }
catch (Throwable $ex) { http_response_code(500); die('Erro ao consultar ramais: ' . ramal_e($ex->getMessage())); }
$resumo = ramal_resumo($ramais);
$tipos = ['IP'=>'IP (telefone na rede)', 'EXTERNO'=>'Externo', 'VIRTUAL'=>'Virtual', 'SOFTPHONE'=>'Softphone', 'LIVRE'=>'Livre (sem uso)'];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Monitoramento TI - Ramais</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<style>
body { overflow-x:hidden; }
.card-header-custom { background:#0d3b66; color:white; }
.status-online,.status-offline,.status-pendente,.status-semip { color:#fff; font-weight:700; font-size:.8rem; min-width:91px; text-align:center; border-radius:5px; }
.status-online { background:#00b84a; border:1px solid #00ff66; box-shadow:0 0 7px #00ff6699; }
.status-offline { background:#dc2438; border:1px solid #ff3b4f; box-shadow:0 0 7px #ff3b4f99; }
.status-pendente { background:#d89c12; border:1px solid #eac255; }
.status-semip { background:#8a96a3; border:1px solid #a9b4bf; }
.card-clicavel { cursor:pointer; transition:transform .2s ease; }
.card-clicavel:hover { transform:translateY(-2px); }
.tabela-rolagem-vertical { max-height:720px; overflow-y:auto; }
.tabela-rolagem-vertical thead th { position:sticky; top:0; z-index:1; white-space:nowrap; }
.table td { vertical-align:middle; }
.atualizacao { font-size:.83rem; color:#e7eff8; }
.ramal-num { font-weight:800; color:#0d3b66; font-size:1rem; font-variant-numeric:tabular-nums; }
.badge-tipo { font-weight:600; font-size:.75rem; padding:4px 8px; }
.tipo-IP { background:#e9eef5; color:#0d3b66; }
.tipo-EXTERNO { background:#fff3cd; color:#856404; }
.tipo-VIRTUAL { background:#e8e3f7; color:#4b3a8c; }
.tipo-SOFTPHONE { background:#d9f2f7; color:#0c6375; }
.tipo-LIVRE { background:#eceff1; color:#6c757d; }
</style>
</head>
<body class="bg-light">
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="main-content-wrapper p-3"><div class="container-fluid p-0">
<?php if ($mensagem): ?><div class="alert alert-success"><?= ramal_e($mensagem) ?></div><?php endif; ?>
<?php if ($erro): ?><div class="alert alert-danger"><?= ramal_e($erro) ?></div><?php endif; ?>
<div class="row mb-4">
  <div class="col-md mb-3"><div class="card shadow-sm border-left border-primary h-100 card-clicavel" data-card-status=""><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">Total de ramais</h6><h2 class="font-weight-bold text-primary mb-0" id="kpi-total"><?= $resumo['total'] ?></h2><span class="text-muted small">Cadastrados no PABX</span></div><i class="fas fa-phone-alt fa-3x text-muted" style="opacity:.3"></i></div></div></div>
  <div class="col-md mb-3"><div class="card shadow-sm border-left border-success h-100 card-clicavel" data-card-status="ONLINE"><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">Online</h6><h2 class="font-weight-bold text-success mb-0" id="kpi-online"><?= $resumo['ONLINE'] ?></h2><span class="text-muted small">Respondendo ao ping</span></div><i class="fas fa-check-circle fa-3x text-success"></i></div></div></div>
  <div class="col-md mb-3"><div class="card shadow-sm border-left border-danger h-100 card-clicavel" data-card-status="OFFLINE"><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">Offline</h6><h2 class="font-weight-bold text-danger mb-0" id="kpi-offline"><?= $resumo['OFFLINE'] ?></h2><span class="text-muted small">Sem resposta ao ping</span></div><i class="fas fa-exclamation-triangle fa-3x text-danger"></i></div></div></div>
  <div class="col-md mb-3"><div class="card shadow-sm border-left border-warning h-100 card-clicavel" data-card-status="PENDENTE"><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">Pendente</h6><h2 class="font-weight-bold text-warning mb-0" id="kpi-pendente"><?= $resumo['PENDENTE'] ?></h2><span class="text-muted small">Ainda não verificados</span></div><i class="fas fa-clock fa-3x text-warning"></i></div></div></div>
  <div class="col-md mb-3"><div class="card shadow-sm border-left border-secondary h-100 card-clicavel" data-card-status="SEM IP"><div class="card-body d-flex justify-content-between align-items-center"><div><h6 class="text-muted text-uppercase small font-weight-bold">Sem IP / Livres</h6><h2 class="font-weight-bold text-secondary mb-0" id="kpi-semip"><?= $resumo['SEM IP'] ?></h2><span class="text-muted small">Não são pingados</span></div><i class="fas fa-phone-slash fa-3x text-secondary" style="opacity:.5"></i></div></div></div>
</div>
<div class="card shadow-sm mb-5">
  <div class="card-header card-header-custom d-flex flex-wrap justify-content-between align-items-center" style="gap:10px">
    <div><h5 class="mb-1"><i class="fas fa-phone-alt mr-2"></i>Monitoramento de Ramais</h5><div class="atualizacao"><i class="fas fa-sync-alt mr-1"></i><span id="contador">Atualiza em 15 segundos</span> <span id="erro-atualizacao" class="text-warning ml-2" role="status"></span></div></div>
    <div class="d-flex flex-wrap align-items-end" style="gap:8px">
      <div><label class="text-white mb-0 font-weight-bold small" for="filtro-pesquisa">PESQUISAR</label><input type="search" id="filtro-pesquisa" class="form-control form-control-sm" placeholder="Ramal, usuário ou IP..." autocomplete="off" style="width:170px"></div>
      <div><label class="text-white mb-0 font-weight-bold small" for="filtro-setor">SETOR</label><select id="filtro-setor" class="form-control form-control-sm" style="min-width:145px"><option value="">Todos os setores</option></select></div>
      <div><label class="text-white mb-0 font-weight-bold small" for="filtro-tipo">TIPO</label><select id="filtro-tipo" class="form-control form-control-sm" style="min-width:120px"><option value="">Todos</option><?php foreach ($tipos as $v=>$l): ?><option value="<?= ramal_e($v) ?>"><?= ramal_e($v) ?></option><?php endforeach; ?></select></div>
      <div><label class="text-white mb-0 font-weight-bold small" for="filtro-status">STATUS</label><select id="filtro-status" class="form-control form-control-sm" style="min-width:130px"><option value="">Todos</option><option>ONLINE</option><option>OFFLINE</option><option>PENDENTE</option><option>SEM IP</option></select></div>
      <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#modalNovoRamal"><i class="fas fa-plus mr-1"></i>Adicionar Ramal</button>
    </div>
  </div>
  <div class="card-body p-0"><div class="table-responsive tabela-rolagem-vertical">
    <table class="table table-hover table-striped mb-0"><thead class="thead-light"><tr><th>Ramal</th><th>Usuário</th><th>Setor</th><th>IP</th><th>Tipo</th><th>Status</th><th>Última verificação</th><th class="text-center">Ações</th></tr></thead><tbody id="tabela-ramais"></tbody></table>
  </div></div>
  <div class="card-footer small text-muted"><span id="quantidade-filtrada"></span> · Os estados são atualizados pelo robô Python. A página somente consulta os resultados a cada 15 segundos. Ramais sem IP (externo, virtual, softphone e livres) não são pingados.</div>
</div>
</div></div>
<?php foreach (['novo'=>'Cadastrar Ramal', 'editar'=>'Editar Ramal'] as $form=>$titulo): $edit = $form === 'editar'; ?>
<div class="modal fade" id="<?= $edit ? 'modalEditarRamal' : 'modalNovoRamal' ?>" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><div class="modal-header <?= $edit ? 'bg-primary' : 'bg-success' ?> text-white"><h5 class="modal-title"><?= $titulo ?></h5><button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button></div>
<form method="POST" class="form-ramal" action="<?= $edit ? 'editar_ramal.php' : 'actions/salvar/salvar_ramal.php' ?>"><input type="hidden" name="csrf" value="<?= ramal_e($_SESSION['ramal_csrf']) ?>"><?php if ($edit): ?><input type="hidden" name="id" id="editar-id"><?php endif; ?>
<div class="modal-body">
  <div class="form-row">
    <div class="form-group col-md-5"><label for="<?= $form ?>-ramal">Ramal</label><input required maxlength="10" pattern="[0-9]{1,10}" title="Somente números" class="form-control" name="ramal" id="<?= $form ?>-ramal" placeholder="9606"></div>
    <div class="form-group col-md-7"><label for="<?= $form ?>-tipo">Tipo</label><select class="form-control campo-tipo" name="tipo" id="<?= $form ?>-tipo"><?php foreach ($tipos as $v=>$l): ?><option value="<?= ramal_e($v) ?>"><?= ramal_e($l) ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="form-group grupo-ip"><label for="<?= $form ?>-ip">Endereço IP</label><input class="form-control campo-ip" name="ip" id="<?= $form ?>-ip" placeholder="192.0.2.50"></div>
  <div class="form-group"><label for="<?= $form ?>-usuario">Usuário</label><input maxlength="100" class="form-control" name="usuario" id="<?= $form ?>-usuario" placeholder="Ex.: Maria Silva"></div>
  <div class="form-group"><label for="<?= $form ?>-setor">Setor</label><input maxlength="100" class="form-control" name="setor" id="<?= $form ?>-setor" placeholder="Ex.: Financeiro"></div>
  <div class="small text-muted">O status é definido automaticamente pelo robô Python. Só ramais do tipo IP são pingados; os novos começam como PENDENTE.</div>
</div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button><button type="submit" class="btn <?= $edit ? 'btn-primary' : 'btn-success' ?>"><?= $edit ? 'Salvar alterações' : 'Cadastrar' ?></button></div>
</form></div></div></div>
<?php endforeach; ?>
<form id="form-excluir" method="POST" action="actions/excluir/excluir_ramal.php" class="d-none"><input type="hidden" name="csrf" value="<?= ramal_e($_SESSION['ramal_csrf']) ?>"><input type="hidden" name="id" id="excluir-id"></form>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
'use strict';
let dados = <?= json_encode($ramais, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
let segundos = 15;
let carregando = false;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const vazio = '<span class="text-muted">—</span>';
const classeStatus = { 'ONLINE':'status-online', 'OFFLINE':'status-offline', 'PENDENTE':'status-pendente', 'SEM IP':'status-semip' };

function preencherSetores() {
  const atual = $('#filtro-setor').val() || '';
  const setores = [...new Set(dados.map(x => String(x.setor || '')).filter(Boolean))].sort((a,b)=>a.localeCompare(b,'pt-BR'));
  $('#filtro-setor').empty().append(new Option('Todos os setores',''));
  setores.forEach(s => $('#filtro-setor').append(new Option(s,s)));
  $('#filtro-setor').val(setores.includes(atual) ? atual : '');
}

function desenhar() {
  preencherSetores();
  const pesquisa = ($('#filtro-pesquisa').val() || '').toLowerCase().trim();
  const setor = $('#filtro-setor').val();
  const tipo = $('#filtro-tipo').val();
  const status = $('#filtro-status').val();
  const visiveis = dados.filter(x =>
    (!setor || x.setor === setor) &&
    (!tipo || x.tipo === tipo) &&
    (!status || x.estado === status) &&
    (!pesquisa || [x.ramal, x.usuario, x.ip, x.setor].join(' ').toLowerCase().includes(pesquisa))
  );
  const corpo = $('#tabela-ramais').empty();
  if (!visiveis.length) corpo.append('<tr><td colspan="8" class="text-center text-muted py-4">Nenhum ramal encontrado.</td></tr>');
  visiveis.forEach(x => {
    const tr = $('<tr>');
    tr.append(
      '<td><span class="ramal-num">'+esc(x.ramal)+'</span></td>'+
      '<td>'+(x.usuario ? esc(x.usuario) : vazio)+'</td>'+
      '<td class="font-weight-bold">'+(x.setor ? esc(x.setor) : vazio)+'</td>'+
      '<td class="font-weight-bold text-info">'+(x.ip ? esc(x.ip) : vazio)+'</td>'+
      '<td><span class="badge badge-tipo tipo-'+esc(x.tipo)+'">'+esc(x.tipo)+'</span></td>'+
      '<td><span class="badge px-3 py-2 '+classeStatus[x.estado]+'">'+esc(x.estado)+'</span></td>'+
      '<td>'+(x.tipo !== 'IP' ? vazio : (x.ultima_verificacao ? esc(x.ultima_verificacao) : '<span class="text-muted">Nunca</span>'))+'</td>'
    );
    const celula = $('<td class="text-center text-nowrap">');
    $('<button type="button" class="btn btn-primary btn-sm mx-1" title="Editar"><i class="fas fa-edit"></i></button>').on('click', () => {
      $('#editar-id').val(x.id); $('#editar-ramal').val(x.ramal); $('#editar-tipo').val(x.tipo);
      $('#editar-ip').val(x.ip || ''); $('#editar-usuario').val(x.usuario || ''); $('#editar-setor').val(x.setor || '');
      ajustarCampoIp($('#editar-tipo'));
      $('#modalEditarRamal').modal('show');
    }).appendTo(celula);
    $('<button type="button" class="btn btn-danger btn-sm mx-1" title="Excluir"><i class="fas fa-trash"></i></button>').on('click', () => {
      if (confirm('Excluir o ramal ' + x.ramal + (x.usuario ? ' (' + x.usuario + ')' : '') + '? Essa ação remove o cadastro.')) { $('#excluir-id').val(x.id); $('#form-excluir').trigger('submit'); }
    }).appendTo(celula);
    tr.append(celula); corpo.append(tr);
  });
  $('#quantidade-filtrada').text('Exibindo '+visiveis.length+' de '+dados.length+' ramais');
  $('#kpi-total').text(dados.length);
  ['ONLINE','OFFLINE','PENDENTE'].forEach(st => $('#kpi-'+st.toLowerCase()).text(dados.filter(x => x.estado === st).length));
  $('#kpi-semip').text(dados.filter(x => x.estado === 'SEM IP').length);
}

// IP só é obrigatório quando o tipo é IP; nos outros tipos o campo some.
function ajustarCampoIp(select) {
  const form = $(select).closest('form');
  const ehIp = $(select).val() === 'IP';
  form.find('.grupo-ip').toggle(ehIp);
  form.find('.campo-ip').prop('required', ehIp);
  if (!ehIp) form.find('.campo-ip').val('');
}
$('.campo-tipo').on('change', function () { ajustarCampoIp(this); });
$('#modalNovoRamal').on('show.bs.modal', function () { ajustarCampoIp($('#novo-tipo')); });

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
$('#filtro-setor,#filtro-tipo,#filtro-status').on('change', desenhar);
$('#filtro-pesquisa').on('input', desenhar);
$('.card-clicavel').on('click', function () { $('#filtro-status').val($(this).attr('data-card-status')).trigger('change'); });
setInterval(() => { if (carregando) return; segundos--; if (segundos <= 0) atualizar(); else $('#contador').text('Atualiza em '+segundos+' segundos'); }, 1000);
desenhar();
})();
</script>
</body></html>