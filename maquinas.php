<?php
// maquinas.php - Gestão de Máquinas
require_once __DIR__ . '/config/conexao.php';

try {
    // Busca todos os dados da tabela maquinas
    $sql = "SELECT * FROM maquinas ORDER BY id ASC";
    $stmt = $pdo->query($sql);
    $maquinas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_maquinas = count($maquinas);
} catch (PDOException $e) {
    falhaBanco($e);
}

$stmt_intel = $pdo->query("SELECT COUNT(*) FROM maquinas WHERE UPPER(modelo) LIKE '%INTEL%'");
$total_intel = $stmt_intel->fetchColumn();

$stmt_amd = $pdo->query("SELECT COUNT(*) FROM maquinas WHERE UPPER(modelo) LIKE '%AMD%'");
$total_amd = $stmt_amd->fetchColumn();

$stmt_nvidia = $pdo->query("SELECT COUNT(*) FROM maquinas WHERE UPPER(modelo) LIKE '%NVIDIA%'");
$total_nvidia = $stmt_nvidia->fetchColumn();
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Monitoramento TI - Controle de Máquinas</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap4.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/fixedheader/3.3.2/css/fixedHeader.bootstrap4.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <style>
        body { overflow-x: hidden; }
       .filters th > div {
            display: flex !important;
            flex-direction: column !important;
            width: 100% !important;
            gap: 1px !important; 
            padding: 0 !important;
        }

         .filtro-input, .filtro-select {
            width: 100% !important;
            padding: 2px 4px !important;
            font-size: 11px !important; /* Fonte menor para caber melhor */
            border: 1px solid #ced4da !important;
            border-radius: 2px !important;
            height: 22px !important; /* Altura reduzida para parecer com Excel */
            box-sizing: border-box !important;
        }

        .filtro-custom {
            width: 100% !important;
            padding: 6px 8px !important;
            font-size: 13px !important;
            border: 1px solid #ced4da !important;
            border-radius: 4px !important;
            height: 34px !important;
            box-sizing: border-box !important;
        }
        
        .filters th {
            padding: 2px !important; 
        }

        .table td, .table th { white-space: nowrap; vertical-align: middle; }
        .card-header-custom { background-color: #0d3b66; color: white; }
        .tabela-rolagem-vertical { max-height: 800px; overflow-y: auto; }
        
        table.dataTable thead .sorting, 
        table.dataTable thead .sorting_asc, 
        table.dataTable thead .sorting_desc {
            background-image: none !important;
        }
        #tabela-maquinas thead th {
            background-color: #d1dce5 !important; 
            color: #0d3b66 !important;            
            border-bottom: 2px solid #b5c1cb !important;
            text-transform: uppercase;
            font-size: 0.85rem;
            font-weight: 700;
            padding: 12px 15px !important;
        } 

        .card-filtro {
            transition: transform 0.2s ease-in-out;
        }

        .card-filtro:hover {
        transform: scale(1.02);
        box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15) !important; 
         } 

        
        #filtro-empresa {
            width: auto !important;      
            min-width: 180px;            
            padding: 4px 10px !important; 
            font-size: 13px !important;
            height: 32px !important;   
            display: inline-block;      
        } 

                /* =========================================================
           TEMA ESCURO — mesmo visual da Central de Monitoramento
           ========================================================= */
        body, body.bg-light { background:radial-gradient(ellipse at 10% 0%, #1b3a5c 0%, transparent 45%), #0b1625 fixed !important; color:#e6eef8; }
        .text-muted { color:#9fb3c8 !important; }

        /* Cards */
        .card { background:linear-gradient(145deg, #16273a, #101b2a 75%) !important; border-color:#26405a !important; color:#e6eef8; box-shadow:0 6px 18px #0005 !important; }
        .card-header-custom { background:#0a2440 !important; border-bottom:1px solid #26405a; }

        /* Cards de indicador: faixa colorida no topo + brilho da cor no canto */
        .card.border-left { border-width:3px 1px 1px 1px !important; border-left-color:#26405a !important; border-right-color:#26405a !important; border-bottom-color:#26405a !important; }
        .card.border-secondary { --acc:#c6d7ea; border-top-color:#c6d7ea !important; }
        .card.border-primary   { --acc:#62c8ff; border-top-color:#62c8ff !important; }
        .card.border-danger    { --acc:#ff737e; border-top-color:#ff737e !important; }
        .card.border-success   { --acc:#42e3a0; border-top-color:#42e3a0 !important; }
        .card.border-left { background:radial-gradient(ellipse at 100% 0%, color-mix(in srgb, var(--acc) 14%, transparent), transparent 70%), linear-gradient(145deg, #16273a, #101b2a 75%) !important; }
        .card-filtro:hover { box-shadow:0 0 0 1px var(--acc), 0 8px 22px #0006 !important; }

        /* Títulos e números dos cards (Intel azul, AMD vermelho, NVIDIA verde) */
        .card h6.text-primary { color:#62c8ff !important; }
        .card h6.text-danger  { color:#ff737e !important; }
        .card h6.text-success { color:#42e3a0 !important; }
        .card-filtro h2 { color:var(--acc); }

        /* Imagens dos cards: tira o efeito que escurece no fundo escuro e põe um fundo claro nas logos */
        .card-filtro img { mix-blend-mode:normal !important; background:transparent !important; padding:0; width:72px !important; height:46px !important; object-fit:contain; flex-shrink:0; filter:drop-shadow(0 0 6px color-mix(in srgb, var(--acc) 45%, transparent)) !important; }
        .card-filtro img[alt="NVIDIA"] { filter:invert(1) hue-rotate(180deg) drop-shadow(0 0 6px #42e3a066) !important; }
        .card-filtro i.fas { color:var(--acc); filter:drop-shadow(0 0 6px color-mix(in srgb, var(--acc) 55%, transparent)); }

        /* Tabela */
        .table { color:#e6eef8; }
        .table td, .table th, .table-bordered, .table-bordered td, .table-bordered th { border-color:#263a50 !important; }
        #tabela-maquinas thead th, .table thead th { background:#1b2a3d !important; color:#c6d7ea !important; border-bottom-color:#263a50 !important; }
        .table-striped tbody tr:nth-of-type(odd) { background:#ffffff06; }
        .table-hover tbody tr:hover { background:#1c3045; color:#fff; }
        .table img { background:transparent !important; padding:0; width:28px !important; height:20px; object-fit:contain; vertical-align:middle; margin-right:8px; }
        .table img[alt="NVIDIA"] { filter:invert(1) hue-rotate(180deg); }
        img[alt="Intel"] { filter:brightness(2.2) saturate(1.3) !important; }

        /* Linha de filtros por coluna (criada pelo DataTables) */
        #filter-row th { background:#13233a !important; }
        #filter-row .form-control { background:#0b1625; border:1px solid #2f4a66; color:#e6eef8; font-size:12px; height:28px; padding:2px 6px; }
        #filter-row .form-control:focus { border-color:#62c8ff; box-shadow:0 0 0 2px #62c8ff33; }
        #filter-row .form-control::placeholder { color:#6f8399; }
        #filter-row select.form-control option { background:#16273a; color:#fff; }

        /* Janelas (cadastrar / editar / histórico) — estilo painel de cadastro */
        .modal-content { background:#14243a; color:#e6eef8; border-color:#26405a; }
        .modal-header, .modal-footer { border-color:#26405a; }
        .modal-header { border:0; }
        .modal-header.bg-primary { background:linear-gradient(90deg, #1976c5, #0f4f8a) !important; }
        .modal-header.bg-success { background:linear-gradient(90deg, #1e9e5a, #11673a) !important; }
        .modal-header.bg-info    { background:linear-gradient(90deg, #1597b0, #0c5f72) !important; }
        .modal-body { background:#101b2a; }
        .modal .form-control { background:#16273a; border:0; border-bottom:2px solid #2f4a66; border-radius:6px 6px 0 0; color:#fff; }
        .modal .form-control:focus { background:#1b3350; border-bottom-color:#62c8ff; box-shadow:none; color:#fff; }
        .modal label { color:#7d90a6; font-size:.72rem; font-weight:800; text-transform:uppercase; letter-spacing:.8px; margin-bottom:4px; }
        .modal .btn-secondary { background:#26405a; border-color:#26405a; }
    </style> 
</head> 
<body class="bg-light">

<?php include 'includes/sidebar.php'; ?>

<div class="main-content-wrapper p-3">

    <div class="container-fluid p-0">
      <div class="row mb-4">
        <div class="col-md-3">
            <div class="card shadow-sm border-left border-secondary h-100 p-3 card-filtro" onclick="filtrarCards('')" style="cursor:pointer;">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted mb-0">Total</h6>
                        <h2 class="font-weight-bold mb-0"><?php echo $total_maquinas; ?></h2>
                    </div>
                      <i class="fas fa-desktop fa-2x"></i>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card shadow-sm border-left border-primary h-100 p-3 card-filtro" onclick="filtrarCards('INTEL')" style="cursor:pointer;">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-primary mb-0">Intel</h6>
                        <h2 class="font-weight-bold mb-0"><?php echo $total_intel; ?></h2>
                    </div>
                    <i class="fas fa-microchip fa-2x text-muted"></i>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card shadow-sm border-left border-danger h-100 p-3 card-filtro" onclick="filtrarCards('AMD')" style="cursor:pointer;">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-danger mb-0">AMD</h6>
                        <h2 class="font-weight-bold mb-0"><?php echo $total_amd; ?></h2>
                    </div>
                    <i class="fas fa-microchip fa-2x text-muted"></i>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card shadow-sm border-left border-success h-100 p-3 card-filtro" onclick="filtrarCards('NVIDIA')" style="cursor:pointer;">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-success mb-0">NVIDIA</h6>
                        <h2 class="font-weight-bold mb-0"><?php echo $total_nvidia; ?></h2>
                    </div>
                    <i class="fas fa-microchip fa-2x text-muted"></i>
                </div>
            </div>
        </div>
    </div>

        <div class="card shadow-sm mb-5">
            <div class="card-header card-header-custom">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h5 class="mb-0"><i class="fas fa-list mr-2"></i> Lista de Máquinas</h5>
                    <div>
                        <button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#modalCadastroMaquina">
                            <i class="fas fa-plus mr-1"></i> Nova Máquina
                        </button>
                    </div>
                </div>
               <div class="row">
                    
                    
                    <div class="col-md-3">
                        <select id="filtro-empresa" class="form-control form-control-sm">
                            <option value="">Todas as Empresas</option>
                            <option value="EMPRESA B">Empresa B</option>
                            <option value="EMPRESA A">Empresa A</option>
                        </select>
                    </div>
                </div>
            </div>  
            <div class="card-body p-0">
                <div class="table-responsive tabela-rolagem-vertical">
                    <table class="table table-hover table-striped table-bordered mb-0" id="tabela-maquinas"> 
                        <thead class="thead-light">
                               <tr>
                                    <th style="width: 50px;">Ações</th> 
                                    <th>ID</th>
                                    <th>Colaborador</th>
                                    <th>Login</th>
                                    <th>Nome Máquina</th>
                                    <th>Setor</th>
                                    <th>IP</th>
                                    <th>MAC</th>
                                    <th>Modelo</th>
                                    <th>Socket</th>
                                    <th>GB/DDR</th>
                                    <th>Vel. Mem</th>
                                    <th>Armaz.</th> 
                                    <th>Tam.</th>
                                    <th>Vídeo</th>
                                    <th>Monitor</th>
                                    <th>Teclado/Mouse</th>
                                    <th>Nobreak</th>
                                    <th>E-mail</th>
                                </tr>
                            </thead>
                        <tbody>
                            <?php foreach ($maquinas as $m): ?>
                            <tr>
                               <td class="text-center">
                                    <div class="d-flex justify-content-center align-items-center">

                                        <!-- Botão Editar -->
                                        <button type="button"
                                                class="btn btn-sm btn-primary btn-editar mr-1"
                                                data-toggle="modal"
                                                data-target="#modalEditarMaquina"
                                                data-id="<?php echo $m['id']; ?>"
                                                data-colaborador="<?php echo htmlspecialchars($m['colaborador']); ?>"
                                                data-login="<?php echo htmlspecialchars($m['login_maquina']); ?>"
                                                data-nome="<?php echo htmlspecialchars($m['nome_maquina']); ?>"
                                                data-setor="<?php echo htmlspecialchars($m['setor']); ?>"
                                                data-ip="<?php echo htmlspecialchars($m['ip_maquina']); ?>"
                                                data-mac="<?php echo htmlspecialchars($m['mac_maquina']); ?>"
                                                data-modelo="<?php echo htmlspecialchars($m['modelo']); ?>"
                                                data-socket="<?php echo htmlspecialchars($m['socket_placa']); ?>"
                                                data-gbddr="<?php echo htmlspecialchars($m['gb_ddr']); ?>"
                                                data-velmem="<?php echo htmlspecialchars($m['vel_memoria']); ?>"
                                                data-armaz="<?php echo htmlspecialchars($m['tipo_armazenamento']); ?>"
                                                data-tam="<?php echo htmlspecialchars($m['tamanho_armazenamento']); ?>"
                                                data-video="<?php echo htmlspecialchars($m['tem_placa_video']); ?>"
                                                data-monitor="<?php echo htmlspecialchars($m['modelo_monitor']); ?>"
                                                data-teclado="<?php echo htmlspecialchars($m['teclado_mouse']); ?>"
                                                data-nobreak="<?php echo htmlspecialchars($m['nobreak']); ?>"
                                                data-email="<?php echo htmlspecialchars($m['email_maquina']); ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        <!-- Botão Histórico -->
                                        <button type="button"
                                                class="btn btn-info btn-sm btn-historico-maquina"
                                                data-toggle="modal"
                                                data-target="#modalHistoricoMaquina"
                                                data-id="<?php echo $m['id']; ?>"
                                                data-nome="<?php echo htmlspecialchars($m['nome_maquina']); ?>">
                                            <i class="fas fa-history"></i>
                                        </button>

                                    </div>
                                </td>
                                <td><?php echo $m['id']; ?></td>
                                <td><?php echo htmlspecialchars($m['colaborador']); ?></td>
                                <td><?php echo htmlspecialchars($m['login_maquina']); ?></td>
                                <td><?php echo htmlspecialchars($m['nome_maquina']); ?></td>
                                <td><?php echo htmlspecialchars($m['setor']); ?></td>
                                <td><?php echo htmlspecialchars($m['ip_maquina']); ?></td>
                                <td><?php echo htmlspecialchars($m['mac_maquina']); ?></td>
                                <td>
                                    <i class="fas fa-microchip text-muted mr-1"></i>  

                                        <?php echo htmlspecialchars($m['modelo']); ?>
                                </td>
                                <td><?php echo htmlspecialchars($m['socket_placa']); ?></td>
                                <td><?php echo htmlspecialchars($m['gb_ddr']); ?></td>
                                <td><?php echo htmlspecialchars($m['vel_memoria']); ?></td>
                                <td><?php echo htmlspecialchars($m['tipo_armazenamento']); ?></td>
                                <td><?php echo htmlspecialchars($m['tamanho_armazenamento']); ?></td>
                                <td><?php echo htmlspecialchars($m['tem_placa_video']); ?></td>
                                <td><?php echo htmlspecialchars($m['modelo_monitor']); ?></td>
                                <td><?php echo htmlspecialchars($m['teclado_mouse']); ?></td>
                                <td><?php echo htmlspecialchars($m['nobreak']); ?></td>
                                <td><?php echo htmlspecialchars($m['email_maquina']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div> <div class="modal fade" id="modalEditarMaquina" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <form action="editar_maquina.php" method="POST">
            <?= campoCsrf() ?>
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Editar Máquina</h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="edit-id">
                    <div class="row">
                        <div class="col-md-6 form-group"><label>Colaborador:</label><input type="text" name="colaborador" id="edit-colaborador" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Login:</label><input type="text" name="login_maquina" id="edit-login" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Nome Máquina:</label><input type="text" name="nome_maquina" id="edit-nome_maquina" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Setor:</label><input type="text" name="setor" id="edit-setor" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>IP:</label><input type="text" name="ip_maquina" id="edit-ip" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>MAC:</label><input type="text" name="mac_maquina" id="edit-mac" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Modelo:</label><input type="text" name="modelo" id="edit-modelo" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Socket:</label><input type="text" name="socket_placa" id="edit-socket" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>GB/DDR:</label><input type="text" name="gb_ddr" id="edit-gbddr" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Vel. Memória:</label><input type="text" name="vel_memoria" id="edit-velmem" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Armazenamento:</label><input type="text" name="tipo_armazenamento" id="edit-armaz" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Tamanho:</label><input type="text" name="tamanho_armazenamento" id="edit-tam" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Vídeo:</label><input type="text" name="tem_placa_video" id="edit-video" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Monitor:</label><input type="text" name="modelo_monitor" id="edit-monitor" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Teclado/Mouse:</label><input type="text" name="teclado_mouse" id="edit-teclado" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Nobreak:</label><input type="text" name="nobreak" id="edit-nobreak" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>E-mail:</label><input type="text" name="email_maquina" id="edit-email" class="form-control"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                    <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Histórico da Máquina -->
<div class="modal fade" id="modalHistoricoMaquina" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">

            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">
                    <i class="fas fa-history mr-2"></i>
                    Histórico - <span id="hist-maq-nome"></span>
                </h5>

                <button type="button" class="close text-white" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <div class="table-responsive">

                    <table class="table table-striped table-bordered mb-0">
                        <thead>
                            <tr>
                                <th>Período / Data</th>
                                <th>Máquina</th>
                                <th>Colaborador Anterior</th>
                                <th>Setor Anterior</th>
                                <th>Login Anterior</th>
                                <th>IP Anterior</th>
                            </tr>
                        </thead>

                        <tbody id="tabela-historico-maquina-corpo">
                            <!-- JavaScript vai inserir os registros aqui -->
                        </tbody>
                    </table>

                </div>
            </div>

            <div class="modal-footer">
                <button type="button"
                        class="btn btn-secondary"
                        data-dismiss="modal">
                    Fechar
                </button>
            </div>

        </div>
    </div>
</div>


<div class="modal fade" id="modalCadastroMaquina" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <form action="actions/salvar/salvar_maquina.php" method="POST">
            <?= campoCsrf() ?> 
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Cadastrar Nova Máquina</h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 form-group"><label>Colaborador:</label><input type="text" name="colaborador" class="form-control" required></div>
                        <div class="col-md-6 form-group"><label>Login:</label><input type="text" name="login_maquina" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Nome Máquina:</label><input type="text" name="nome_maquina" class="form-control" required></div>
                        <div class="col-md-6 form-group"><label>Setor:</label><input type="text" name="setor" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>IP:</label><input type="text" name="ip_maquina" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>MAC:</label><input type="text" name="mac_maquina" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Modelo:</label><input type="text" name="modelo" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Socket:</label><input type="text" name="socket_placa" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>GB/DDR:</label><input type="text" name="gb_ddr" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Vel. Memória:</label><input type="text" name="vel_memoria" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Armazenamento:</label><input type="text" name="tipo_armazenamento" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Tamanho:</label><input type="text" name="tamanho_armazenamento" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Vídeo:</label><input type="text" name="tem_placa_video" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Monitor:</label><input type="text" name="modelo_monitor" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Teclado/Mouse:</label><input type="text" name="teclado_mouse" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>Nobreak:</label><input type="text" name="nobreak" class="form-control"></div>
                        <div class="col-md-6 form-group"><label>E-mail:</label><input type="text" name="email_maquina" class="form-control"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                    <button type="submit" class="btn btn-success">Salvar Nova Máquina</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap4.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
function escaparHtml(valor) {
    return $('<div>').text(valor ?? '').html();
}

$(document).ready(function() {
    // 1. Definição da busca personalizada para Empresa (fora do initComplete)
    $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
        var setor = data[5]; 
        var filtro = $('#filtro-empresa').val();
        if (!filtro) return true;
        
        var ehEmpresaB = setor.includes('(EMPRESA B)');
        if (filtro === 'EMPRESA B') return ehEmpresaB;
        if (filtro === 'EMPRESA A') return !ehEmpresaB;
        return true;
    });

    // 2. Inicialização única da tabela
    var table = $('#tabela-maquinas').DataTable({
        "dom": 'lrtip',
        "paging": false, 
        "info": false,
        "language": { "url": "//cdn.jsdelivr.net/gh/DataTables/Plugins/i18n/pt-BR.json" },
        "orderCellsTop": true,
        "initComplete": function () {
        var api = this.api();

        // 1. Cria a linha de filtros
        var filterRow = $('<tr id="filter-row"></tr>').appendTo('#tabela-maquinas thead');
        
        api.columns().every(function () {
            var column = this;
            var cell = $('<th></th>').appendTo(filterRow);
            
            if (column.index() === 0) return;

               var select = $('<select class="form-control form-control-sm"><option value="">Filtrar...</option></select>')
                .appendTo(cell)
                .on('change', function () {
                    var val = $.fn.dataTable.util.escapeRegex($(this).val());
                    column.search(val ? '^' + val + '$' : '', true, false).draw();
                });

           
            var input = $('<input type="text" placeholder="Buscar..." class="form-control form-control-sm">')
                .appendTo(cell)
                .on('keyup change', function () { // Adicionamos 'change' também
                    if (column.search() !== this.value) {
                        column.search(this.value).draw(); // AQUI É A MÁGICA: ele avisa o DataTables
                    }
                });

           

            column.data().unique().sort().each(function (d, j) {
                const texto = $('<div>').html(d).text().trim();
                if (texto) select.append(new Option(texto, texto));
            });
        });
    }
    });

    $('#filtro-empresa').on('change', function() {
        table.draw();
    });

    window.filtrarCards = function(termo) {
        $('.filtro-custom').val(''); // Limpa inputs de coluna
        $('#filtro-busca').val(''); // Limpa busca geral
        $('#filtro-empresa').val(''); // Limpa select de empresa
        
        table.search('').columns().search('').draw(); // Reseta tudo
        
        if (termo !== "") {
            table.column(8).search(termo, false, false).draw();
        }
    }; 
    
   $('.btn-editar').on('click', function() {
    $('#edit-id').val($(this).data('id'));
    $('#edit-colaborador').val($(this).data('colaborador'));
    $('#edit-login').val($(this).data('login'));
    $('#edit-nome_maquina').val($(this).data('nome'));
    $('#edit-setor').val($(this).data('setor'));
    $('#edit-ip').val($(this).data('ip'));
    $('#edit-mac').val($(this).data('mac'));
    $('#edit-modelo').val($(this).data('modelo'));
    $('#edit-socket').val($(this).data('socket'));
    $('#edit-gbddr').val($(this).data('gbddr'));
    $('#edit-velmem').val($(this).data('velmem'));
    $('#edit-armaz').val($(this).data('armaz'));
    $('#edit-tam').val($(this).data('tam'));
    $('#edit-video').val($(this).data('video'));
    $('#edit-monitor').val($(this).data('monitor'));
    $('#edit-teclado').val($(this).data('teclado'));
    $('#edit-nobreak').val($(this).data('nobreak'));
    $('#edit-email').val($(this).data('email'));
});
}); 

$(document).ready(function() {

    $('.btn-historico-maquina').on('click', function() {

        const maquinaId = $(this).data('id');
        const nomeMaquina = $(this).data('nome');

        // Atualiza o título do modal
        $('#hist-maq-nome').text(nomeMaquina);

        // Mostra carregamento
        $('#tabela-historico-maquina-corpo').html(`
            <tr>
                <td colspan="6" class="text-center">
                    Carregando histórico...
                </td>
            </tr>
        `);

        $.ajax({
            url: 'actions/buscar/buscar_historico_maquina.php',
            type: 'GET',
            data: {
                id: maquinaId
            },
            dataType: 'json',

            success: function(response) {

                const tbody = $('#tabela-historico-maquina-corpo');
                tbody.html('');

                // Caso o PHP retorne algum erro
                if (response.erro) {
                    console.error(response.erro);

                    tbody.html(`
                        <tr>
                            <td colspan="6" class="text-center text-danger">
                                Erro ao carregar o histórico.
                            </td>
                        </tr>
                    `);

                    return;
                }

                // Nenhum histórico encontrado
                if (!response || response.length === 0) {

                    tbody.html(`
                        <tr>
                            <td colspan="6" class="text-center text-muted">
                                Nenhuma alteração registrada para esta máquina ainda.
                            </td>
                        </tr>
                    `);

                    return;
                }

                // Monta as linhas do histórico
                response.forEach(function(item) {

                    const linha = `
                        <tr>
                            <td>${escaparHtml(item.data_registro)}</td>
                            <td>${escaparHtml(item.nome_maquina)}</td>
                            <td>${escaparHtml(item.colaborador_anterior)}</td>
                            <td>${escaparHtml(item.setor_anterior)}</td>
                            <td>${escaparHtml(item.login_maquina_anterior)}</td>
                            <td>${escaparHtml(item.ip_maquina_anterior)}</td>
                        </tr>
                    `;

                    tbody.append(linha);
                });
            },

            error: function(xhr, status, error) {

                console.error('Erro AJAX:', error);

                $('#tabela-historico-maquina-corpo').html(`
                    <tr>
                        <td colspan="6" class="text-center text-danger">
                            Erro ao carregar o histórico.
                        </td>
                    </tr>
                `);
            }
        });

    });

});
</script> 
</body> 
</html> 