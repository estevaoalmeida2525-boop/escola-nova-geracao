
<?php
session_start();

require_once __DIR__ . '/../../config/conexao.php';

// Verificar sessão do administrador
if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// Confirmar se o administrador está activo
$stmtAdmin = $pdo->prepare("
    SELECT id, nome, email, nivel
    FROM administradores
    WHERE id = ? AND estado = 'Ativo'
    LIMIT 1
");
$stmtAdmin->execute([$_SESSION['admin_id']]);
$admin = $stmtAdmin->fetch();

if (!$admin) {
    session_destroy();
    header('Location: ../login.php');
    exit;
}

// Função para proteger a saída HTML
function e($valor) {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

// Classes disponíveis
$classes = [
    'Iniciação',
    '1.ª Classe',
    '2.ª Classe',
    '3.ª Classe',
    '4.ª Classe',
    '5.ª Classe',
    '6.ª Classe',
    '7.ª Classe',
    '8.ª Classe',
    '9.ª Classe'
];

// Filtros
$pesquisa = trim($_GET['pesquisa'] ?? '');
$filtroClasse = trim($_GET['classe'] ?? '');
$filtroEstado = trim($_GET['estado'] ?? '');

$estadosPermitidos = ['Ativo', 'Inativo', 'Transferido'];

$where = [];
$params = [];

if ($pesquisa !== '') {
    $where[] = "(
        nome_completo LIKE ?
        OR numero_processo LIKE ?
        OR nome_encarregado LIKE ?
        OR telefone_encarregado LIKE ?
    )";

    $termo = '%' . $pesquisa . '%';

    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
}

if (in_array($filtroClasse, $classes, true)) {
    $where[] = "classe = ?";
    $params[] = $filtroClasse;
} else {
    $filtroClasse = '';
}

if (in_array($filtroEstado, $estadosPermitidos, true)) {
    $where[] = "estado = ?";
    $params[] = $filtroEstado;
} else {
    $filtroEstado = '';
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Estatísticas gerais
$estatisticas = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN estado = 'Ativo' THEN 1 ELSE 0 END) AS ativos,
        SUM(CASE WHEN estado = 'Inativo' THEN 1 ELSE 0 END) AS inativos,
        SUM(CASE WHEN estado = 'Transferido' THEN 1 ELSE 0 END) AS transferidos
    FROM alunos
")->fetch();

// Paginação
$porPagina = 10;
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

$stmtTotal = $pdo->prepare("
    SELECT COUNT(*)
    FROM alunos
    $whereSQL
");
$stmtTotal->execute($params);

$totalFiltrado = (int)$stmtTotal->fetchColumn();
$totalPaginas = max(1, (int)ceil($totalFiltrado / $porPagina));

if ($pagina > $totalPaginas) {
    $pagina = $totalPaginas;
}

$offset = ($pagina - 1) * $porPagina;

// Buscar alunos
$sql = "
    SELECT
        id,
        numero_processo,
        nome_completo,
        data_nascimento,
        genero,
        classe,
        ano_letivo,
        nome_encarregado,
        telefone_encarregado,
        estado,
        data_registo
    FROM alunos
    $whereSQL
    ORDER BY data_registo DESC, id DESC
    LIMIT $porPagina OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$alunos = $stmt->fetchAll();

// Data actual
date_default_timezone_set('Africa/Luanda');
$dataAtual = date('d/m/Y');

function linkPagina($numero) {
    $query = $_GET;
    $query['pagina'] = $numero;

    return '?' . http_build_query($query);
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestão de Alunos | Escola Nova Geração</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --verde: #174D3A;
            --verde-escuro: #103B2C;
            --verde-claro: #28664D;
            --dourado: #D9A441;
            --fundo: #F5F7F6;
            --branco: #FFFFFF;
            --texto: #25352E;
            --cinza: #718078;
            --borda: #E7ECE9;
            --sombra: 0 5px 20px rgba(23,77,58,.05);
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

        .sidebar {
            width: 260px;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            background: var(--verde-escuro);
            color: white;
            padding: 27px 18px;
            display: flex;
            flex-direction: column;
            z-index: 100;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 9px 30px;
            border-bottom: 1px solid rgba(255,255,255,.12);
        }

        .brand-icon {
            width: 43px;
            height: 43px;
            background: var(--dourado);
            color: var(--verde-escuro);
            display: grid;
            place-items: center;
            border-radius: 12px;
            font-family: 'Manrope', sans-serif;
            font-weight: 800;
            font-size: 17px;
        }

        .brand strong {
            display: block;
            font-family: 'Manrope', sans-serif;
            font-size: 12px;
        }

        .brand small {
            display: block;
            color: #B9CFC4;
            font-size: 10px;
            margin-top: 4px;
        }

        .menu-label {
            color: #8EAA9C;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.5px;
            padding: 27px 12px 12px;
            text-transform: uppercase;
        }

        .menu {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 14px;
            border-radius: 9px;
            font-size: 13px;
            color: #D1DFD8;
            transition: .2s;
        }

        .menu a:hover,
        .menu a.active {
            background: var(--verde-claro);
            color: white;
        }

        .menu a.active {
            border-left: 3px solid var(--dourado);
        }

        .menu-icon {
            width: 19px;
            text-align: center;
            font-size: 16px;
        }

        .sidebar-bottom {
            margin-top: auto;
            border-top: 1px solid rgba(255,255,255,.12);
            padding-top: 18px;
        }

        .sidebar-bottom a {
            display: block;
            padding: 12px;
            color: #D1DFD8;
            font-size: 13px;
        }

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
        }

        .topbar small {
            color: var(--cinza);
            font-size: 12px;
        }

        .admin-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .avatar {
            width: 39px;
            height: 39px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: #E7F0EA;
            color: var(--verde);
            font-weight: 800;
        }

        .admin-info strong {
            display: block;
            font-size: 12px;
        }

        .admin-info small {
            font-size: 11px;
        }

        .content {
            padding: 35px;
            max-width: 1500px;
            margin: auto;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 28px;
        }

        .page-heading h1 {
            font-family: 'Manrope', sans-serif;
            font-size: 25px;
            color: var(--verde-escuro);
            margin-bottom: 7px;
        }

        .page-heading p {
            color: var(--cinza);
            font-size: 13px;
        }

        .date-label {
            font-size: 12px;
            color: var(--cinza);
            background: white;
            padding: 11px 15px;
            border: 1px solid var(--borda);
            border-radius: 8px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 27px;
        }

        .stat-card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 13px;
            padding: 21px;
            box-shadow: var(--sombra);
        }

        .stat-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 15px;
        }

        .stat-top span:first-child {
            font-size: 12px;
            color: var(--cinza);
        }

        .stat-icon {
            width: 36px;
            height: 36px;
            display: grid;
            place-items: center;
            border-radius: 9px;
            background: #EAF2ED;
            color: var(--verde);
            font-size: 17px;
        }

        .stat-card h2 {
            font-family: 'Manrope', sans-serif;
            font-size: 27px;
            color: var(--verde-escuro);
        }

        .stat-card small {
            display: block;
            color: var(--cinza);
            font-size: 11px;
            margin-top: 5px;
        }

        .table-card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 13px;
            overflow: hidden;
            box-shadow: var(--sombra);
        }

        .table-header {
            padding: 23px 24px;
            border-bottom: 1px solid var(--borda);
        }

        .table-header h2 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde-escuro);
            font-size: 16px;
            margin-bottom: 5px;
        }

        .table-header p {
            color: var(--cinza);
            font-size: 12px;
        }

        .filters {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            padding: 18px 24px;
            border-bottom: 1px solid var(--borda);
        }

        .filters input,
        .filters select {
            height: 42px;
            border: 1px solid var(--borda);
            border-radius: 7px;
            padding: 0 12px;
            font-family: inherit;
            font-size: 12px;
            color: var(--texto);
            outline: none;
            background: white;
        }

        .filters input {
            flex: 1;
            min-width: 210px;
        }

        .filters select {
            min-width: 150px;
        }

        .filters input:focus,
        .filters select:focus {
            border-color: var(--verde);
        }

        .btn {
            height: 42px;
            padding: 0 18px;
            border: none;
            border-radius: 7px;
            background: var(--verde);
            color: white;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn:hover {
            background: var(--verde-escuro);
        }

        .btn-light {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 42px;
            padding: 0 15px;
            border: 1px solid var(--borda);
            border-radius: 7px;
            color: var(--texto);
            font-size: 12px;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        th {
            background: #FAFBFA;
            color: var(--cinza);
            text-align: left;
            padding: 14px 17px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
        }

        td {
            padding: 16px 17px;
            border-top: 1px solid var(--borda);
            font-size: 12px;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #FAFCFA;
        }

        .student-name {
            font-weight: 700;
            color: var(--verde-escuro);
            display: block;
            margin-bottom: 4px;
        }

        .student-number {
            color: var(--cinza);
            font-size: 10px;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .status-ativo {
            background: #E5F4EA;
            color: #237A43;
        }

        .status-inativo {
            background: #FFF2DF;
            color: #A56A12;
        }

        .status-transferido {
            background: #E8EDF7;
            color: #49628C;
        }

        .action-link {
            color: var(--verde);
            font-weight: 700;
            font-size: 11px;
        }

        .action-link:hover {
            text-decoration: underline;
        }

        .empty {
            text-align: center;
            padding: 45px 20px;
            color: var(--cinza);
        }

        .empty strong {
            display: block;
            color: var(--texto);
            margin-bottom: 7px;
        }

        .table-footer {
            padding: 17px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            border-top: 1px solid var(--borda);
        }

        .table-footer p {
            color: var(--cinza);
            font-size: 11px;
        }

        .pagination {
            display: flex;
            gap: 6px;
        }

        .pagination a,
        .pagination span {
            min-width: 31px;
            height: 31px;
            display: grid;
            place-items: center;
            border: 1px solid var(--borda);
            border-radius: 6px;
            font-size: 11px;
        }

        .pagination a:hover,
        .pagination .current {
            background: var(--verde);
            color: white;
            border-color: var(--verde);
        }

        @media(max-width: 1100px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 760px) {
            .sidebar {
                width: 70px;
                padding: 20px 9px;
            }

            .brand {
                justify-content: center;
                padding: 0 0 25px;
            }

            .brand > div:last-child,
            .menu-label,
            .menu a span:not(.menu-icon),
            .sidebar-bottom {
                display: none;
            }

            .menu a {
                justify-content: center;
                padding: 14px 5px;
            }

            .menu-icon {
                font-size: 19px;
            }

            .main {
                margin-left: 70px;
            }

            .topbar {
                padding: 0 15px;
            }

            .content {
                padding: 22px 13px;
            }

            .stats {
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-card h2 {
                font-size: 22px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .filters {
                padding: 14px;
            }

            .filters input,
            .filters select {
                width: 100%;
                min-width: 100%;
            }

            .filters .btn,
            .filters .btn-light {
                flex: 1;
            }
        }
    </style>
</head>

<body>

<aside class="sidebar">

    <div class="brand">
        <div class="brand-icon">NG</div>

        <div>
            <strong>ESCOLA NOVA GERAÇÃO</strong>
            <small>Painel Administrativo</small>
        </div>
    </div>

    <div class="menu-label">Principal</div>

    <nav class="menu">
        <a href="../dashboard.php">
            <span class="menu-icon">▦</span>
            <span>Dashboard</span>
        </a>

        <a href="../matriculas/index.php">
            <span class="menu-icon">▤</span>
            <span>Matrículas</span>
        </a>

        <a href="index.php" class="active">
            <span class="menu-icon">♙</span>
            <span>Alunos</span>
        </a>

        <a href="../noticias/index.php">
            <span class="menu-icon">▧</span>
            <span>Notícias</span>
        </a>

        <a href="../melhores-alunos/index.php">
            <span class="menu-icon">★</span>
            <span>Melhores Alunos</span>
        </a>

        <a href="../eventos/index.php">
            <span class="menu-icon">▦</span>
            <span>Eventos</span>
        </a>

        <a href="../mensagens/index.php">
            <span class="menu-icon">✉</span>
            <span>Mensagens</span>
        </a>
    </nav>

    <div class="sidebar-bottom">
        <a href="../logout.php">↪ Terminar sessão</a>
    </div>

</aside>

<main class="main">

    <header class="topbar">
        <small>Painel administrativo / Gestão de alunos</small>

        <div class="admin-info">
            <div class="avatar">
                <?= e(mb_substr($admin['nome'], 0, 1, 'UTF-8')) ?>
            </div>

            <div>
                <strong><?= e($admin['nome']) ?></strong>
                <small><?= e($admin['nivel']) ?></small>
            </div>
        </div>
    </header>

    <section class="content">

        <div class="page-heading">
            <div>
                <h1>Gestão de Alunos</h1>
                <p>Consulte e acompanhe todos os alunos da Escola Nova Geração.</p>
            </div>

            <div class="date-label">
                📅 <?= e($dataAtual) ?>
            </div>
        </div>

        <div class="stats">

            <div class="stat-card">
                <div class="stat-top">
                    <span>Total de alunos</span>
                    <span class="stat-icon">♙</span>
                </div>
                <h2><?= number_format((int)$estatisticas['total'], 0, ',', '.') ?></h2>
                <small>Alunos registados no sistema</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Alunos activos</span>
                    <span class="stat-icon">✓</span>
                </div>
                <h2><?= number_format((int)$estatisticas['ativos'], 0, ',', '.') ?></h2>
                <small>Alunos actualmente activos</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Alunos inactivos</span>
                    <span class="stat-icon">◷</span>
                </div>
                <h2><?= number_format((int)$estatisticas['inativos'], 0, ',', '.') ?></h2>
                <small>Registos inactivos</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Transferidos</span>
                    <span class="stat-icon">⇄</span>
                </div>
                <h2><?= number_format((int)$estatisticas['transferidos'], 0, ',', '.') ?></h2>
                <small>Alunos transferidos</small>
            </div>

        </div>

        <div class="table-card">

            <div class="table-header">
                <h2>Lista de alunos</h2>
                <p>Pesquise e consulte os dados dos alunos registados.</p>
            </div>

            <form method="GET" class="filters">

                <input
                    type="search"
                    name="pesquisa"
                    placeholder="Pesquisar por nome, processo ou encarregado..."
                    value="<?= e($pesquisa) ?>"
                >

                <select name="classe">
                    <option value="">Todas as classes</option>

                    <?php foreach ($classes as $classe): ?>
                        <option
                            value="<?= e($classe) ?>"
                            <?= $filtroClasse === $classe ? 'selected' : '' ?>
                        >
                            <?= e($classe) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="estado">
                    <option value="">Todos os estados</option>

                    <?php foreach ($estadosPermitidos as $estado): ?>
                        <option
                            value="<?= e($estado) ?>"
                            <?= $filtroEstado === $estado ? 'selected' : '' ?>
                        >
                            <?= e($estado) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn">Pesquisar</button>

                <a href="index.php" class="btn-light">Limpar</a>

            </form>

            <div class="table-responsive">

                <table>
                    <thead>
                        <tr>
                            <th>Aluno</th>
                            <th>Classe</th>
                            <th>Encarregado</th>
                            <th>Telefone</th>
                            <th>Ano lectivo</th>
                            <th>Estado</th>
                            <th>Acção</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($alunos): ?>

                        <?php foreach ($alunos as $aluno): ?>

                            <?php
                            $classeStatus = 'status-inativo';

                            if ($aluno['estado'] === 'Ativo') {
                                $classeStatus = 'status-ativo';
                            } elseif ($aluno['estado'] === 'Transferido') {
                                $classeStatus = 'status-transferido';
                            }
                            ?>

                            <tr>
                                <td>
                                    <span class="student-name">
                                        <?= e($aluno['nome_completo']) ?>
                                    </span>

                                    <span class="student-number">
                                        <?= e($aluno['numero_processo']) ?>
                                    </span>
                                </td>

                                <td><?= e($aluno['classe']) ?></td>

                                <td><?= e($aluno['nome_encarregado']) ?></td>

                                <td><?= e($aluno['telefone_encarregado']) ?></td>

                                <td><?= e($aluno['ano_letivo']) ?></td>

                                <td>
                                    <span class="status <?= $classeStatus ?>">
                                        <?= e($aluno['estado']) ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        class="action-link"
                                        href="ver.php?id=<?= (int)$aluno['id'] ?>"
                                    >
                                        Ver detalhes →
                                    </a>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7">
                                <div class="empty">
                                    <strong>Nenhum aluno encontrado</strong>
                                    Não existem alunos que correspondam aos filtros seleccionados.
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

            <div class="table-footer">

                <p>
                    A apresentar
                    <?= $totalFiltrado > 0 ? $offset + 1 : 0 ?>
                    a
                    <?= min($offset + $porPagina, $totalFiltrado) ?>
                    de <?= $totalFiltrado ?> aluno(s)
                </p>

                <?php if ($totalPaginas > 1): ?>

                    <div class="pagination">

                        <?php if ($pagina > 1): ?>
                            <a href="<?= e(linkPagina($pagina - 1)) ?>">‹</a>
                        <?php endif; ?>

                        <?php
                        $inicio = max(1, $pagina - 2);
                        $fim = min($totalPaginas, $pagina + 2);
                        ?>

                        <?php for ($i = $inicio; $i <= $fim; $i++): ?>

                            <?php if ($i === $pagina): ?>
                                <span class="current"><?= $i ?></span>
                            <?php else: ?>
                                <a href="<?= e(linkPagina($i)) ?>">
                                    <?= $i ?>
                                </a>
                            <?php endif; ?>

                        <?php endfor; ?>

                        <?php if ($pagina < $totalPaginas): ?>
                            <a href="<?= e(linkPagina($pagina + 1)) ?>">›</a>
                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </section>

</main>

</body>
</html>
