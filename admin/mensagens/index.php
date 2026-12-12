
<?php
session_start();

require_once '../../config/conexao.php';

// Verificar autenticação
if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// Confirmar administrador activo
$stmtAdmin = $pdo->prepare("
    SELECT id, nome, estado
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

// Token CSRF
if (empty($_SESSION['csrf_mensagens'])) {
    $_SESSION['csrf_mensagens'] = bin2hex(random_bytes(32));
}

// Mensagens de sessão
$sucesso = $_SESSION['sucesso_mensagens'] ?? '';
$erro = $_SESSION['erro_mensagens'] ?? '';

unset($_SESSION['sucesso_mensagens'], $_SESSION['erro_mensagens']);

// Pesquisa e filtros
$pesquisa = trim($_GET['pesquisa'] ?? '');
$filtroEstado = $_GET['estado'] ?? '';

$estadosPermitidos = [
    'Nova',
    'Lida',
    'Respondida',
    'Arquivada'
];

if (!in_array($filtroEstado, $estadosPermitidos, true)) {
    $filtroEstado = '';
}

// Paginação
$porPagina = 10;
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

// Condições SQL
$where = [];
$params = [];

if ($pesquisa !== '') {
    $where[] = "(
        nome LIKE ?
        OR email LIKE ?
        OR assunto LIKE ?
        OR telefone LIKE ?
    )";

    $termo = "%$pesquisa%";

    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
}

if ($filtroEstado !== '') {
    $where[] = "estado = ?";
    $params[] = $filtroEstado;
}

$whereSQL = !empty($where)
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

// Estatísticas gerais
$estatisticas = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(estado = 'Nova') AS novas,
        SUM(estado = 'Lida') AS lidas,
        SUM(estado = 'Respondida') AS respondidas,
        SUM(estado = 'Arquivada') AS arquivadas
    FROM mensagens_contacto
")->fetch();

$totalMensagens = (int)($estatisticas['total'] ?? 0);
$totalNovas = (int)($estatisticas['novas'] ?? 0);
$totalLidas = (int)($estatisticas['lidas'] ?? 0);
$totalRespondidas = (int)($estatisticas['respondidas'] ?? 0);
$totalArquivadas = (int)($estatisticas['arquivadas'] ?? 0);

// Contar resultados filtrados
$stmtTotal = $pdo->prepare("
    SELECT COUNT(*)
    FROM mensagens_contacto
    $whereSQL
");
$stmtTotal->execute($params);

$totalResultados = (int)$stmtTotal->fetchColumn();

$totalPaginas = max(1, (int)ceil($totalResultados / $porPagina));

if ($pagina > $totalPaginas) {
    $pagina = $totalPaginas;
}

$inicio = ($pagina - 1) * $porPagina;

// Buscar mensagens
$sql = "
    SELECT
        id,
        nome,
        email,
        telefone,
        assunto,
        mensagem,
        estado,
        data_envio
    FROM mensagens_contacto
    $whereSQL
    ORDER BY
        CASE estado
            WHEN 'Nova' THEN 1
            WHEN 'Lida' THEN 2
            WHEN 'Respondida' THEN 3
            WHEN 'Arquivada' THEN 4
        END,
        data_envio DESC
    LIMIT $porPagina OFFSET $inicio
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$mensagens = $stmt->fetchAll();

// Funções auxiliares
function escaparMensagem($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function formatarDataMensagem($data) {
    if (!$data) {
        return '—';
    }

    return date('d/m/Y H:i', strtotime($data));
}

function classeEstadoMensagem($estado) {
    switch ($estado) {
        case 'Nova':
            return 'nova';
        case 'Lida':
            return 'lida';
        case 'Respondida':
            return 'respondida';
        case 'Arquivada':
            return 'arquivada';
        default:
            return '';
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mensagens de Contacto | Escola Nova Geração</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --verde: #174D3A;
            --verde-claro: #28664D;
            --dourado: #C69B54;
            --fundo: #F4F6F3;
            --texto: #24352B;
            --cinza: #78847C;
            --borda: #E6EBE6;
            --branco: #FFFFFF;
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

        button, input, select {
            font: inherit;
        }

        .layout {
            min-height: 100vh;
        }

        /* SIDEBAR */

        .sidebar {
            width: 260px;
            background: var(--verde);
            color: white;
            position: fixed;
            inset: 0 auto 0 0;
            z-index: 100;
            display: flex;
            flex-direction: column;
            transition: .3s;
        }

        .sidebar-header {
            padding: 27px 22px;
            border-bottom: 1px solid rgba(255,255,255,.12);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .brand-icon {
            width: 43px;
            height: 43px;
            background: var(--dourado);
            color: #173D2E;
            display: grid;
            place-items: center;
            border-radius: 12px;
            font-family: 'Manrope', sans-serif;
            font-weight: 800;
        }

        .brand-text strong {
            display: block;
            font-size: 12px;
            letter-spacing: .5px;
        }

        .brand-text small {
            display: block;
            color: #C4D4CA;
            font-size: 10px;
            margin-top: 4px;
        }

        .menu-label {
            padding: 27px 23px 12px;
            color: #9EB8A8;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
        }

        .sidebar-menu {
            padding: 0 12px;
            overflow-y: auto;
            flex: 1;
        }

        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 13px;
            margin-bottom: 5px;
            color: #D3E0D8;
            font-size: 12px;
            font-weight: 600;
            border-radius: 8px;
            transition: .2s;
        }

        .sidebar-menu a:hover,
        .sidebar-menu a.active {
            background: rgba(255,255,255,.13);
            color: white;
        }

        .sidebar-menu a.active {
            border-left: 3px solid var(--dourado);
        }

        .menu-icon {
            width: 20px;
            text-align: center;
            font-size: 16px;
        }

        .sidebar-footer {
            padding: 18px;
            border-top: 1px solid rgba(255,255,255,.12);
        }

        .sidebar-footer a {
            color: #E4D0AB;
            font-size: 12px;
            font-weight: 700;
        }

        /* ÁREA PRINCIPAL */

        .main {
            margin-left: 260px;
            min-height: 100vh;
        }

        .topbar {
            height: 75px;
            background: white;
            border-bottom: 1px solid var(--borda);
            padding: 0 35px;
            display: flex;
            justify-content: space-between;
            align-items: center;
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
        }

        .topbar p {
            color: var(--cinza);
            font-size: 11px;
            margin-top: 3px;
        }

        .admin-user {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .admin-avatar {
            width: 38px;
            height: 38px;
            display: grid;
            place-items: center;
            background: #E6EFE9;
            color: var(--verde);
            font-weight: 800;
            border-radius: 50%;
        }

        .admin-user strong {
            display: block;
            font-size: 12px;
        }

        .admin-user small {
            color: var(--cinza);
            font-size: 10px;
        }

        .menu-toggle {
            display: none;
            border: none;
            background: none;
            color: var(--verde);
            font-size: 23px;
            cursor: pointer;
        }

        .content {
            padding: 32px 35px;
            max-width: 1600px;
            margin: auto;
        }

        /* CABEÇALHO */

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 27px;
        }

        .page-heading h1 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 25px;
            font-weight: 800;
        }

        .page-heading p {
            color: var(--cinza);
            font-size: 12px;
            margin-top: 6px;
        }

        .btn-atualizar {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 8px;
            padding: 11px 16px;
            color: var(--verde);
            font-size: 11px;
            font-weight: 700;
        }

        /* ALERTAS */

        .alerta {
            padding: 14px 17px;
            border-radius: 9px;
            font-size: 12px;
            margin-bottom: 20px;
        }

        .alerta.sucesso {
            background: #E9F5EC;
            color: #28643A;
            border: 1px solid #C6E4CE;
        }

        .alerta.erro {
            background: #FFF0EF;
            color: #A33B32;
            border: 1px solid #F0D0CC;
        }

        /* ESTATÍSTICAS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 11px;
            padding: 19px;
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
        }

        .stat-icon {
            width: 35px;
            height: 35px;
            display: grid;
            place-items: center;
            background: #EEF4EF;
            color: var(--verde);
            border-radius: 9px;
            font-size: 16px;
        }

        .stat-card small {
            color: var(--cinza);
            font-size: 10px;
            font-weight: 700;
        }

        .stat-card h3 {
            color: var(--verde);
            font-family: 'Manrope', sans-serif;
            font-size: 25px;
            margin-top: 4px;
        }

        /* PAINEL */

        .panel {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 12px;
            overflow: hidden;
        }

        .panel-header {
            padding: 22px 23px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--borda);
        }

        .panel-header h3 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 15px;
        }

        .panel-header p {
            color: var(--cinza);
            font-size: 11px;
            margin-top: 4px;
        }

        /* FILTROS */

        .filters {
            padding: 18px 22px;
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            border-bottom: 1px solid var(--borda);
        }

        .filters input,
        .filters select {
            height: 40px;
            border: 1px solid var(--borda);
            border-radius: 7px;
            padding: 0 12px;
            font-size: 11px;
            color: var(--texto);
            background: white;
            outline: none;
        }

        .filters input {
            flex: 1;
            min-width: 180px;
        }

        .filters select {
            min-width: 160px;
        }

        .btn-filtrar {
            height: 40px;
            padding: 0 18px;
            border: none;
            background: var(--verde);
            color: white;
            border-radius: 7px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-limpar {
            height: 40px;
            display: grid;
            place-items: center;
            padding: 0 14px;
            border: 1px solid var(--borda);
            border-radius: 7px;
            font-size: 11px;
            color: var(--cinza);
        }

        /* TABELA */

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        th {
            background: #FAFBF9;
            color: #839087;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: .8px;
            text-align: left;
            padding: 15px 18px;
            white-space: nowrap;
        }

        td {
            padding: 16px 18px;
            border-top: 1px solid #EEF1EE;
            font-size: 11px;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #FBFCFA;
        }

        .nome-cell strong {
            display: block;
            color: var(--texto);
            font-size: 12px;
        }

        .nome-cell small {
            display: block;
            color: var(--cinza);
            font-size: 10px;
            margin-top: 5px;
        }

        .assunto-cell {
            max-width: 190px;
            color: #43554A;
            font-weight: 600;
        }

        .estado {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 800;
        }

        .estado.nova {
            background: #FFF2DF;
            color: #A76A16;
        }

        .estado.lida {
            background: #E8F1FF;
            color: #3769A4;
        }

        .estado.respondida {
            background: #E7F5EA;
            color: #28713E;
        }

        .estado.arquivada {
            background: #EEF0EE;
            color: #68736B;
        }

        .btn-ver {
            display: inline-block;
            padding: 8px 12px;
            background: #EAF1EC;
            color: var(--verde);
            border-radius: 6px;
            font-size: 10px;
            font-weight: 800;
        }

        .btn-ver:hover {
            background: var(--verde);
            color: white;
        }

        .empty {
            padding: 55px 20px;
            text-align: center;
        }

        .empty-icon {
            font-size: 35px;
            margin-bottom: 12px;
        }

        .empty h4 {
            color: var(--verde);
            font-size: 15px;
        }

        .empty p {
            color: var(--cinza);
            font-size: 11px;
            margin-top: 7px;
        }

        /* PAGINAÇÃO */

        .pagination {
            padding: 18px 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            border-top: 1px solid var(--borda);
        }

        .pagination p {
            color: var(--cinza);
            font-size: 10px;
        }

        .pagination-links {
            display: flex;
            gap: 6px;
        }

        .pagination-links a {
            width: 32px;
            height: 32px;
            display: grid;
            place-items: center;
            border: 1px solid var(--borda);
            border-radius: 6px;
            font-size: 11px;
        }

        .pagination-links a.active {
            background: var(--verde);
            color: white;
            border-color: var(--verde);
        }

        /* RESPONSIVO */

        @media(max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media(max-width: 900px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.open {
                transform: translateX(0);
            }

            .main {
                margin-left: 0;
            }

            .menu-toggle {
                display: block;
            }
        }

        @media(max-width: 600px) {
            .topbar {
                padding: 0 17px;
            }

            .content {
                padding: 23px 15px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 9px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-card h3 {
                font-size: 21px;
            }

            .filters {
                padding: 14px;
            }

            .filters input,
            .filters select {
                width: 100%;
            }

            .btn-filtrar,
            .btn-limpar {
                flex: 1;
            }

            .pagination {
                align-items: flex-start;
                flex-direction: column;
            }

            .admin-user .admin-details {
                display: none;
            }
        }
    </style>
</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->
    <aside class="sidebar" id="sidebar">

        <div class="sidebar-header">
            <div class="brand">
                <div class="brand-icon">NG</div>

                <div class="brand-text">
                    <strong>ESCOLA NOVA GERAÇÃO</strong>
                    <small>Painel Administrativo</small>
                </div>
            </div>
        </div>

        <div class="menu-label">Menu principal</div>

        <nav class="sidebar-menu">

            <a href="../dashboard.php">
                <span class="menu-icon">▦</span>
                Dashboard
            </a>

            <a href="../matriculas/index.php">
                <span class="menu-icon">▤</span>
                Matrículas
            </a>

            <a href="../alunos/index.php">
                <span class="menu-icon">♙</span>
                Alunos
            </a>

            <a href="../noticias/index.php">
                <span class="menu-icon">▧</span>
                Notícias
            </a>

            <a href="../eventos/index.php">
                <span class="menu-icon">◷</span>
                Eventos
            </a>

            <a href="../melhores-alunos/index.php">
                <span class="menu-icon">★</span>
                Melhores Alunos
            </a>

            <a href="index.php" class="active">
                <span class="menu-icon">✉</span>
                Mensagens
            </a>

        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php">↪ Terminar sessão</a>
        </div>

    </aside>

    <!-- ÁREA PRINCIPAL -->
    <main class="main">

        <header class="topbar">

            <div class="topbar-left">

                <button class="menu-toggle" onclick="toggleSidebar()">☰</button>

                <div>
                    <h2>Mensagens de Contacto</h2>
                    <p>Gestão das mensagens recebidas através do website.</p>
                </div>

            </div>

            <div class="admin-user">

                <div class="admin-avatar">
                    <?= strtoupper(substr($admin['nome'], 0, 1)) ?>
                </div>

                <div class="admin-details">
                    <strong><?= escaparMensagem($admin['nome']) ?></strong>
                    <small>Administrador</small>
                </div>

            </div>

        </header>

        <div class="content">

            <!-- CABEÇALHO -->
            <div class="page-heading">

                <div>
                    <h1>Mensagens recebidas</h1>
                    <p>Consulte e acompanhe as mensagens enviadas pelos visitantes.</p>
                </div>

                <a href="index.php" class="btn-atualizar">
                    ↻ Actualizar lista
                </a>

            </div>

            <!-- ALERTAS -->
            <?php if ($sucesso): ?>
                <div class="alerta sucesso">
                    <?= escaparMensagem($sucesso) ?>
                </div>
            <?php endif; ?>

            <?php if ($erro): ?>
                <div class="alerta erro">
                    <?= escaparMensagem($erro) ?>
                </div>
            <?php endif; ?>

            <!-- ESTATÍSTICAS -->
            <section class="stats-grid">

                <div class="stat-card">
                    <div class="stat-top">
                        <small>TOTAL DE MENSAGENS</small>
                        <div class="stat-icon">✉</div>
                    </div>
                    <h3><?= $totalMensagens ?></h3>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <small>NOVAS</small>
                        <div class="stat-icon">●</div>
                    </div>
                    <h3><?= $totalNovas ?></h3>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <small>LIDAS</small>
                        <div class="stat-icon">✓</div>
                    </div>
                    <h3><?= $totalLidas ?></h3>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <small>RESPONDIDAS</small>
                        <div class="stat-icon">↗</div>
                    </div>
                    <h3><?= $totalRespondidas ?></h3>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <small>ARQUIVADAS</small>
                        <div class="stat-icon">▣</div>
                    </div>
                    <h3><?= $totalArquivadas ?></h3>
                </div>

            </section>

            <!-- LISTAGEM -->
            <section class="panel">

                <div class="panel-header">

                    <div>
                        <h3>Caixa de mensagens</h3>
                        <p><?= $totalResultados ?> resultado(s) encontrado(s)</p>
                    </div>

                </div>

                <!-- FILTROS -->
                <form method="GET" class="filters">

                    <input
                        type="search"
                        name="pesquisa"
                        placeholder="Pesquisar por nome, email, assunto..."
                        value="<?= escaparMensagem($pesquisa) ?>"
                    >

                    <select name="estado">
                        <option value="">Todos os estados</option>

                        <?php foreach ($estadosPermitidos as $estado): ?>
                            <option
                                value="<?= escaparMensagem($estado) ?>"
                                <?= $filtroEstado === $estado ? 'selected' : '' ?>
                            >
                                <?= escaparMensagem($estado) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>

                    <button type="submit" class="btn-filtrar">
                        Pesquisar
                    </button>

                    <a href="index.php" class="btn-limpar">
                        Limpar
                    </a>

                </form>

                <!-- TABELA -->
                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>Remetente</th>
                                <th>Assunto</th>
                                <th>Telefone</th>
                                <th>Data de envio</th>
                                <th>Estado</th>
                                <th>Acção</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (!empty($mensagens)): ?>

                                <?php foreach ($mensagens as $mensagemItem): ?>

                                    <tr>

                                        <td>
                                            <div class="nome-cell">
                                                <strong>
                                                    <?= escaparMensagem($mensagemItem['nome']) ?>
                                                </strong>

                                                <small>
                                                    <?= escaparMensagem($mensagemItem['email']) ?>
                                                </small>
                                            </div>
                                        </td>

                                        <td>
                                            <div class="assunto-cell">
                                                <?= escaparMensagem($mensagemItem['assunto']) ?>
                                            </div>
                                        </td>

                                        <td>
                                            <?= escaparMensagem($mensagemItem['telefone'] ?: '—') ?>
                                        </td>

                                        <td>
                                            <?= formatarDataMensagem($mensagemItem['data_envio']) ?>
                                        </td>

                                        <td>
                                            <span class="estado <?= classeEstadoMensagem($mensagemItem['estado']) ?>">
                                                <?= escaparMensagem($mensagemItem['estado']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <a
                                                href="ver.php?id=<?= (int)$mensagemItem['id'] ?>"
                                                class="btn-ver"
                                            >
                                                Ver mensagem →
                                            </a>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="6">

                                        <div class="empty">
                                            <div class="empty-icon">✉</div>

                                            <h4>Nenhuma mensagem encontrada</h4>

                                            <p>
                                                Ainda não existem mensagens para os filtros seleccionados.
                                            </p>
                                        </div>

                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- PAGINAÇÃO -->
                <?php if ($totalPaginas > 1): ?>

                    <div class="pagination">

                        <p>
                            Página <?= $pagina ?> de <?= $totalPaginas ?>
                        </p>

                        <div class="pagination-links">

                            <?php
                            $inicioPaginas = max(1, $pagina - 2);
                            $fimPaginas = min($totalPaginas, $pagina + 2);
                            ?>

                            <?php if ($pagina > 1): ?>
                                <a href="?<?= http_build_query([
                                    'pesquisa' => $pesquisa,
                                    'estado' => $filtroEstado,
                                    'pagina' => $pagina - 1
                                ]) ?>">‹</a>
                            <?php endif; ?>

                            <?php for ($i = $inicioPaginas; $i <= $fimPaginas; $i++): ?>

                                <a
                                    href="?<?= http_build_query([
                                        'pesquisa' => $pesquisa,
                                        'estado' => $filtroEstado,
                                        'pagina' => $i
                                    ]) ?>"
                                    class="<?= $pagina === $i ? 'active' : '' ?>"
                                >
                                    <?= $i ?>
                                </a>

                            <?php endfor; ?>

                            <?php if ($pagina < $totalPaginas): ?>
                                <a href="?<?= http_build_query([
                                    'pesquisa' => $pesquisa,
                                    'estado' => $filtroEstado,
                                    'pagina' => $pagina + 1
                                ]) ?>">›</a>
                            <?php endif; ?>

                        </div>

                    </div>

                <?php endif; ?>

            </section>

        </div>

    </main>

</div>

<script>
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('open');
    }
</script>

</body>
</html>
