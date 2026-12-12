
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
if (empty($_SESSION['csrf_melhores_alunos'])) {
    $_SESSION['csrf_melhores_alunos'] = bin2hex(random_bytes(32));
}

// Mensagens
$sucesso = $_SESSION['sucesso_melhores_alunos'] ?? '';
$erro = $_SESSION['erro_melhores_alunos'] ?? '';

unset(
    $_SESSION['sucesso_melhores_alunos'],
    $_SESSION['erro_melhores_alunos']
);

// Pesquisa e filtros
$pesquisa = trim($_GET['pesquisa'] ?? '');
$anoSelecionado = trim($_GET['ano'] ?? '');
$estadoSelecionado = trim($_GET['estado'] ?? '');

$condicoes = [];
$parametros = [];

if ($pesquisa !== '') {
    $condicoes[] = "(
        a.nome_completo LIKE ?
        OR a.numero_processo LIKE ?
        OR a.classe LIKE ?
    )";

    $termo = '%' . $pesquisa . '%';

    $parametros[] = $termo;
    $parametros[] = $termo;
    $parametros[] = $termo;
}

if ($anoSelecionado !== '') {
    $condicoes[] = "ma.ano_letivo = ?";
    $parametros[] = $anoSelecionado;
}

if ($estadoSelecionado !== '') {
    $condicoes[] = "ma.estado = ?";
    $parametros[] = $estadoSelecionado;
}

$where = !empty($condicoes)
    ? 'WHERE ' . implode(' AND ', $condicoes)
    : '';

// Estatísticas
$total = (int) $pdo->query("
    SELECT COUNT(*) FROM melhores_alunos
")->fetchColumn();

$totalAtivos = (int) $pdo->query("
    SELECT COUNT(*)
    FROM melhores_alunos
    WHERE estado = 'Ativo'
")->fetchColumn();

$totalAnos = (int) $pdo->query("
    SELECT COUNT(DISTINCT ano_letivo)
    FROM melhores_alunos
")->fetchColumn();

$mediaGeral = $pdo->query("
    SELECT AVG(media)
    FROM melhores_alunos
    WHERE estado = 'Ativo'
")->fetchColumn();

$mediaGeral = $mediaGeral !== false && $mediaGeral !== null
    ? number_format((float) $mediaGeral, 2, ',', '.')
    : '0,00';

// Anos lectivos disponíveis
$anos = $pdo->query("
    SELECT DISTINCT ano_letivo
    FROM melhores_alunos
    ORDER BY ano_letivo DESC
")->fetchAll(PDO::FETCH_COLUMN);

// Estados disponíveis
$estados = $pdo->query("
    SELECT DISTINCT estado
    FROM melhores_alunos
    ORDER BY estado
")->fetchAll(PDO::FETCH_COLUMN);

// Buscar melhores alunos
$sql = "
    SELECT
        ma.id,
        ma.aluno_id,
        ma.media,
        ma.ano_letivo,
        ma.descricao,
        ma.estado,
        a.nome_completo,
        a.numero_processo,
        a.classe,
        a.fotografia
    FROM melhores_alunos ma
    INNER JOIN alunos a ON a.id = ma.aluno_id
    $where
    ORDER BY ma.ano_letivo DESC, ma.media DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);
$melhoresAlunos = $stmt->fetchAll();

// Função para cores dos estados
function classeEstado($estado)
{
    $estado = strtolower($estado);

    if ($estado === 'ativo') {
        return 'status-ativo';
    }

    if ($estado === 'inativo') {
        return 'status-inativo';
    }

    return 'status-outro';
}

?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Melhores Alunos | Escola Nova Geração</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: #F5F7F6;
            color: #26352E;
        }

        .sidebar {
            width: 260px;
            height: 100vh;
            background: #174D3A;
            position: fixed;
            left: 0;
            top: 0;
            padding: 28px 18px;
            color: white;
            overflow-y: auto;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 8px 30px;
            border-bottom: 1px solid rgba(255,255,255,.12);
            margin-bottom: 28px;
        }

        .logo-icon {
            width: 43px;
            height: 43px;
            background: #D9A441;
            color: #174D3A;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            font-weight: 800;
            font-family: Manrope;
        }

        .logo strong {
            display: block;
            font-family: Manrope;
            font-size: 13px;
        }

        .logo small {
            color: #C5D6CC;
            font-size: 11px;
        }

        .menu-label {
            color: #9DB7A9;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.5px;
            margin: 22px 10px 12px;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 14px;
            color: #D5E4DA;
            text-decoration: none;
            border-radius: 9px;
            font-size: 13px;
            margin-bottom: 5px;
            transition: .3s;
        }

        .menu a:hover,
        .menu a.active {
            background: #28664D;
            color: white;
        }

        .menu a.active {
            border-left: 3px solid #D9A441;
        }

        .sidebar-bottom {
            margin-top: 35px;
            border-top: 1px solid rgba(255,255,255,.12);
            padding-top: 20px;
        }

        .main {
            margin-left: 260px;
            min-height: 100vh;
        }

        .topbar {
            height: 76px;
            background: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 35px;
            border-bottom: 1px solid #E8EEEA;
        }

        .topbar h2 {
            font-family: Manrope;
            font-size: 17px;
        }

        .admin-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .admin-info span {
            color: #718078;
            font-size: 12px;
        }

        .avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #E6EFE9;
            color: #174D3A;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
        }

        .content {
            padding: 35px;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 27px;
        }

        .page-heading h1 {
            font-family: Manrope;
            font-size: 25px;
            color: #174D3A;
        }

        .page-heading p {
            font-size: 13px;
            color: #78857D;
            margin-top: 6px;
        }

        .btn-primary {
            background: #174D3A;
            color: white;
            text-decoration: none;
            padding: 13px 19px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 700;
            transition: .3s;
        }

        .btn-primary:hover {
            background: #28664D;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 27px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 13px;
            border: 1px solid #E8EEEA;
            box-shadow: 0 4px 15px rgba(20,60,40,.025);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 17px;
        }

        .stat-icon {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            background: #EAF2ED;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .stat-card:nth-child(2) .stat-icon {
            background: #FFF4DF;
        }

        .stat-card:nth-child(3) .stat-icon {
            background: #E9F0FA;
        }

        .stat-card:nth-child(4) .stat-icon {
            background: #F5ECF8;
        }

        .stat-card h3 {
            font-family: Manrope;
            font-size: 27px;
            color: #174D3A;
        }

        .stat-card p {
            font-size: 12px;
            color: #829087;
            margin-top: 5px;
        }

        .filters {
            background: white;
            border: 1px solid #E8EEEA;
            border-radius: 13px;
            padding: 20px;
            margin-bottom: 22px;
        }

        .filter-form {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .filter-form input,
        .filter-form select {
            height: 43px;
            padding: 0 13px;
            border: 1px solid #E0E7E2;
            border-radius: 8px;
            background: #FBFCFB;
            font-family: inherit;
            font-size: 12px;
            outline: none;
        }

        .filter-form input {
            flex: 1;
            min-width: 200px;
        }

        .filter-form select {
            min-width: 145px;
        }

        .btn-filter {
            border: 0;
            background: #174D3A;
            color: white;
            padding: 0 19px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-clear {
            display: flex;
            align-items: center;
            text-decoration: none;
            color: #65736A;
            font-size: 12px;
            padding: 0 10px;
        }

        .table-card {
            background: white;
            border: 1px solid #E8EEEA;
            border-radius: 13px;
            overflow: hidden;
        }

        .table-heading {
            padding: 21px 23px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #EDF1EE;
        }

        .table-heading h3 {
            font-family: Manrope;
            font-size: 15px;
            color: #174D3A;
        }

        .table-heading span {
            color: #849087;
            font-size: 11px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        th {
            text-align: left;
            background: #FAFBFA;
            color: #839087;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .7px;
            padding: 15px 20px;
            font-weight: 700;
        }

        td {
            padding: 16px 20px;
            border-top: 1px solid #F0F3F1;
            font-size: 12px;
            color: #526057;
        }

        tr:hover td {
            background: #FCFDFC;
        }

        .student {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .student img,
        .student-avatar {
            width: 39px;
            height: 39px;
            border-radius: 50%;
            object-fit: cover;
            background: #EAF2ED;
        }

        .student-avatar {
            display: flex;
            align-items: center;
            justify-content: center;
            color: #174D3A;
            font-weight: 800;
        }

        .student strong {
            display: block;
            color: #26352E;
            font-size: 12px;
        }

        .student small {
            display: block;
            color: #89948D;
            font-size: 10px;
            margin-top: 4px;
        }

        .media {
            color: #174D3A;
            font-weight: 800;
            font-size: 14px;
        }

        .badge-status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .status-ativo {
            background: #E7F5EB;
            color: #267442;
        }

        .status-inativo {
            background: #F0F1F0;
            color: #66716A;
        }

        .status-outro {
            background: #FFF3DD;
            color: #986A1F;
        }

        .actions {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .action-btn {
            display: inline-block;
            text-decoration: none;
            padding: 8px 11px;
            border-radius: 7px;
            font-size: 11px;
            font-weight: 700;
            background: #EAF2ED;
            color: #174D3A;
        }

        .btn-eliminar {
            border: none;
            background: #FDECEC;
            color: #B42318;
            padding: 9px 13px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s;
        }

        .btn-eliminar:hover {
            background: #B42318;
            color: #fff;
        }

        .empty {
            text-align: center;
            padding: 55px 20px;
            color: #849087;
        }

        .empty-icon {
            font-size: 35px;
            margin-bottom: 12px;
        }

        .empty h3 {
            font-family: Manrope;
            color: #174D3A;
            font-size: 16px;
            margin-bottom: 7px;
        }

        .empty p {
            font-size: 12px;
        }

        .alert {
            padding: 14px 18px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .alert-success {
            background: #E8F5EC;
            color: #246B3D;
        }

        .alert-error {
            background: #FFF0EF;
            color: #A63A32;
        }

        @media(max-width: 1100px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 900px) {
            .sidebar {
                width: 220px;
            }

            .main {
                margin-left: 220px;
            }

            .content {
                padding: 25px 18px;
            }
        }

        @media(max-width: 650px) {
            .sidebar {
                display: none;
            }

            .main {
                margin-left: 0;
            }

            .topbar {
                padding: 0 18px;
            }

            .content {
                padding: 22px 14px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .stats {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-card h3 {
                font-size: 22px;
            }

            .filter-form {
                flex-direction: column;
            }

            .filter-form input,
            .filter-form select,
            .btn-filter {
                width: 100%;
                height: 43px;
            }
        }
    </style>
</head>

<body>

<aside class="sidebar">

    <div class="logo">
        <div class="logo-icon">NG</div>
        <div>
            <strong>ESCOLA NOVA GERAÇÃO</strong>
            <small>Painel administrativo</small>
        </div>
    </div>

    <div class="menu-label">MENU PRINCIPAL</div>

    <nav class="menu">
        <a href="../dashboard.php">▦ Dashboard</a>
        <a href="../matriculas/">▤ Matrículas</a>
        <a href="../alunos/">♙ Alunos</a>
        <a href="../noticias/">▣ Notícias</a>
        <a href="index.php" class="active">★ Melhores alunos</a>
        <a href="../eventos/">◷ Eventos</a>
        <a href="../mensagens/">✉ Mensagens</a>
    </nav>

    <div class="sidebar-bottom">
        <nav class="menu">
            <a href="../logout.php">↪ Terminar sessão</a>
        </nav>
    </div>

</aside>

<main class="main">

    <header class="topbar">
        <h2>Melhores alunos</h2>

        <div class="admin-info">
            <div>
                <strong><?= htmlspecialchars($admin['nome']) ?></strong><br>
                <span>Administrador</span>
            </div>

            <div class="avatar">
                <?= strtoupper(substr($admin['nome'], 0, 1)) ?>
            </div>
        </div>
    </header>

    <section class="content">

        <div class="page-heading">
            <div>
                <h1>Melhores alunos</h1>
                <p>Reconheça e destaque os alunos com melhor desempenho académico.</p>
            </div>

            <a href="criar.php" class="btn-primary">
                + Destacar aluno
            </a>
        </div>

        <?php if ($sucesso): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($sucesso) ?>
            </div>
        <?php endif; ?>

        <?php if ($erro): ?>
            <div class="alert alert-error">
                <?= htmlspecialchars($erro) ?>
            </div>
        <?php endif; ?>

        <div class="stats">

            <div class="stat-card">
                <div class="stat-top">
                    <span>Registos</span>
                    <div class="stat-icon">🏆</div>
                </div>
                <h3><?= $total ?></h3>
                <p>Total de alunos destacados</p>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Activos</span>
                    <div class="stat-icon">★</div>
                </div>
                <h3><?= $totalAtivos ?></h3>
                <p>Alunos actualmente destacados</p>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Anos lectivos</span>
                    <div class="stat-icon">📅</div>
                </div>
                <h3><?= $totalAnos ?></h3>
                <p>Anos com registos</p>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span>Média geral</span>
                    <div class="stat-icon">📊</div>
                </div>
                <h3><?= $mediaGeral ?></h3>
                <p>Média dos destaques activos</p>
            </div>

        </div>

        <div class="filters">

            <form method="GET" class="filter-form">

                <input
                    type="search"
                    name="pesquisa"
                    placeholder="Pesquisar aluno, processo ou classe..."
                    value="<?= htmlspecialchars($pesquisa) ?>"
                >

                <select name="ano">
                    <option value="">Todos os anos lectivos</option>

                    <?php foreach ($anos as $ano): ?>
                        <option
                            value="<?= htmlspecialchars($ano) ?>"
                            <?= $anoSelecionado === $ano ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($ano) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="estado">
                    <option value="">Todos os estados</option>

                    <?php foreach ($estados as $estadoDisponivel): ?>
                        <option
                            value="<?= htmlspecialchars($estadoDisponivel) ?>"
                            <?= $estadoSelecionado === $estadoDisponivel ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($estadoDisponivel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn-filter">
                    Filtrar
                </button>

                <a href="index.php" class="btn-clear">
                    Limpar
                </a>

            </form>

        </div>

        <div class="table-card">

            <div class="table-heading">
                <h3>Lista de alunos destacados</h3>
                <span><?= count($melhoresAlunos) ?> registo(s) encontrado(s)</span>
            </div>

            <?php if (!empty($melhoresAlunos)): ?>

                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>Aluno</th>
                                <th>Classe</th>
                                <th>Média</th>
                                <th>Ano lectivo</th>
                                <th>Estado</th>
                                <th>Acções</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($melhoresAlunos as $aluno): ?>

                                <tr>

                                    <td>
                                        <div class="student">

                                            <?php if (!empty($aluno['fotografia'])): ?>

                                                <img
                                                    src="../../imagens/alunos/<?= htmlspecialchars(basename($aluno['fotografia'])) ?>"
                                                    alt="Fotografia do aluno"
                                                >

                                            <?php else: ?>

                                                <div class="student-avatar">
                                                    <?= strtoupper(substr($aluno['nome_completo'], 0, 1)) ?>
                                                </div>

                                            <?php endif; ?>

                                            <div>
                                                <strong>
                                                    <?= htmlspecialchars($aluno['nome_completo']) ?>
                                                </strong>

                                                <small>
                                                    <?= htmlspecialchars($aluno['numero_processo']) ?>
                                                </small>
                                            </div>

                                        </div>
                                    </td>

                                    <td><?= htmlspecialchars($aluno['classe']) ?></td>

                                    <td>
                                        <span class="media">
                                            <?= number_format((float) $aluno['media'], 2, ',', '.') ?>
                                        </span>
                                    </td>

                                    <td><?= htmlspecialchars($aluno['ano_letivo']) ?></td>

                                    <td>
                                        <span class="badge-status <?= classeEstado($aluno['estado']) ?>">
                                            <?= htmlspecialchars($aluno['estado']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="actions">

                                            <a
                                                href="editar.php?id=<?= (int) $aluno['id'] ?>"
                                                class="action-btn"
                                            >
                                                Editar
                                            </a>

                                            <form
                                                action="eliminar.php"
                                                method="POST"
                                                style="display:inline;"
                                                onsubmit="return confirm('Tem a certeza de que pretende eliminar este registo de Melhor Aluno? Esta acção não pode ser desfeita.');"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= htmlspecialchars($_SESSION['csrf_melhores_alunos']) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id"
                                                    value="<?= (int) $aluno['id'] ?>"
                                                >

                                                <button type="submit" class="btn-eliminar">
                                                    Eliminar
                                                </button>
                                            </form>

                                        </div>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty">
                    <div class="empty-icon">🏆</div>
                    <h3>Nenhum aluno encontrado</h3>
                    <p>Ainda não existem registos ou nenhum resultado corresponde à pesquisa.</p>
                </div>

            <?php endif; ?>

        </div>

    </section>

</main>

</body>
</html>
