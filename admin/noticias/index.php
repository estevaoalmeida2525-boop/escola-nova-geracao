
<?php
session_start();

require_once __DIR__ . '/../../config/conexao.php';

// Verificar administrador
if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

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

function e($valor) {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

// Filtros
$pesquisa = trim($_GET['pesquisa'] ?? '');
$filtroEstado = trim($_GET['estado'] ?? '');

$estados = ['Publicado', 'Rascunho', 'Arquivado'];

$where = [];
$params = [];

if ($pesquisa !== '') {
    $where[] = "(n.titulo LIKE ? OR n.resumo LIKE ?)";
    $termo = '%' . $pesquisa . '%';
    $params[] = $termo;
    $params[] = $termo;
}

if (in_array($filtroEstado, $estados, true)) {
    $where[] = "n.estado = ?";
    $params[] = $filtroEstado;
} else {
    $filtroEstado = '';
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Estatísticas
$estatisticas = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN estado = 'Publicado' THEN 1 ELSE 0 END) AS publicados,
        SUM(CASE WHEN estado = 'Rascunho' THEN 1 ELSE 0 END) AS rascunhos,
        SUM(CASE WHEN estado = 'Arquivado' THEN 1 ELSE 0 END) AS arquivados
    FROM noticias
")->fetch();

// Paginação
$porPagina = 10;
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

$stmtTotal = $pdo->prepare("
    SELECT COUNT(*)
    FROM noticias n
    $whereSQL
");
$stmtTotal->execute($params);

$totalFiltrado = (int)$stmtTotal->fetchColumn();
$totalPaginas = max(1, (int)ceil($totalFiltrado / $porPagina));
$pagina = min($pagina, $totalPaginas);
$offset = ($pagina - 1) * $porPagina;

// Listagem
$sql = "
    SELECT
        n.id,
        n.titulo,
        n.slug,
        n.resumo,
        n.imagem,
        n.estado,
        n.autor_id,
        a.nome AS autor
    FROM noticias n
    LEFT JOIN administradores a ON a.id = n.autor_id
    $whereSQL
    ORDER BY n.id DESC
    LIMIT $porPagina OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$noticias = $stmt->fetchAll();

function linkPagina($numero) {
    $query = $_GET;
    $query['pagina'] = $numero;
    return '?' . http_build_query($query);
}

date_default_timezone_set('Africa/Luanda');
$dataAtual = date('d/m/Y');
?>


<?php
$mensagemSucesso = $_SESSION['sucesso_noticias'] ?? '';
$mensagemErro = $_SESSION['erro_noticias'] ?? '';

unset(
    $_SESSION['sucesso_noticias'],
    $_SESSION['erro_noticias']
);
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestão de Notícias | Escola Nova Geração</title>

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
            font-weight: 800;
            font-size: 17px;
        }

        .brand strong {
            display: block;
            font-family: Manrope, sans-serif;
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
            font-family: Manrope, sans-serif;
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

        .btn-new {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 18px;
            background: var(--verde);
            color: white;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 700;
            margin-top: 15px;
            transition: .2s;
        }

        .btn-new:hover {
            background: var(--verde-escuro);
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
            font-family: Manrope, sans-serif;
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
            font-family: Manrope, sans-serif;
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
            padding: 15px 17px;
            border-top: 1px solid var(--borda);
            font-size: 12px;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #FAFCFA;
        }

        .news-info {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 260px;
        }

        .news-image {
            width: 58px;
            height: 48px;
            border-radius: 7px;
            object-fit: cover;
            background: #E8F0EA;
            flex-shrink: 0;
        }

        .news-placeholder {
            width: 58px;
            height: 48px;
            border-radius: 7px;
            background: #E8F0EA;
            display: grid;
            place-items: center;
            color: var(--verde);
            font-size: 20px;
            flex-shrink: 0;
        }

        .news-title {
            display: block;
            color: var(--verde-escuro);
            font-weight: 700;
            margin-bottom: 5px;
            max-width: 270px;
        }

        .news-slug {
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

        .status-publicado {
            background: #E5F4EA;
            color: #237A43;
        }

        .status-rascunho {
            background: #FFF2DF;
            color: #A56A12;
        }

        .status-arquivado {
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

            .main {
                margin-left: 70px;
            }

            .topbar {
                padding: 0 12px;
            }

            .content {
                padding: 22px 13px;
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

            .stat-card {
                padding: 15px;
            }

            .stat-card h2 {
                font-size: 22px;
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
        <a href="../dashboard.php"><span class="menu-icon">▦</span><span>Dashboard</span></a>
        <a href="../matriculas/index.php"><span class="menu-icon">▤</span><span>Matrículas</span></a>
        <a href="../alunos/index.php"><span class="menu-icon">♙</span><span>Alunos</span></a>
        <a href="index.php" class="active"><span class="menu-icon">▧</span><span>Notícias</span></a>
        <a href="../melhores-alunos/index.php"><span class="menu-icon">★</span><span>Melhores Alunos</span></a>
        <a href="../eventos/index.php"><span class="menu-icon">▦</span><span>Eventos</span></a>
        <a href="../mensagens/index.php"><span class="menu-icon">✉</span><span>Mensagens</span></a>
    </nav>

    <div class="sidebar-bottom">
        <a href="../logout.php">↪ Terminar sessão</a>
    </div>

</aside>

<main class="main">

    <header class="topbar">
        <small>Painel administrativo / Gestão de notícias</small>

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
                <h1>Gestão de Notícias</h1>
                <p>Crie, organize e publique notícias da Escola Nova Geração.</p>

                <a href="criar.php" class="btn-new">
                    + Criar nova notícia
                </a>
            </div>

            <div class="date-label">
                📅 <?= e($dataAtual) ?>
            </div>
        </div>

        <div class="stats">

            <div class="stat-card">
                <div class="stat-top">
                    <span>Total de notícias</span>
                    <span class="stat-icon">▤</span>
                </div>
                <h2><?= number_format((int)$estatisticas['total'], 0, ',', '.') ?></h2>
                <small>Registos no sistema</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Publicadas</span>
                    <span class="stat-icon">✓</span>
                </div>
                <h2><?= number_format((int)$estatisticas['publicados'], 0, ',', '.') ?></h2>
                <small>Visíveis no website</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Rascunhos</span>
                    <span class="stat-icon">✎</span>
                </div>
                <h2><?= number_format((int)$estatisticas['rascunhos'], 0, ',', '.') ?></h2>
                <small>Aguardam publicação</small>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Arquivadas</span>
                    <span class="stat-icon">▣</span>
                </div>
                <h2><?= number_format((int)$estatisticas['arquivados'], 0, ',', '.') ?></h2>
                <small>Fora das publicações activas</small>
            </div>

        </div>


            <?php if ($mensagemSucesso): ?>
                <div style="padding:15px;background:#E8F5EC;color:#246B3D;border-radius:9px;margin-bottom:20px;">
                    <?= htmlspecialchars($mensagemSucesso) ?>
                </div>
            <?php endif; ?>

            <?php if ($mensagemErro): ?>
                <div style="padding:15px;background:#FFF0EF;color:#A63A32;border-radius:9px;margin-bottom:20px;">
                    <?= htmlspecialchars($mensagemErro) ?>
                </div>
            <?php endif; ?>

        <div class="table-card">

            <div class="table-header">
                <h2>Lista de notícias</h2>
                <p>Consulte e administre os conteúdos publicados e guardados.</p>
            </div>

            <form method="GET" class="filters">

                <input
                    type="search"
                    name="pesquisa"
                    placeholder="Pesquisar por título ou resumo..."
                    value="<?= e($pesquisa) ?>"
                >

                <select name="estado">
                    <option value="">Todos os estados</option>

                    <?php foreach ($estados as $estado): ?>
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
                            <th>Notícia</th>
                            <th>Autor</th>
                            <th>Estado</th>
                            <th>Acção</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($noticias): ?>

                        <?php foreach ($noticias as $noticia): ?>

                            <?php
                            $classeStatus = 'status-rascunho';

                            if ($noticia['estado'] === 'Publicado') {
                                $classeStatus = 'status-publicado';
                            } elseif ($noticia['estado'] === 'Arquivado') {
                                $classeStatus = 'status-arquivado';
                            }
                            ?>

                            <tr>
                                <td>
                                    <div class="news-info">

                                        <?php if (!empty($noticia['imagem'])): ?>
                                            <img
                                                class="news-image"
                                                src="../../imagens/<?= e(basename($noticia['imagem'])) ?>"
                                                alt=""
                                            >
                                        <?php else: ?>
                                            <div class="news-placeholder">▧</div>
                                        <?php endif; ?>

                                        <div>
                                            <span class="news-title">
                                                <?= e($noticia['titulo']) ?>
                                            </span>

                                            <span class="news-slug">
                                                <?= e($noticia['slug']) ?>
                                            </span>
                                        </div>

                                    </div>
                                </td>

                                <td><?= e($noticia['autor'] ?? 'Administrador') ?></td>

                                <td>
                                    <span class="status <?= $classeStatus ?>">
                                        <?= e($noticia['estado']) ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        href="editar.php?id=<?= (int)$noticia['id'] ?>"
                                        class="action-link"
                                    >
                                        Editar →
                                    </a>

                                    <form action="eliminar.php" method="POST"
                                        onsubmit="return confirm('Tem a certeza de que deseja eliminar esta notícia? Esta operação não pode ser desfeita.');"
                                        style="display:inline;">

                                        <input type="hidden" name="id"
                                            value="<?= (int) $noticia['id'] ?>">

                                        <input type="hidden" name="csrf_token"
                                            value="<?= htmlspecialchars($_SESSION['csrf_noticias']) ?>">

                                        <button type="submit"
                                                style="background:#FCE8E6;color:#B42318;border:0;padding:9px 12px;border-radius:7px;cursor:pointer;font-weight:700;">
                                            Eliminar
                                        </button>

                                    </form>

                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4">
                                <div class="empty">
                                    <strong>Nenhuma notícia encontrada</strong>
                                    Não existem notícias que correspondam aos filtros seleccionados.
                                    <br><br>
                                    <a href="criar.php" class="action-link">Criar primeira notícia →</a>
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
                    de <?= $totalFiltrado ?> notícia(s)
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
                                <a href="<?= e(linkPagina($i)) ?>"><?= $i ?></a>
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
