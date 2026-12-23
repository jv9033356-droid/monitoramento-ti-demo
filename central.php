<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Monitoramento TI | Central</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
/* =========================================================
   CENTRAL DE MONITORAMENTO — tema escuro (igual aos dashboards)
   ========================================================= */

html, body { min-height:100%; }
body {
  background:radial-gradient(ellipse at 10% 0%, #1b3a5c 0%, transparent 45%), #0b1625 fixed;
  overflow-x:hidden;
}
.central-area { padding:18px 20px; min-width:0; }

/* ---------- Cabeçalho ---------- */
.central-heading { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:15px; margin-bottom:15px; }
.central-heading h1 { font-size:1.25rem; margin:0; font-weight:700; color:#eaf3ff; }
.central-heading p { font-size:.86rem; color:#93a9c2; margin:3px 0 0; }

/* ---------- Cards dos módulos (vidro + cor por módulo + anel de saúde) ---------- */
.central-nav { display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)); gap:12px; margin-bottom:16px; }

.central-tile[data-modulo="coletores"]    { --cor:#62a8ff; }
.central-tile[data-modulo="aps"]          { --cor:#38d9e8; }
.central-tile[data-modulo="impressoras"]  { --cor:#b18cff; }
.central-tile[data-modulo="dispositivos"] { --cor:#42e3a0; }
.central-tile[data-modulo="ramais"]       { --cor:#ffb454; }

.central-tile {
  position:relative; overflow:hidden;
  min-width:0; min-height:83px;
  display:flex; flex-direction:column; align-items:stretch; gap:10px;
  text-align:left; padding:14px 16px;
  background:linear-gradient(160deg, #ffffff0f, #ffffff05);
  backdrop-filter:blur(6px);
  border:1px solid #ffffff1f; border-top:3px solid var(--cor); border-radius:14px;
  color:#e6eef8; box-shadow:0 6px 18px #0006;
  cursor:pointer; transition:border-color .15s, box-shadow .15s, background .15s;
}
.central-tile::before { content:""; position:absolute; inset:0; background:radial-gradient(ellipse at 100% 0%, color-mix(in srgb, var(--cor) 16%, transparent), transparent 65%); pointer-events:none; }
.central-tile > * { position:relative; }
.central-tile:hover { border-color:#ffffff40; border-top-color:var(--cor); }
.central-tile:focus-visible { outline:3px solid #96caff; outline-offset:2px; }
.central-tile.is-active {
  background:linear-gradient(160deg, color-mix(in srgb, var(--cor) 22%, #12304f), #12253b);
  border-color:var(--cor);
  box-shadow:0 0 0 1px var(--cor), 0 0 24px color-mix(in srgb, var(--cor) 35%, transparent);
}

.central-tile .tile-top { display:flex; align-items:center; gap:12px; min-width:0; }
.central-tile .tile-icon {
  width:46px; height:46px; border-radius:50%; flex-shrink:0;
  display:flex; justify-content:center; align-items:center; font-size:1.3rem; color:#fff;
  background:linear-gradient(135deg, color-mix(in srgb, var(--cor) 55%, #0b1625), color-mix(in srgb, var(--cor) 22%, #0b1625));
  box-shadow:0 0 14px color-mix(in srgb, var(--cor) 35%, transparent);
}
.central-tile.ok .tile-icon    { box-shadow:0 0 0 2px #42e3a0aa, 0 0 14px #42e3a055; } /* anel verde: tudo online */
.central-tile.falha .tile-icon { box-shadow:0 0 0 2px #ff737eaa, 0 0 14px #ff737e66; } /* anel vermelho: tem offline */
.central-tile.is-active .tile-icon { background:var(--cor); color:#0b1625; }
.central-tile strong { display:block; font-size:1rem; line-height:1.25; }
.central-tile small { display:block; margin-top:3px; color:#93a9c2; font-size:.79rem; }

/* Resumo: total / online / offline */
.central-tile .tile-stats { display:flex; gap:10px; border-top:1px dashed #ffffff22; padding-top:10px; font-size:1.1rem; font-weight:700; font-variant-numeric:tabular-nums; }
.central-tile.is-active .tile-stats { border-top-color:#ffffff33; }
.central-tile .tile-stats span { flex:1; text-align:center; border-radius:20px; padding:8px 0; }
.central-tile .st-total { background:#0b1625aa; color:#fff; box-shadow:inset 0 0 0 1.5px var(--cor), 0 0 10px color-mix(in srgb, var(--cor) 40%, transparent); }
.central-tile .st-on { background:#0b1625aa; color:#5dffb6; box-shadow:inset 0 0 0 1.5px #3dffa0, 0 0 10px #3dffa055; text-shadow:0 0 6px #3dffa088; }
.central-tile .st-off { background:#0b1625aa; color:#ff7b88; box-shadow:inset 0 0 0 1.5px #ff5a6a, 0 0 10px #ff5a6a55; text-shadow:0 0 6px #ff5a6a88; }
.central-tile .st-off.zero { background:#ffffff0d; color:#7d90a6; box-shadow:inset 0 0 0 1px #ffffff1f; text-shadow:none; }

/* ---------- Painel com a página do módulo ---------- */
.central-panel { background:#0f1c2c; border:1px solid #26405a; border-radius:9px; overflow:hidden; box-shadow:0 8px 24px #0005; }
.central-panel-bar { background:#0a2440; color:#fff; padding:12px 16px; display:flex; justify-content:space-between; gap:10px; align-items:center; border-bottom:1px solid #26405a; }
.central-panel-bar h2 { margin:0; font-size:1rem; font-weight:700; }
.central-panel-bar .hint { font-size:.76rem; opacity:.8; }
.central-frame { display:block; width:100%; border:0; height:780px; min-height:560px; background:#0f1c2c; opacity:0; transition:none; }
.central-frame.pronto { opacity:1; transition:opacity .18s ease; } /* evita o "flash" do visual antigo */

/* ---------- Telas menores ---------- */
@media (max-width:1100px) {
  .central-nav { grid-template-columns:repeat(3, minmax(0, 1fr)); }
}
@media (max-width:700px) {
  .central-area { padding:12px; }
  .central-nav { grid-template-columns:repeat(2, minmax(0, 1fr)); gap:7px; }
  .central-tile { min-height:76px; text-align:center; }
  .central-tile .tile-top { flex-direction:column; gap:6px; }
  .central-tile .tile-icon { font-size:1rem; }
  .central-tile strong { font-size:.79rem; }
  .central-tile small { display:none; }
  .central-frame { height:720px; min-height:480px; }
}
</style>

</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<main class="main-content-wrapper central-area">
  <div class="central-heading">
    <div>
      <h1><i class="fas fa-chart-line mr-2"></i>Central de Monitoramento</h1>
      <p>Acompanhe seus equipamentos em um único lugar.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center">
      <a href="dashboard/dashboard_monitoramento.php" class="btn btn-primary btn-sm mr-2">
        <i class="fas fa-chart-line mr-2"></i> Dashboard de disponibilidade
      </a>
      <a href="relatorio/relatorio_monitoramento.php" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm">
        <i class="fas fa-file-pdf mr-2"></i> Gerar Relatório PDF
      </a>
    </div>
  </div>
  <nav class="central-nav" aria-label="Selecionar equipamento">
    <button type="button" class="central-tile" data-modulo="coletores" aria-pressed="false">
      <div class="tile-top"><span class="tile-icon"><i class="fas fa-barcode"></i></span><span><strong>Coletores</strong><small>Dispositivos de coleta</small></span></div>
      <div class="tile-stats"><span class="st-total" title="Total monitorados">—</span><span class="st-on" title="Online">● —</span><span class="st-off" title="Offline">● —</span></div>
    </button>
    <button type="button" class="central-tile" data-modulo="aps" aria-pressed="false">
      <div class="tile-top"><span class="tile-icon"><i class="fas fa-wifi"></i></span><span><strong>APs</strong><small>Pontos de acesso</small></span></div>
      <div class="tile-stats"><span class="st-total" title="Total monitorados">—</span><span class="st-on" title="Online">● —</span><span class="st-off" title="Offline">● —</span></div>
    </button>
    <button type="button" class="central-tile" data-modulo="impressoras" aria-pressed="false">
      <div class="tile-top"><span class="tile-icon"><i class="fas fa-print"></i></span><span><strong>Impressoras</strong><small>Impressoras Zebra</small></span></div>
      <div class="tile-stats"><span class="st-total" title="Total monitorados">—</span><span class="st-on" title="Online">● —</span><span class="st-off" title="Offline">● —</span></div>
    </button>
    <button type="button" class="central-tile" data-modulo="dispositivos" aria-pressed="false">
      <div class="tile-top"><span class="tile-icon"><i class="fas fa-fingerprint"></i></span><span><strong>Dispositivos</strong><small>Controladores de acesso</small></span></div>
      <div class="tile-stats"><span class="st-total" title="Total monitorados">—</span><span class="st-on" title="Online">● —</span><span class="st-off" title="Offline">● —</span></div>
    </button>
    <button type="button" class="central-tile" data-modulo="ramais" aria-pressed="false">
      <div class="tile-top"><span class="tile-icon"><i class="fas fa-phone-alt"></i></span><span><strong>Ramais</strong><small>Telefones do PABX</small></span></div>
      <div class="tile-stats"><span class="st-total" title="Total monitorados">—</span><span class="st-on" title="Online">● —</span><span class="st-off" title="Offline">● —</span></div>
    </button>
  </nav>
  <section class="central-panel" aria-label="Painel de equipamentos">
    <div class="central-panel-bar"><h2 id="painel-titulo">Central de Impressoras Zebra</h2><span class="hint" id="painel-info">Carregando...</span></div>
    <iframe id="painel-frame" class="central-frame" title="Central de Impressoras Zebra" src="impressora.php" loading="eager"></iframe>
  </section>
</main>
<script>
(() => {
  'use strict';
  const modulos = {
    coletores: { url:'coletores.php', titulo:'Central de Coletores' },
    aps: { url:"aps.php", titulo:'Central de APs' },
    impressoras: { url:'impressora.php', titulo:'Central de Impressoras Zebra' },
    dispositivos: { url:'dispositivos.php', titulo:'Central de Dispositivos' },
    ramais: { url:'ramais.php', titulo:'Central de Ramais' }
  };
  const frame = document.getElementById('painel-frame');
  const info = document.getElementById('painel-info');
  const titulo = document.getElementById('painel-titulo');
  function escolher(chave) {
    const m = modulos[chave];
    if (!m) return;
    document.querySelectorAll('.central-tile').forEach(btn => {
      const ativo = btn.dataset.modulo === chave;
      btn.classList.toggle('is-active', ativo);
      btn.setAttribute('aria-pressed', ativo ? 'true' : 'false');
    });
    titulo.textContent = m.titulo;
    frame.title = m.titulo;
    if (frame.getAttribute('src') !== m.url) {
      info.textContent = 'Carregando...';
      frame.classList.remove('pronto');
      frame.style.height = '780px';
      frame.setAttribute('src', m.url);
    }
  }
  let observer = null;
  let ajustando = false;

  function ajustarAltura() {
    try {
      const doc = frame.contentDocument;
      if (!doc || !doc.body || ajustando) return;
      ajustando = true;
      // Mede só o conteúdo da página (o <html> sempre ocupa a altura do próprio painel,
      // e somar a folga em cima dele fazia o painel crescer sem parar).
      const altura = doc.body.scrollHeight;
      const novaAltura = Math.max(560, Math.ceil(altura) + 24) + 'px';
      if (frame.style.height !== novaAltura) frame.style.height = novaAltura;
    } catch (_) { /* Mantem o painel utilizavel. */ }
    finally { ajustando = false; }
  }

  // Forca o layout interno a ocupar toda a area, mesmo que scripts do
  // sidebar reescrevam o recuo apos o carregamento do documento.
  function ajustarLarguraInterna() {
    try {
      const doc = frame.contentDocument;
      if (!doc || !doc.body) return;
      const principal = doc.querySelector('.main-content-wrapper') ||
                        doc.querySelector('.main-content') ||
                        doc.querySelector('#main-content');
      if (!principal) return;
      const zerar = (el, props) => {
        if (!el) return;
        for (const [prop, value] of Object.entries(props)) {
          if (el.style.getPropertyValue(prop) !== value ||
              el.style.getPropertyPriority(prop) !== 'important') {
            el.style.setProperty(prop, value, 'important');
          }
        }
      };
      const dimensoes = {
        'position':'relative', 'left':'0px', 'right':'auto',
        'transform':'none', 'float':'none', 'margin-left':'0px',
        'margin-right':'0px', 'width':'100%', 'max-width':'100%',
        'min-width':'0px', 'box-sizing':'border-box',
        'padding-left':'12px', 'padding-right':'12px'
      };
      zerar(doc.documentElement, {'--sidebar-width':'0px', '--sidebar-offset':'0px',
        'margin-left':'0px', 'padding-left':'0px', 'overflow-x':'hidden'});
      zerar(doc.body, {'margin-left':'0px', 'padding-left':'0px',
        'width':'100%', 'max-width':'100%', 'overflow-x':'hidden'});
      zerar(principal, dimensoes);
      // Alguns modulos colocam um recuo tambem no container interno.
      const container = principal.querySelector('.container-fluid');
      zerar(container, {'margin-left':'0px', 'margin-right':'0px',
        'padding-left':'0px', 'padding-right':'0px',
        'width':'100%', 'max-width':'100%', 'min-width':'0px',
        'transform':'none', 'left':'0px', 'box-sizing':'border-box'});
      ajustarAltura();
    } catch (_) { /* Sem acesso cross-origin, mantem a visualizacao. */ }
  }

  frame.addEventListener('load', () => {
    try {
      if (observer) { observer.disconnect(); observer = null; }
      const doc = frame.contentDocument;
      if (!doc || !doc.head || !doc.body) throw new Error('Documento indisponivel');
      let style = doc.getElementById('central-embed-style');
      if (!style) {
        style = doc.createElement('style');
        style.id = 'central-embed-style';
        style.textContent = `
          #sidebar, .sidebar, .sidebar-wrapper, .sidebar-container,
          .sidebar-overlay, .sidebar-toggle, .mobile-sidebar-toggle,
          aside.sidebar, #sidebarToggle, #sidebarCollapse { display:none!important; }
          html, body { margin:0!important; padding:0!important;
            width:100%!important; min-width:0!important;
            overflow-x:hidden!important; height:auto!important; min-height:0!important; }
          .main-content-wrapper, .main-content, .content-wrapper, #main-content {
            margin-left:0!important; left:0!important; transform:none!important;
            width:100%!important; max-width:100%!important;
            min-width:0!important; box-sizing:border-box!important; }
          .table-responsive { max-width:100%!important; overflow-x:auto!important; }
          .tabela-rolagem-vertical { max-height:650px!important; overflow-y:auto!important; overflow-x:auto!important; }
          .tabela-rolagem-vertical thead th { position:sticky!important; top:0; z-index:2; }
          body, body.bg-light { background:#0f1c2c !important; color:#e6eef8; }
          .card { background:linear-gradient(145deg,#16273a,#101b2a 75%) !important; border-color:#26405a !important; color:#e6eef8; box-shadow:0 6px 18px #0005 !important; }
          .card.border-left { border-width:3px 1px 1px 1px !important; border-left-color:#26405a !important; border-right-color:#26405a !important; border-bottom-color:#26405a !important; }
          .card.border-primary { border-top-color:#62c8ff !important; }
          .card.border-success { border-top-color:#42e3a0 !important; }
          .card.border-danger { border-top-color:#ff737e !important; }
          .card.border-warning { border-top-color:#ffcb66 !important; }
          .card.border-info, .card.border-secondary { border-top-color:#7fc4f5 !important; }
          .text-muted { color:#9fb3c8 !important; }
          .card-header-custom { background:#0a2440 !important; border-bottom:1px solid #26405a; }
          .table { color:#e6eef8; }
          .table td, .table th { border-color:#263a50 !important; }
          .thead-light th { background:#1b2a3d !important; color:#c6d7ea !important; }
          .table-striped tbody tr:nth-of-type(odd) { background:#ffffff06; }
          .table-hover tbody tr:hover { background:#1c3045; color:#fff; }
          .card-footer { background:#13233a !important; border-color:#263a50 !important; color:#9fb3c8; }
          .versao-detalhe, .badge-modelo, .tipo-device-coletor, .badge-tipo.tipo-IP { background:#1f3550 !important; color:#cfe3f7 !important; border-color:#2f4a66 !important; }
          .ramal-num { color:#8fd0ff !important; }
          .range-chip { background:#0b1625aa !important; border:1.5px solid #3d8fd6 !important; box-shadow:0 0 10px #3d8fd640, inset 0 0 0 1px #62c8ff22 !important; }
          .range-chip:hover { border-color:#62c8ff !important; box-shadow:0 0 16px #62c8ff66 !important; }
          .range-chip.ativo { background:#12304f !important; border-color:#62c8ff !important; box-shadow:0 0 0 1px #62c8ff, 0 0 22px #62c8ff66 !important; }
          .range-chip .range-num { color:#8fd0ff !important; text-shadow:0 0 10px #62c8ff88; }
          .range-chip .range-nome { color:#eaf3ff !important; }
          .range-chip small { color:#7d90a6 !important; }
          .range-chip small .text-success { color:#5dffb6 !important; text-shadow:0 0 6px #3dffa088; }
          .range-chip small .text-danger { color:#ff7b88 !important; text-shadow:0 0 6px #ff5a6a88; }
          .modal-content { background:#14243a; color:#e6eef8; border-color:#26405a; }
          .modal-footer, .modal-header { border-color:#26405a; }
          .card i.fa-3x.text-muted, .card i.fa-3x.text-secondary { color:#e6eef8 !important; opacity:.9 !important; }
          .card h2.text-primary { color:#62c8ff !important; }
          .card h2.text-success { color:#42e3a0 !important; }
          .card h2.text-danger { color:#ff737e !important; }
          .card h2.text-warning { color:#ffcb66 !important; }
          .card h2.text-info { color:#38d9e8 !important; }
          .card.border-primary { --acc:#62c8ff; }
          .card.border-success { --acc:#42e3a0; }
          .card.border-danger { --acc:#ff737e; }
          .card.border-warning { --acc:#ffcb66; }
          .card.border-info, .card.border-secondary { --acc:#38d9e8; }
          .card.border-left { background:radial-gradient(ellipse at 100% 0%, color-mix(in srgb, var(--acc) 14%, transparent), transparent 70%), linear-gradient(145deg,#16273a,#101b2a 75%) !important; }
        `;
        doc.head.appendChild(style);
      }
      ajustarLarguraInterna();
      // Reaplica apos os scripts de inicializacao do sidebar.
      requestAnimationFrame(ajustarLarguraInterna);
      if (typeof ResizeObserver !== 'undefined') {
        observer = new ResizeObserver(() => ajustarAltura());
        observer.observe(doc.body);
      }
      info.textContent = 'Painel carregado';
    } catch (_) { info.textContent = 'Verifique o painel'; }
    // Só mostra o painel depois que o tema já foi aplicado (evita o "flash" branco).
    requestAnimationFrame(() => frame.classList.add('pronto'));
  });
  // Nao altera os arquivos originais. Reforca a regra enquanto o painel estiver aberto.
  setInterval(ajustarLarguraInterna, 1000);
  window.addEventListener('resize', ajustarAltura);
  document.querySelectorAll('[data-modulo]').forEach(b => b.addEventListener('click', () => escolher(b.dataset.modulo)));

  // Resumo dos cards: total / online / offline de cada módulo (a cada 15s).
  async function atualizarResumo() {
    try {
      const r = await fetch('api/resumo_central.php', { cache: 'no-store' });
      if (!r.ok) throw new Error('HTTP ' + r.status);
      const j = await r.json();
      Object.entries(j.resumo || {}).forEach(([modulo, v]) => {
        const tile = document.querySelector('.central-tile[data-modulo="' + modulo + '"]');
        if (!tile) return;
        const total = tile.querySelector('.st-total');
        const on = tile.querySelector('.st-on');
        const off = tile.querySelector('.st-off');
        if (!v) { total.textContent = '—'; on.textContent = '● —'; off.textContent = '● —'; return; }
        total.textContent = v.total;
        on.textContent = '● ' + v.online;
        off.textContent = '● ' + v.offline;
        off.classList.toggle('zero', v.offline === 0);
        // Anel do ícone: verde = tudo online, vermelho = tem offline.
        tile.classList.toggle('falha', v.offline > 0);
        tile.classList.toggle('ok', v.offline === 0);
      });
    } catch (_) { /* Mantém os últimos números se a consulta falhar. */ }
  }
  atualizarResumo();
  setInterval(atualizarResumo, 15000);

  escolher(modulos[location.hash.slice(1)] ? location.hash.slice(1) : 'impressoras');
})();
</script>
</body>
</html>