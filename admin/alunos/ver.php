
<?php
session_start();

require_once __DIR__ . '/../../config/conexao.php';

// Verificar sessão
if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// Verificar administrador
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

// Função de segurança
function e($valor) {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

// Validar ID
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: index.php');
    exit;
}

// Buscar aluno
$stmt = $pdo->prepare("
    SELECT *
    FROM alunos
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);
$aluno = $stmt->fetch();

if (!$aluno) {
    header('Location: index.php');
    exit;
}

// Classe visual do estado
$statusClass = 'status-inativo';

if ($aluno['estado'] === 'Ativo') {
    $statusClass = 'status-ativo';
} elseif ($aluno['estado'] === 'Transferido') {
    $statusClass = 'status-transferido';
}

// Calcular idade
$idade = 'Não informada';

if (!empty($aluno['data_nascimento'])) {
    $nascimento = new DateTime($aluno['data_nascimento']);
    $hoje = new DateTime();
    $idade = $nascimento->diff($hoje)->y . ' anos';
}

// Data actual
date_default_timezone_set('Africa/Luanda');
$dataAtual = date('d/m/Y');

function dataFormatada($data) {
    if (empty($data)) {
        return 'Não informado';
    }

    $timestamp = strtotime($data);

    return $timestamp ? date('d/m/Y', $timestamp) : 'Não informado';
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ficha do Aluno | Escola Nova Geração</title>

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
            max-width: 1300px;
            margin: auto;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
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

        .btn-back {
            background: white;
            border: 1px solid var(--borda);
            padding: 11px 17px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 700;
            color: var(--verde);
        }

        .btn-back:hover {
            background: #EDF4EF;
        }

        .profile-card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 13px;
            padding: 27px;
            display: flex;
            align-items: center;
            gap: 23px;
            box-shadow: var(--sombra);
            margin-bottom: 23px;
        }

        .profile-avatar {
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: #E8F0EA;
            display: grid;
            place-items: center;
            color: var(--verde);
            font-family: 'Manrope', sans-serif;
            font-size: 32px;
            font-weight: 800;
            overflow: hidden;
            flex-shrink: 0;
        }

        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-info {
            flex: 1;
        }

        .profile-info h2 {
            font-family: 'Manrope', sans-serif;
            font-size: 21px;
            color: var(--verde-escuro);
            margin-bottom: 7px;
        }

        .profile-info p {
            font-size: 12px;
            color: var(--cinza);
            margin-bottom: 12px;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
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

        .processo-box {
            background: #F7F9F7;
            border: 1px solid var(--borda);
            padding: 16px 20px;
            border-radius: 9px;
            min-width: 170px;
        }

        .processo-box small {
            display: block;
            color: var(--cinza);
            font-size: 10px;
            margin-bottom: 7px;
        }

        .processo-box strong {
            color: var(--verde);
            font-size: 13px;
        }

        .details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .detail-card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 12px;
            box-shadow: var(--sombra);
            overflow: hidden;
        }

        .detail-header {
            padding: 19px 22px;
            border-bottom: 1px solid var(--borda);
        }

        .detail-header h3 {
            font-family: 'Manrope', sans-serif;
            font-size: 14px;
            color: var(--verde-escuro);
        }

        .detail-header p {
            font-size: 11px;
            color: var(--cinza);
            margin-top: 5px;
        }

        .detail-body {
            padding: 8px 22px 15px;
        }

        .detail-item {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 14px 0;
            border-bottom: 1px solid #F0F2F0;
        }

        .detail-item:last-child {
            border-bottom: none;
        }

        .detail-item span {
            color: var(--cinza);
            font-size: 11px;
        }

        .detail-item strong {
            color: var(--texto);
            font-size: 12px;
            text-align: right;
            overflow-wrap: anywhere;
        }

        .full-card {
            grid-column: 1 / -1;
        }

        .registration-footer {
            margin-top: 23px;
            background: white;
            border: 1px solid var(--borda);
            border-radius: 12px;
            padding: 20px 23px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .registration-footer span {
            color: var(--cinza);
            font-size: 11px;
        }

        .registration-footer strong {
            color: var(--verde-escuro);
            font-size: 12px;
        }

        @media(max-width: 1000px) {
            .profile-card {
                flex-wrap: wrap;
            }

            .processo-box {
                width: 100%;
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

            .details-grid {
                grid-template-columns: 1fr;
            }

            .full-card {
                grid-column: auto;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .profile-card {
                padding: 20px;
            }

            .registration-footer {
                align-items: flex-start;
                flex-direction: column;
            }
        }

        @media print {
            .sidebar,
            .topbar,
            .page-heading .btn-back {
                display: none !important;
            }

            .main {
                margin: 0;
            }

            .content {
                padding: 0;
            }

            body {
                background: white;
            }

            .profile-card,
            .detail-card,
            .registration-footer {
                box-shadow: none;
                break-inside: avoid;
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

        <small>Painel administrativo / Alunos / Ficha individual</small>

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
                <h1>Ficha do Aluno</h1>
                <p>Consulte todas as informações do aluno seleccionado.</p>
            </div>

           <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <a href="index.php" class="btn-back">
                    ← Voltar à lista
                </a>

                <a href="editar.php?id=<?= (int)$aluno['id'] ?>"
                class="btn-back"
                style="background:#174D3A;color:white;border-color:#174D3A;">
                    ✎ Editar aluno
                </a>
            </div>

        </div>

        <div class="profile-card">

            <div class="profile-avatar">

                <?php if (!empty($aluno['fotografia'])): ?>

                    <img
                        src="../../imagens/alunos/<?= e(basename($aluno['fotografia'])) ?>"
                        alt="Fotografia do aluno"
                    >

                <?php else: ?>

                    <?= e(mb_strtoupper(mb_substr($aluno['nome_completo'], 0, 1, 'UTF-8'))) ?>

                <?php endif; ?>

            </div>

            <div class="profile-info">

                <h2><?= e($aluno['nome_completo']) ?></h2>

                <p>
                    <?= e($aluno['classe']) ?>
                    ·
                    Ano lectivo <?= e($aluno['ano_letivo']) ?>
                </p>

                <span class="status <?= $statusClass ?>">
                    <?= e($aluno['estado']) ?>
                </span>

            </div>

            <div class="processo-box">
                <small>NÚMERO DE PROCESSO</small>
                <strong><?= e($aluno['numero_processo']) ?></strong>
            </div>

        </div>

        <div class="details-grid">

            <!-- Dados pessoais -->
            <div class="detail-card">

                <div class="detail-header">
                    <h3>Informações pessoais</h3>
                    <p>Dados de identificação do aluno.</p>
                </div>

                <div class="detail-body">

                    <div class="detail-item">
                        <span>Nome completo</span>
                        <strong><?= e($aluno['nome_completo']) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Data de nascimento</span>
                        <strong><?= e(dataFormatada($aluno['data_nascimento'])) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Idade</span>
                        <strong><?= e($idade) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Género</span>
                        <strong><?= e($aluno['genero']) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Morada</span>
                        <strong><?= e($aluno['endereco']) ?></strong>
                    </div>

                </div>

            </div>

            <!-- Dados escolares -->
            <div class="detail-card">

                <div class="detail-header">
                    <h3>Informações escolares</h3>
                    <p>Dados académicos e matrícula do aluno.</p>
                </div>

                <div class="detail-body">

                    <div class="detail-item">
                        <span>Número de processo</span>
                        <strong><?= e($aluno['numero_processo']) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Classe actual</span>
                        <strong><?= e($aluno['classe']) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Ano lectivo</span>
                        <strong><?= e($aluno['ano_letivo']) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Estado do aluno</span>
                        <strong><?= e($aluno['estado']) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Data de registo</span>
                        <strong><?= e(dataFormatada($aluno['data_registo'])) ?></strong>
                    </div>

                </div>

            </div>

            <!-- Encarregado -->
            <div class="detail-card full-card">

                <div class="detail-header">
                    <h3>Informações do encarregado de educação</h3>
                    <p>Dados de contacto e identificação do responsável.</p>
                </div>

                <div class="detail-body">

                    <div class="detail-item">
                        <span>Nome do encarregado</span>
                        <strong><?= e($aluno['nome_encarregado']) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Telefone</span>
                        <strong><?= e($aluno['telefone_encarregado']) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Email</span>
                        <strong><?= e($aluno['email_encarregado'] ?: 'Não informado') ?></strong>
                    </div>

                </div>

            </div>

        </div>

        <div class="registration-footer">

            <div>
                <strong>Escola Nova Geração</strong>
                <br>
                <span>Educação que transforma.</span>
            </div>

            <button
                type="button"
                class="btn-back"
                onclick="window.print()"
            >
                Imprimir ficha
            </button>

        </div>

    </section>

</main>

</body>
</html>
