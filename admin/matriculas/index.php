
<?php
session_start();

require_once __DIR__ . '/../../config/conexao.php';

// Verificar sessão
if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// Confirmar administrador
$stmt = $pdo->prepare("
    SELECT id, nome, email, nivel
    FROM administradores
    WHERE id = ? AND estado = 'Ativo'
    LIMIT 1
");
$stmt->execute([$_SESSION['admin_id']]);
$admin = $stmt->fetch();

if (!$admin) {
    session_destroy();
    header('Location: ../login.php');
    exit;
}

// Filtros
$pesquisa = trim($_GET['pesquisa'] ?? '');
$estadoFiltro = trim($_GET['estado'] ?? '');

$estadosPermitidos = ['Pendente', 'Aprovada', 'Rejeitada'];

$sql = "SELECT * FROM matriculas WHERE 1=1";
$params = [];

if ($pesquisa !== '') {
    $sql .= " AND (
        nome_aluno LIKE ?
        OR nome_encarregado LIKE ?
        OR telefone LIKE ?
    )";

    $termo = '%' . $pesquisa . '%';

    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
}

if (in_array($estadoFiltro, $estadosPermitidos, true)) {
    $sql .= " AND estado = ?";
    $params[] = $estadoFiltro;
}

$sql .= " ORDER BY data_submissao DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$matriculas = $stmt->fetchAll();

// Estatísticas
$total = (int) $pdo->query(
    "SELECT COUNT(*) FROM matriculas"
)->fetchColumn();

$pendentes = (int) $pdo->query(
    "SELECT COUNT(*) FROM matriculas WHERE estado = 'Pendente'"
)->fetchColumn();

$aprovadas = (int) $pdo->query(
    "SELECT COUNT(*) FROM matriculas WHERE estado = 'Aprovada'"
)->fetchColumn();

$rejeitadas = (int) $pdo->query(
    "SELECT COUNT(*) FROM matriculas WHERE estado = 'Rejeitada'"
)->fetchColumn();

function e($valor) {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function classeEstado($estado) {
    switch ($estado) {
        case 'Pendente':
            return 'pendente';

        case 'Aprovada':
            return 'aprovada';

        case 'Rejeitada':
            return 'rejeitada';

        default:
            return 'outro';
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestão de Matrículas | Escola Nova Geração</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --verde: #174D3A;
            --verde-escuro: #103B2C;
            --verde-claro: #28664D;
            --dourado: #D9A441;
            --fundo: #F5F7F6;
            --branco: #FFFFFF;
            --texto: #26352E;
            --cinza: #829087;
            --borda: #E8EEEA;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--fundo);
            color: var(--texto);
        }

        a {
            text-decoration: none;
        }

        /* MENU LATERAL */

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            background: var(--verde-escuro);
            color: white;
            padding: 25px 17px;
            z-index: 1000;
            display: flex;
            flex-direction: column;
            transition: .3s;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 5px 10px 30px;
            border-bottom: 1px solid #ffffff18;
        }

        .logo-icon {
            width: 43px;
            height: 43px;
            border-radius: 12px;
            background: var(--dourado);
            color: var(--verde-escuro);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Manrope', sans-serif;
            font-weight: 800;
            font-size: 17px;
        }

        .logo-text strong {
            display: block;
            font-family: 'Manrope', sans-serif;
            font-size: 13px;
            line-height: 1.4;
        }

        .logo-text small {
            display: block;
            font-size: 10px;
            color: #b6c9bf;
            margin-top: 3px;
        }

        .menu-titulo {
            color: #8fa99b;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.2px;
            padding: 28px 12px 12px;
        }

        .menu {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 13px;
            color: #c5d4cc;
            padding: 12px 13px;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 500;
            transition: .2s;
        }

        .menu a:hover,
        .menu a.ativo {
            background: #ffffff17;
            color: white;
        }

        .menu a.ativo {
            border-left: 3px solid var(--dourado);
            padding-left: 10px;
        }

        .menu-icone {
            width: 20px;
            text-align: center;
            font-size: 17px;
        }

        .sidebar-rodape {
            margin-top: auto;
            padding: 17px 10px 5px;
            border-top: 1px solid #ffffff18;
        }

        .admin-info {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .admin-avatar {
            width: 38px;
            height: 38px;
            background: #28664D;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-weight: 800;
            color: white;
        }

        .admin-info strong {
            display: block;
            font-size: 12px;
            color: white;
        }

        .admin-info small {
            display: block;
            font-size: 10px;
            color: #a9beb3;
            margin-top: 3px;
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
            padding: 0 35px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .topbar-esquerda {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .topbar h2 {
            font-family: 'Manrope', sans-serif;
            font-size: 17px;
            color: var(--verde);
        }

        .topbar small {
            color: var(--cinza);
            font-size: 12px;
        }

        .topbar-direita {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .data-hora {
            text-align: right;
        }

        .data-hora strong {
            display: block;
            color: var(--verde);
            font-size: 12px;
        }

        .data-hora span {
            color: var(--cinza);
            font-size: 11px;
        }

        .top-avatar {
            width: 39px;
            height: 39px;
            border-radius: 50%;
            background: var(--verde);
            color: white;
            display: flex;
            justify-content: center;
            align-items: center;
            font-weight: 800;
            font-size: 13px;
        }

        .menu-mobile {
            display: none;
            border: none;
            background: none;
            font-size: 24px;
            color: var(--verde);
            cursor: pointer;
        }

        /* CONTEÚDO */

        .conteudo {
            padding: 32px 35px;
            max-width: 1600px;
            margin: auto;
        }

        .pagina-cabecalho {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 27px;
        }

        .pagina-cabecalho h1 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 25px;
            font-weight: 800;
        }

        .pagina-cabecalho p {
            color: var(--cinza);
            font-size: 13px;
            margin-top: 6px;
        }

        .breadcrumb {
            color: var(--cinza);
            font-size: 11px;
            margin-bottom: 8px;
        }

        .breadcrumb span {
            color: var(--verde);
            font-weight: 700;
        }

        /* CARTÕES */

        .estatisticas {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .estatistica {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 13px;
            padding: 21px;
            box-shadow: 0 4px 15px #174d3a06;
            position: relative;
            overflow: hidden;
        }

        .estatistica-topo {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .estatistica-label {
            font-size: 12px;
            color: var(--cinza);
            font-weight: 600;
        }

        .estatistica-icone {
            width: 38px;
            height: 38px;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 10px;
            font-size: 17px;
        }

        .icone-total {
            background: #e8f0eb;
            color: var(--verde);
        }

        .icone-pendente {
            background: #fff4df;
            color: #c18a2e;
        }

        .icone-aprovada {
            background: #e3f5eb;
            color: #23865b;
        }

        .icone-rejeitada {
            background: #fdeaea;
            color: #c14c4c;
        }

        .estatistica h3 {
            font-family: 'Manrope', sans-serif;
            font-size: 29px;
            color: var(--verde);
            margin-top: 13px;
        }

        .estatistica.pendente h3 {
            color: #c18a2e;
        }

        .estatistica.aprovada h3 {
            color: #23865b;
        }

        .estatistica.rejeitada h3 {
            color: #c14c4c;
        }

        .estatistica small {
            display: block;
            font-size: 11px;
            color: #9aa59e;
            margin-top: 4px;
        }

        /* TABELA */

        .painel {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 13px;
            box-shadow: 0 4px 15px #174d3a06;
            overflow: hidden;
        }

        .painel-cabecalho {
            padding: 22px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            border-bottom: 1px solid var(--borda);
        }

        .painel-cabecalho h2 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 16px;
        }

        .painel-cabecalho p {
            color: var(--cinza);
            font-size: 11px;
            margin-top: 5px;
        }

        .filtros {
            display: flex;
            gap: 9px;
            flex-wrap: wrap;
        }

        .filtros input,
        .filtros select {
            height: 40px;
            padding: 0 12px;
            border: 1px solid #dfe7e1;
            border-radius: 8px;
            outline: none;
            font-family: inherit;
            font-size: 12px;
            color: var(--texto);
            background: white;
        }

        .filtros input {
            width: 245px;
        }

        .filtros input:focus,
        .filtros select:focus {
            border-color: var(--verde-claro);
        }

        .btn-filtrar {
            height: 40px;
            padding: 0 17px;
            border: none;
            border-radius: 8px;
            background: var(--verde);
            color: white;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s;
        }

        .btn-filtrar:hover {
            background: var(--verde-claro);
        }

        .limpar {
            display: inline-flex;
            align-items: center;
            color: var(--cinza);
            font-size: 12px;
            padding: 0 8px;
        }

        .tabela-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        thead {
            background: #f8faf8;
        }

        th {
            padding: 15px 18px;
            text-align: left;
            font-size: 10px;
            color: #87938c;
            text-transform: uppercase;
            letter-spacing: .6px;
            font-weight: 800;
            white-space: nowrap;
        }

        td {
            padding: 16px 18px;
            border-top: 1px solid #edf1ee;
            font-size: 12px;
            color: #58665e;
            white-space: nowrap;
        }

        tbody tr:hover {
            background: #fafcfb;
        }

        .aluno-nome {
            color: #263d31;
            font-weight: 700;
            font-size: 12px;
        }

        .aluno-sub {
            display: block;
            color: #9aa59e;
            font-size: 10px;
            margin-top: 4px;
        }

        .estado {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 800;
        }

        .estado::before {
            content: "";
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .estado.pendente {
            background: #fff4df;
            color: #b17b20;
        }

        .estado.aprovada {
            background: #e3f5eb;
            color: #23865b;
        }

        .estado.rejeitada {
            background: #fdeaea;
            color: #bb4848;
        }

        .estado.outro {
            background: #edf0ee;
            color: #68756d;
        }

        .btn-detalhes {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--verde);
            font-weight: 800;
            font-size: 11px;
            padding: 8px 11px;
            border-radius: 7px;
            background: #edf4ef;
            transition: .2s;
        }

        .btn-detalhes:hover {
            background: var(--verde);
            color: white;
        }

        .sem-resultados {
            padding: 60px 20px;
            text-align: center;
        }

        .sem-resultados .icone {
            width: 55px;
            height: 55px;
            border-radius: 50%;
            background: #edf4ef;
            color: var(--verde);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
            margin: 0 auto 15px;
        }

        .sem-resultados h3 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 16px;
            margin-bottom: 7px;
        }

        .sem-resultados p {
            color: var(--cinza);
            font-size: 12px;
        }

        .painel-rodape {
            padding: 15px 22px;
            border-top: 1px solid var(--borda);
            color: var(--cinza);
            font-size: 11px;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }

        /* RESPONSIVIDADE */

        .overlay {
            display: none;
        }

        @media (max-width: 1100px) {
            .estatisticas {
                grid-template-columns: repeat(2, 1fr);
            }

            .conteudo {
                padding: 27px 23px;
            }

            .topbar {
                padding: 0 23px;
            }
        }

        @media (max-width: 800px) {
            .sidebar {
                left: -270px;
            }

            .sidebar.aberto {
                left: 0;
            }

            .main {
                margin-left: 0;
            }

            .menu-mobile {
                display: block;
            }

            .overlay.ativo {
                display: block;
                position: fixed;
                inset: 0;
                background: #00000065;
                z-index: 900;
            }
        }

        @media (max-width: 600px) {
            .topbar {
                height: 66px;
                padding: 0 15px;
            }

            .topbar h2 {
                font-size: 14px;
            }

            .data-hora {
                display: none;
            }

            .conteudo {
                padding: 23px 14px;
            }

            .pagina-cabecalho h1 {
                font-size: 21px;
            }

            .estatisticas {
                gap: 10px;
            }

            .estatistica {
                padding: 15px;
            }

            .estatistica h3 {
                font-size: 24px;
            }

            .estatistica-label {
                font-size: 11px;
            }

            .estatistica-icone {
                width: 32px;
                height: 32px;
                font-size: 14px;
            }

            .painel-cabecalho {
                padding: 18px 15px;
            }

            .filtros {
                width: 100%;
            }

            .filtros input,
            .filtros select {
                width: 100%;
            }

            .btn-filtrar {
                width: 100%;
            }

            .limpar {
                padding: 7px 0;
            }
        }
    </style>
</head>

<body>

<!-- MENU LATERAL -->

<aside class="sidebar" id="sidebar">

    <div class="logo">
        <div class="logo-icon">NG</div>

        <div class="logo-text">
            <strong>ESCOLA NOVA GERAÇÃO</strong>
            <small>Painel administrativo</small>
        </div>
    </div>

    <div class="menu-titulo">Menu principal</div>

    <nav class="menu">

        <a href="../dashboard.php">
            <span class="menu-icone">▦</span>
            Dashboard
        </a>

        <a href="index.php" class="ativo">
            <span class="menu-icone">▤</span>
            Matrículas
        </a>

        <a href="../alunos/index.php">
            <span class="menu-icone">♙</span>
            Alunos
        </a>

        <a href="../noticias/index.php">
            <span class="menu-icone">▧</span>
            Notícias
        </a>

        <a href="../melhores-alunos/index.php">
            <span class="menu-icone">★</span>
            Melhores alunos
        </a>

        <a href="../eventos/index.php">
            <span class="menu-icone">▦</span>
            Eventos
        </a>

        <a href="../mensagens/index.php">
            <span class="menu-icone">✉</span>
            Mensagens
        </a>

    </nav>

    <div class="menu-titulo">Conta</div>

    <nav class="menu">
        <a href="../logout.php">
            <span class="menu-icone">⇥</span>
            Terminar sessão
        </a>
    </nav>

    <div class="sidebar-rodape">
        <div class="admin-info">
            <div class="admin-avatar">
                <?= e(strtoupper(substr($admin['nome'], 0, 1))) ?>
            </div>

            <div>
                <strong><?= e($admin['nome']) ?></strong>
                <small><?= e($admin['nivel']) ?></small>
            </div>
        </div>
    </div>

</aside>

<div class="overlay" id="overlay" onclick="fecharMenu()"></div>

<!-- ÁREA PRINCIPAL -->

<div class="main">

    <header class="topbar">

        <div class="topbar-esquerda">
            <button class="menu-mobile" onclick="abrirMenu()">☰</button>

            <div>
                <h2>Gestão de Matrículas</h2>
                <small>Escola Nova Geração</small>
            </div>
        </div>

        <div class="topbar-direita">

            <div class="data-hora">
                <strong id="hora">--:--:--</strong>
                <span id="data">A carregar data...</span>
            </div>

            <div class="top-avatar">
                <?= e(strtoupper(substr($admin['nome'], 0, 1))) ?>
            </div>

        </div>

    </header>

    <main class="conteudo">

        <!-- CABEÇALHO -->

        <section class="pagina-cabecalho">

            <div>
                <div class="breadcrumb">
                    Administração / <span>Matrículas</span>
                </div>

                <h1>Gestão de Matrículas</h1>

                <p>
                    Acompanhe, consulte e organize as candidaturas recebidas pela escola.
                </p>
            </div>

        </section>

        <!-- ESTATÍSTICAS -->

        <section class="estatisticas">

            <div class="estatistica">

                <div class="estatistica-topo">
                    <span class="estatistica-label">Total de matrículas</span>
                    <div class="estatistica-icone icone-total">▤</div>
                </div>

                <h3><?= $total ?></h3>
                <small>Total de candidaturas registadas</small>

            </div>

            <div class="estatistica pendente">

                <div class="estatistica-topo">
                    <span class="estatistica-label">Pendentes</span>
                    <div class="estatistica-icone icone-pendente">◷</div>
                </div>

                <h3><?= $pendentes ?></h3>
                <small>Aguardam análise administrativa</small>

            </div>

            <div class="estatistica aprovada">

                <div class="estatistica-topo">
                    <span class="estatistica-label">Aprovadas</span>
                    <div class="estatistica-icone icone-aprovada">✓</div>
                </div>

                <h3><?= $aprovadas ?></h3>
                <small>Candidaturas aprovadas</small>

            </div>

            <div class="estatistica rejeitada">

                <div class="estatistica-topo">
                    <span class="estatistica-label">Rejeitadas</span>
                    <div class="estatistica-icone icone-rejeitada">×</div>
                </div>

                <h3><?= $rejeitadas ?></h3>
                <small>Candidaturas não aprovadas</small>

            </div>

        </section>

        <!-- LISTA DE MATRÍCULAS -->

        <section class="painel">

            <div class="painel-cabecalho">

                <div>
                    <h2>Lista de candidaturas</h2>
                    <p>Consulte os dados e o estado de cada matrícula.</p>
                </div>

                <form method="GET" class="filtros">

                    <input
                        type="search"
                        name="pesquisa"
                        placeholder="Pesquisar aluno ou telefone..."
                        value="<?= e($pesquisa) ?>"
                    >

                    <select name="estado">
                        <option value="">Todos os estados</option>

                        <?php foreach ($estadosPermitidos as $estado): ?>
                            <option
                                value="<?= e($estado) ?>"
                                <?= $estadoFiltro === $estado ? 'selected' : '' ?>
                            >
                                <?= e($estado) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>

                    <button type="submit" class="btn-filtrar">
                        Filtrar
                    </button>

                    <?php if ($pesquisa !== '' || $estadoFiltro !== ''): ?>
                        <a href="index.php" class="limpar">
                            Limpar filtros
                        </a>
                    <?php endif; ?>

                </form>

            </div>

            <div class="tabela-wrapper">

                <?php if (count($matriculas) > 0): ?>

                    <table>

                        <thead>
                            <tr>
                                <th>Aluno</th>
                                <th>Classe pretendida</th>
                                <th>Encarregado</th>
                                <th>Telefone</th>
                                <th>Data de candidatura</th>
                                <th>Estado</th>
                                <th>Acção</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($matriculas as $matricula): ?>

                                <tr>

                                    <td>
                                        <span class="aluno-nome">
                                            <?= e($matricula['nome_aluno']) ?>
                                        </span>

                                        <span class="aluno-sub">
                                            Candidatura #<?= (int) $matricula['id'] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e($matricula['classe_pretendida']) ?>
                                    </td>

                                    <td>
                                        <?= e($matricula['nome_encarregado']) ?>
                                    </td>

                                    <td>
                                        <?= e($matricula['telefone']) ?>
                                    </td>

                                    <td>
                                        <?= !empty($matricula['data_submissao'])
                                            ? date('d/m/Y', strtotime($matricula['data_submissao']))
                                            : '—' ?>
                                    </td>

                                    <td>
                                        <span class="estado <?= classeEstado($matricula['estado']) ?>">
                                            <?= e($matricula['estado']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a
                                            href="ver.php?id=<?= (int) $matricula['id'] ?>"
                                            class="btn-detalhes"
                                        >
                                            Ver detalhes →
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php else: ?>

                    <div class="sem-resultados">

                        <div class="icone">▤</div>

                        <h3>Nenhuma matrícula encontrada</h3>

                        <p>
                            Não existem candidaturas que correspondam à pesquisa seleccionada.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

            <div class="painel-rodape">
                <span>
                    A apresentar <?= count($matriculas) ?> candidatura(s).
                </span>

                <span>
                    Escola Nova Geração · Painel administrativo
                </span>
            </div>

        </section>

    </main>

</div>

<script>
    // Menu lateral para telemóveis

    function abrirMenu() {
        document.getElementById('sidebar').classList.add('aberto');
        document.getElementById('overlay').classList.add('ativo');
    }

    function fecharMenu() {
        document.getElementById('sidebar').classList.remove('aberto');
        document.getElementById('overlay').classList.remove('ativo');
    }

    // Relógio e data

    function atualizarDataHora() {
        const agora = new Date();

        document.getElementById('hora').textContent =
            agora.toLocaleTimeString('pt-PT');

        document.getElementById('data').textContent =
            agora.toLocaleDateString('pt-PT', {
                weekday: 'long',
                day: '2-digit',
                month: 'long',
                year: 'numeric'
            });
    }

    atualizarDataHora();
    setInterval(atualizarDataHora, 1000);
</script>

</body>
</html>
