<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
<style>
    :root {
        --bg-sidebar: #1a252f;      
        --bg-hover: #2c3e50;
        --text-color: #ffffff;
        --transition-speed: 0.2s;
    }

    /* Estrutura Fixa da Sidebar Lateral */
    .sidebar-lateral {
        height: 100vh;
        width: 260px;
        background-color: var(--bg-sidebar);
        color: var(--text-color);
        position: fixed;
        top: 0;
        left: 0;
        transition: width var(--transition-speed) linear;
        overflow-x: hidden;
        display: flex;
        flex-direction: column;
        box-shadow: 3px 0 10px rgba(0,0,0,0.3);
        z-index: 10000 !important;
    }

    /* Estado Recolhido */
    .sidebar-lateral.collapsed {
        width: 70px;
    }

    /* Cabeçalho do Menu */
    .sidebar-header {
        padding: 18px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        border-bottom: 1px solid rgba(255,255,255,0.08);
        min-height: 65px;
        transition: padding var(--transition-speed) linear;
    }

    .sidebar-header h3 {
        margin: 0;
        font-size: 15px;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 1px;
        white-space: nowrap;
        color: #fff;
    }

    /* 🔥 CORREÇÃO: Remove o espaço do texto e centraliza o botão quando recolhido */
    .sidebar-lateral.collapsed .sidebar-header {
        justify-content: center;
        padding: 18px 0;
    }
    .sidebar-lateral.collapsed .sidebar-header h3 {
        display: none !important;
    }

    /* Botão Hambúrguer */
    #toggle-sidebar-btn {
        font-size: 26px;
        cursor: pointer;
        background: none !important;
        border: none !important;
        color: var(--text-color) !important;
        padding: 5px !important;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    /* Lista de Links */
    .sidebar-menu {
        list-style: none;
        padding: 0;
        margin: 20px 0 0 0;
    }

    .sidebar-menu li a {
        display: flex;
        align-items: center;
        padding: 14px 20px;
        color: rgba(255,255,255,0.8);
        text-decoration: none !important;
        transition: all var(--transition-speed);
        white-space: nowrap;
    }

    .sidebar-menu li a:hover, .sidebar-menu li.active a {
        background-color: var(--bg-hover);
        color: #fff !important;
    }

    .sidebar-menu li a i {
        font-size: 22px;
        min-width: 35px;
        transition: margin var(--transition-speed);
    }

    .sidebar-menu li a span {
        font-size: 14px;
        transition: opacity var(--transition-speed);
    }

    /* 🔥 CORREÇÃO: Centraliza os ícones do menu quando recolhido */
    .sidebar-lateral.collapsed .sidebar-menu li a {
        justify-content: center;
        padding: 14px 0;
    }
    .sidebar-lateral.collapsed .sidebar-menu li a i {
        min-width: auto;
        margin: 0;
    }
    .sidebar-lateral.collapsed .sidebar-menu li a span {
        display: none !important;
    }

    /* CSS DO CONTAINER PRINCIPAL */
    body {
        padding-left: 0 !important;
    }
    
    .main-content-wrapper {
        margin-left: 260px !important;
        transition: margin-left var(--transition-speed) linear !important;
        width: calc(100% - 260px);
    }
    
    body.sidebar-recolhida .main-content-wrapper {
        margin-left: 70px !important;
        width: calc(100% - 70px);
    }
</style>

<div class="sidebar-lateral" id="sidebar">
    <div class="sidebar-header">
        <h3>Governança TI</h3>
        <button id="toggle-sidebar-btn" onclick="alternarMenuLateral()"><i class='bx bx-menu'></i></button>
    </div>
    <ul class="sidebar-menu">
        <li><a href="celulares.php"><i class='bx bx-mobile-alt'></i> <span>Gestão de Celulares</span></a></li>
        <li><a href="tablets.php"><i class='bx bx-tab'></i> <span>Gestão de Tablets</span></a></li>
        <li><a href="maquinas.php"><i class='bx bx-desktop'></i> <span>Gestão de Máquinas</span></a></li>
        <li><a href="emails.php"><i class='bx bx-envelope'></i> <span>Gestão de E-mails Corp</span></a></li>
        <li><a href="central.php"><i class='bx bx-network-chart'></i> <span>Central de Monitoramento</span></a></li>
    </ul>
</div>

<script>
    function alternarMenuLateral() {
        const sidebar = document.getElementById('sidebar');
        const body = document.body;

        if (sidebar && body) {
            sidebar.classList.toggle('collapsed');
            body.classList.toggle('sidebar-recolhida');
            
            if (sidebar.classList.contains('collapsed')) {
                localStorage.setItem('sidebarState', 'collapsed');
            } else {
                localStorage.setItem('sidebarState', 'expanded');
            }
            
            // Força o DataTables a reajustar a largura da tabela responsiva imediatamente
            if (typeof $ !== 'undefined' && $.fn.dataTable) {
                setTimeout(function() {
                    $('.table').DataTable().columns.adjust().draw();
                }, 210);
            }
        }
    }

    // Aplica o estado salvo e ativa o link da página atual de forma automática
    (function() {
        if (localStorage.getItem('sidebarState') === 'collapsed') {
            document.getElementById('sidebar').classList.add('collapsed');
            document.body.classList.add('sidebar-recolhida');
        }

        window.addEventListener('DOMContentLoaded', function() {
            const currentUrl = window.location.pathname.split('/').pop();
            document.querySelectorAll('.sidebar-menu li a').forEach(link => {
                if (link.getAttribute('href') === currentUrl) {
                    link.parentElement.classList.add('active');
                }
            });
        });
    })();
</script>