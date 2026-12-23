<?php
// emails.php
require_once 'config/conexao.php'; 

try {
    
    $sql = "SELECT * FROM emails_corp ORDER BY id ASC"; 
    $stmt = $pdo->query($sql);
    $emails = $stmt->fetchAll(PDO::FETCH_ASSOC);

   
    $total_emails = 0;
    if (!empty($emails)) {
        $total_emails = count($emails); 
    }
    
    $total_a = 0;
    $total_b = 0;
    $total_c = 0; 
    $total_d = 0;
    $total_e = 0;   
    $total_f = 0;
    
    
    // Regra estrita de separação
    foreach ($emails as $em) {
        $empresa = strtoupper(trim($em['empresa'] ?? ''));
        $email_completo = strtoupper(trim($em['email_corporativo'] ?? ''));

        if (strpos($empresa, 'EMPRESA A') !== false) {
            $total_a++;
        } 
        elseif (strpos($empresa, 'EMPRESA B') !== false) {
            $total_b++;
        }
        elseif (strpos($empresa, 'EMPRESA C') !== false) {
            $total_c++;
        }
        elseif (strpos($empresa, 'EMPRESA D') !== false) {
            $total_d++;
        }
        elseif (strpos($empresa, 'EMPRESA E') !== false) {
            $total_e++;
        }
         elseif (strpos($empresa, 'EMPRESA F') !== false) {
            $total_f++;
        }
    } 
    
} catch (PDOException $e) {
    falhaBanco($e);
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoramento TI - E-mails Corporativos</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <style>
        body { overflow-x: hidden; }
        .card-header-custom {
            background-color: #0d3b66;
            color: white;
        }
        .status-em-uso {
            background-color: #28a745; 
            color: white;
            font-weight: bold;
            font-size: 0.85rem;
        }
        .status-vago {
            background-color: #dc3545; 
            color: white;   
            font-weight: bold;
            font-size: 0.85rem;
        }
        .tabela-rolagem-vertical {
            max-height: 720px; 
            overflow-y: auto; 
        }

        .logo-card {
            width: 80px;      
            height: 80px;      
            object-fit: contain; 
        }

      
        .logo-card[alt="Logo Outlook"] {
            width: 50px;
            height: 50px; 
        } 

        
        .card-animado {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .card-animado:hover {
            transform: scale(1.03); 
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15) !important;
            z-index: 10;
        }

        /* =========================================================
          TEMA ESCURO — mesmo visual da Central de Monitoramento
        ========================================================= */
        html { background:#0b1625; }
        body, body.bg-light { min-height:100vh; background:radial-gradient(ellipse at 10% 0%, #1b3a5c 0%, transparent 45%), #0b1625 fixed !important; color:#e6eef8; }
        .text-muted { color:#9fb3c8 !important; }

        /* Cards */
        .card { background:linear-gradient(145deg, #16273a, #101b2a 75%) !important; border-color:#26405a !important; color:#e6eef8; box-shadow:0 6px 18px #0005 !important; }

        /* Cards das empresas: 7 na mesma linha (telas grandes) */
        @media (min-width:1200px) {
            .row.justify-content-center > .col-xl-2 { flex:0 0 14.2857%; max-width:14.2857%; padding-left:8px; padding-right:8px; }
        }
        .card-clicavel .card-body { padding:18px 16px !important; }

        /* Cor de cada empresa: faixa no topo, número, ícone e brilho no canto */
        .card-clicavel[data-empresa=""]            { --acc:#62c8ff; }
        .card-clicavel[data-empresa="EMPRESA A"]       { --acc:#42e3a0; }
        .card-clicavel[data-empresa="EMPRESA B"]      { --acc:#38d9e8; }
        .card-clicavel[data-empresa="EMPRESA C"] { --acc:#ffcb66; }
        .card-clicavel[data-empresa="EMPRESA D"]   { --acc:#b18cff; }
        .card-clicavel[data-empresa="EMPRESA E"]     { --acc:#ff737e; }
        .card-clicavel[data-empresa="EMPRESA F"]   { --acc:#c6d7ea; }
        .card-clicavel { border:1px solid #26405a !important; border-top:3px solid var(--acc) !important;
            background:radial-gradient(ellipse at 100% 0%, color-mix(in srgb, var(--acc) 14%, transparent), transparent 70%), linear-gradient(145deg, #16273a, #101b2a 75%) !important; }
        .card-clicavel h6 { color:#9fb3c8 !important; font-size:.72rem !important; letter-spacing:.5px; white-space:nowrap; }
        .card-clicavel span.small { font-size:.72rem !important; white-space:nowrap; }
        .card-clicavel h2 { color:var(--acc) !important; }
        .card-clicavel i.fas { color:var(--acc) !important; filter:drop-shadow(0 0 6px color-mix(in srgb, var(--acc) 55%, transparent)); }
        .card-animado:hover { transform:translateY(-3px); box-shadow:0 0 0 1px var(--acc), 0 8px 22px #0006 !important; }

        /* Logos (Outlook, Empresa A, Empresa B) numa pastilha branca para não sumirem no escuro */
        .card-clicavel img { background:transparent !important; padding:0; width:72px !important; height:46px !important; object-fit:contain; flex-shrink:0; filter:drop-shadow(0 0 6px color-mix(in srgb, var(--acc) 45%, transparent)); }
        .card-clicavel img[alt="Logo Empresa A"] { transform:scale(1.6); transform-origin:center; }
        /* Barra azul dos filtros */
        .card-header-custom { background:#0a2440 !important; border-bottom:1px solid #26405a; }
        .card-header-custom label { color:#7d90a6 !important; font-size:.68rem; letter-spacing:.8px; margin-bottom:3px !important; }
        .card-header-custom .form-control { height:32px; background:#0b1625; border:1px solid #2f4a66; border-radius:6px; color:#e6eef8; font-size:13px; }
        .card-header-custom .form-control:focus { background:#0b1625; border-color:#62c8ff; box-shadow:0 0 0 2px #62c8ff33; color:#fff; }
        .card-header-custom .form-control::placeholder { color:#6f8399; }
        .card-header-custom select.form-control option { background:#16273a; color:#fff; }

        /* Tabela */
        .table { color:#e6eef8; }
        .table td, .table th { border-color:#263a50 !important; vertical-align:middle; }
        .table thead th { background:#1b2a3d !important; color:#c6d7ea !important; border-bottom:2px solid #2f5b82 !important; font-size:.74rem; text-transform:uppercase; letter-spacing:.5px; position:sticky; top:0; z-index:2; }
        .table-striped tbody tr:nth-of-type(odd) { background:#ffffff06; }
        .table-hover tbody tr:hover { background:#1c3045; color:#fff; }
        .table td.font-weight-bold { color:#fff; }

        /* Selos EM USO / VAGO no estilo neon */
        .status-em-uso, .status-vago { background:transparent !important; border-radius:20px; font-size:.72rem !important; letter-spacing:.5px; }
        .status-em-uso { color:#42e3a0 !important; border:1px solid #42e3a0; box-shadow:0 0 8px #42e3a055, inset 0 0 8px #42e3a022; }
        .status-vago   { color:#ff737e !important; border:1px solid #ff737e; box-shadow:0 0 8px #ff737e55, inset 0 0 8px #ff737e22; }

        /* Janelas (adicionar / editar) — estilo painel de cadastro */
        .modal-content { background:#14243a; color:#e6eef8; border-color:#26405a; }
        .modal-header { border:0; }
        .modal-header.bg-primary { background:linear-gradient(90deg, #1976c5, #0f4f8a) !important; }
        .modal-header.bg-success { background:linear-gradient(90deg, #1e9e5a, #11673a) !important; }
        .modal-body { background:#101b2a; }
        .modal-footer, .modal-footer.bg-light { background:#14243a !important; border-color:#26405a; }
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

       <div class="row justify-content-center">

            <div class="col-xl-2 col-md-4 mb-3">
                <div class="card shadow-sm border-left border-primary h-100 card-clicavel card-animado" data-empresa="" style="cursor: pointer;">
                    <div class="card-body d-flex justify-content-between align-items-center py-4">
                        <div>
                            <h6 class="text-muted text-uppercase small font-weight-bold" style="font-size: 0.85rem; margin-bottom: 5px;">Total de Contas</h6>
                            <h2 class="font-weight-bold text-primary mb-0" style="font-size: 2rem;"><?php echo $total_emails; ?></h2>
                            <span class="text-muted small" style="font-size: 0.8rem;">Contas cadastradas</span>
                        </div>
                         <i class="fas fa-envelope-open-text fa-2x"></i>
                    </div>
                </div>
            </div>

            <div class="col-xl-2 col-md-4 mb-3">
                <div class="card shadow-sm border-left border-success h-100 card-clicavel card-animado" data-empresa="EMPRESA A" style="cursor: pointer;">
                    <div class="card-body d-flex justify-content-between align-items-center py-4">
                        <div>
                            <h6 class="text-muted text-uppercase small font-weight-bold" style="font-size: 0.85rem; margin-bottom: 5px;">Empresa A</h6>
                            <h2 class="font-weight-bold text-success mb-0" style="font-size: 2rem;"><?php echo $total_a; ?></h2>
                            <span class="text-muted small" style="font-size: 0.8rem;">Contas ativas/vagas</span>
                        </div>
                        <i class="fas fa-building fa-2x text-muted"></i>
                    </div>
                </div>
            </div>

            <div class="col-xl-2 col-md-4 mb-3">
                <div class="card shadow-sm border-left border-info h-100 card-clicavel card-animado" data-empresa="EMPRESA B" style="cursor: pointer;">
                    <div class="card-body d-flex justify-content-between align-items-center py-4">
                        <div>
                            <h6 class="text-muted text-uppercase small font-weight-bold" style="font-size: 0.85rem; margin-bottom: 5px;">Empresa B</h6>
                            <h2 class="font-weight-bold text-info mb-0" style="font-size: 2rem;"><?php echo $total_b; ?></h2>
                            <span class="text-muted small" style="font-size: 0.8rem;">Contas ativas/vagas</span>
                        </div>
                        <i class="fas fa-building fa-2x text-muted"></i>
                    </div>
                </div>
            </div>

            <div class="col-xl-2 col-md-4 mb-3">
                <div class="card shadow-sm border-left border-warning h-100 card-clicavel card-animado" data-empresa="EMPRESA C" style="cursor: pointer;">
                    <div class="card-body d-flex justify-content-between align-items-center py-4">
                        <div>
                            <h6 class="text-muted text-uppercase small font-weight-bold" style="font-size: 0.85rem; margin-bottom: 5px;">EMPRESA C</h6>
                            <h2 class="font-weight-bold text-warning mb-0" style="font-size: 2rem;"><?php echo $total_c; ?></h2>
                            <span class="text-muted small" style="font-size: 0.8rem;">Contas ativas/vagas</span>
                        </div>
                        <i class="fas fa-boxes fa-2x text-warning"></i>
                    </div>
                </div>
            </div>

            <div class="col-xl-2 col-md-4 mb-3">
                <div class="card shadow-sm border-left border-primary h-100 card-clicavel card-animado" data-empresa="EMPRESA D" style="cursor: pointer; border-left-color: #6f42c1 !important;">
                    <div class="card-body d-flex justify-content-between align-items-center py-4">
                        <div>
                            <h6 class="text-muted text-uppercase small font-weight-bold" style="font-size: 0.85rem; margin-bottom: 5px;">Empresa D</h6>
                            <h2 class="font-weight-bold mb-0" style="font-size: 2rem; color: #6f42c1;"><?php echo $total_d; ?></h2>
                            <span class="text-muted small" style="font-size: 0.8rem;">Contas ativas/vagas</span>
                        </div>
                        <i class="fas fa-industry fa-2x" style="color: #6f42c1;"></i>
                    </div>
                </div>
            </div>

            <div class="col-xl-2 col-md-4 mb-3">
                <div class="card shadow-sm border-left border-danger h-100 card-clicavel card-animado" data-empresa="EMPRESA E" style="cursor: pointer;">
                    <div class="card-body d-flex justify-content-between align-items-center py-4">
                        <div>
                            <h6 class="text-muted text-uppercase small font-weight-bold" style="font-size: 0.85rem; margin-bottom: 5px;">Empresa E</h6>
                            <h2 class="font-weight-bold text-danger mb-0" style="font-size: 2rem;"><?php echo $total_e; ?></h2>
                            <span class="text-muted small" style="font-size: 0.8rem;">Contas ativas/vagas</span>
                        </div>
                        <i class="fas fa-globe fa-2x text-danger"></i>
                    </div>
                </div>
            </div>

            <div class="col-xl-2 col-md-4 mb-3">
                <div class="card shadow-sm border-left border-dark h-100 card-clicavel card-animado" data-empresa="EMPRESA F" style="cursor: pointer;">
                    <div class="card-body d-flex justify-content-between align-items-center py-4">
                        <div>
                            <h6 class="text-muted text-uppercase small font-weight-bold" style="font-size: 0.85rem; margin-bottom: 5px;">Empresa F</h6>
                            <h2 class="font-weight-bold text-dark mb-0" style="font-size: 2rem;"><?php echo $total_f; ?></h2>
                            <span class="text-muted small" style="font-size: 0.8rem;">Contas ativas/vagas</span>
                        </div>
                        <i class="fas fa-building fa-2x text-dark"></i>
                    </div>
                </div>
            </div>


        </div>

        <div class="card shadow-sm mb-5">
            <div class="card-header card-header-custom d-flex flex-wrap justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-list mr-2"></i> Lista de E-mails Corporativos</h5>
                
                <div class="d-flex flex-wrap align-items-center my-2 my-md-0">
                    <div class="mr-2">
                        <label class="text-white mb-0 font-weight-bold small text-uppercase">Pesquisa Geral:</label>
                        <input type="text" id="filtro-geral" class="form-control form-control-sm" placeholder="Digite algo...">
                    </div>
                    <div class="mr-2">
                        <label id="lbl-empresa" class="text-white mb-0 font-weight-bold small text-uppercase">Empresa:</label>
                        <select id="filtro-empresa" class="form-control form-control-sm filtro-tabela" style="width: 150px;">
                            <option value="">Todas</option>
                            <option value="EMPRESA A">EMPRESA A</option>
                            <option value="EMPRESA B">EMPRESA B</option>
                            <option value="EMPRESA C">EMPRESA C</option>
                            <option value="EMPRESA D">EMPRESA D</option>
                            <option value="EMPRESA E">EMPRESA E</option>  
                            <option value="EMPRESA F">EMPRESA F</option>
                        </select>
                    </div>

                    <div class="mr-2">
                        <label id="lbl-status" class="text-white mb-0 font-weight-bold small text-uppercase">Status:</label>
                        <select id="filtro-status" class="form-control form-control-sm filtro-tabela" style="width: 130px;">
                            <option value="">Todos</option>
                            <option value="EM USO">EM USO</option>
                            <option value="VAGO">VAGO</option>  
                        </select>
                    </div>

                   <div class="mr-2">
                            <label class="text-white mb-0 font-weight-bold small text-uppercase">Colaborador:</label>
                            <select id="filtro-nome" class="form-control form-control-sm filtro-tabela" style="width: 150px;">
                                <option value="">Todos</option>
                                <?php
                                $nomes = array_unique(array_column($emails, 'nome_colaborador'));
                                sort($nomes);
                                foreach ($nomes as $n) { echo "<option value='".htmlspecialchars($n)."'>".htmlspecialchars($n)."</option>"; }
                                ?>
                            </select>
                        </div>

                        <div class="mr-2">
                            <label class="text-white mb-0 font-weight-bold small text-uppercase">Setor:</label>
                            <select id="filtro-setor" class="form-control form-control-sm filtro-tabela" style="width: 150px;">
                                <option value="">Todos</option>
                                <?php
                                $setores = array_unique(array_column($emails, 'setor'));
                                sort($setores);
                                foreach ($setores as $s) { echo "<option value='".htmlspecialchars($s)."'>".htmlspecialchars($s)."</option>"; }
                                ?>
                            </select>
                        </div>
                </div>
                
               <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#modalCadastroEmail">
                    <i class="fas fa-plus mr-1"></i> Adicionar Novo E-mail
                </button>
            </div>
            
            <div class="card-body p-0" style="width: 100%; overflow: hidden;">
                <div class="table-responsive tabela-rolagem-vertical" style="display: block; width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch;">
                    <table class="table table-hover table-striped mb-0" style="width: 1300px; min-width: 100%;">
                        <thead class="thead-light">
                            <tr>
                                <th style="width: 60px;" class="text-center">ID</th>
                                <th style="width: 250px;">Nome do Colaborador</th>
                                <th style="width: 280px;">E-mail Corporativo</th>
                                <th style="width: 180px;">Setor</th>
                                <th style="width: 140px;">Empresa</th>
                                <th style="width: 120px;">Status</th>
                                <th style="width: 110px;" class="text-center">Ações</th>
                            </tr>
                        </thead> 
                        <tbody> 
                            <?php if (empty($emails)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">Nenhum e-mail corporativo cadastrado no momento.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($emails as $em): ?>
                                    <tr class="linha-email" 
                                        data-empresa="<?php echo htmlspecialchars(strtoupper($em['empresa'] ?? '')); ?>" 
                                        data-status="<?php echo htmlspecialchars(strtoupper($em['status'] ?? '')); ?>"
                                        data-nome="<?php echo htmlspecialchars(strtoupper($em['nome_colaborador'] ?? '')); ?>"
                                        data-email="<?php echo htmlspecialchars(strtoupper($em['email_corporativo'] ?? '')); ?>">
                                        
                                        <td class="text-center font-weight-bold text-muted"><?php echo htmlspecialchars($em['id']); ?></td>
                                        <td class="font-weight-bold"><?php echo htmlspecialchars($em['nome_colaborador'] ?? '---'); ?></td>
                                        <td><?php echo htmlspecialchars($em['email_corporativo']); ?></td>
                                        
                                        <td><?php echo htmlspecialchars($em['setor'] ?? '---'); ?></td>
                                        <td class="small font-weight-bold text-uppercase"><?php echo htmlspecialchars($em['empresa'] ?? '---'); ?></td>
                                        <td>
                                            <span class="badge px-3 py-2 <?php echo (strtoupper($em['status']) === 'EM USO') ? 'status-em-uso' : 'status-vago'; ?>">
                                                <?php echo htmlspecialchars($em['status']); ?>
                                            </span>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-primary btn-sm mx-1 btn-editar" 
                                             data-toggle="modal" 
                                             data-target="#modalEditarEmail"
                                             data-id="<?php echo $em['id']; ?>"
                                             data-nome="<?php echo htmlspecialchars($em['nome_colaborador']); ?>"
                                             data-email="<?php echo htmlspecialchars($em['email_corporativo']); ?>"
                                             data-setor="<?php echo htmlspecialchars($em['setor']); ?>"
                                             data-empresa="<?php echo htmlspecialchars($em['empresa']); ?>"
                                             data-status="<?php echo htmlspecialchars($em['status']); ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <form action="actions/excluir/excluir_email.php" method="POST" class="d-inline" onsubmit="return confirm('Tem certeza que deseja apagar este e-mail?');"><?= campoCsrf() ?><input type="hidden" name="id" value="<?= (int) $em['id'] ?>"><button type="submit" class="btn btn-danger btn-sm mx-1" title="Excluir">
                                                <i class="fas fa-trash"></i>
                                            </button></form>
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


</div> <div class="modal fade" id="modalEditarEmail" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-edit mr-2"></i> Editar E-mail</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Fechar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form action="editar_email.php" method="POST">
            <?= campoCsrf() ?>
                <input type="hidden" name="id" id="edit-id">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="font-weight-bold small text-uppercase">Nome do Colaborador</label>
                        <input type="text" name="nome_colaborador" id="edit-nome" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small text-uppercase">E-mail Corporativo</label>
                        <input type="email" name="email_corporativo" id="edit-email" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small text-uppercase">Setor</label>
                        <input type="text" name="setor" id="edit-setor" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small text-uppercase">Empresa</label>
                        <select name="empresa" id="edit-empresa" class="form-control">
                            <option value="EMPRESA A">EMPRESA A</option>
                            <option value="EMPRESA B">EMPRESA B</option>
                            <option value="EMPRESA C">EMPRESA C</option>
                            <option value="EMPRESA D">EMPRESA D</option>
                            <option value="EMPRESA E">EMPRESA E</option>
                             <option value="EMPRESA F">EMPRESA F</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small text-uppercase">Status</label>
                        <select name="status" id="edit-status" class="form-control">
                            <option value="EM USO">EM USO</option>
                            <option value="VAGO">VAGO</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save mr-1"></i> Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCadastroEmail" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle mr-2"></i> Adicionar Novo E-mail</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Fechar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form action="actions/salvar/salvar_email.php" method="POST" class="modal-content">
            <?= campoCsrf() ?>
                <div class="modal-body">
                    <div class="form-group">
                        <label class="font-weight-bold small text-uppercase">Nome do Colaborador</label>
                        <input type="text" name="nome_colaborador" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small text-uppercase">E-mail Corporativo</label>
                        <input type="email" name="email_corporativo" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small text-uppercase">Setor</label>
                        <input type="text" name="setor" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small text-uppercase">Empresa</label>
                        <select name="empresa" class="form-control" required>
                            <option value="EMPRESA A">EMPRESA A</option>
                            <option value="EMPRESA B">EMPRESA B</option>
                            <option value="EMPRESA C">EMPRESA C</option>
                            <option value="EMPRESA D">EMPRESA D</option>
                            <option value="EMPRESA E">EMPRESA E</option>
                            <option value="EMPRESA F">EMPRESA F</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small text-uppercase">Status</label>
                        <select name="status" class="form-control" required>
                            <option value="EM USO">EM USO</option>
                            <option value="VAGO">VAGO</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-save mr-1"></i> Cadastrar E-mail</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function() {
    
    $('.card-clicavel').on('click', function() {
        var empresaSelecionada = $(this).data('empresa');
        $('#filtro-empresa').val(empresaSelecionada).trigger('change');
    });

    $('#filtro-geral').on('keyup', filtrarTabela);

function filtrarTabela() {
    var termoGeral  = $('#filtro-geral').val().toUpperCase(); 
    var empresaFiltro = $('#filtro-empresa').val().toUpperCase();
    var statusFiltro  = $('#filtro-status').val().toUpperCase();
    var nomeFiltro    = $('#filtro-nome').val().toUpperCase();
    var setorFiltro   = $('#filtro-setor').val().toUpperCase();

    $('.linha-email').each(function() {
        var textoLinha = $(this).text().toUpperCase(); 
        
        var empresaLinha = ($(this).data('empresa') || "").toString().toUpperCase();
        var statusLinha  = ($(this).data('status') || "").toString().toUpperCase();
        var nomeLinha    = ($(this).data('nome') || "").toString().toUpperCase();
        var setorLinha   = $(this).find('td:eq(3)').text().trim().toUpperCase();

        var bateGeral    = (termoGeral === "") || (textoLinha.indexOf(termoGeral) !== -1);
        var bateEmpresa  = (empresaFiltro === "") || (empresaLinha.indexOf(empresaFiltro) !== -1);
        var bateStatus   = (statusFiltro === "" || statusLinha === statusFiltro);
        var bateNome     = (nomeFiltro === "" || nomeLinha === nomeFiltro);
        var bateSetor    = (setorFiltro === "" || setorLinha === setorFiltro);

        if (bateGeral && bateEmpresa && bateStatus && bateNome && bateSetor) {
            $(this).show();
        } else {
            $(this).hide();
        }
    }); 
}
    $('.filtro-tabela').on('change', filtrarTabela);
    $('#pesquisa-nome').on('keyup', filtrarTabela);

    $('.btn-editar').on('click', function() {
        $('#edit-id').val($(this).data('id'));
        $('#edit-nome').val($(this).data('nome')); 
        $('#edit-email').val($(this).data('email'));
        $('#edit-setor').val($(this).data('setor')); 
        $('#edit-empresa').val($(this).data('empresa'));
        $('#edit-status').val($(this).data('status'));
    });
});
</script> 
</body>
</html>