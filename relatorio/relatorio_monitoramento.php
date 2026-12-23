<?php
/**
 * Relatório consolidado de monitoramento TI.
 * Local: Monitoramento/relatorio/relatorio_monitoramento.php
 * Dependências: PDO já existente em ../config/conexao.php e papel_timbrado.svg
 * Emissão: imprimir / Salvar como PDF pelo navegador, sem biblioteca extra.
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once dirname(__DIR__) . '/config/conexao.php';
if (!isset($pdo) || !($pdo instanceof PDO)) { http_response_code(500); exit('Conexão PDO não disponível.'); }
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function norm_key($v): string {
    $v = mb_strtolower((string)$v, 'UTF-8');
    $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $v);
    return preg_replace('/[^a-z0-9]+/', '', $s === false ? $v : $s);
}
function pick_value(array $linha, array $nomes, string $padrao = '—'): string {
    $normalizados = [];
    foreach ($linha as $k => $v) { $normalizados[norm_key($k)] = $v; }
    foreach ($nomes as $nome) {
        $chave = norm_key($nome);
        if (array_key_exists($chave, $normalizados) && trim((string)($normalizados[$chave] ?? '')) !== '') {
            return (string)$normalizados[$chave];
        }
    }
    return $padrao;
}
function situation($s): string {
    $s = strtoupper(trim((string)$s));
    return in_array($s, ['ONLINE', 'OFFLINE', 'PENDENTE', 'DESATIVADO'], true) ? $s : 'INDEFINIDO';
}
function status_label(string $s): string { return '<span class="tag tag-' . strtolower(h($s)) . '">' . h($s) . '</span>'; }
function table_data(PDO $pdo, string $table): array {
    // Nome de tabela é sempre uma constante do código, nunca entrada do usuário.
    return $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC);
}
function counts(array $rows): array {
    $r = ['total'=>count($rows), 'ONLINE'=>0, 'OFFLINE'=>0, 'PENDENTE'=>0, 'DESATIVADO'=>0, 'INDEFINIDO'=>0];
    foreach ($rows as $row) { $r[situation($row['status'] ?? '')]++; }
    return $r;
}
function format_datetime($v): string {
    if (!$v) { return 'Não verificado'; }
    $t = strtotime((string)$v);
    return $t ? date('d/m/Y H:i:s', $t) : (string)$v;
}

// Categorias permitidas. Sem parâmetro: relatório completo (comportamento anterior).
$categoriasDisponiveis = [
    'coletores' => 'Coletores',
    'aps' => 'Access Points',
    'impressoras_zebra' => 'Impressoras Zebra'
];
$paramCategorias = $_GET['categorias'] ?? null;
$selecionadas = $paramCategorias === null
    ? array_keys($categoriasDisponiveis)
    : (is_array($paramCategorias) ? $paramCategorias : [$paramCategorias]);
$selecionadas = array_values(array_unique(array_intersect(array_keys($categoriasDisponiveis), $selecionadas)));
// Nunca gerar relatório vazio mesmo com URL alterada manualmente.
if (!$selecionadas) { $selecionadas = array_keys($categoriasDisponiveis); }
$todasCategorias = count($selecionadas) === count($categoriasDisponiveis);
$descricaoSelecao = $todasCategorias ? 'Consolidado • Situação atual' : implode(' + ', array_map(fn($k) => $categoriasDisponiveis[$k], $selecionadas));
$subtituloSelecao = implode(', ', array_map(fn($k) => $categoriasDisponiveis[$k], $selecionadas));

$erros = [];
$dados = [];

foreach ($selecionadas as $tabela) {
    try { $dados[$tabela] = table_data($pdo, $tabela); }
    catch (Throwable $e) { $dados[$tabela] = null; $erros[] = 'Não foi possível consultar a tabela ' . $tabela . '.'; }
}
$coletores = [];
if (is_array($dados['coletores'] ?? null)) {
    foreach ($dados['coletores'] as $row) {
        $coletores[] = [
            'numero'=>pick_value($row, ['numero_coletor','n_coletor','nº coletor','coletor','numero']),
            'ip'=>pick_value($row, ['ip','endereco_ip']),
            'setor'=>pick_value($row, ['setor','local']),
            'so'=>pick_value($row, ['sistema_operacional','sistema operacional','sis_operacional','so']),
            'status'=>situation(pick_value($row, ['status'], ''))
        ];
    }
    usort($coletores, fn($a,$b) => strnatcasecmp($a['numero'], $b['numero']));
}
$aps = [];
if (is_array($dados['aps'] ?? null)) {
    foreach ($dados['aps'] as $row) {
        $aps[] = [
            'local'=>pick_value($row, ['LOCAL']),
            'fisico'=>pick_value($row, ['LOCAL FISICO2']),
            'ip'=>pick_value($row, ['IP']),
            'modelo'=>pick_value($row, ['MODELO']),
            'status'=>situation(pick_value($row, ['STATUS'], ''))
        ];
    }
    usort($aps, fn($a,$b) => strnatcasecmp($a['local'] . $a['ip'], $b['local'] . $b['ip']));
}
$impressoras = [];
if (is_array($dados['impressoras_zebra'] ?? null)) {
    foreach ($dados['impressoras_zebra'] as $row) {
        $impressoras[] = [
            'id'=>pick_value($row, ['id']),
            'equipamento'=>pick_value($row, ['equipamento']),
            'setor'=>pick_value($row, ['setor']),
            'ip'=>pick_value($row, ['ip']),
            'status'=>situation(pick_value($row, ['status'], '')),
            'verificacao'=>format_datetime(pick_value($row, ['ultima_verificacao'], ''))
        ];
    }
    usort($impressoras, fn($a,$b) => strnatcasecmp($a['setor'] . $a['ip'], $b['setor'] . $b['ip']));
}
function summarize_transformed(array $items): array {
    $resumo=['total'=>count($items),'ONLINE'=>0,'OFFLINE'=>0,'PENDENTE'=>0,'DESATIVADO'=>0,'INDEFINIDO'=>0];
    foreach ($items as $item) { $resumo[$item['status']]++; }
    return $resumo;
}
$resumos = [];
if (in_array('coletores', $selecionadas, true)) $resumos['Coletores'] = is_array($dados['coletores'] ?? null) ? summarize_transformed($coletores) : null;
if (in_array('aps', $selecionadas, true)) $resumos['Access Points'] = is_array($dados['aps'] ?? null) ? summarize_transformed($aps) : null;
if (in_array('impressoras_zebra', $selecionadas, true)) $resumos['Impressoras Zebra'] = is_array($dados['impressoras_zebra'] ?? null) ? summarize_transformed($impressoras) : null;
$total=['total'=>0,'ONLINE'=>0,'OFFLINE'=>0,'PENDENTE'=>0,'DESATIVADO'=>0,'INDEFINIDO'=>0];
foreach ($resumos as $res) { if ($res !== null) { foreach ($total as $k=>$v) { $total[$k] += $res[$k]; } } }
$emissao = date('d/m/Y H:i:s');
$offlineItens = [];
foreach (['coletores'=>[$coletores,'Coletor'], 'aps'=>[$aps,'AP'], 'impressoras_zebra'=>[$impressoras,'Impressora']] as $categoria=>$par) {
    if (!in_array($categoria, $selecionadas, true)) continue;
    [$grupo,$tipo] = $par;
    foreach ($grupo as $r) {
        if ($r['status']==='OFFLINE') {
            $offlineItens[]=$tipo . ' — ' . ($r['numero'] ?? $r['local'] ?? $r['equipamento']) . ' — ' . $r['ip'];
        }
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Relatório de Monitoramento TI</title>
<style>
:root{--navy:#143c64;--ink:#24354b;--line:#d8e1ec;--muted:#63768a;--green:#0c8d48;--red:#c72638;--amber:#ad7507}
*{box-sizing:border-box}
body{margin:0;background:#e0e6ed;color:var(--ink);font:11px/1.35 Arial,Helvetica,sans-serif}
.toolbar{position:sticky;top:0;z-index:10;background:#172b42;color:white;padding:12px 20px;display:flex;gap:12px;align-items:center;justify-content:space-between}
.toolbar button{background:#168044;border:0;color:white;border-radius:5px;padding:10px 16px;font-weight:bold;cursor:pointer}
.toolbar-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.category-filter{display:flex;align-items:center;gap:12px;flex-wrap:wrap;font-size:12px}
.category-filter label{display:inline-flex;align-items:center;gap:5px;white-space:nowrap;cursor:pointer}
.category-filter input{accent-color:#1aa562}
.category-filter .all{font-weight:bold;border-right:1px solid #ffffff44;padding-right:12px}
.toolbar .update-btn{background:#375779}
.toolbar .update-btn:hover{background:#476e93}
.toolbar button:disabled{opacity:.5;cursor:not-allowed}
.sheet{position:relative;isolation:isolate;width:210mm;height:297mm;overflow:hidden;background:#fff;margin:18px auto;box-shadow:0 4px 18px #0012}
/* Uma imagem absoluta por folha. Nunca fixed: isso foi a causa das sobreposições. */
.paper{position:absolute;inset:0;width:210mm;height:297mm;object-fit:fill;z-index:-1;pointer-events:none}
.content{position:absolute;top:42mm;bottom:30mm;left:15mm;right:15mm;overflow:hidden}
h1{font-size:16px;color:var(--navy);text-align:center;margin:0 0 5px;line-height:1.2}
h2{font-size:12px;color:var(--navy);border-bottom:2px solid #f2a228;margin:12px 0 8px;padding-bottom:4px}
h3{font-size:11px;color:var(--navy);margin:0 0 6px}
p{margin:5px 0}.subtitle{text-align:center;color:var(--muted);margin-bottom:14px}
.metadata{display:flex;gap:10px;background:#f1f5f9;border:1px solid var(--line);padding:9px;border-radius:5px}
.metadata span{flex:1}.metadata b{display:block;color:var(--navy)}
.category-summary{border:1px solid var(--line);border-radius:5px;padding:9px 11px;margin:10px 0;background:rgba(255,255,255,.84)}
.summary{display:grid;grid-template-columns:repeat(2,1fr);gap:7px}
.metric{background:#f7f9fb;border:1px solid var(--line);border-radius:4px;text-align:center;padding:7px 4px}
.metric strong{font-size:17px;color:var(--navy);display:block}.metric span{font-size:9px;text-transform:uppercase;color:var(--muted)}
table{border-collapse:collapse;width:100%;table-layout:fixed;font-size:9px;line-height:1.22}
th{color:#163e66;background:#e8edf3;text-align:left}th,td{padding:4px 5px;border-bottom:1px solid #d7dfe8;vertical-align:middle;overflow-wrap:anywhere}
tbody tr:nth-child(even){background:#f5f7fa}
.tag{font-size:8px;font-weight:700;padding:2px 4px;border-radius:3px;white-space:nowrap}
.tag-online{color:#0b733d;background:#d8f5e4}.tag-offline{color:#b51e31;background:#ffe0e5}
.tag-pendente{color:#8d6303;background:#fff0c0}.tag-desativado,.tag-indefinido{background:#e4e6eb;color:#516174}
.note{border-left:3px solid #efac31;background:#fff9e9;padding:9px 10px;font-size:10px;margin-top:11px}
.muted{color:var(--muted)}.small{font-size:9px}.empty{padding:13px;color:var(--muted);font-style:italic}
.sign{margin-top:32px;border-top:1px solid #8594a6;padding-top:6px;width:48%;text-align:center;font-size:10px;color:#53647b}
@page{size:A4;margin:0}
@media print{
  html,body{background:white!important;margin:0!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
  .toolbar{display:none!important}
  .sheet{width:210mm!important;height:296.8mm!important;overflow:hidden!important;margin:0!important;box-shadow:none!important;break-after:page;page-break-after:always}
  .sheet:last-child{break-after:auto;page-break-after:auto}
  .paper{position:absolute!important;top:0!important;left:0!important;width:210mm!important;height:297mm!important}
  .content{position:absolute!important;top:42mm!important;bottom:30mm!important;left:15mm!important;right:15mm!important}
}
@media(max-width:850px){.sheet{margin:10px auto;max-width:100%}.toolbar{flex-wrap:wrap}}
</style>
</head>
<body>
<div class="toolbar">
  <div><b>Relatório • Monitoramento TI</b><div style="font-size:11px;opacity:.8">Escolha as categorias e aplique antes de exportar</div></div>
  <div class="toolbar-actions">
    <form class="category-filter" method="get" id="formCategorias">
      <label class="all"><input type="checkbox" id="todasCategorias" <?= $todasCategorias ? 'checked' : '' ?>> Todas as categorias</label>
      <?php foreach ($categoriasDisponiveis as $chave => $rotulo): ?>
        <label><input class="categoria-option" type="checkbox" name="categorias[]" value="<?= h($chave) ?>" <?= in_array($chave, $selecionadas, true) ? 'checked' : '' ?>> <?= h($rotulo) ?></label>
      <?php endforeach; ?>
      <button class="update-btn" type="submit" id="btnAplicar">Aplicar filtro</button>
    </form>
    <button type="button" onclick="window.print()">Imprimir / Salvar como PDF</button>
  </div>
</div>
<script>
(function(){
  const all = document.getElementById('todasCategorias');
  const options = [...document.querySelectorAll('.categoria-option')];
  const form = document.getElementById('formCategorias');
  const apply = document.getElementById('btnAplicar');
  function sync(){ all.checked = options.every(x => x.checked); all.indeterminate = !all.checked && options.some(x => x.checked); apply.disabled = !options.some(x => x.checked); }
  all.addEventListener('change', () => { options.forEach(x => {x.checked=all.checked}); sync(); });
  options.forEach(x => x.addEventListener('change', sync));
  form.addEventListener('submit', e => { if (!options.some(x => x.checked)) e.preventDefault(); });
  sync();
})();
</script>
<?php
function abre_folha(): void { echo '<section class="sheet"><img class="paper" src="papel_timbrado.svg" alt="" aria-hidden="true"><div class="content">'; }
function fecha_folha(): void { echo '</div></section>'; }
function render_parecer(array $erros, array $total): void { ?>
<h2>4. Parecer técnico</h2>
<?php if ($erros): ?><p>Existem consultas indisponíveis. É necessário regularizar o acesso às tabelas antes de considerar o consolidado completo.</p>
<?php elseif ($total['OFFLINE']>0): ?><p>Foram identificados <?= (int)$total['OFFLINE'] ?> equipamentos com último status registrado como OFFLINE. Recomenda-se verificar conectividade, alimentação elétrica e condições de rede dos endereços destacados, validando os dispositivos fisicamente quando necessário.</p>
<?php else: ?><p>Não foram identificados equipamentos com último status registrado como OFFLINE. Permanecem recomendadas verificações periódicas de conectividade e funcionamento operacional.</p><?php endif; ?>
<p class="small muted">Observação: a resposta ao PING confirma comunicação ICMP, mas não garante o funcionamento integral do equipamento ou serviço.</p>
<div class="sign">Responsável técnico / TI</div>
<?php }
?>
<?php abre_folha(); ?>
<h1>RELATÓRIO TÉCNICO DE MONITORAMENTO</h1>
<p class="subtitle">Infraestrutura de TI • <?= h($subtituloSelecao) ?></p>
<div class="metadata"><span><b>Emissão</b><?= h($emissao) ?></span><span><b>Departamento</b>Tecnologia da Informação</span><span><b>Tipo</b><?= h($descricaoSelecao) ?></span></div>
<h2>1. Indicadores por categoria</h2>
<?php foreach ($resumos as $nome=>$r): ?>
<div class="category-summary"><h3><?= h($nome) ?></h3>
<?php if ($r === null): ?><p class="muted">Dados indisponíveis — não foi possível consultar esta categoria.</p>
<?php else: ?><div class="summary">
<div class="metric"><strong><?= (int)$r['total'] ?></strong><span>Total de equipamentos</span></div>
<div class="metric"><strong style="color:var(--green)"><?= (int)$r['ONLINE'] ?></strong><span>Online</span></div>
<div class="metric"><strong style="color:var(--red)"><?= (int)$r['OFFLINE'] ?></strong><span>Offline</span></div>
<div class="metric"><strong style="color:var(--amber)"><?= (int)($r['PENDENTE']+$r['DESATIVADO']+$r['INDEFINIDO']) ?></strong><span>Outros estados</span></div>
</div><?php endif; ?></div>
<?php endforeach; ?>
<?php if (!$todasCategorias && count($offlineItens) === 0): ?>
<h2>2. Consolidado por categoria</h2>
<table><thead><tr><th>Equipamentos</th><th>Total</th><th>Online</th><th>Offline</th><th>Outros</th></tr></thead><tbody>
<?php foreach ($resumos as $nome=>$r): ?><tr><td><b><?= h($nome) ?></b></td><?php if ($r === null): ?><td colspan="4">Consulta indisponível</td><?php else: ?><td><?= (int)$r['total'] ?></td><td><?= (int)$r['ONLINE'] ?></td><td><?= (int)$r['OFFLINE'] ?></td><td><?= (int)($r['PENDENTE']+$r['DESATIVADO']+$r['INDEFINIDO']) ?></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table>
<div class="note"><b>Critério de leitura:</b> ONLINE e OFFLINE refletem o último status registrado no banco pelo monitoramento. Este relatório é uma fotografia do momento da emissão, não um indicador histórico de disponibilidade.</div>
<?php if ($erros): ?><div class="note"><b>Atenção: consulta incompleta.</b><ul><?php foreach ($erros as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<h2>3. Pontos de atenção</h2>
<p>Nenhum equipamento com status OFFLINE nas categorias selecionadas.</p>
<?php endif; ?>
<?php fecha_folha(); ?>

<?php if ($todasCategorias || count($offlineItens) > 0): ?>
<?php abre_folha(); ?>
<h1>CONSOLIDADO E PONTOS DE ATENÇÃO</h1>
<p class="subtitle">Resumo da situação atual dos equipamentos monitorados</p>
<h2>2. Consolidado por categoria</h2>
<table><thead><tr><th>Equipamentos</th><th>Total</th><th>Online</th><th>Offline</th><th>Outros</th></tr></thead><tbody>
<?php foreach ($resumos as $nome=>$r): ?><tr><td><b><?= h($nome) ?></b></td><?php if ($r === null): ?><td colspan="4">Consulta indisponível</td><?php else: ?><td><?= (int)$r['total'] ?></td><td><?= (int)$r['ONLINE'] ?></td><td><?= (int)$r['OFFLINE'] ?></td><td><?= (int)($r['PENDENTE']+$r['DESATIVADO']+$r['INDEFINIDO']) ?></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table>
<div class="note"><b>Critério de leitura:</b> ONLINE e OFFLINE refletem o último status registrado no banco pelo monitoramento. Este relatório é uma fotografia do momento da emissão, não um indicador histórico de disponibilidade.</div>
<?php if ($erros): ?><div class="note"><b>Atenção: consulta incompleta.</b><ul><?php foreach ($erros as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<h2>3. Pontos de atenção</h2>
<p>Equipamentos identificados como OFFLINE: <strong><?= count($offlineItens) ?></strong>.</p>
<?php if (!$offlineItens): ?><p>Nenhum equipamento com status OFFLINE nas categorias consultadas.</p>
<?php else: ?>
<table><thead><tr><th>Identificação / localização</th></tr></thead><tbody>
<?php foreach (array_slice($offlineItens,0,25) as $item): ?><tr><td><?= h($item) ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<?php fecha_folha(); ?>
<?php endif; // Página exclusiva do consolidado somente quando necessária. ?>
<?php if (count($offlineItens)>25): foreach (array_chunk(array_slice($offlineItens,25),35) as $grupo): abre_folha(); ?>
<h1>PONTOS DE ATENÇÃO — CONTINUAÇÃO</h1><p class="subtitle">Equipamentos com status OFFLINE</p>
<table><thead><tr><th>Identificação / localização</th></tr></thead><tbody><?php foreach ($grupo as $item): ?><tr><td><?= h($item) ?></td></tr><?php endforeach; ?></tbody></table>
<?php fecha_folha(); endforeach; endif; ?>

<?php if (in_array('coletores', $selecionadas, true)): foreach (array_chunk($coletores,32) ?: [[]] as $indice=>$grupo): abre_folha(); ?>
<h1>DETALHAMENTO — COLETORES<?= $indice>0?' (CONTINUAÇÃO)':'' ?></h1><p class="subtitle">Situação e identificação dos dispositivos de coleta</p>
<?php if ($dados['coletores']===null): ?><p class="empty">Não foi possível consultar a tabela de coletores.</p>
<?php elseif (!$coletores): ?><p class="empty">Não há coletores cadastrados.</p>
<?php else: ?><table><thead><tr><th style="width:18%">Coletor</th><th style="width:24%">IP</th><th style="width:24%">Setor</th><th style="width:19%">Sistema</th><th style="width:15%">Status</th></tr></thead><tbody>
<?php foreach ($grupo as $r): ?><tr><td><?= h($r['numero']) ?></td><td><?= h($r['ip']) ?></td><td><?= h($r['setor']) ?></td><td><?= h($r['so']) ?></td><td><?= status_label($r['status']) ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<?php if ($indice === count(array_chunk($coletores,32) ?: [[]]) - 1 && end($selecionadas) === 'coletores') render_parecer($erros, $total); ?>
<?php fecha_folha(); endforeach; endif; ?>

<?php if (in_array('aps', $selecionadas, true)): foreach (array_chunk($aps,27) ?: [[]] as $indice=>$grupo): abre_folha(); ?>
<h1>DETALHAMENTO — ACCESS POINTS<?= $indice>0?' (CONTINUAÇÃO)':'' ?></h1><p class="subtitle">Situação dos pontos de acesso de rede</p>
<?php if ($dados['aps']===null): ?><p class="empty">Não foi possível consultar a tabela de APs.</p>
<?php elseif (!$aps): ?><p class="empty">Não há APs cadastrados.</p>
<?php else: ?><table><thead><tr><th style="width:27%">Local</th><th style="width:25%">Local físico</th><th style="width:19%">IP</th><th style="width:17%">Modelo</th><th style="width:12%">Status</th></tr></thead><tbody>
<?php foreach ($grupo as $r): ?><tr><td><?= h($r['local']) ?></td><td><?= h($r['fisico']) ?></td><td><?= h($r['ip']) ?></td><td><?= h($r['modelo']) ?></td><td><?= status_label($r['status']) ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<p class="small muted">Os logins dos APs não são incluídos neste documento.</p>
<?php if ($indice === count(array_chunk($aps,27) ?: [[]]) - 1 && end($selecionadas) === 'aps') render_parecer($erros, $total); ?>
<?php fecha_folha(); endforeach; endif; ?>

<?php if (in_array('impressoras_zebra', $selecionadas, true)): foreach (array_chunk($impressoras,22) ?: [[]] as $indice=>$grupo): abre_folha(); ?>
<h1>DETALHAMENTO — IMPRESSORAS ZEBRA<?= $indice>0?' (CONTINUAÇÃO)':'' ?></h1><p class="subtitle">Situação das impressoras de etiquetas</p>
<?php if ($dados['impressoras_zebra']===null): ?><p class="empty">Não foi possível consultar a tabela de impressoras.</p>
<?php elseif (!$impressoras): ?><p class="empty">Não há impressoras cadastradas.</p>
<?php else: ?><table><thead><tr><th style="width:8%">ID</th><th style="width:23%">Setor</th><th style="width:20%">Equipamento</th><th style="width:19%">IP</th><th style="width:12%">Status</th><th style="width:18%">Última verificação</th></tr></thead><tbody>
<?php foreach ($grupo as $r): ?><tr><td><?= h($r['id']) ?></td><td><?= h($r['setor']) ?></td><td><?= h($r['equipamento']) ?></td><td><?= h($r['ip']) ?></td><td><?= status_label($r['status']) ?></td><td><?= h($r['verificacao']) ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<?php if ($indice===count(array_chunk($impressoras,22) ?: [[]])-1): ?>
<?php render_parecer($erros,$total); ?>
<?php endif; fecha_folha(); endforeach; endif; ?>
</body></html>
