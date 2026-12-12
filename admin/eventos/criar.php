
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
// CONFIGURAÇÕES
// =============================================

$estadosPermitidos = ['Agendado', 'Realizado', 'Cancelado'];

if (empty($_SESSION['csrf_eventos'])) {
    $_SESSION['csrf_eventos'] = bin2hex(random_bytes(32));
}

$erros = [];

$titulo = '';
$descricao = '';
$localEvento = '';
$dataInicio = '';
$dataFim = '';
$estado = 'Agendado';

// =============================================
// FUNÇÕES
// =============================================

function escapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// =============================================
// PROCESSAR FORMULÁRIO
// =============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verificar CSRF
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_eventos'], $token)) {
        $erros[] = 'A sessão expirou ou o formulário é inválido. Actualiza a página e tenta novamente.';
    }

    // Receber dados
    $titulo = trim($_POST['titulo'] ?? '');
    $descricao = trim($_POST['descricao'] ?? '');
    $localEvento = trim($_POST['local_evento'] ?? '');
    $dataInicio = trim($_POST['data_inicio'] ?? '');
    $dataFim = trim($_POST['data_fim'] ?? '');
    $estado = trim($_POST['estado'] ?? 'Agendado');

    // Validar título
    if ($titulo === '') {
        $erros[] = 'O título do evento é obrigatório.';
    } elseif (mb_strlen($titulo) > 200) {
        $erros[] = 'O título não pode ultrapassar 200 caracteres.';
    }

    // Validar descrição
    if ($descricao === '') {
        $erros[] = 'A descrição do evento é obrigatória.';
    }

    // Validar local
    if (mb_strlen($localEvento) > 200) {
        $erros[] = 'O local não pode ultrapassar 200 caracteres.';
    }

    // Validar data de início
    $inicioObj = DateTime::createFromFormat('Y-m-d\TH:i', $dataInicio);

    if (!$inicioObj || $inicioObj->format('Y-m-d\TH:i') !== $dataInicio) {
        $erros[] = 'Indica uma data e hora de início válidas.';
    }

    // Validar data de fim
    $fimObj = null;

    if ($dataFim !== '') {
        $fimObj = DateTime::createFromFormat('Y-m-d\TH:i', $dataFim);

        if (!$fimObj || $fimObj->format('Y-m-d\TH:i') !== $dataFim) {
            $erros[] = 'Indica uma data e hora de término válidas.';
        } elseif ($inicioObj && $fimObj <= $inicioObj) {
            $erros[] = 'A data de término deve ser posterior à data de início.';
        }
    }

    // Validar estado
    if (!in_array($estado, $estadosPermitidos, true)) {
        $erros[] = 'O estado seleccionado não é válido.';
    }

    // =============================================
    // UPLOAD DA IMAGEM
    // =============================================

    $nomeImagem = null;
    $imagemTemporaria = null;

    if (
        isset($_FILES['imagem']) &&
        $_FILES['imagem']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        $ficheiro = $_FILES['imagem'];

        if ($ficheiro['error'] !== UPLOAD_ERR_OK) {

            $erros[] = 'Ocorreu um erro ao carregar a fotografia.';

        } elseif ($ficheiro['size'] > 4 * 1024 * 1024) {

            $erros[] = 'A fotografia não pode ultrapassar 4 MB.';

        } else {

            $extensoesPermitidas = [
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'webp' => 'image/webp'
            ];

            $extensao = strtolower(
                pathinfo($ficheiro['name'], PATHINFO_EXTENSION)
            );

            $tipoMime = mime_content_type($ficheiro['tmp_name']);

            if (
                !isset($extensoesPermitidas[$extensao]) ||
                $extensoesPermitidas[$extensao] !== $tipoMime ||
                @getimagesize($ficheiro['tmp_name']) === false
            ) {

                $erros[] = 'Formato de imagem inválido. Usa JPG, PNG ou WEBP.';

            } else {

                $nomeImagem = 'evento_' .
                    bin2hex(random_bytes(12)) .
                    '.' . $extensao;

                $imagemTemporaria = $ficheiro['tmp_name'];
            }
        }
    }

    // =============================================
    // GUARDAR NA BASE DE DADOS
    // =============================================

    if (empty($erros)) {

        try {

            $pastaImagens = '../../imagens/eventos/';

            if (
                !is_dir($pastaImagens) &&
                !mkdir($pastaImagens, 0755, true)
            ) {
                throw new RuntimeException('Não foi possível criar a pasta de imagens.');
            }

            // Mover imagem
            if ($nomeImagem !== null) {

                $destino = $pastaImagens . $nomeImagem;

                if (!move_uploaded_file($imagemTemporaria, $destino)) {
                    throw new RuntimeException('Não foi possível guardar a fotografia.');
                }
            }

            // Inserir evento
            $stmt = $pdo->prepare("
                INSERT INTO eventos (
                    titulo,
                    descricao,
                    local_evento,
                    imagem,
                    data_inicio,
                    data_fim,
                    estado,
                    autor_id
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $titulo,
                $descricao,
                $localEvento !== '' ? $localEvento : null,
                $nomeImagem,
                $inicioObj->format('Y-m-d H:i:s'),
                $fimObj ? $fimObj->format('Y-m-d H:i:s') : null,
                $estado,
                $_SESSION['admin_id']
            ]);

            $_SESSION['sucesso_eventos'] = 'Evento cadastrado com sucesso!';

            header('Location: index.php');
            exit;

        } catch (Throwable $e) {

            // Apagar imagem se o registo falhar
            if ($nomeImagem !== null) {
                $caminho = '../../imagens/eventos/' . $nomeImagem;

                if (is_file($caminho)) {
                    unlink($caminho);
                }
            }

            error_log('Erro ao cadastrar evento: ' . $e->getMessage());

            $erros[] = 'Não foi possível cadastrar o evento. Verifica os dados e tenta novamente.';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Novo Evento | Escola Nova Geração</title>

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
            --texto: #26352E;
            --secundario: #7B8880;
            --borda: #E7ECE8;
            --vermelho: #B43D35;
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

        input, textarea, select, button {
            font-family: inherit;
        }

        /* SIDEBAR */

        .sidebar {
            width: 260px;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            z-index: 100;
            background: var(--verde);
            color: white;
            padding: 25px 17px;
            overflow-y: auto;
            transition: .3s;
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
            font-size: 17px;
            font-weight: 800;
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

        .menu a:hover,
        .menu a.active {
            background: rgba(255,255,255,.14);
            color: white;
        }

        .menu a.active {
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

        /* PRINCIPAL */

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
        }

        .topbar small {
            display: block;
            color: var(--secundario);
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
            color: var(--secundario);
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
            max-width: 1300px;
            margin: auto;
        }

        .breadcrumb {
            font-size: 11px;
            color: var(--secundario);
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
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-heading h1 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 26px;
            font-weight: 800;
        }

        .page-heading p {
            color: var(--secundario);
            font-size: 12px;
            margin-top: 6px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 17px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 700;
            border: none;
            cursor: pointer;
            transition: .2s;
        }

        .btn-light {
            background: #EEF2EF;
            color: #52635A;
        }

        .btn-primary {
            background: var(--verde);
            color: white;
        }

        .btn-primary:hover {
            background: var(--verde-2);
            transform: translateY(-1px);
        }

        /* FORMULÁRIO */

        .form-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 310px;
            gap: 22px;
            align-items: start;
        }

        .form-card,
        .side-card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 13px;
            overflow: hidden;
            box-shadow: 0 5px 22px rgba(25,55,39,.04);
        }

        .card-heading {
            padding: 21px 24px;
            border-bottom: 1px solid var(--borda);
        }

        .card-heading h3 {
            font-family: 'Manrope', sans-serif;
            font-size: 14px;
            color: var(--verde);
            font-weight: 800;
        }

        .card-heading p {
            color: var(--secundario);
            font-size: 11px;
            margin-top: 5px;
        }

        .form-body {
            padding: 25px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 19px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        .form-group label {
            color: #405247;
            font-size: 11px;
            font-weight: 800;
        }

        .required {
            color: #C4473D;
        }

        .form-control {
            width: 100%;
            border: 1px solid #E1E8E2;
            background: #FCFDFC;
            border-radius: 8px;
            padding: 12px 13px;
            color: var(--texto);
            font-size: 12px;
            outline: none;
            transition: .2s;
        }

        .form-control:focus {
            border-color: var(--verde-2);
            background: white;
            box-shadow: 0 0 0 3px rgba(40,102,77,.08);
        }

        textarea.form-control {
            min-height: 150px;
            resize: vertical;
            line-height: 1.6;
        }

        .help-text {
            color: #9AA59D;
            font-size: 10px;
            line-height: 1.5;
        }

        .image-upload {
            border: 2px dashed #D8E4DA;
            border-radius: 10px;
            padding: 24px;
            background: #FAFCFA;
            text-align: center;
            cursor: pointer;
            transition: .2s;
        }

        .image-upload:hover {
            border-color: var(--verde-2);
            background: var(--verde-claro);
        }

        .upload-icon {
            width: 47px;
            height: 47px;
            background: var(--verde-claro);
            color: var(--verde);
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 12px;
            font-size: 22px;
        }

        .image-upload strong {
            display: block;
            font-size: 12px;
            color: var(--verde);
        }

        .image-upload small {
            display: block;
            color: var(--secundario);
            font-size: 10px;
            margin-top: 6px;
        }

        .image-upload input {
            display: none;
        }

        .image-preview {
            display: none;
            width: 100%;
            max-height: 220px;
            object-fit: cover;
            border-radius: 9px;
            margin-top: 15px;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            border-top: 1px solid var(--borda);
            margin-top: 25px;
            padding-top: 22px;
        }

        /* CARTÕES LATERAIS */

        .side-card {
            margin-bottom: 18px;
        }

        .side-card-body {
            padding: 20px;
        }

        .side-card h3 {
            font-family: 'Manrope', sans-serif;
            font-size: 13px;
            color: var(--verde);
        }

        .side-card p {
            color: var(--secundario);
            font-size: 11px;
            line-height: 1.7;
            margin-top: 9px;
        }

        .info-item {
            display: flex;
            gap: 10px;
            margin-top: 17px;
            align-items: flex-start;
        }

        .info-icon {
            width: 31px;
            height: 31px;
            flex-shrink: 0;
            border-radius: 8px;
            background: var(--verde-claro);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--verde);
            font-size: 13px;
        }

        .info-item strong {
            display: block;
            font-size: 11px;
            color: #405247;
        }

        .info-item small {
            display: block;
            color: var(--secundario);
            font-size: 10px;
            margin-top: 3px;
            line-height: 1.5;
        }

        /* ALERTAS */

        .alert {
            padding: 14px 17px;
            border-radius: 9px;
            margin-bottom: 18px;
            font-size: 12px;
            line-height: 1.6;
        }

        .alert-error {
            background: #FCEAE8;
            color: #A6322B;
            border: 1px solid #F3D1CD;
        }

        .alert-error ul {
            padding-left: 19px;
            margin-top: 6px;
        }

        /* RESPONSIVIDADE */

        .sidebar-overlay {
            display: none;
        }

        @media(max-width: 1100px) {
            .form-layout {
                grid-template-columns: 1fr;
            }

            .side-column {
                display: grid;
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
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
                padding: 0 15px;
                height: 68px;
            }

            .content {
                padding: 23px 14px;
            }

            .admin-details {
                display: none;
            }

            .form-body {
                padding: 19px;
            }

            .side-column {
                grid-template-columns: 1fr;
            }
        }

        @media(max-width: 500px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full {
                grid-column: auto;
            }

            .page-heading h1 {
                font-size: 22px;
            }

            .page-heading .btn {
                width: 100%;
            }

            .form-actions {
                flex-direction: column-reverse;
            }

            .form-actions .btn {
                width: 100%;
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

    <header class="topbar">

        <div class="topbar-left">

            <button type="button" class="menu-toggle" id="menuToggle">
                ☰
            </button>

            <div>
                <h2>Novo Evento</h2>
                <small>Administração / Eventos / Criar</small>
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

    <main class="content">

        <div class="breadcrumb">
            Painel Administrativo /
            <a href="index.php">Eventos</a> /
            <span>Novo Evento</span>
        </div>

        <section class="page-heading">

            <div>
                <h1>Cadastrar Evento</h1>

                <p>
                    Preenche os dados abaixo para adicionar uma actividade
                    ao calendário da escola.
                </p>
            </div>

            <a href="index.php" class="btn btn-light">
                ← Voltar aos eventos
            </a>

        </section>

        <!-- ERROS -->
        <?php if (!empty($erros)): ?>

            <div class="alert alert-error">

                <strong>Não foi possível cadastrar o evento:</strong>

                <ul>
                    <?php foreach ($erros as $erroItem): ?>
                        <li><?= escapar($erroItem) ?></li>
                    <?php endforeach; ?>
                </ul>

            </div>

        <?php endif; ?>

        <div class="form-layout">

            <!-- FORMULÁRIO -->
            <section class="form-card">

                <div class="card-heading">
                    <h3>Informações do Evento</h3>
                    <p>Os campos assinalados com * são obrigatórios.</p>
                </div>

                <div class="form-body">

                    <form method="POST" enctype="multipart/form-data">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapar($_SESSION['csrf_eventos']) ?>"
                        >

                        <div class="form-grid">

                            <!-- TÍTULO -->
                            <div class="form-group full">

                                <label for="titulo">
                                    Título do evento <span class="required">*</span>
                                </label>

                                <input
                                    type="text"
                                    id="titulo"
                                    name="titulo"
                                    class="form-control"
                                    maxlength="200"
                                    placeholder="Ex.: Feira de Ciências 2027"
                                    value="<?= escapar($titulo) ?>"
                                    required
                                >

                            </div>

                            <!-- DESCRIÇÃO -->
                            <div class="form-group full">

                                <label for="descricao">
                                    Descrição do evento <span class="required">*</span>
                                </label>

                                <textarea
                                    id="descricao"
                                    name="descricao"
                                    class="form-control"
                                    placeholder="Descreve os objectivos, actividades e informações importantes do evento..."
                                    required
                                ><?= escapar($descricao) ?></textarea>

                                <small class="help-text">
                                    Apresenta uma descrição clara para os alunos,
                                    encarregados de educação e visitantes.
                                </small>

                            </div>

                            <!-- LOCAL -->
                            <div class="form-group full">

                                <label for="local_evento">
                                    Local do evento
                                </label>

                                <input
                                    type="text"
                                    id="local_evento"
                                    name="local_evento"
                                    class="form-control"
                                    maxlength="200"
                                    placeholder="Ex.: Pátio principal da escola"
                                    value="<?= escapar($localEvento) ?>"
                                >

                            </div>

                            <!-- DATA INÍCIO -->
                            <div class="form-group">

                                <label for="data_inicio">
                                    Data e hora de início <span class="required">*</span>
                                </label>

                                <input
                                    type="datetime-local"
                                    id="data_inicio"
                                    name="data_inicio"
                                    class="form-control"
                                    value="<?= escapar($dataInicio) ?>"
                                    required
                                >

                            </div>

                            <!-- DATA FIM -->
                            <div class="form-group">

                                <label for="data_fim">
                                    Data e hora de término
                                </label>

                                <input
                                    type="datetime-local"
                                    id="data_fim"
                                    name="data_fim"
                                    class="form-control"
                                    value="<?= escapar($dataFim) ?>"
                                >

                                <small class="help-text">
                                    Campo opcional.
                                </small>

                            </div>

                            <!-- ESTADO -->
                            <div class="form-group full">

                                <label for="estado">
                                    Estado do evento
                                </label>

                                <select
                                    name="estado"
                                    id="estado"
                                    class="form-control"
                                    required
                                >

                                    <?php foreach ($estadosPermitidos as $estadoOpcao): ?>

                                        <option
                                            value="<?= escapar($estadoOpcao) ?>"
                                            <?= $estado === $estadoOpcao ? 'selected' : '' ?>
                                        >
                                            <?= escapar($estadoOpcao) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <!-- IMAGEM -->
                            <div class="form-group full">

                                <label>
                                    Fotografia do evento
                                </label>

                                <label class="image-upload" for="imagem">

                                    <div class="upload-icon">↑</div>

                                    <strong id="uploadTitle">
                                        Clica para seleccionar uma fotografia
                                    </strong>

                                    <small id="uploadDescription">
                                        JPG, PNG ou WEBP · Máximo 4 MB
                                    </small>

                                    <input
                                        type="file"
                                        name="imagem"
                                        id="imagem"
                                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                    >

                                    <img
                                        src=""
                                        alt="Pré-visualização da fotografia"
                                        class="image-preview"
                                        id="imagePreview"
                                    >

                                </label>

                            </div>

                        </div>

                        <!-- ACÇÕES -->
                        <div class="form-actions">

                            <a href="index.php" class="btn btn-light">
                                Cancelar
                            </a>

                            <button type="submit" class="btn btn-primary">
                                ✓ Cadastrar Evento
                            </button>

                        </div>

                    </form>

                </div>

            </section>

            <!-- INFORMAÇÕES LATERAIS -->
            <aside class="side-column">

                <section class="side-card">

                    <div class="card-heading">
                        <h3>Orientações</h3>
                        <p>Antes de cadastrar o evento.</p>
                    </div>

                    <div class="side-card-body">

                        <div class="info-item">
                            <div class="info-icon">✎</div>

                            <div>
                                <strong>Informações claras</strong>
                                <small>Utiliza um título e uma descrição que expliquem bem a actividade.</small>
                            </div>
                        </div>

                        <div class="info-item">
                            <div class="info-icon">◷</div>

                            <div>
                                <strong>Datas correctas</strong>
                                <small>Confirma as datas e os horários antes de guardar.</small>
                            </div>
                        </div>

                        <div class="info-item">
                            <div class="info-icon">▧</div>

                            <div>
                                <strong>Fotografia</strong>
                                <small>Escolhe uma imagem de boa qualidade relacionada com o evento.</small>
                            </div>
                        </div>

                    </div>

                </section>

                <section class="side-card">

                    <div class="card-heading">
                        <h3>Estados disponíveis</h3>
                    </div>

                    <div class="side-card-body">

                        <div class="info-item">
                            <div class="info-icon">◷</div>

                            <div>
                                <strong>Agendado</strong>
                                <small>Evento programado para acontecer.</small>
                            </div>
                        </div>

                        <div class="info-item">
                            <div class="info-icon">✓</div>

                            <div>
                                <strong>Realizado</strong>
                                <small>Actividade que já foi concluída.</small>
                            </div>
                        </div>

                        <div class="info-item">
                            <div class="info-icon">×</div>

                            <div>
                                <strong>Cancelado</strong>
                                <small>Evento que não será realizado.</small>
                            </div>
                        </div>

                    </div>

                </section>

            </aside>

        </div>

    </main>

</div>

<script>
    // MENU MOBILE

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    function fecharMenu() {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
    }

    menuToggle.addEventListener('click', function () {
        sidebar.classList.toggle('open');
        overlay.classList.toggle('show');
    });

    overlay.addEventListener('click', fecharMenu);

    // PRÉ-VISUALIZAÇÃO DA IMAGEM

    const inputImagem = document.getElementById('imagem');
    const preview = document.getElementById('imagePreview');
    const uploadTitle = document.getElementById('uploadTitle');
    const uploadDescription = document.getElementById('uploadDescription');

    inputImagem.addEventListener('change', function () {

        const ficheiro = this.files[0];

        if (!ficheiro) {
            preview.style.display = 'none';
            preview.src = '';
            return;
        }

        const tiposPermitidos = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        if (!tiposPermitidos.includes(ficheiro.type)) {
            alert('Selecciona uma imagem JPG, PNG ou WEBP.');
            this.value = '';
            return;
        }

        if (ficheiro.size > 4 * 1024 * 1024) {
            alert('A imagem não pode ultrapassar 4 MB.');
            this.value = '';
            return;
        }

        const leitor = new FileReader();

        leitor.onload = function (evento) {
            preview.src = evento.target.result;
            preview.style.display = 'block';
        };

        leitor.readAsDataURL(ficheiro);

        uploadTitle.textContent = ficheiro.name;
        uploadDescription.textContent = 'Fotografia seleccionada com sucesso.';
    });

    // VALIDAR DATAS NO NAVEGADOR

    const inicio = document.getElementById('data_inicio');
    const fim = document.getElementById('data_fim');

    inicio.addEventListener('change', function () {
        fim.min = this.value;

        if (fim.value && fim.value <= this.value) {
            fim.value = '';
        }
    });

    fim.addEventListener('change', function () {
        if (inicio.value && this.value && this.value <= inicio.value) {
            alert('A data de término deve ser posterior à data de início.');
            this.value = '';
        }
    });
</script>

</body>
</html>
