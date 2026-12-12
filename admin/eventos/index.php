
<?php
session_start();

require_once '../../config/conexao.php';

// =============================================
// AUTENTICAÇÃO
// =============================================

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$stmtAdmin = $pdo->prepare("
    SELECT id, nome, estado, nivel
    FROM administradores
    WHERE id = ?
    LIMIT 1
");
$stmtAdmin->execute([$_SESSION['admin_id']]);
$admin = $stmtAdmin->fetch();

if (!$admin || $admin['estado'] !== 'Ativo') {
    session_destroy();
    header('Location: ../login.php');
    exit;
}

// =============================================
// PROTECÇÃO CSRF
// =============================================

if (empty($_SESSION['csrf_eventos'])) {
    $_SESSION['csrf_eventos'] = bin2hex(random_bytes(32));
}

// =============================================
// MENSAGENS
// =============================================

$sucesso = $_SESSION['sucesso_eventos'] ?? '';
$erro = $_SESSION['erro_eventos'] ?? '';

unset($_SESSION['sucesso_eventos'], $_SESSION['erro_eventos']);

// =============================================
// FUNÇÕES
// =============================================

function escapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function formatarDataEvento($data): string
{
    if (empty($data)) {
        return 'Não definida';
    }

    $timestamp = strtotime($data);

    return $timestamp ? date('d/m/Y \à\s H:i', $timestamp) : 'Data inválida';
}

// =============================================
// PESQUISA E FILTROS
// =============================================

$pesquisa = trim($_GET['pesquisa'] ?? '');
$filtroEstado = trim($_GET['estado'] ?? '');

$estadosPermitidos = [
    'Agendado',
    'Realizado',
    'Cancelado'
];

if (!in_array($filtroEstado, $estadosPermitidos, true)) {
    $filtroEstado = '';
}

$where = [];
$params = [];

if ($pesquisa !== '') {
    $where[] = "(
        e.titulo LIKE ?
        OR e.descricao LIKE ?
        OR e.local_evento LIKE ?
    )";

    $termo = "%{$pesquisa}%";

    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
}

if ($filtroEstado !== '') {
    $where[] = "e.estado = ?";
    $params[] = $filtroEstado;
}

$whereSQL = $where ? ' WHERE ' . implode(' AND ', $where) : '';

// =============================================
// PAGINAÇÃO
// =============================================

$porPagina = 10;

$pagina = filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT);

if (!$pagina || $pagina < 1) {
    $pagina = 1;
}

// Total de resultados com filtros
$stmtTotal = $pdo->prepare("
    SELECT COUNT(*)
    FROM eventos e
    $whereSQL
");

$stmtTotal->execute($params);

$totalFiltrado = (int) $stmtTotal->fetchColumn();

$totalPaginas = max(1, (int) ceil($totalFiltrado / $porPagina));

if ($pagina > $totalPaginas) {
    $pagina = $totalPaginas;
}

$inicio = ($pagina - 1) * $porPagina;

// =============================================
// LISTAR EVENTOS
// =============================================

$sql = "
    SELECT
        e.id,
        e.titulo,
        e.descricao,
        e.local_evento,
        e.imagem,
        e.data_inicio,
        e.data_fim,
        e.estado,
        e.autor_id,
        e.data_criacao,
        a.nome AS autor
    FROM eventos e
    LEFT JOIN administradores a
        ON a.id = e.autor_id
    $whereSQL
    ORDER BY e.data_inicio DESC
    LIMIT $porPagina OFFSET $inicio
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$eventos = $stmt->fetchAll();

// =============================================
// ESTATÍSTICAS GERAIS
// =============================================

$totalEventos = (int) $pdo->query("
    SELECT COUNT(*) FROM eventos
")->fetchColumn();

$totalAgendados = (int) $pdo->query("
    SELECT COUNT(*) FROM eventos
    WHERE estado = 'Agendado'
")->fetchColumn();

$totalRealizados = (int) $pdo->query("
    SELECT COUNT(*) FROM eventos
    WHERE estado = 'Realizado'
")->fetchColumn();

$totalCancelados = (int) $pdo->query("
    SELECT COUNT(*) FROM eventos
    WHERE estado = 'Cancelado'
")->fetchColumn();

// =============================================
// INTERVALO DA PAGINAÇÃO
// =============================================

$primeiroResultado = $totalFiltrado > 0 ? $inicio + 1 : 0;
$ultimoResultado = min($inicio + $porPagina, $totalFiltrado);

?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestão de Eventos | Escola Nova Geração</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --verde: #174D3A;
            --verde-2: #28664D;
            --verde-claro: #EAF2ED;
            --dourado: #C69B54;
            --fundo: #F4F6F5;
            --branco: #FFFFFF;
            --texto: #26352E;
            --texto-secundario: #7B8880;
            --borda: #E9EEEA;
            --vermelho: #C4473D;
            --sombra: 0 5px 22px rgba(25, 55, 39, .045);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--fundo);
            color: var(--texto);
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button,
        input,
        select {
            font-family: inherit;
        }

        /* SIDEBAR */

        .sidebar {
            width: 260px;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            z-index: 100;
            background: var(--verde);
            color: white;
            padding: 25px 17px;
            overflow-y: auto;
            transition: transform .3s ease;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 4px 10px 27px;
            border-bottom: 1px solid rgba(255,255,255,.13);
            margin-bottom: 25px;
        }

        .brand-icon {
            width: 43px;
            height: 43px;
            border-radius: 12px;
            background: var(--dourado);
            color: var(--verde);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Manrope', sans-serif;
            font-size: 17px;
            font-weight: 800;
            flex-shrink: 0;
        }

        .brand-text strong {
            display: block;
            font-family: 'Manrope', sans-serif;
            font-size: 12px;
            line-height: 1.5;
        }

        .brand-text small {
            font-size: 10px;
            color: #C5D9CE;
        }

        .menu-label {
            color: #9EBBAA;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1.5px;
            padding: 0 12px;
            margin: 23px 0 11px;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 13px;
            margin-bottom: 5px;
            border-radius: 9px;
            font-size: 12px;
            color: #DCE9E1;
            transition: .2s;
        }

        .menu a:hover {
            background: rgba(255,255,255,.09);
            color: white;
        }

        .menu a.active {
            background: rgba(255,255,255,.15);
            color: white;
            font-weight: 700;
        }

        .menu-icon {
            width: 20px;
            text-align: center;
            font-size: 15px;
        }

        .sidebar-footer {
            margin-top: 35px;
            padding: 15px 12px;
            border-top: 1px solid rgba(255,255,255,.13);
            color: #AFC8B9;
            font-size: 10px;
            line-height: 1.7;
        }

        /* ÁREA PRINCIPAL */

        .main {
            margin-left: 260px;
            min-height: 100vh;
        }

        .topbar {
            height: 76px;
            background: white;
            border-bottom: 1px solid var(--borda);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 36px;
            position: sticky;
            top: 0;
            z-index: 50;
        }

        .topbar-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .topbar h2 {
            font-family: 'Manrope', sans-serif;
            font-size: 16px;
            font-weight: 800;
        }

        .topbar small {
            display: block;
            color: var(--texto-secundario);
            font-size: 10px;
            margin-top: 3px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .admin-avatar {
            width: 38px;
            height: 38px;
            background: var(--verde-claro);
            color: var(--verde);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 13px;
        }

        .admin-details strong {
            display: block;
            font-size: 12px;
        }

        .admin-details small {
            color: var(--texto-secundario);
            font-size: 10px;
        }

        .menu-toggle {
            display: none;
            border: none;
            background: var(--verde-claro);
            color: var(--verde);
            width: 39px;
            height: 39px;
            border-radius: 9px;
            font-size: 20px;
            cursor: pointer;
        }

        .content {
            padding: 32px 36px 45px;
            max-width: 1600px;
            margin: auto;
        }

        /* CABEÇALHO DA PÁGINA */

        .breadcrumb {
            font-size: 11px;
            color: var(--texto-secundario);
            margin-bottom: 15px;
        }

        .breadcrumb span {
            color: var(--verde);
            font-weight: 700;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 27px;
            flex-wrap: wrap;
        }

        .page-heading h1 {
            font-family: 'Manrope', sans-serif;
            font-size: 27px;
            color: var(--verde);
            font-weight: 800;
            letter-spacing: -.7px;
        }

        .page-heading p {
            color: var(--texto-secundario);
            font-size: 12px;
            margin-top: 7px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 17px;
            border-radius: 9px;
            font-weight: 700;
            font-size: 12px;
            border: none;
            cursor: pointer;
            transition: .2s;
        }

        .btn-primary {
            background: var(--verde);
            color: white;
            box-shadow: 0 4px 10px rgba(23,77,58,.12);
        }

        .btn-primary:hover {
            background: var(--verde-2);
            transform: translateY(-1px);
        }

        .btn-light {
            background: #EEF2EF;
            color: #52635A;
        }

        .btn-light:hover {
            background: #E2EAE4;
        }

        /* ESTATÍSTICAS */

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 17px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border: 1px solid var(--borda);
            border-radius: 13px;
            box-shadow: var(--sombra);
            position: relative;
            overflow: hidden;
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .stat-card span {
            color: var(--texto-secundario);
            font-size: 11px;
            font-weight: 600;
        }

        .stat-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
        }

        .icon-verde {
            background: #E7F2EA;
        }

        .icon-amarelo {
            background: #FFF3DB;
        }

        .icon-azul {
            background: #E8F0FA;
        }

        .icon-vermelho {
            background: #FCEAE8;
        }

        .stat-card strong {
            display: block;
            font-family: 'Manrope', sans-serif;
            font-size: 27px;
            color: var(--verde);
            margin-top: 12px;
            font-weight: 800;
        }

        .stat-card small {
            display: block;
            color: #A0AAA3;
            font-size: 10px;
            margin-top: 3px;
        }

        /* MENSAGENS */

        .alert {
            padding: 14px 17px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .alert-success {
            background: #E7F5EA;
            color: #246B3D;
            border: 1px solid #CBE9D2;
        }

        .alert-error {
            background: #FCEAE8;
            color: #A6322B;
            border: 1px solid #F3D1CD;
        }

        /* FILTROS */

        .filter-card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 13px;
            padding: 19px;
            margin-bottom: 20px;
            box-shadow: var(--sombra);
        }

        .filter-title {
            font-family: 'Manrope', sans-serif;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 14px;
        }

        .filters {
            display: flex;
            align-items: center;
            gap: 11px;
            flex-wrap: wrap;
        }

        .search-box {
            flex: 1;
            min-width: 220px;
            position: relative;
        }

        .search-box input {
            width: 100%;
            padding: 12px 14px 12px 38px;
            border: 1px solid #E2E8E3;
            border-radius: 8px;
            font-size: 12px;
            outline: none;
            background: #FCFDFC;
        }

        .search-box input:focus,
        .filters select:focus {
            border-color: var(--verde-2);
        }

        .search-icon {
            position: absolute;
            left: 13px;
            top: 11px;
            color: #87938A;
            font-size: 15px;
        }

        .filters select {
            min-width: 165px;
            padding: 12px 13px;
            border: 1px solid #E2E8E3;
            border-radius: 8px;
            font-size: 12px;
            outline: none;
            background: white;
            color: var(--texto);
        }

        /* TABELA */

        .table-card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 13px;
            box-shadow: var(--sombra);
            overflow: hidden;
        }

        .table-heading {
            padding: 20px 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            border-bottom: 1px solid var(--borda);
            flex-wrap: wrap;
        }

        .table-heading h3 {
            font-family: 'Manrope', sans-serif;
            font-size: 13px;
            font-weight: 800;
        }

        .table-heading p {
            color: var(--texto-secundario);
            font-size: 10px;
            margin-top: 4px;
        }

        .result-count {
            font-size: 10px;
            background: var(--verde-claro);
            color: var(--verde);
            border-radius: 20px;
            padding: 7px 11px;
            font-weight: 800;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 900px;
        }

        th {
            padding: 14px 17px;
            background: #FAFCFA;
            color: #87938A;
            text-align: left;
            font-size: 9px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .8px;
            white-space: nowrap;
        }

        td {
            padding: 15px 17px;
            border-top: 1px solid #F0F3F0;
            font-size: 11px;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #FBFDFC;
        }

        .evento-info {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 200px;
        }

        .evento-thumb {
            width: 43px;
            height: 43px;
            flex-shrink: 0;
            border-radius: 9px;
            overflow: hidden;
            background: #EAF2ED;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--verde);
            font-size: 17px;
        }

        .evento-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .evento-info strong {
            display: block;
            color: #304338;
            font-size: 11px;
            font-weight: 800;
            max-width: 210px;
            line-height: 1.5;
        }

        .evento-info small {
            display: block;
            color: #98A39B;
            font-size: 9px;
            margin-top: 3px;
        }

        .local-texto {
            color: #65746A;
            max-width: 140px;
            line-height: 1.5;
        }

        .data-texto {
            color: #56665C;
            white-space: nowrap;
            line-height: 1.6;
        }

        .estado {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 9px;
            border-radius: 30px;
            font-size: 9px;
            font-weight: 800;
            white-space: nowrap;
        }

        .estado::before {
            content: '';
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .estado-agendado {
            background: #FFF4DE;
            color: #A56B00;
        }

        .estado-realizado {
            background: #E5F4E9;
            color: #247344;
        }

        .estado-cancelado {
            background: #FDEAE8;
            color: #B43D35;
        }

        .autor-texto {
            color: #65746A;
        }

        .acoes {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .acao {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 7px 9px;
            border: none;
            border-radius: 6px;
            font-size: 10px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s;
        }

        .acao-editar {
            background: #EAF2ED;
            color: var(--verde);
        }

        .acao-editar:hover {
            background: #D9E9DE;
        }

        .acao-eliminar {
            background: #FCEAE8;
            color: var(--vermelho);
        }

        .acao-eliminar:hover {
            background: #F6D7D3;
        }

        .form-eliminar {
            display: inline;
            margin: 0;
        }

        /* ESTADO VAZIO */

        .empty-state {
            padding: 55px 20px;
            text-align: center;
        }

        .empty-icon {
            width: 65px;
            height: 65px;
            border-radius: 18px;
            background: var(--verde-claro);
            color: var(--verde);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 27px;
            margin: 0 auto 17px;
        }

        .empty-state h3 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 15px;
            margin-bottom: 7px;
        }

        .empty-state p {
            color: var(--texto-secundario);
            font-size: 11px;
            margin-bottom: 18px;
        }

        /* PAGINAÇÃO */

        .pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding: 17px 21px;
            border-top: 1px solid var(--borda);
            flex-wrap: wrap;
        }

        .pagination-info {
            color: var(--texto-secundario);
            font-size: 10px;
        }

        .pagination-links {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .page-link {
            min-width: 31px;
            height: 31px;
            padding: 0 9px;
            border: 1px solid var(--borda);
            border-radius: 7px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            color: #647268;
            font-weight: 700;
        }

        .page-link:hover,
        .page-link.active {
            background: var(--verde);
            border-color: var(--verde);
            color: white;
        }

        .page-link.disabled {
            opacity: .4;
            pointer-events: none;
        }

        /* RESPONSIVIDADE */

        .sidebar-overlay {
            display: none;
        }

        @media(max-width: 1100px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .content {
                padding: 27px 22px;
            }

            .topbar {
                padding: 0 22px;
            }
        }

        @media(max-width: 760px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.open {
                transform: translateX(0);
            }

            .sidebar-overlay.show {
                display: block;
                position: fixed;
                inset: 0;
                background: rgba(0,0,0,.35);
                z-index: 90;
            }

            .main {
                margin-left: 0;
            }

            .menu-toggle {
                display: flex;
                align-items: center;
                justify-content: center;
            }

            .topbar {
                height: 68px;
                padding: 0 15px;
            }

            .content {
                padding: 23px 14px;
            }

            .page-heading h1 {
                font-size: 23px;
            }

            .page-heading {
                align-items: flex-start;
            }

            .admin-details {
                display: none;
            }

            .filters {
                flex-direction: column;
                align-items: stretch;
            }

            .search-box {
                width: 100%;
                min-width: 0;
            }

            .filters select,
            .filters .btn {
                width: 100%;
            }
        }

        @media(max-width: 480px) {
            .stats {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 15px 12px;
            }

            .stat-card strong {
                font-size: 22px;
            }

            .stat-card span {
                font-size: 10px;
            }

            .stat-icon {
                width: 30px;
                height: 30px;
                font-size: 14px;
            }

            .page-heading .btn {
                width: 100%;
            }

            .pagination {
                justify-content: center;
            }

            .pagination-info {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- MENU LATERAL -->
<aside class="sidebar" id="sidebar">

    <div class="brand">
        <div class="brand-icon">NG</div>

        <div class="brand-text">
            <strong>ESCOLA NOVA GERAÇÃO</strong>
            <small>Painel Administrativo</small>
        </div>
    </div>

    <div class="menu-label">MENU PRINCIPAL</div>

    <nav class="menu">

        <a href="../dashboard.php">
            <span class="menu-icon">▦</span>
            Dashboard
        </a>

        <a href="../matriculas/index.php">
            <span class="menu-icon">▤</span>
            Matrículas
        </a>

        <a href="../alunos/index.php">
            <span class="menu-icon">♧</span>
            Alunos
        </a>

        <a href="../noticias/index.php">
            <span class="menu-icon">▣</span>
            Notícias
        </a>

        <a href="../melhores-alunos/index.php">
            <span class="menu-icon">★</span>
            Melhores Alunos
        </a>

        <a href="index.php" class="active">
            <span class="menu-icon">▦</span>
            Eventos
        </a>

    </nav>

    <div class="menu-label">CONTA E WEBSITE</div>

    <nav class="menu">

        <a href="../../index.php" target="_blank">
            <span class="menu-icon">↗</span>
            Ver Website
        </a>

        <a href="../logout.php">
            <span class="menu-icon">⇥</span>
            Terminar Sessão
        </a>

    </nav>

   

</aside>

<!-- ÁREA PRINCIPAL -->
<div class="main">

    <!-- CABEÇALHO -->
    <header class="topbar">

        <div class="topbar-left">

            <button type="button" class="menu-toggle" id="menuToggle">
                ☰
            </button>

            <div>
                <h2>Gestão de Eventos</h2>
                <small>Administração / Eventos</small>
            </div>

        </div>

        <div class="admin-profile">

            <div class="admin-avatar">
                <?= escapar(mb_strtoupper(mb_substr($admin['nome'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
            </div>

            <div class="admin-details">
                <strong><?= escapar($admin['nome']) ?></strong>
                <small><?= escapar(ucfirst($admin['nivel'] ?? 'Administrador')) ?></small>
            </div>

        </div>

    </header>

    <!-- CONTEÚDO -->
    <main class="content">

        <div class="breadcrumb">
            Painel Administrativo / <span>Eventos</span>
        </div>

        <!-- TÍTULO -->
        <section class="page-heading">

            <div>
                <h1>Eventos da Escola</h1>

                <p>
                    Organize, acompanhe e gira todas as actividades
                    da Escola Nova Geração.
                </p>
            </div>

            <a href="criar.php" class="btn btn-primary">
                <span>＋</span>
                Novo Evento
            </a>

        </section>

        <!-- MENSAGENS -->
        <?php if ($sucesso): ?>
            <div class="alert alert-success">
                ✓ <?= escapar($sucesso) ?>
            </div>
        <?php endif; ?>

        <?php if ($erro): ?>
            <div class="alert alert-error">
                ⚠ <?= escapar($erro) ?>
            </div>
        <?php endif; ?>

        <!-- ESTATÍSTICAS -->
        <section class="stats">

            <div class="stat-card">
                <div class="stat-top">
                    <span>Total de eventos</span>
                    <div class="stat-icon icon-verde">▦</div>
                </div>

                <strong><?= number_format($totalEventos, 0, ',', '.') ?></strong>
                <small>Todos os eventos registados</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Agendados</span>
                    <div class="stat-icon icon-amarelo">◷</div>
                </div>

                <strong><?= number_format($totalAgendados, 0, ',', '.') ?></strong>
                <small>Eventos programados</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Realizados</span>
                    <div class="stat-icon icon-azul">✓</div>
                </div>

                <strong><?= number_format($totalRealizados, 0, ',', '.') ?></strong>
                <small>Actividades concluídas</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Cancelados</span>
                    <div class="stat-icon icon-vermelho">×</div>
                </div>

                <strong><?= number_format($totalCancelados, 0, ',', '.') ?></strong>
                <small>Eventos cancelados</small>
            </div>

        </section>

        <!-- PESQUISA E FILTROS -->
        <section class="filter-card">

            <div class="filter-title">
                Pesquisar e filtrar eventos
            </div>

            <form method="GET" action="index.php" class="filters">

                <div class="search-box">
                    <span class="search-icon">⌕</span>

                    <input
                        type="search"
                        name="pesquisa"
                        placeholder="Pesquisar por título, descrição ou local..."
                        value="<?= escapar($pesquisa) ?>"
                    >
                </div>

                <select name="estado">
                    <option value="">Todos os estados</option>

                    <?php foreach ($estadosPermitidos as $estado): ?>
                        <option
                            value="<?= escapar($estado) ?>"
                            <?= $filtroEstado === $estado ? 'selected' : '' ?>
                        >
                            <?= escapar($estado) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <button type="submit" class="btn btn-primary">
                    Pesquisar
                </button>

                <a href="index.php" class="btn btn-light">
                    Limpar filtros
                </a>

            </form>

        </section>

        <!-- TABELA -->
        <section class="table-card">

            <div class="table-heading">

                <div>
                    <h3>Lista de Eventos</h3>
                    <p>Consulte e administre os eventos registados.</p>
                </div>

                <div class="result-count">
                    <?= number_format($totalFiltrado, 0, ',', '.') ?>
                    resultado(s)
                </div>

            </div>

            <div class="table-responsive">

                <?php if (!empty($eventos)): ?>

                    <table>

                        <thead>
                            <tr>
                                <th>Evento</th>
                                <th>Local</th>
                                <th>Data de início</th>
                                <th>Data de fim</th>
                                <th>Estado</th>
                                <th>Autor</th>
                                <th>Acções</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($eventos as $evento): ?>

                                <?php
                                    $classeEstado = match ($evento['estado']) {
                                        'Agendado' => 'estado-agendado',
                                        'Realizado' => 'estado-realizado',
                                        'Cancelado' => 'estado-cancelado',
                                        default => ''
                                    };
                                ?>

                                <tr>

                                    <td>

                                        <div class="evento-info">

                                            <div class="evento-thumb">

                                                <?php if (!empty($evento['imagem'])): ?>

                                                    <img
                                                        src="../../imagens/eventos/<?= rawurlencode(basename($evento['imagem'])) ?>"
                                                        alt="<?= escapar($evento['titulo']) ?>"
                                                        onerror="this.style.display='none';this.parentElement.textContent='▦';"
                                                    >

                                                <?php else: ?>

                                                    ▦

                                                <?php endif; ?>

                                            </div>

                                            <div>
                                                <strong>
                                                    <?= escapar($evento['titulo']) ?>
                                                </strong>

                                                <small>
                                                    Evento #<?= (int) $evento['id'] ?>
                                                </small>
                                            </div>

                                        </div>

                                    </td>

                                    <td>
                                        <div class="local-texto">
                                            <?= escapar($evento['local_evento'] ?: 'Não definido') ?>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="data-texto">
                                            <?= escapar(formatarDataEvento($evento['data_inicio'])) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="data-texto">
                                            <?= escapar(formatarDataEvento($evento['data_fim'])) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="estado <?= escapar($classeEstado) ?>">
                                            <?= escapar($evento['estado']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="autor-texto">
                                            <?= escapar($evento['autor'] ?: 'Não identificado') ?>
                                        </span>
                                    </td>

                                    <td>

                                        <div class="acoes">

                                            <a
                                                href="editar.php?id=<?= (int) $evento['id'] ?>"
                                                class="acao acao-editar"
                                                title="Editar evento"
                                            >
                                                Editar
                                            </a>

                                            <form
                                                action="eliminar.php"
                                                method="POST"
                                                class="form-eliminar"
                                                onsubmit="return confirm('Tens a certeza de que desejas eliminar este evento? Esta operação não pode ser desfeita.');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= escapar($_SESSION['csrf_eventos']) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id"
                                                    value="<?= (int) $evento['id'] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="acao acao-eliminar"
                                                    title="Eliminar evento"
                                                >
                                                    Eliminar
                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php else: ?>

                    <div class="empty-state">

                        <div class="empty-icon">▦</div>

                        <h3>Nenhum evento encontrado</h3>

                        <p>
                            <?php if ($pesquisa !== '' || $filtroEstado !== ''): ?>
                                Não foram encontrados eventos com os filtros seleccionados.
                            <?php else: ?>
                                Ainda não existem eventos registados na escola.
                            <?php endif; ?>
                        </p>

                        <?php if ($pesquisa !== '' || $filtroEstado !== ''): ?>

                            <a href="index.php" class="btn btn-light">
                                Limpar filtros
                            </a>

                        <?php else: ?>

                            <a href="criar.php" class="btn btn-primary">
                                ＋ Adicionar primeiro evento
                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>

            <!-- PAGINAÇÃO -->
            <?php if ($totalPaginas > 1): ?>

                <div class="pagination">

                    <div class="pagination-info">
                        A mostrar <?= $primeiroResultado ?>–<?= $ultimoResultado ?>
                        de <?= $totalFiltrado ?> eventos
                    </div>

                    <div class="pagination-links">

                        <?php
                            $queryBase = [
                                'pesquisa' => $pesquisa,
                                'estado' => $filtroEstado
                            ];

                            $urlPaginaAnterior = '?' . http_build_query(
                                array_merge($queryBase, ['pagina' => $pagina - 1])
                            );

                            $urlPaginaSeguinte = '?' . http_build_query(
                                array_merge($queryBase, ['pagina' => $pagina + 1])
                            );
                        ?>

                        <a
                            href="<?= escapar($urlPaginaAnterior) ?>"
                            class="page-link <?= $pagina <= 1 ? 'disabled' : '' ?>"
                        >
                            ‹
                        </a>

                        <?php
                            $inicioPaginas = max(1, $pagina - 2);
                            $fimPaginas = min($totalPaginas, $pagina + 2);
                        ?>

                        <?php for ($i = $inicioPaginas; $i <= $fimPaginas; $i++): ?>

                            <?php
                                $urlNumero = '?' . http_build_query(
                                    array_merge($queryBase, ['pagina' => $i])
                                );
                            ?>

                            <a
                                href="<?= escapar($urlNumero) ?>"
                                class="page-link <?= $pagina === $i ? 'active' : '' ?>"
                            >
                                <?= $i ?>
                            </a>

                        <?php endfor; ?>

                        <a
                            href="<?= escapar($urlPaginaSeguinte) ?>"
                            class="page-link <?= $pagina >= $totalPaginas ? 'disabled' : '' ?>"
                        >
                            ›
                        </a>

                    </div>

                </div>

            <?php endif; ?>

        </section>

    </main>

</div>

<script>
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    function abrirMenu() {
        sidebar.classList.add('open');
        overlay.classList.add('show');
    }

    function fecharMenu() {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
    }

    menuToggle.addEventListener('click', function () {
        if (sidebar.classList.contains('open')) {
            fecharMenu();
        } else {
            abrirMenu();
        }
    });

    overlay.addEventListener('click', fecharMenu);

    window.addEventListener('resize', function () {
        if (window.innerWidth > 760) {
            fecharMenu();
        }
    });
</script>

</body>
</html>
