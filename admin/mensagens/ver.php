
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

// Validar ID
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['erro_mensagens'] = 'Mensagem inválida.';
    header('Location: index.php');
    exit;
}

// Token CSRF
if (empty($_SESSION['csrf_mensagens'])) {
    $_SESSION['csrf_mensagens'] = bin2hex(random_bytes(32));
}

// Processar acções
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_mensagens'], $token)
    ) {
        $_SESSION['erro_mensagens'] = 'Pedido inválido. Actualize a página e tente novamente.';
        header('Location: ver.php?id=' . $id);
        exit;
    }

    $acao = $_POST['acao'] ?? '';

    // Alterar estado
    if ($acao === 'alterar_estado') {

        $novoEstado = $_POST['estado'] ?? '';

        $estadosPermitidos = [
            'Nova',
            'Lida',
            'Respondida',
            'Arquivada'
        ];

        if (!in_array($novoEstado, $estadosPermitidos, true)) {

            $_SESSION['erro_mensagens'] = 'Estado seleccionado inválido.';

        } else {

            $stmt = $pdo->prepare("
                UPDATE mensagens_contacto
                SET estado = ?
                WHERE id = ?
            ");

            $stmt->execute([$novoEstado, $id]);

            $_SESSION['sucesso_mensagens'] = 'Estado da mensagem actualizado com sucesso.';
        }

        header('Location: ver.php?id=' . $id);
        exit;
    }

    // Eliminar mensagem
    if ($acao === 'eliminar') {

        $stmt = $pdo->prepare("
            DELETE FROM mensagens_contacto
            WHERE id = ?
        ");

        $stmt->execute([$id]);

        if ($stmt->rowCount() > 0) {
            $_SESSION['sucesso_mensagens'] = 'Mensagem eliminada com sucesso.';
        } else {
            $_SESSION['erro_mensagens'] = 'A mensagem não foi encontrada.';
        }

        header('Location: index.php');
        exit;
    }

    $_SESSION['erro_mensagens'] = 'Acção inválida.';
    header('Location: ver.php?id=' . $id);
    exit;
}

// Buscar mensagem
$stmt = $pdo->prepare("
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
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);
$mensagem = $stmt->fetch();

if (!$mensagem) {
    $_SESSION['erro_mensagens'] = 'Mensagem não encontrada.';
    header('Location: index.php');
    exit;
}

// Marcar automaticamente como Lida quando estiver Nova
if ($mensagem['estado'] === 'Nova') {

    $stmt = $pdo->prepare("
        UPDATE mensagens_contacto
        SET estado = 'Lida'
        WHERE id = ? AND estado = 'Nova'
    ");

    $stmt->execute([$id]);

    $mensagem['estado'] = 'Lida';
}

// Mensagens de sessão
$sucesso = $_SESSION['sucesso_mensagens'] ?? '';
$erro = $_SESSION['erro_mensagens'] ?? '';

unset($_SESSION['sucesso_mensagens'], $_SESSION['erro_mensagens']);

// Funções auxiliares
function escaparVerMensagem($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function formatarDataVerMensagem($data) {
    return date('d/m/Y', strtotime($data)) . ' às ' . date('H:i', strtotime($data));
}

function classeEstadoVerMensagem($estado) {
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

// Link para responder por email
$emailDestinatario = rawurlencode($mensagem['email']);
$assuntoEmail = rawurlencode('Re: ' . $mensagem['assunto']);
$corpoEmail = rawurlencode(
    "Olá " . $mensagem['nome'] . ",\n\n" .
    "Obrigado por contactar a Escola Nova Geração.\n\n" .
    "Com os melhores cumprimentos,\n" .
    "Escola Nova Geração"
);

$linkEmail = "mailto:$emailDestinatario?subject=$assuntoEmail&body=$corpoEmail";

?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ver Mensagem | Escola Nova Geração</title>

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

        button, select {
            font: inherit;
        }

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
            font-weight: 800;
        }

        .brand-text strong {
            display: block;
            font-size: 12px;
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

        .sidebar-footer {
            padding: 18px;
            border-top: 1px solid rgba(255,255,255,.12);
        }

        .sidebar-footer a {
            color: #E4D0AB;
            font-size: 12px;
            font-weight: 700;
        }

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

        .menu-toggle {
            display: none;
            border: none;
            background: none;
            color: var(--verde);
            font-size: 23px;
            cursor: pointer;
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

        .content {
            padding: 32px 35px;
            max-width: 1250px;
            margin: auto;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            gap: 15px;
        }

        .page-heading h1 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 24px;
        }

        .page-heading p {
            color: var(--cinza);
            font-size: 12px;
            margin-top: 6px;
        }

        .btn-voltar {
            display: inline-block;
            padding: 11px 16px;
            background: white;
            border: 1px solid var(--borda);
            border-radius: 8px;
            color: var(--verde);
            font-size: 11px;
            font-weight: 700;
        }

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

        .details-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.5fr) minmax(260px, .8fr);
            gap: 22px;
            align-items: start;
        }

        .card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 20px;
        }

        .card-header {
            padding: 22px 24px;
            border-bottom: 1px solid var(--borda);
        }

        .card-header h3 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 15px;
        }

        .card-body {
            padding: 24px;
        }

        .remetente {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 24px;
        }

        .remetente-avatar {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: #E8F0EA;
            color: var(--verde);
            font-size: 20px;
            font-weight: 800;
        }

        .remetente h2 {
            color: var(--verde);
            font-size: 16px;
            margin-bottom: 5px;
        }

        .remetente p {
            color: var(--cinza);
            font-size: 11px;
        }

        .assunto {
            padding: 17px;
            background: #F7F9F6;
            border-radius: 9px;
            margin-bottom: 22px;
        }

        .assunto small,
        .info-item small {
            display: block;
            color: var(--cinza);
            font-size: 9px;
            font-weight: 800;
            letter-spacing: .7px;
            text-transform: uppercase;
            margin-bottom: 7px;
        }

        .assunto strong {
            color: var(--verde);
            font-size: 14px;
        }

        .mensagem-texto {
            color: #46564B;
            font-size: 13px;
            line-height: 1.9;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .info-item {
            margin-bottom: 20px;
        }

        .info-item p,
        .info-item a {
            color: var(--texto);
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        .estado {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 10px;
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

        .form-estado select {
            width: 100%;
            padding: 12px;
            border: 1px solid var(--borda);
            border-radius: 7px;
            margin: 10px 0 13px;
            font-size: 12px;
            background: white;
            color: var(--texto);
        }

        .btn {
            display: block;
            width: 100%;
            padding: 12px 15px;
            border: none;
            border-radius: 7px;
            text-align: center;
            font-size: 11px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s;
        }

        .btn-verde {
            background: var(--verde);
            color: white;
        }

        .btn-verde:hover {
            background: var(--verde-claro);
        }

        .btn-email {
            background: #EAF1EC;
            color: var(--verde);
            margin-top: 12px;
        }

        .btn-email:hover {
            background: #DCE9DF;
        }

        .btn-eliminar {
            background: #FFF0EF;
            color: #A33B32;
            margin-top: 12px;
        }

        .btn-eliminar:hover {
            background: #FCE1DE;
        }

        .data-envio {
            color: var(--cinza);
            font-size: 10px;
            margin-top: 5px;
        }

        @media(max-width: 1050px) {
            .details-grid {
                grid-template-columns: 1fr;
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

            .admin-details {
                display: none;
            }

            .card-body,
            .card-header {
                padding: 19px;
            }
        }
    </style>
</head>

<body>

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
            <span>▦</span> Dashboard
        </a>

        <a href="../matriculas/index.php">
            <span>▤</span> Matrículas
        </a>

        <a href="../alunos/index.php">
            <span>♙</span> Alunos
        </a>

        <a href="../noticias/index.php">
            <span>▧</span> Notícias
        </a>

        <a href="../eventos/index.php">
            <span>◷</span> Eventos
        </a>

        <a href="../melhores-alunos/index.php">
            <span>★</span> Melhores Alunos
        </a>

        <a href="index.php" class="active">
            <span>✉</span> Mensagens
        </a>

    </nav>

    <div class="sidebar-footer">
        <a href="../logout.php">↪ Terminar sessão</a>
    </div>

</aside>

<main class="main">

    <header class="topbar">

        <div class="topbar-left">

            <button class="menu-toggle" onclick="toggleSidebar()">☰</button>

            <div>
                <h2>Detalhes da mensagem</h2>
                <p>Consulte e faça a gestão da mensagem recebida.</p>
            </div>

        </div>

        <div class="admin-user">

            <div class="admin-avatar">
                <?= strtoupper(substr($admin['nome'], 0, 1)) ?>
            </div>

            <div class="admin-details">
                <strong><?= escaparVerMensagem($admin['nome']) ?></strong>
                <small>Administrador</small>
            </div>

        </div>

    </header>

    <div class="content">

        <div class="page-heading">

            <div>
                <h1>Mensagem #<?= (int)$mensagem['id'] ?></h1>
                <p>Detalhes da comunicação enviada pelo visitante.</p>
            </div>

            <a href="index.php" class="btn-voltar">
                ← Voltar às mensagens
            </a>

        </div>

        <?php if ($sucesso): ?>
            <div class="alerta sucesso">
                <?= escaparVerMensagem($sucesso) ?>
            </div>
        <?php endif; ?>

        <?php if ($erro): ?>
            <div class="alerta erro">
                <?= escaparVerMensagem($erro) ?>
            </div>
        <?php endif; ?>

        <div class="details-grid">

            <!-- MENSAGEM -->
            <section>

                <div class="card">

                    <div class="card-header">
                        <h3>Conteúdo da mensagem</h3>
                    </div>

                    <div class="card-body">

                        <div class="remetente">

                            <div class="remetente-avatar">
                                <?= strtoupper(substr($mensagem['nome'], 0, 1)) ?>
                            </div>

                            <div>
                                <h2><?= escaparVerMensagem($mensagem['nome']) ?></h2>

                                <p>
                                    <?= escaparVerMensagem($mensagem['email']) ?>
                                </p>

                                <div class="data-envio">
                                    Recebida em <?= formatarDataVerMensagem($mensagem['data_envio']) ?>
                                </div>
                            </div>

                        </div>

                        <div class="assunto">
                            <small>Assunto</small>

                            <strong>
                                <?= escaparVerMensagem($mensagem['assunto']) ?>
                            </strong>
                        </div>

                        <div>
                            <div class="info-item">
                                <small>Mensagem enviada</small>
                            </div>

                            <div class="mensagem-texto"><?= escaparVerMensagem($mensagem['mensagem']) ?></div>
                        </div>

                    </div>

                </div>

            </section>

            <!-- PAINEL LATERAL -->
            <aside>

                <div class="card">

                    <div class="card-header">
                        <h3>Informações do remetente</h3>
                    </div>

                    <div class="card-body">

                        <div class="info-item">
                            <small>Nome completo</small>
                            <p><?= escaparVerMensagem($mensagem['nome']) ?></p>
                        </div>

                        <div class="info-item">
                            <small>Email</small>
                            <a href="mailto:<?= escaparVerMensagem($mensagem['email']) ?>">
                                <?= escaparVerMensagem($mensagem['email']) ?>
                            </a>
                        </div>

                        <div class="info-item">
                            <small>Telefone</small>

                            <?php if ($mensagem['telefone']): ?>
                                <a href="tel:<?= escaparVerMensagem($mensagem['telefone']) ?>">
                                    <?= escaparVerMensagem($mensagem['telefone']) ?>
                                </a>
                            <?php else: ?>
                                <p>Não informado</p>
                            <?php endif; ?>
                        </div>

                        <div class="info-item">
                            <small>Estado actual</small>

                            <span class="estado <?= classeEstadoVerMensagem($mensagem['estado']) ?>">
                                <?= escaparVerMensagem($mensagem['estado']) ?>
                            </span>
                        </div>

                    </div>

                </div>

                <!-- ALTERAR ESTADO -->
                <div class="card">

                    <div class="card-header">
                        <h3>Gerir mensagem</h3>
                    </div>

                    <div class="card-body">

                        <form method="POST" class="form-estado">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= escaparVerMensagem($_SESSION['csrf_mensagens']) ?>"
                            >

                            <input
                                type="hidden"
                                name="acao"
                                value="alterar_estado"
                            >

                            <label for="estado" style="font-size:11px;font-weight:700;">
                                Alterar estado
                            </label>

                            <select name="estado" id="estado" required>

                                <?php foreach (['Nova', 'Lida', 'Respondida', 'Arquivada'] as $estado): ?>

                                    <option
                                        value="<?= escaparVerMensagem($estado) ?>"
                                        <?= $mensagem['estado'] === $estado ? 'selected' : '' ?>
                                    >
                                        <?= escaparVerMensagem($estado) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <button type="submit" class="btn btn-verde">
                                Guardar alteração
                            </button>

                        </form>

                        <a href="<?= escaparVerMensagem($linkEmail) ?>" class="btn btn-email">
                            ✉ Responder por email
                        </a>

                        <form
                            method="POST"
                            onsubmit="return confirm('Tem a certeza de que deseja eliminar esta mensagem? Esta acção não pode ser desfeita.');"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= escaparVerMensagem($_SESSION['csrf_mensagens']) ?>"
                            >

                            <input
                                type="hidden"
                                name="acao"
                                value="eliminar"
                            >

                            <button type="submit" class="btn btn-eliminar">
                                Eliminar mensagem
                            </button>

                        </form>

                    </div>

                </div>

            </aside>

        </div>

    </div>

</main>

<script>
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('open');
    }
</script>

</body>
</html>
