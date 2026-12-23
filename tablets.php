<?php



require_once __DIR__ . '/config/conexao.php';





try {

    $sql = "SELECT * FROM tablets ORDER BY id ASC";

    $stmt = $pdo->query($sql);

    $tablets = $stmt->fetchAll(PDO::FETCH_ASSOC);



    $total_tablets = count($tablets);



    $total_ativo = 0;

    $total_inativo = 0;

    foreach ($tablets as $tablet) {

        $status = strtoupper(trim($tablet['status'] ?? ''));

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

    <title>Monitoramento TI - Controle de Tablets</title>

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
        html { background:#0b1625; }
        body, body.bg-light { min-height:100vh; background:radial-gradient(ellipse at 10% 0%, #1b3a5c 0%, transparent 45%), #0b1625 fixed !important; color:#e6eef8; }
        .text-muted { color:#9fb3c8 !important; }

        /* Cards */
        .card { background:linear-gradient(145deg, #16273a, #101b2a 75%) !important; border-color:#26405a !important; color:#e6eef8; box-shadow:0 6px 18px #0005 !important; }

        /* Cards de indicador: faixa colorida no topo, número, ícone e brilho no canto */
        .card.border-left { border-width:3px 1px 1px 1px !important; border-left-color:#26405a !important; border-right-color:#26405a !important; border-bottom-color:#26405a !important; }
        .card.border-primary { --acc:#62c8ff; border-top-color:#62c8ff !important; }
        .card.border-success { --acc:#42e3a0; border-top-color:#42e3a0 !important; }
        .card.border-danger  { --acc:#ff737e; border-top-color:#ff737e !important; }
        .card.border-left { background:radial-gradient(ellipse at 100% 0%, color-mix(in srgb, var(--acc) 14%, transparent), transparent 70%), linear-gradient(145deg, #16273a, #101b2a 75%) !important; }
        .card-clickable h6 { color:#9fb3c8 !important; font-size:.78rem; font-weight:700; text-transform:uppercase; letter-spacing:.6px; margin-bottom:4px !important; }
        .card-clickable h2 { color:var(--acc) !important; }
        .card-clickable i.fas { color:var(--acc) !important; filter:drop-shadow(0 0 6px color-mix(in srgb, var(--acc) 55%, transparent)); }
        .card-clickable:hover { transform:translateY(-3px); box-shadow:0 0 0 1px var(--acc), 0 8px 22px #0006 !important; }

        /* Barra azul dos filtros */
        .card-header-custom { background:#0a2440 !important; border-bottom:1px solid #26405a; }
        .card-header-custom label { color:#7d90a6 !important; font-size:.68rem; letter-spacing:.8px; margin-bottom:3px !important; }
        .card-header-custom .form-control { height:32px !important; font-size:13px !important; padding:2px 8px !important; background:#0b1625; border:1px solid #2f4a66; border-radius:6px; color:#e6eef8; }
        .card-header-custom .form-control:focus { background:#0b1625; border-color:#62c8ff; box-shadow:0 0 0 2px #62c8ff33; color:#fff; }
        .card-header-custom .form-control::placeholder { color:#6f8399; }
        .card-header-custom select.form-control option { background:#16273a; color:#fff; }

        /* Tabela */
        .table { color:#e6eef8; }
        .table td, .table th { border-color:#263a50 !important; }
        .table thead th { background:#1b2a3d !important; color:#c6d7ea !important; border-bottom:2px solid #2f5b82 !important; font-size:.74rem; text-transform:uppercase; letter-spacing:.5px; position:sticky; top:0; z-index:2; }
        .table-striped tbody tr:nth-of-type(odd) { background:#ffffff06; }
        .table-hover tbody tr:hover { background:#1c3045; color:#fff; }
        .table .font-monospace { font-family:SFMono-Regular, Consolas, monospace; color:#9fd8ff; }

        /* Coluna Modelo: logos numa pastilha branca e ícones visíveis no escuro */
        .table img[alt="Logo"] { background:transparent !important; padding:0 !important; border-radius:0 !important; width:28px !important; height:20px; object-fit:contain; vertical-align:middle; }
        .table img[src*="multi.png"] { filter:invert(1) hue-rotate(180deg); }
        .table img[src*="motorola.png"] { width:20px !important; height:20px !important; margin:0 2px; clip-path:circle(44%); filter:grayscale(1) contrast(4) brightness(.9); mix-blend-mode:screen; }
        .table .fa-apple.text-dark { color:#e6eef8 !important; }
        .table .fa-tablet-alt.text-secondary { color:#9fb3c8 !important; }

        /* Selos ATIVO / INATIVO no estilo neon */
        .status-ativo, .status-inativo { background:transparent !important; border-radius:20px; font-size:.72rem; letter-spacing:.5px; padding:6px 12px !important; }
        .status-ativo   { color:#42e3a0 !important; border:1px solid #42e3a0; box-shadow:0 0 8px #42e3a055, inset 0 0 8px #42e3a022; }
        .status-inativo { color:#ff737e !important; border:1px solid #ff737e; box-shadow:0 0 8px #ff737e55, inset 0 0 8px #ff737e22; }

        /* Janelas (cadastrar / editar) — estilo painel de cadastro */
        .modal-content { background:#14243a; color:#e6eef8; border-color:#26405a; }
        .modal-header { border:0; }
        .modal-header.bg-primary { background:linear-gradient(90deg, #1976c5, #0f4f8a) !important; }
        .modal-header.bg-success { background:linear-gradient(90deg, #1e9e5a, #11673a) !important; }
        .modal-body { background:#101b2a; }
        .modal-footer { background:#14243a; border-color:#26405a; }
        .modal .form-control { background:#16273a; border:0; border-bottom:2px solid #2f4a66; border-radius:6px 6px 0 0; color:#fff; }
        .modal .form-control:focus { background:#1b3350; border-bottom-color:#62c8ff; box-shadow:none; color:#fff; }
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

                            <h6 class="text-muted mb-0">Total de Tablets</h6>

                            <h2 class="text-primary font-weight-bold mb-0"><?php echo $total_tablets; ?></h2>

                        </div>

                        <i class="fas fa-tablet-alt fa-2x text-primary"></i>

                    </div>

                </div>

            </div>

            <div class="col-md-4">

                <div class="card shadow-sm border-left border-success h-100 card-clickable" onclick="filtrarPorCard('ATIVO')">

                    <div class="card-body d-flex justify-content-between align-items-center">

                        <div>

                            <h6 class="text-muted mb-0">Tablets Ativos</h6>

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

                    <h5 class="mb-0"><i class="fas fa-list mr-2"></i> Lista de Tablets</h5>

                    <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#modalNovoTablet">

                        <i class="fas fa-plus mr-1"></i> Adicionar Tablet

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

                            $setores = array_unique(array_column($tablets, 'setor'));

                            foreach ($setores as $s) echo "<option value='" . htmlspecialchars(mb_strtoupper($s), ENT_QUOTES) . "'>" . htmlspecialchars($s) . "</option>";

                            ?>

                        </select>

                    </div>

                    <div class="col-md-2 px-1">

                        <label class="text-white mb-0 font-weight-bold small text-uppercase">Modelo:</label>

                        <select id="filtro-modelo" class="form-control form-control-sm filtro-compacto" onchange="filtrar()">

                            <option value="">Todos</option>

                            <?php 

                            $modelos = array_unique(array_column($tablets, 'modelo'));

                            foreach ($modelos as $m) echo "<option value='" . htmlspecialchars(mb_strtoupper($m), ENT_QUOTES) . "'>" . htmlspecialchars($m) . "</option>";

                            ?>

                        </select>

                    </div>

                    <div class="col-md-1 px-1"> <label class="text-white mb-0 font-weight-bold small text-uppercase">Status:</label>

                        <select id="filtro-status" class="form-control form-control-sm filtro-compacto" onchange="filtrar()">

                            <option value="">Todos</option>

                            <option value="ATIVO">Ativo</option>

                            <option value="INATIVO">Inativo</option>

                        </select>

                    </div>

                    <div class="col-md-2 px-1">

                        <label class="text-white mb-0 font-weight-bold small text-uppercase">Local:</label>

                        <select id="filtro-colaborador" class="form-control form-control-sm filtro-compacto" onchange="filtrar()">

                            <option value="">Todos</option>

                            <?php 

                            $colaboradores = array_unique(array_column($tablets, 'colaborador'));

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

                                <th>ID</th><th>Local</th><th>Número de Série</th><th>Setor</th>

                                <th>E-mail</th><th>IMEI 1</th><th>IMEI 2</th>

                                <th>Modelo</th><th>Status</th><th>Ações</th>

                            </tr>

                        </thead>

                        <tbody> 

                            <?php if (empty($tablets)): ?>

                                <tr>

                                    <td colspan="11" class="text-center text-muted py-4">Nenhum tablet cadastrado no momento.</td>

                                </tr>

                            <?php else: ?>

                                <?php foreach ($tablets as $tablet): ?>

                                    <tr class="linha-tablet" 

                                        data-setor="<?php echo strtoupper($tablet['setor']); ?>" 

                                        data-modelo="<?php echo strtoupper($tablet['modelo']); ?>" 

                                        data-status="<?php echo strtoupper($tablet['status']); ?>">



                                        <td><?php echo $tablet['id']; ?></td>

                                        <td><?php echo htmlspecialchars($tablet['colaborador']); ?></td>

                                        <td><?php echo htmlspecialchars($tablet['numero_serie']); ?></td>

                                        <td><?php echo htmlspecialchars($tablet['setor']); ?></td>

                                        <td><?php echo htmlspecialchars($tablet['email'] ?? '---'); ?></td>



                                        <td class="font-monospace small"><?php echo htmlspecialchars($tablet['imei1']); ?></td>

                                        <td class="font-monospace small"><?php echo htmlspecialchars($tablet['imei2']); ?></td>

                                        <td>

                                            <?php

                                            $mod = strtoupper($tablet['modelo']);

                                            $icon = 'fas fa-tablet-alt text-secondary';

                                            if (strpos($mod, 'IPHONE') !== false) {

                                                $icon = 'fab fa-apple text-dark';

                                            }

                                            ?>

                                            <div class="d-flex align-items-center">

                                                <div style="width: 30px;">

                                                    <i class="<?php echo $icon; ?> mr-2"></i>

                                                </div>

                                                <span><?php echo htmlspecialchars($tablet['modelo']); ?></span>

                                            </div>

                                        </td>

                                        <td>

                                            <span class="badge px-2 <?php echo (strtoupper($tablet['status']) == 'ATIVO') ? 'status-ativo' : 'status-inativo'; ?>">

                                                <?php echo htmlspecialchars($tablet['status']); ?>

                                            </span>

                                        </td>

                                        <td>

                                        <button type="button" class="btn btn-primary btn-sm btn-editar-tablet" 

                                           data-toggle="modal" data-target="#modalEditarTablet" data-id="<?php echo $tablet['id']; ?>"

                                           data-colaborador="<?php echo htmlspecialchars($tablet['colaborador']); ?>"

                                           data-numero-serie="<?php echo htmlspecialchars($tablet['numero_serie']); ?>"

                                           data-setor="<?php echo htmlspecialchars($tablet['setor']); ?>"

                                           data-email="<?php echo htmlspecialchars($tablet['email'] ?? ''); ?>"

                                           data-imei1="<?php echo htmlspecialchars($tablet['imei1']); ?>"

                                           data-imei2="<?php echo htmlspecialchars($tablet['imei2']); ?>"

                                           data-modelo="<?php echo htmlspecialchars($tablet['modelo']); ?>"

                                           data-status="<?php echo htmlspecialchars($tablet['status']); ?>">

                                                <i class="fas fa-edit"></i>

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

<div class="modal fade" id="modalEditarTablet" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form action="editar_tablets.php" method="POST">
            <?= campoCsrf() ?>
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-edit mr-2"></i> Editar Tablet</h5>
                    <button type="button" class="close text-white" data-dismiss="modal"><span>×</span></button>
                </div>

                <div class="modal-body">
                    <input type="hidden" name="id" id="edit-tab-id">

                    <div class="form-group">
                        <label>Setor / colaborador</label>
                        <input type="text" name="colaborador" id="edit-tab-colaborador" class="form-control" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>Número de Série</label>
                            <input type="text" name="numero_serie" id="edit-tab-numero-serie" class="form-control" required>
                        </div>

                        <div class="col-md-6 form-group">
                            <label>Setor</label>
                            <input type="text" name="setor" id="edit-tab-setor" class="form-control">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>E-mail</label>
                        <input type="text" name="email" id="edit-tab-email" class="form-control">
                    </div>

                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>IMEI 1</label>
                            <input type="text" name="imei1" id="edit-tab-imei1" class="form-control">
                        </div>

                        <div class="col-md-6 form-group">
                            <label>IMEI 2</label>
                            <input type="text" name="imei2" id="edit-tab-imei2" class="form-control">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Modelo</label>
                        <input type="text" name="modelo" id="edit-tab-modelo" class="form-control" required>
                    </div>

                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" id="edit-tab-status" class="form-control">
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

<div class="modal fade" id="modalNovoTablet" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form action="actions/salvar/salvar_tablet.php" method="POST">
            <?= campoCsrf() ?>
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-plus-circle mr-2"></i> Cadastrar Novo Tablet</h5>
                    <button type="button" class="close text-white" data-dismiss="modal"><span>×</span></button>
                </div>

                <div class="modal-body">
                    <div class="form-group">
                        <label>Setor / Colaborador</label>
                        <input type="text" name="colaborador" class="form-control" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>Número de Série</label>
                            <input type="text" name="numero_serie" class="form-control" required>
                        </div>

                        <div class="col-md-6 form-group">
                            <label>Setor</label>
                            <input type="text" name="setor" class="form-control">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>E-mail</label>
                        <input type="text" name="email" class="form-control">
                    </div>

                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>IMEI 1</label>
                            <input type="text" name="imei1" class="form-control">
                        </div>

                        <div class="col-md-6 form-group">
                            <label>IMEI 2</label>
                            <input type="text" name="imei2" class="form-control">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Modelo</label>
                        <input type="text" name="modelo" class="form-control" required>
                    </div>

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
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save mr-1"></i> Cadastrar
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
function filtrarPorCard(status) {
    document.getElementById('filtro-status').value = status;
    filtrar();
}

document.getElementById('filtro-geral').addEventListener('input', filtrar);

function filtrar() {
    const busca = document.getElementById('filtro-geral').value.trim().toUpperCase();
    const setor = document.getElementById('filtro-setor').value.trim().toUpperCase();
    const modelo = document.getElementById('filtro-modelo').value.trim().toUpperCase();
    const statusFiltro = document.getElementById('filtro-status').value.trim().toUpperCase();
    const colaborador = document.getElementById('filtro-colaborador').value.trim().toUpperCase();

    document.querySelectorAll('.linha-tablet').forEach(linha => {
        const textoLinha = linha.innerText.toUpperCase();
        const nomeLinha = linha.cells[1].innerText.trim().toUpperCase();
        const setorLinha = (linha.getAttribute('data-setor') || '').trim().toUpperCase();
        const modeloLinha = (linha.getAttribute('data-modelo') || '').trim().toUpperCase();
        const statusLinha = (linha.getAttribute('data-status') || '').trim().toUpperCase();

        const matchBusca = busca === '' || textoLinha.includes(busca);
        const matchSetor = setor === '' || setorLinha === setor;
        const matchModelo = modelo === '' || modeloLinha === modelo;
        const matchColaborador = colaborador === '' || nomeLinha === colaborador;

        let matchStatus = true;

        if (statusFiltro === 'ATIVO') {
            matchStatus = statusLinha === 'ATIVO';
        } else if (statusFiltro === 'INATIVO') {
            matchStatus = statusLinha !== 'ATIVO';
        }

        linha.style.display =
            (matchBusca && matchSetor && matchModelo && matchStatus && matchColaborador)
            ? ''
            : 'none';
    });
}

function limparFiltro() {
    document.getElementById('filtro-geral').value = '';
    document.getElementById('filtro-setor').value = '';
    document.getElementById('filtro-modelo').value = '';
    document.getElementById('filtro-status').value = '';
    document.getElementById('filtro-colaborador').value = '';
    filtrar();
}

$(document).ready(function() {
    $('.btn-editar-tablet').on('click', function() {
        $('#edit-tab-id').val($(this).data('id'));
        $('#edit-tab-colaborador').val($(this).data('colaborador'));
        $('#edit-tab-numero-serie').val($(this).data('numero-serie'));
        $('#edit-tab-setor').val($(this).data('setor'));
        $('#edit-tab-email').val($(this).data('email'));
        $('#edit-tab-imei1').val($(this).data('imei1'));
        $('#edit-tab-imei2').val($(this).data('imei2'));
        $('#edit-tab-modelo').val($(this).data('modelo'));
        $('#edit-tab-status').val($(this).data('status'));
    });
});
</script>

</body>

</html>