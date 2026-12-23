<?php

require_once __DIR__ . '/config/conexao.php';


try {
    $sql = "SELECT * FROM celulares ORDER BY id ASC";
    $stmt = $pdo->query($sql);
    $celulares = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_celulares = count($celulares);

    $total_ativo = 0;
    $total_inativo = 0;
    foreach ($celulares as $cel) {
        $status = strtoupper(trim($cel['status'] ?? ''));
        if ($status === 'ATIVO') $total_ativo++;
        else $total_inativo++;
    }
} catch (PDOException $e) {
    falhaBanco($e);
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Monitoramento TI - Controle de Celulares</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { overflow-x: hidden; }
        .table td, .table th { white-space: nowrap; vertical-align: middle; }
        .card-header-custom { background-color: #0d3b66; color: white; }
        .status-ativo { background-color: #28a745; color: white; font-weight: bold; }
        .status-inativo { background-color: #dc3545; color: white; font-weight: bold; }
        .tabela-rolagem-vertical { max-height: 750px; overflow-y: auto; }
        .card-clickable { cursor: pointer; transition: transform 0.2s; }
        .card-clickable:hover { transform: scale(1.02); }
        .filtro-compacto {
            font-size: 11px !important;
            height: 30px !important;
            padding: 2px 5px !important;
            border-radius: 4px;
        }
         
        /* =========================================================
        TEMA ESCURO — mesmo visual da Central de Monitoramento
        ========================================================= */
        body, body.bg-light { background:radial-gradient(ellipse at 10% 0%, #1b3a5c 0%, transparent 45%), #0b1625 fixed !important; color:#e6eef8; }
        .text-muted { color:#9fb3c8 !important; }

        /* Cards */
        .card { background:linear-gradient(145deg, #16273a, #101b2a 75%) !important; border-color:#26405a !important; color:#e6eef8; box-shadow:0 6px 18px #0005 !important; }
        .card-header-custom { background:#0a2440 !important; border-bottom:1px solid #26405a; }
        .card-footer { background:#13233a !important; border-color:#263a50 !important; color:#9fb3c8; }

        /* Cards de indicador: faixa colorida no topo + brilho da cor no canto */
        .card.border-left { border-width:3px 1px 1px 1px !important; border-left-color:#26405a !important; border-right-color:#26405a !important; border-bottom-color:#26405a !important; }
        .card.border-primary { --acc:#62c8ff; border-top-color:#62c8ff !important; }
        .card.border-success { --acc:#42e3a0; border-top-color:#42e3a0 !important; }
        .card.border-danger  { --acc:#ff737e; border-top-color:#ff737e !important; }
        .card.border-warning { --acc:#ffcb66; border-top-color:#ffcb66 !important; }
        .card.border-left { background:radial-gradient(ellipse at 100% 0%, color-mix(in srgb, var(--acc) 14%, transparent), transparent 70%), linear-gradient(145deg, #16273a, #101b2a 75%) !important; }

        /* Números e ícones dos indicadores em neon */
        .card h2.text-primary { color:#62c8ff !important; }
        .card h2.text-success { color:#42e3a0 !important; }
        .card h2.text-danger  { color:#ff737e !important; }
        .card .card-body > i.text-primary { color:#62c8ff !important; }
        .card .card-body > i.text-success { color:#42e3a0 !important; }
        .card .card-body > i.text-danger  { color:#ff737e !important; }

        /* Tabelas */
        .table { color:#e6eef8; }
        .table td, .table th { border-color:#263a50 !important; }
        .table thead th, .thead-light th { background:#1b2a3d !important; color:#c6d7ea !important; }
        .table-striped tbody tr:nth-of-type(odd) { background:#ffffff06; }
        .table-hover tbody tr:hover { background:#1c3045; color:#fff; }
        .table-bordered, .table-bordered td, .table-bordered th { border-color:#263a50 !important; }
        .table .text-dark { color:#e6eef8 !important; } /* ícone da Apple */

        /* Etiquetas ATIVO / INATIVO em neon */
        .status-ativo { background:#00b84a !important; color:#fff !important; border:1px solid #00ff66; box-shadow:0 0 4px #00ff66e6, 0 0 9px #00ff6699, 0 0 15px #00ff664d; text-shadow:0 0 4px #ffffffb3; }
        .status-inativo { background:#dc2438 !important; color:#fff !important; border:1px solid #ff3b4f; box-shadow:0 0 4px #ff3b4fe6, 0 0 9px #ff3b4f99, 0 0 15px #ff3b4f4d; text-shadow:0 0 4px #ffffffb3; }

        /* Modais */
        .modal-content { background:#14243a; color:#e6eef8; border-color:#26405a; }
        .modal-header, .modal-footer { border-color:#26405a; }

                /* 1. Cabeçalho da tabela fixo ao rolar a lista */
        .tabela-rolagem-vertical thead th { position:sticky; top:0; z-index:2; }

        /* 2. Fundinho claro atrás das logos dos modelos (Samsung, Motorola, LG...) */
        .table img { background:transparent !important; padding:0; width:28px !important; height:20px; object-fit:contain; vertical-align:middle; margin-right:8px; }
        .table img[alt="NVIDIA"] { filter:invert(1) hue-rotate(180deg); }
        img[alt="Intel"] { filter:brightness(2.2) saturate(1.3) !important; }
        .table img[alt="Logo"] { background:transparent !important; padding:0 !important; border-radius:0 !important; width:24px !important; height:20px; object-fit:contain; vertical-align:middle; }
        .table img[src*="multi.png"] { filter:invert(1) hue-rotate(180deg); }
        .table img[src*="motorola.png"] { width:20px !important; height:20px !important; margin:0 2px; clip-path:circle(44%); filter:grayscale(1) contrast(4) brightness(.9); mix-blend-mode:screen; }

        /* 3. Etiquetas ATIVO / INATIVO no mesmo tamanho do ONLINE / OFFLINE */
        .status-ativo, .status-inativo { font-size:.8rem; padding:.45em .9em; min-width:80px; text-align:center; border-radius:5px; }

                /* Janelas (cadastrar / editar / histórico) — estilo painel de cadastro */
        .modal-header { border:0; }
        .modal-header.bg-primary { background:linear-gradient(90deg, #1976c5, #0f4f8a) !important; }
        .modal-header.bg-success { background:linear-gradient(90deg, #1e9e5a, #11673a) !important; }
        .modal-header.bg-info    { background:linear-gradient(90deg, #1597b0, #0c5f72) !important; }
        .modal-body { background:#101b2a; }
        .modal .form-control { background:#16273a; border:0; border-bottom:2px solid #2f4a66; border-radius:6px 6px 0 0; color:#fff; }
        .modal .form-control:focus { background:#1b3350; border-bottom-color:#62c8ff; box-shadow:none; color:#fff; }
        .modal .form-control::placeholder { color:#6f8399; }
        .modal select.form-control option { background:#16273a; color:#fff; }
        .modal label { color:#7d90a6; font-size:.72rem; font-weight:800; text-transform:uppercase; letter-spacing:.8px; margin-bottom:4px; }
        .modal .btn-secondary { background:#26405a; border-color:#26405a; }

    </style>
</head>
<body class="bg-light">

<?php include 'includes/sidebar.php'; ?>


<div class="main-content-wrapper p-3">

    <div class="container-fluid p-0">
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card shadow-sm border-left border-primary h-100 card-clickable" onclick="limparFiltro()">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-0">Total de Aparelhos</h6>
                            <h2 class="text-primary font-weight-bold mb-0"><?php echo $total_celulares; ?></h2>
                        </div>
                        <i class="fas fa-mobile-alt fa-2x text-primary"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm border-left border-success h-100 card-clickable" onclick="filtrarPorCard('ATIVO')">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-0">Aparelhos Ativos</h6>
                            <h2 class="text-success font-weight-bold mb-0"><?php echo $total_ativo; ?></h2>
                        </div>
                        <i class="fas fa-check-circle fa-2x text-success"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm border-left border-danger h-100 card-clickable" onclick="filtrarPorCard('INATIVO')">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-0">Inativos/Outros</h6>
                            <h2 class="text-danger font-weight-bold mb-0"><?php echo $total_inativo; ?></h2>
                        </div>
                        <i class="fas fa-exclamation-triangle fa-2x text-danger"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-5">
         <div class="card-header card-header-custom">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h5 class="mb-0"><i class="fas fa-list mr-2"></i> Lista de Celulares</h5>
                    <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#modalNovoCelular">
                        <i class="fas fa-plus mr-1"></i> Adicionar Celular
                    </button>
                </div>
                
                <div class="row justify-content-center align-items-end"> 
                    <div class="col-md-2 px-1">
                        <label class="text-white mb-0 font-weight-bold small text-uppercase">Busca:</label>
                        <input type="text" id="filtro-geral" class="form-control form-control-sm filtro-compacto" placeholder="Buscar...">
                    </div>
                    <div class="col-md-2 px-1">
                        <label class="text-white mb-0 font-weight-bold small text-uppercase">Setor:</label>
                        <select id="filtro-setor" class="form-control form-control-sm filtro-compacto" onchange="filtrar()">
                            <option value="">Todos</option>
                            <?php 
                            $setores = array_unique(array_column($celulares, 'setor'));
                            foreach ($setores as $s) echo "<option value='" . htmlspecialchars(mb_strtoupper($s), ENT_QUOTES) . "'>" . htmlspecialchars($s) . "</option>";
                            ?>
                        </select>
                    </div>
                    <div class="col-md-2 px-1">
                        <label class="text-white mb-0 font-weight-bold small text-uppercase">Modelo:</label>
                        <select id="filtro-modelo" class="form-control form-control-sm filtro-compacto" onchange="filtrar()">
                            <option value="">Todos</option>
                            <?php 
                            $modelos = array_unique(array_column($celulares, 'modelo'));
                            foreach ($modelos as $m) echo "<option value='" . htmlspecialchars(mb_strtoupper($m), ENT_QUOTES) . "'>" . htmlspecialchars($m) . "</option>";
                            ?>
                        </select>
                    </div>
                    <div class="col-md-1 px-1"> <label class="text-white mb-0 font-weight-bold small text-uppercase">Status:</label>
                        <select id="filtro-status" class="form-control form-control-sm filtro-compacto" onchange="filtrar()">
                            <option value="">Tds</option>
                            <option value="ATIVO">Ativo</option>
                            <option value="INATIVO">Inativo</option>
                        </select>
                    </div>
                    <div class="col-md-2 px-1">
                        <label class="text-white mb-0 font-weight-bold small text-uppercase">Colaborador:</label>
                        <select id="filtro-colaborador" class="form-control form-control-sm filtro-compacto" onchange="filtrar()">
                            <option value="">Todos</option>
                            <?php 
                            $colaboradores = array_unique(array_column($celulares, 'colaborador'));
                            sort($colaboradores);
                            foreach ($colaboradores as $c) {
                                if (!empty($c)) echo "<option value='" . htmlspecialchars(mb_strtoupper($c), ENT_QUOTES) . "'>" . htmlspecialchars($c) . "</option>";
                            }
                            ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive tabela-rolagem-vertical">
                    <table class="table table-hover table-striped mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>ID</th><th>Colaborador</th><th>Número</th><th>Setor</th>
                                <th>E-mail</th><th>IMEI 1</th><th>IMEI 2</th>
                                <th>Modelo</th><th>Status</th><th>Ações</th>
                            </tr>
                        </thead>
                        <tbody> 
                            <?php if (empty($celulares)): ?>
                                <tr>
                                    <td colspan="11" class="text-center text-muted py-4">Nenhum celular cadastrado no momento.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($celulares as $cel): ?>
                                    <tr class="linha-celular" 
                                        data-setor="<?php echo strtoupper($cel['setor']); ?>" 
                                        data-modelo="<?php echo strtoupper($cel['modelo']); ?>" 
                                        data-status="<?php echo strtoupper($cel['status']); ?>">
                                        
                                        <td><?php echo $cel['id']; ?></td>
                                        <td><?php echo htmlspecialchars($cel['colaborador']); ?></td>
                                        <td><?php echo htmlspecialchars($cel['numero']); ?></td>
                                        <td><?php echo htmlspecialchars($cel['setor']); ?></td>
                                        <td><?php echo htmlspecialchars($cel['email'] ?? '---'); ?></td>
                                        
                                        <td class="font-monospace small"><?php echo htmlspecialchars($cel['imei1']); ?></td>
                                        <td class="font-monospace small"><?php echo htmlspecialchars($cel['imei2']); ?></td>
                                        <td>
                                            <?php
                                            $mod = strtoupper($cel['modelo']);
                                            $icon = 'fas fa-mobile-alt text-secondary';
                                            if (strpos($mod, 'IPHONE') !== false) {
                                                $icon = 'fab fa-apple text-dark';
                                            }
                                            ?>
                                            <div class="d-flex align-items-center">
                                                <div style="width: 30px;">
                                                    <i class="<?php echo $icon; ?> mr-2"></i>
                                                </div>
                                                <span><?php echo htmlspecialchars($cel['modelo']); ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge px-2 <?php echo (strtoupper($cel['status']) == 'ATIVO') ? 'status-ativo' : 'status-inativo'; ?>">
                                                <?php echo htmlspecialchars($cel['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                        <button type="button" class="btn btn-primary btn-sm btn-editar-celular" 
                                           data-toggle="modal" data-target="#modalEditarCelular" data-id="<?php echo $cel['id']; ?>"
                                           data-colaborador="<?php echo htmlspecialchars($cel['colaborador']); ?>"
                                           data-numero="<?php echo htmlspecialchars($cel['numero']); ?>"
                                           data-setor="<?php echo htmlspecialchars($cel['setor']); ?>"
                                           data-email="<?php echo htmlspecialchars($cel['email'] ?? ''); ?>"
                                           data-imei1="<?php echo htmlspecialchars($cel['imei1']); ?>"
                                           data-imei2="<?php echo htmlspecialchars($cel['imei2']); ?>"
                                           data-modelo="<?php echo htmlspecialchars($cel['modelo']); ?>"
                                           data-status="<?php echo htmlspecialchars($cel['status']); ?>">
                                                <i class="fas fa-edit"></i>
                                           </button>
                                        <!-- Botão de Histórico (Entra logo abaixo do de editar, na MESMA <td>) -->
                                            <button type="button" class="btn btn-info btn-sm btn-historico-celular" 
                                            data-toggle="modal" data-target="#modalHistorico" 
                                            data-id="<?php echo $cel['id']; ?>"
                                            data-modelo="<?php echo htmlspecialchars($cel['modelo']); ?>">
                                                <i class="fas fa-history"></i>
                                            </button>
                                        </td>    
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div> <div class="modal fade" id="modalEditarCelular" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form action="editar_celular.php" method="POST">
            <?= campoCsrf() ?>
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                     <h5 class="modal-title"><i class="fas fa-edit mr-2"></i> Editar Celular</h5>
                     <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                  </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="edit-cel-id">
                    <div class="form-group"><label>Colaborador</label><input type="text" name="colaborador" id="edit-cel-colaborador" class="form-control"></div>
                    <div class="row">
                        <div class="col-md-6 form-group"><label>Número</label><input type="text" name="numero" id="edit-cel-numero" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Setor</label><input type="text" name="setor" id="edit-cel-setor" class="form-control"></div>
                    </div>
                    <div class="form-group"><label>E-mail</label><input type="text" name="email" id="edit-cel-email" class="form-control"></div>
                    <div class="row">
                        <div class="col-md-6 form-group"><label>IMEI 1</label><input type="text" name="imei1" id="edit-cel-imei1" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>IMEI 2</label><input type="text" name="imei2" id="edit-cel-imei2" class="form-control"></div>
                    </div>
                    <div class="form-group"><label>Modelo</label><input type="text" name="modelo" id="edit-cel-modelo" class="form-control"></div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" id="edit-cel-status" class="form-control">
                            <option value="ATIVO">ATIVO</option>
                            <option value="INATIVO">INATIVO</option>
                        </select>
                    </div>
                </div>
               <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save mr-1"></i> Salvar Alterações
                    </button>
                </div>
            </div>
        </form> 
    </div>
</div>

<div class="modal fade" id="modalHistorico" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="fas fa-history mr-2"></i> Histórico - <span id="hist-cel-modelo"></span></h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table table-striped table-bordered mb-0">
                        <thead>
                            <tr>
                                <th>Período / Data</th>
                                <th>Colaborador Anterior</th>
                                <th>Número</th>
                                <th>Setor</th>
                                <th>E-mail</th>
                            </tr>
                        </thead>
                        <tbody id="tabela-historico-corpo">
                            <!-- O JavaScript vai injetar os dados reais do banco aqui automaticamente -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalNovoCelular" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form action="actions/salvar/salvar_celular.php" method="POST">
            <?= campoCsrf() ?>
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-plus-circle mr-2"></i> Cadastrar Novo Celular</h5>
                    <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="form-group"><label>Colaborador</label><input type="text" name="colaborador" class="form-control"></div>
                    <div class="row">
                        <div class="col-md-6 form-group"><label>Número</label><input type="text" name="numero" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Setor</label><input type="text" name="setor" class="form-control"></div>
                    </div>
                    <div class="form-group"><label>E-mail</label><input type="text" name="email" class="form-control"></div>
                    <div class="row">
                        <div class="col-md-6 form-group"><label>IMEI 1</label><input type="text" name="imei1" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>IMEI 2</label><input type="text" name="imei2" class="form-control"></div>
                    </div>
                    <div class="form-group"><label>Modelo</label><input type="text" name="modelo" class="form-control"></div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            <option value="ATIVO">ATIVO</option>
                            <option value="INATIVO">INATIVO</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-save mr-1"></i> Cadastrar</button>
                </div>
            </div>
        </form>
    </div>
</div>


<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function escaparHtml(valor) {
    return $('<div>').text(valor ?? '').html();
}

    function filtrarPorCard(status) {
        document.getElementById('filtro-status').value = status;
        filtrar();
    }

    document.getElementById('filtro-geral').addEventListener('keyup', filtrar);

function filtrar() {
    let busca = document.getElementById('filtro-geral').value.toUpperCase();
    let setor = document.getElementById('filtro-setor').value.toUpperCase();
    let modelo = document.getElementById('filtro-modelo').value.toUpperCase();
    let statusFiltro = document.getElementById('filtro-status').value.toUpperCase();
    let colaborador = document.getElementById('filtro-colaborador').value.toUpperCase();

    document.querySelectorAll('.linha-celular').forEach(linha => {
        // Texto completo da linha para pesquisa geral
        let textoLinha = linha.innerText.toUpperCase();
        
        let nomeLinha = linha.cells[1].innerText.toUpperCase(); 
        let statusLinha = linha.getAttribute('data-status').toUpperCase();
        
        let matchBusca = textoLinha.indexOf(busca) > -1;
        let matchSetor = linha.getAttribute('data-setor').indexOf(setor) > -1;
        let matchModelo = linha.getAttribute('data-modelo').indexOf(modelo) > -1;
        
        let matchColaborador = (colaborador === "") ? true : (nomeLinha === colaborador);
        let matchStatus = (statusFiltro === "INATIVO") ? (statusLinha !== 'ATIVO') : 
                          (statusFiltro === "") ? true : (statusLinha === statusFiltro);
        
        // A linha só aparece se atender a todos os filtros E o texto da busca
        linha.style.display = (matchBusca && matchSetor && matchModelo && matchStatus && matchColaborador) ? '' : 'none';
    });
}
    
    function limparFiltro() {
        document.getElementById('filtro-status').value = ""; 
        filtrar();
    }

    $('.btn-editar-celular').on('click', function() { 
        $('#edit-cel-id').val($(this).data('id'));
        $('#edit-cel-colaborador').val($(this).data('colaborador'));
        $('#edit-cel-numero').val($(this).data('numero'));
        $('#edit-cel-setor').val($(this).data('setor'));
        $('#edit-cel-email').val($(this).data('email'));
        $('#edit-cel-imei1').val($(this).data('imei1'));
        $('#edit-cel-imei2').val($(this).data('imei2'));
        $('#edit-cel-modelo').val($(this).data('modelo'));
        $('#edit-cel-status').val($(this).data('status'));
    });

    $('.btn-historico-celular').on('click', function() {
    let idCelular = $(this).data('id');
    let modeloCelular = $(this).data('modelo');
    
    // Atualiza o título do modal com o modelo do celular
    $('#hist-cel-modelo').text(modeloCelular);
    
    // Aqui no futuro a gente fará uma requisição AJAX para buscar o histórico real no banco!
});

$(document).ready(function() {
    $('.btn-historico-celular').on('click', function() {
        // Pega os dados direto do botão clicado
        const celularId = $(this).data('id');
        const modeloCelular = $(this).data('modelo');
        
        // Define o título do modal
        $('#hist-cel-modelo').text(modeloCelular);
        
        // Limpa a tabela e avisa que está carregando
        $('#tabela-historico-corpo').html('<tr><td colspan="5" class="text-center">Carregando histórico...</td></tr>');
        
        // Faz a requisição AJAX passando o ID certinho
        $.ajax({
            url: 'actions/buscar/buscar_historico.php',
            type: 'GET',
            data: { id: celularId },
            dataType: 'json',
            success: function(response) {
                var tbody = $('#tabela-historico-corpo');
                tbody.html('');
                
                if (!response || response.length === 0) {
                    tbody.html('<tr><td colspan="5" class="text-center text-muted">Nenhuma alteração registrada para este aparelho ainda.</td></tr>');
                    return;
                }
                
                response.forEach(function(item) {
                    var linha = `
                        <tr>
                            <td>${escaparHtml(item.data_registro)}</td>
                            <td>${escaparHtml(item.colaborador_anterior)}</td>
                            <td>${escaparHtml(item.numero_anterior)}</td>
                            <td>${escaparHtml(item.setor_anterior)}</td>
                            <td>${escaparHtml(item.email_anterior)}</td>
                        </tr>
                    `;
                    tbody.append(linha);
                });
            },
            error: function(xhr, status, error) {
                console.falha = error;
                $('#tabela-historico-corpo').html('<tr><td colspan="5" class="text-center text-danger">Erro ao carregar o histórico.</td></tr>');
            }
        });
    });
});

</script>
</body>
</html>