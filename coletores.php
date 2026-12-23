<?php

require_once __DIR__ . '/config/conexao.php';

try {
    
    $sql = "SELECT * FROM coletores ORDER BY id ASC";
    $stmt = $pdo->query($sql);
    $coletores = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Coletores que fisicamente são celulares
    $coletoresCelular = ['30', '36', '38', '39', '40'];

    
    $total_coletores = count($coletores);
    $total_android = 0;
    $total_windows = 0;
    
   
    $versoes_android = [];
    $versoes_windows = [];

    
    foreach ($coletores as $c) {
        $so = strtoupper(trim($c['sistema_operacional']));
        $versao = !empty(trim($c['versao_coletor'])) ? trim($c['versao_coletor']) : 'Não Informada';

        
        if (strpos($so, 'ANDROID') !== false) {
            $total_android++;
            // Conta a versão do aparelho
            if (!isset($versoes_android[$versao])) {
                $versoes_android[$versao] = 1;
            } else {
                $versoes_android[$versao]++;
            }
        } 
       
        elseif (strpos($so, 'WINDOWS') !== false || strpos($so, 'WIN') !== false) {
            $total_windows++;
            if (!isset($versoes_windows[$versao])) {
                $versoes_windows[$versao] = 1;
            } else {
                $versoes_windows[$versao]++;
            }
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
    <title>Monitoramento TI - Coletores</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
   <style>
    /* =====================================================
       ESTRUTURA GERAL
    ===================================================== */

    body {
        overflow-x: hidden;
    }

    .card-header-custom {
        background-color: #0d3b66;
        color: white;
    }


    /* =====================================================
       STATUS DOS COLETORES
    ===================================================== */

    .status-online,
    .status-offline {
        color: #ffffff;
        font-weight: 700;
        font-size: 0.85rem;
        letter-spacing: 0.3px;

        min-width: 65px;
        text-align: center;

        border-radius: 5px;
        transition: all 0.25s ease;
    }

    .status-online {
        background-color: #00b84a;
        border: 1px solid #00ff66;

        box-shadow:
            0 0 4px rgba(0, 255, 102, 0.90),
            0 0 9px rgba(0, 255, 102, 0.60),
            0 0 15px rgba(0, 255, 102, 0.30);

        text-shadow:
            0 0 4px rgba(255, 255, 255, 0.70);
    }

    .status-offline {
        background-color: #dc2438;
        border: 1px solid #ff3b4f;

        box-shadow:
            0 0 4px rgba(255, 59, 79, 0.90),
            0 0 9px rgba(255, 59, 79, 0.60),
            0 0 15px rgba(255, 59, 79, 0.30);

        text-shadow:
            0 0 4px rgba(255, 255, 255, 0.70);
    }


    /* =====================================================
       CARDS
    ===================================================== */

    .card-clicavel {
        opacity: 0;
        animation: fadeInUp 0.6s ease-out forwards;
        transition: transform 0.2s ease;
        cursor: pointer;
    }

    .card-clicavel:hover {
        transform: scale(1.02);
    }

    #card-1 {
        animation-delay: 0.1s;
    }

    #card-2 {
        animation-delay: 0.2s;
    }

    #card-3 {
        animation-delay: 0.3s;
    }

    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }


    /* =====================================================
       DETALHES DE VERSAO
    ===================================================== */

    .versao-detalhe {
        font-size: 0.78rem;
        color: #6c757d;
        background: #f8f9fa;
        padding: 2px 6px;
        border-radius: 4px;
        margin-right: 4px;
        display: inline-block;
        margin-top: 4px;
        border: 1px solid #e9ecef;
    }


    /* =====================================================
       TABELA
    ===================================================== */

    .tabela-rolagem-vertical {
        max-height: 720px;
        overflow-y: auto;
    }

    .tipo-device-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
    border: 1px solid transparent;
}

.tipo-device-badge i {
    font-size: 13px;
}

.tipo-device-coletor {
    background: #eef2f7;
    color: #495057;
    border-color: #d6dbe1;
}

.tipo-device-celular {
    background: #fff3cd;
    color: #856404;
    border-color: #ffe69c;
}

/* =====================================================
   RANGE (FAIXA DE REDE) DOS COLETORES
===================================================== */

.card-range {
    opacity: 0;
    animation: fadeInUp 0.6s ease-out forwards;
    animation-delay: 0.4s;
}

.range-lista {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.range-chip {
    flex: 1 1 180px;
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 12px 16px;
    background: #fff;
    border: 2px solid #5b8db8;
    border-radius: 10px;
    box-shadow: 0 3px 8px rgba(13, 59, 102, 0.22);
    cursor: pointer;
    transition: border-color .15s, background .15s, box-shadow .15s;
}

.range-chip:hover {
        border-color: #0d3b66;
    box-shadow: 0 3px 10px rgba(13, 59, 102, 0.20);
}

.range-chip.ativo {
    border-color: #0d3b66;
    background: #eef5fc;
    box-shadow: 0 3px 10px rgba(13, 59, 102, 0.25);
}

.range-chip .range-num {
    font-size: 2.1rem;
    font-weight: 800;
    color: #0d3b66;
    line-height: 1;
    min-width: 32px;
}

.range-chip .range-nome {
    font-weight: 700;
    color: #0d3b66;
    font-size: 1.1rem;
}

.range-chip small {
    display: block;
    color: #6c757d;
    font-size: .95rem;
    font-weight: 600;
    margin-top: 2px;
}

.range-toggle {
    width: 150px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    text-align: left;
    background: #fff;
}

.range-menu {
    min-width: 170px;
    max-height: 280px;
    overflow-y: auto;
    font-size: .88rem;
}

.range-menu .dropdown-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
}

.range-menu .dropdown-item.active,
.range-menu .dropdown-item:active {
    background: #0d3b66;
    color: #fff;
}

.range-qtd-badge {
    background: #e9ecef;
    color: #0d3b66;
    font-weight: 700;
    border-radius: 10px;
    padding: 1px 9px;
    font-size: .78rem;
}

.range-menu .dropdown-item.active .range-qtd-badge {
    background: #fff;
}
</style>
</head>

<body class="bg-light">

<?php include 'includes/sidebar.php'; ?>

<div class="main-content-wrapper p-3">

    <div class="container-fluid p-0">

       <div class="row mb-4">
            <div class="col-md-4 mb-3 mb-md-0">
                <div class="card shadow-sm border-left border-success h-100 card-clicavel">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted text-uppercase small font-weight-bold">Capacidade Total</h6>
                            <h2 class="font-weight-bold text-primary mb-0"><?php echo $total_coletores; ?></h2>
                            <span class="text-muted small">Dispositivos monitorados</span>
                        </div>
                        <i class="fas fa-boxes fa-3x text-muted" style="opacity: 0.3;"></i>
                    </div>
                </div>
            </div>

            <div class="col-md-4 mb-3 mb-md-0">
                <div class="card shadow-sm border-left border-info h-100 card-clicavel" data-so="ANDROID">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <h6 class="text-muted text-uppercase small font-weight-bold">Coletores Android</h6>
                                <h2 class="font-weight-bold text-success mb-0"><?php echo $total_android; ?></h2>
                            </div>
                            <i class="fab fa-android fa-3x text-success"></i>
                        </div>
                        <div class="mt-2">
                            <?php foreach ($versoes_android as $ver => $qtd): ?>
                                <span class="versao-detalhe">
                                    <strong><?php echo htmlspecialchars($ver); ?>:</strong> <?php echo $qtd; ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div> 

            <div class="col-md-4">
                <div class="card shadow-sm border-left border-info h-100 card-clicavel" data-so="WINDOWS">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <h6 class="text-muted text-uppercase small font-weight-bold">Coletores Windows</h6>
                                <h2 class="font-weight-bold text-info mb-0"><?php echo $total_windows; ?></h2>
                            </div>
                            <i class="fab fa-windows fa-3x text-info"></i>
                        </div>
                        <div class="mt-2">
                            <?php foreach ($versoes_windows as $ver => $qtd): ?>
                                <span class="versao-detalhe">
                                    <strong><?php echo htmlspecialchars($ver); ?>:</strong> <?php echo $qtd; ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div> 
        </div> 

        <div class="card shadow-sm border-left border-primary mb-4 card-range">
            <div class="card-body py-3">
                <div class="d-flex align-items-center mb-2">
                    <i class="fas fa-network-wired text-primary mr-2"></i>
                    <h6 class="text-muted text-uppercase small font-weight-bold mb-0">Coletores por Range</h6>
                    <span class="ml-auto small text-muted">Clique para filtrar</span>
                </div>
                <div id="range-lista" class="range-lista"></div>
            </div>
        </div>

        <div class="card shadow-sm mb-5">
            <div class="card-header card-header-custom d-flex flex-wrap justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-list mr-2"></i> Lista de Coletores</h5>
                
                <div class="d-flex flex-wrap align-items-center my-2 my-md-0">

                    <div class="mr-2">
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
                    <div class="mr-2">
                        <label id="label-setor" class="text-white mb-0 font-weight-bold small text-uppercase">Setor:</label>
                        <select id="filtro-setor" class="form-control form-control-sm filtro-tabela" style="width: 160px;">
                            <option value="">Todos os Setores</option>
                            <option value="EXPEDICAO EMPRESA B">Expedição Empresa B</option>
                            <option value="CARREGAMENTO">Carregamento</option>
                            <option value="EXPEDICAO">Expedição</option>
                            <option value="RECEBIMENTO">Recebimento</option>
                            <option value="TI">TI</option> 
                        </select>
                    </div>

                    <div class="mr-2">
                        <label id="label-versao" class="text-white mb-0 font-weight-bold small text-uppercase">Versão:</label>
                        <select id="filtro-versao" class="form-control form-control-sm filtro-tabela" style="width: 140px;">
                            <option value="">Todas</option>
                            <option value="SKORPIO X3">Skorpio X3</option>
                            <option value="SKORPIO X4">Skorpio X4</option>
                            <option value="SKORPIO X5">Skorpio X5</option>  
                             <option value="COMPEX">Compex</option> 
                        </select>
                    </div>

                    <div>
                        <label id="label-so" class="text-white mb-0 font-weight-bold small text-uppercase">SIS. OPERACIONAL:</label>
                        <select id="filtro-so" class="form-control form-control-sm filtro-tabela" style="width: 120px;">
                            <option value="">Todos</option>
                            <option value="ANDROID">ANDROID</option>
                            <option value="WINDOWS">WINDOWS</option> 
                        </select>
                    </div>

                    <div class="ml-2">
                        <label class="text-white mb-0 font-weight-bold small text-uppercase">Range:</label>
                        <input type="hidden" id="filtro-range" value="">
                        <div class="dropdown">
                            <button type="button" id="range-toggle"
                                    class="form-control form-control-sm dropdown-toggle range-toggle"
                                    data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <span id="range-rotulo">Todas</span>
                                <span class="range-qtd-badge ml-auto mr-1" id="range-rotulo-qtd">0</span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-right range-menu"
                                 id="range-menu" aria-labelledby="range-toggle"></div>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#modalNovoColetor">
                    <i class="fas fa-plus mr-1"></i> Adicionar Novo Coletor
                </button>
            </div>
            <div class="card-body p-0" style="width: 100%; overflow: hidden;">
               <div class="table-responsive tabela-rolagem-vertical">
                    <table class="table table-hover table-striped mb-0" style="width: 1300px; min-width: 100%;">
                        <thead class="thead-light">
                            <tr>
                                <th style="width: 60px;" class="text-center">ID</th>
                                <th style="width: 100px;">Nº Coletor</th>
                                <th style="width: 110px;">Status</th>
                                <th style="width: 300px;">Observação</th>
                                <th style="width: 140px;">IP</th>
                                <th style="width: 160px;">MAC Address</th>
                                <th style="width: 130px;">Versão</th>
                                <th style="width: 180px;">Setor</th>
                                <th style="width: 180px;">Sistema Operacional</th>
                                <th style="width: 110px;" class="text-center">Ações</th>
                            </tr>
                        </thead> 
                        <tbody> 
                            <?php if (empty($coletores)): ?>
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-4">Nenhum coletor cadastrado no momento.</td>
                                </tr>
                            <?php else: ?>
                              <?php foreach ($coletores as $c): 

                                    $v_linha = !empty(trim($c['versao_coletor']))
                                        ? trim($c['versao_coletor'])
                                        : 'Não Informada';

                                    $ehCelular = in_array(
                                        (string)$c['numero_coletor'],
                                        $coletoresCelular,
                                        true
                                    );

                                    
                                    // Range = 3º número do IP (A.B.X.D)
                                    $ipLinha = trim((string)$c['ip']);
                                    $rangeLinha = filter_var($ipLinha, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                                        ? explode('.', $ipLinha)[2]
                                        : 'SEMIP';

                                ?>
                               <tr class="linha-coletor"
                                    data-id="<?php echo $c['id']; ?>"
                                    data-setor="<?php echo htmlspecialchars($c['setor']); ?>"
                                    data-versao="<?php echo htmlspecialchars(strtoupper($v_linha)); ?>"
                                    data-so="<?php echo htmlspecialchars(strtoupper($c['sistema_operacional'])); ?>"
                                    data-range="<?php echo htmlspecialchars($rangeLinha); ?>">
                                        <td class="text-center font-weight-bold text-muted"><?php echo htmlspecialchars($c['id']); ?></td>
                                        <td class="text-nowrap">
                                            <div class="d-flex align-items-center" style="gap:8px;">

                                                <?php if ($ehCelular): ?>
                                                    <span class="tipo-device-badge tipo-device-celular" title="Celular utilizado como coletor">
                                                        <i class="fas fa-mobile-alt"></i>
                                                        CELULAR
                                                    </span>
                                                <?php else: ?>
                                                    <span class="tipo-device-badge tipo-device-coletor" title="Coletor de dados">
                                                        <i class="fas fa-barcode"></i>
                                                        COLETOR
                                                    </span>
                                                <?php endif; ?>

                                                <strong><?php echo htmlspecialchars($c['numero_coletor']); ?></strong>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge px-3 py-2 status-coletor <?php echo (strtoupper($c['status']) === 'ONLINE') ? 'status-online' : 'status-offline'; ?>">
                                                <?php echo htmlspecialchars($c['status']); ?>
                                            </span>
                                        </td>
                                        <td style="max-width: 250px;" class="text-truncate" title="<?php echo htmlspecialchars($c['observacao']); ?>">
                                            <?php echo htmlspecialchars($c['observacao']); ?>
                                        </td>
                                        <td class="font-weight-bold text-info"><?php echo htmlspecialchars($c['ip']); ?></td>
                                        <td class="text-muted small"><?php echo htmlspecialchars($c['mac']); ?></td>
                                        <td><?php echo htmlspecialchars($c['versao_coletor']); ?></td>
                                        <td><?php echo htmlspecialchars($c['setor']); ?></td>
                                        <td>
                                            <i class="<?php echo (stripos($c['sistema_operacional'], 'ANDROID') !== false) ? 'fab fa-android text-success' : 'fab fa-windows text-primary'; ?> mr-1"></i>
                                            <?php echo htmlspecialchars($c['sistema_operacional']); ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-primary btn-sm mx-1 btn-editar" 
                                                    data-toggle="modal" 
                                                    data-target="#modalEditarColetor"
                                                    data-id="<?php echo $c['id']; ?>"
                                                    data-numero="<?php echo htmlspecialchars($c['numero_coletor']); ?>"
                                                    data-status="<?php echo htmlspecialchars($c['status']); ?>"
                                                    data-ip="<?php echo htmlspecialchars($c['ip']); ?>"
                                                    data-mac="<?php echo htmlspecialchars($c['mac']); ?>"
                                                    data-versao="<?php echo htmlspecialchars($c['versao_coletor']); ?>"
                                                    data-setor="<?php echo htmlspecialchars($c['setor']); ?>"
                                                    data-so="<?php echo htmlspecialchars($c['sistema_operacional']); ?>"
                                                    data-observacao="<?php echo htmlspecialchars($c['observacao']); ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <form action="excluir_coletor.php" method="POST" class="d-inline" onsubmit="return confirm('Tem certeza que deseja apagar este coletor?');"><?= campoCsrf() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button type="submit" class="btn btn-danger btn-sm mx-1" title="Excluir">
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
</div> <div class="modal fade" id="modalNovoColetor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-microchip mr-2"></i> Cadastrar Novo Coletor</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span> 
                </button>
            </div>
            <form action="actions/salvar/salvar_coletor.php" method="POST">
            <?= campoCsrf() ?>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold small text-uppercase">Nº Coletor:</label>
                            <input type="text" name="numero_coletor" class="form-control" placeholder="Ex: COLETOR 05" required>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold small text-uppercase">Status:</label>
                            <select name="status" class="form-control" required>
                                <option value="ONLINE">ONLINE</option>
                                <option value="OFFLINE">OFFLINE</option>
                            </select>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold small text-uppercase">IP:</label>
                            <input type="text" name="ip" class="form-control" placeholder="Ex: 192.0.2.50">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold small text-uppercase">MAC Address:</label>
                            <input type="text" name="mac" class="form-control" placeholder="Ex: 00:0a:95:9d:68:16">
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold small text-uppercase">Versão:</label>
                            <select name="versao_coletor" class="form-control">
                                <option value="SKORPIO X3">Skorpio X3</option>
                                <option value="SKORPIO X4">Skorpio X4</option>
                                <option value="SKORPIO X5">Skorpio X5</option>
                                <option value="COMPEX">Compex</option>
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold small text-uppercase">Setor:</label>
                            <select name="setor" class="form-control">
                                <option value="EXPEDICAO EMPRESA B">Expedição Empresa B</option>
                                <option value="CARREGAMENTO">Carregamento</option>
                                <option value="EXPEDICAO">Expedição</option>
                                <option value="RECEBIMENTO">Recebimento</option>
                                <option value="TI">TI</option>
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold small text-uppercase">Sistema Operacional:</label>
                            <select name="sistema_operacional" class="form-control">
                                <option value="ANDROID">ANDROID</option>
                                <option value="WINDOWS">WINDOWS</option>
                            </select>
                        </div>
                        <div class="col-md-12 form-group">
                            <label class="font-weight-bold small text-uppercase">Observação:</label>
                            <textarea name="observacao" class="form-control" rows="3" placeholder="Alguma observação sobre o aparelho..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                    <button type="submit" class="btn btn-success">Salvar Coletor</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="modalEditarColetor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-edit mr-2"></i> Editar Coletor</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form action="editar_coletor.php" method="POST">
            <?= campoCsrf() ?>
                <input type="hidden" name="id" id="edit-id">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold small text-uppercase">Nº Coletor:</label>
                            <input type="text" name="numero_coletor" id="edit-numero" class="form-control" required>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold small text-uppercase">Status:</label>
                            <select name="status" id="edit-status" class="form-control" required>
                                <option value="ONLINE">ONLINE</option>
                                <option value="OFFLINE">OFFLINE</option>
                            </select>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold small text-uppercase">IP:</label>
                            <input type="text" name="ip" id="edit-ip" class="form-control">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold small text-uppercase">MAC Address:</label>
                            <input type="text" name="mac" id="edit-mac" class="form-control">
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold small text-uppercase">Versão:</label>
                            <input type="text" name="versao_coletor" id="edit-versao" class="form-control">
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold small text-uppercase">Setor:</label>
                            <input type="text" name="setor" id="edit-setor" class="form-control">
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold small text-uppercase">SIS. OPERACIONAL:</label>
                            <input type="text" name="sistema_operacional" id="edit-so" class="form-control">
                        </div>
                        <div class="col-md-12 form-group">
                            <label class="font-weight-bold small text-uppercase">Observação:</label>
                            <textarea name="observacao" id="edit-observacao" class="form-control" rows="3"></textarea>
                        </div>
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

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function() {
    $('.btn-editar').on('click', function() {
        $('#edit-id').val($(this).data('id'));
        $('#edit-numero').val($(this).data('numero'));
        $('#edit-status').val($(this).data('status'));
        $('#edit-ip').val($(this).data('ip'));
        $('#edit-mac').val($(this).data('mac'));
        $('#edit-versao').val($(this).data('versao'));
        $('#edit-setor').val($(this).data('setor'));
        $('#edit-so').val($(this).data('so'));
        $('#edit-observacao').val($(this).data('observacao'));
    });
    
    $('.card-clicavel').on('click', function() {
        var soSelecionado = $(this).data('so');
        $('#filtro-so').val(soSelecionado).trigger('change');
    });

   function filtrarColetores() {

    var pesquisa = $('#filtro-pesquisa').val().toLowerCase().trim();

    var setorFiltro  = $('#filtro-setor').val();
    var versaoFiltro = $('#filtro-versao').val().toUpperCase();
    var soFiltro     = $('#filtro-so').val().toUpperCase();
    var rangeFiltro  = $('#filtro-range').val();

    $('.linha-coletor').each(function() {

        var setorLinha  = $(this).data('setor');
        var versaoLinha = ($(this).data('versao') || "").toString();
        var soLinha     = ($(this).data('so') || "").toString();
        var rangeLinha  = $(this).attr('data-range') || "";

        var textoLinha = $(this).children('td').map(function() {
            return $(this).text().trim();
        }).get().join(' ').toLowerCase();

        var batePesquisa = pesquisa === "" || textoLinha.includes(pesquisa);
        var bateSetor = setorFiltro === "" || setorLinha === setorFiltro;
        var bateVersao = versaoFiltro === "" || versaoLinha.includes(versaoFiltro);
        var bateSO = soFiltro === "" || soLinha.includes(soFiltro);
        var bateRange = rangeFiltro === "" || rangeLinha === rangeFiltro;

        $(this).toggle(batePesquisa && bateSetor && bateVersao && bateSO && bateRange);
    });

    montarRange();
}

    $('.filtro-tabela').on('change', filtrarColetores);

    $('#filtro-pesquisa').on('input', filtrarColetores);

    // =====================================================
    // RANGE (FAIXA DE REDE) — 3º número do IP
    // Monta o filtro e a faixa a partir das linhas da tabela.
    // =====================================================

    function nomeRange(r) {
        return r === 'SEMIP' ? 'Sem IP' : 'Range ' + r;
    }

    function montarRange() {

        var dados = {};
        var total = 0;

        $('.linha-coletor').each(function() {
            var r = $(this).attr('data-range') || 'SEMIP';
            var online = $(this).find('.status-coletor').hasClass('status-online');

            if (!dados[r]) {
                dados[r] = { total: 0, online: 0, offline: 0 };
            }

            dados[r].total++;
            if (online) { dados[r].online++; } else { dados[r].offline++; }
            total++;
        });

        // Ordena 0, 1, 2, 3... e deixa "Sem IP" por último.
        var ranges = Object.keys(dados).sort(function(a, b) {
            if (a === 'SEMIP') return 1;
            if (b === 'SEMIP') return -1;
            return Number(a) - Number(b);
        });

        var atual = $('#filtro-range').val();
        if (atual !== '' && !dados[atual]) {
            atual = '';
            $('#filtro-range').val('');
        }

        // Filtro (dropdown): nome à esquerda, quantidade à direita.
        var menu = '<button type="button" class="dropdown-item' + (atual === '' ? ' active' : '') + '" data-range="">'
                + '<span>Todas</span><span class="range-qtd-badge">' + total + '</span></button>'
                + '<div class="dropdown-divider"></div>';

        ranges.forEach(function(r) {
            menu += '<button type="button" class="dropdown-item' + (atual === r ? ' active' : '') + '" data-range="' + r + '">'
                + '<span>' + nomeRange(r) + '</span><span class="range-qtd-badge">' + dados[r].total + '</span></button>';
        });

        $('#range-menu').html(menu);
        $('#range-rotulo').text(atual === '' ? 'Todas' : nomeRange(atual));
        $('#range-rotulo-qtd').text(atual === '' ? total : dados[atual].total);

        // Faixa de botões: um por range, com online / offline.
        $('#range-lista').html(ranges.map(function(r) {
            return '<div class="range-chip' + (atual === r ? ' ativo' : '') + '" data-range="' + r + '" title="Filtrar ' + nomeRange(r) + '">'
                + '<span class="range-num">' + dados[r].total + '</span>'
                + '<div><span class="range-nome">' + nomeRange(r) + '</span>'
                + '<small><span class="text-success">● ' + dados[r].online + ' online</span> · '
                + '<span class="text-danger">● ' + dados[r].offline + ' offline</span></small></div>'
                + '</div>';
        }).join(''));
    }

    function selecionarRange(r) {
        $('#filtro-range').val(r);
        filtrarColetores();
    }

    // Clique no filtro.
    $('#range-menu').on('click', '.dropdown-item', function() {
        selecionarRange($(this).attr('data-range'));
    });

    // Clique na faixa: aplica o filtro; clicar de novo limpa.
    $('#range-lista').on('click', '.range-chip', function() {
        var r = $(this).attr('data-range');
        selecionarRange($('#filtro-range').val() === r ? '' : r);
    });

    montarRange();
        function atualizarStatusColetores() {

        $.ajax({
            url: 'api/status_coletores.php',
            method: 'GET',
            dataType: 'json',
            cache: false,

            success: function(resposta) {

                if (!resposta.ok) {
                    console.error('Erro ao consultar status dos coletores.');
                    return;
                }

                resposta.coletores.forEach(function(coletor) {

                    var linha = $('.linha-coletor[data-id="' + coletor.id + '"]');

                    if (!linha.length) {
                        return;
                    }

                    var badge = linha.find('.status-coletor');

                    var status = (coletor.status || '').toUpperCase();

                    badge
                        .removeClass('status-online status-offline')
                        .text(status);

                    if (status === 'ONLINE') {
                        badge.addClass('status-online');
                    } else {
                        badge.addClass('status-offline');
                    }
                });
                filtrarColetores();
            },

            error: function() {
                console.error('Não foi possível atualizar os status.');
            }
        });
    }

    atualizarStatusColetores();

    setInterval(atualizarStatusColetores, 10000);
    });
</script> 
</body>
</html>