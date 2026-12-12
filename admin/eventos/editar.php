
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

if (!$id) {
    header('Location: index.php');
    exit;
}

// Buscar evento
$stmt = $pdo->prepare("SELECT * FROM eventos WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$evento = $stmt->fetch();

if (!$evento) {
    $_SESSION['erro_eventos'] = 'O evento solicitado não foi encontrado.';
    header('Location: index.php');
    exit;
}

// Gerar token CSRF
if (empty($_SESSION['csrf_eventos'])) {
    $_SESSION['csrf_eventos'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_eventos'];

$erros = [];
$sucesso = '';

$titulo = $evento['titulo'];
$descricao = $evento['descricao'];
$local_evento = $evento['local_evento'] ?? '';
$data_inicio = date('Y-m-d\TH:i', strtotime($evento['data_inicio']));
$data_fim = !empty($evento['data_fim'])
    ? date('Y-m-d\TH:i', strtotime($evento['data_fim']))
    : '';
$estado = $evento['estado'];

$estadosPermitidos = ['Agendado', 'Realizado', 'Cancelado'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verificar CSRF
    $tokenRecebido = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $tokenRecebido)) {
        $erros[] = 'Sessão expirada ou formulário inválido. Actualize a página.';
    }

    // Receber dados
    $titulo = trim($_POST['titulo'] ?? '');
    $descricao = trim($_POST['descricao'] ?? '');
    $local_evento = trim($_POST['local_evento'] ?? '');
    $data_inicio = trim($_POST['data_inicio'] ?? '');
    $data_fim = trim($_POST['data_fim'] ?? '');
    $estado = trim($_POST['estado'] ?? '');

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
    if (mb_strlen($local_evento) > 200) {
        $erros[] = 'O local não pode ultrapassar 200 caracteres.';
    }

    // Validar data de início
    $inicioObj = DateTime::createFromFormat('Y-m-d\TH:i', $data_inicio);

    if (!$inicioObj || $inicioObj->format('Y-m-d\TH:i') !== $data_inicio) {
        $erros[] = 'Indique uma data de início válida.';
    }

    // Validar data de fim
    $fimObj = null;

    if ($data_fim !== '') {
        $fimObj = DateTime::createFromFormat('Y-m-d\TH:i', $data_fim);

        if (!$fimObj || $fimObj->format('Y-m-d\TH:i') !== $data_fim) {
            $erros[] = 'Indique uma data de fim válida.';
        } elseif ($inicioObj && $fimObj < $inicioObj) {
            $erros[] = 'A data de fim não pode ser anterior à data de início.';
        }
    }

    // Validar estado
    if (!in_array($estado, $estadosPermitidos, true)) {
        $erros[] = 'O estado seleccionado não é válido.';
    }

    // Imagem actual
    $imagemFinal = $evento['imagem'];

    // Processar nova imagem
    $novaImagem = null;

    if (
        isset($_FILES['imagem']) &&
        $_FILES['imagem']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        if ($_FILES['imagem']['error'] !== UPLOAD_ERR_OK) {
            $erros[] = 'Ocorreu um erro ao carregar a imagem.';
        } elseif ($_FILES['imagem']['size'] > 4 * 1024 * 1024) {
            $erros[] = 'A imagem não pode ultrapassar 4 MB.';
        } else {
            $ficheiroTemporario = $_FILES['imagem']['tmp_name'];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $tipoMime = $finfo->file($ficheiroTemporario);

            $tiposPermitidos = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($tiposPermitidos[$tipoMime])) {
                $erros[] = 'Formato inválido. Utilize JPG, PNG ou WEBP.';
            } else {
                $pastaImagens = __DIR__ . '/../../imagens/eventos/';

                if (
                    !is_dir($pastaImagens) &&
                    !mkdir($pastaImagens, 0755, true)
                ) {
                    $erros[] = 'Não foi possível preparar a pasta de imagens.';
                } else {
                    $nomeImagem = 'evento_' . bin2hex(random_bytes(12))
                        . '.' . $tiposPermitidos[$tipoMime];

                    $caminhoDestino = $pastaImagens . $nomeImagem;

                    if (!move_uploaded_file($ficheiroTemporario, $caminhoDestino)) {
                        $erros[] = 'Não foi possível guardar a nova imagem.';
                    } else {
                        $novaImagem = $nomeImagem;
                        $imagemFinal = $nomeImagem;
                    }
                }
            }
        }
    }

    // Actualizar evento
    if (empty($erros)) {
        try {
            $inicioBD = $inicioObj->format('Y-m-d H:i:s');
            $fimBD = $fimObj ? $fimObj->format('Y-m-d H:i:s') : null;

            $stmtUpdate = $pdo->prepare("
                UPDATE eventos
                SET
                    titulo = ?,
                    descricao = ?,
                    local_evento = ?,
                    imagem = ?,
                    data_inicio = ?,
                    data_fim = ?,
                    estado = ?
                WHERE id = ?
            ");

            $stmtUpdate->execute([
                $titulo,
                $descricao,
                $local_evento !== '' ? $local_evento : null,
                $imagemFinal,
                $inicioBD,
                $fimBD,
                $estado,
                $id
            ]);

            // Apagar imagem anterior depois da actualização
            if (
                $novaImagem &&
                !empty($evento['imagem'])
            ) {
                $imagemAntiga = __DIR__ . '/../../imagens/eventos/'
                    . basename($evento['imagem']);

                if (is_file($imagemAntiga)) {
                    unlink($imagemAntiga);
                }
            }

            $_SESSION['sucesso_eventos'] = 'Evento actualizado com sucesso!';

            header('Location: index.php');
            exit;

        } catch (PDOException $e) {
            // Remover nova imagem se a actualização falhar
            if ($novaImagem) {
                $caminhoNovaImagem = __DIR__ . '/../../imagens/eventos/'
                    . $novaImagem;

                if (is_file($caminhoNovaImagem)) {
                    unlink($caminhoNovaImagem);
                }
            }

            error_log('Erro ao editar evento: ' . $e->getMessage());
            $erros[] = 'Não foi possível actualizar o evento. Tente novamente.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Evento | Escola Nova Geração</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --verde: #174D3A;
            --verde2: #28664D;
            --dourado: #C69B54;
            --fundo: #F5F7F5;
            --texto: #25352D;
            --cinza: #77847C;
            --borda: #E6EBE7;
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

        .layout {
            min-height: 100vh;
        }

        .sidebar {
            width: 260px;
            height: 100vh;
            background: var(--verde);
            color: white;
            position: fixed;
            left: 0;
            top: 0;
            padding: 28px 18px;
            z-index: 1000;
            transition: .3s;
            overflow-y: auto;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 10px 30px;
            border-bottom: 1px solid rgba(255,255,255,.12);
        }

        .brand-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: var(--dourado);
            color: white;
            display: grid;
            place-items: center;
            font-weight: 800;
        }

        .brand strong {
            display: block;
            font-family: Manrope, sans-serif;
            font-size: 13px;
        }

        .brand small {
            color: #C5D5CC;
            font-size: 11px;
        }

        .menu-label {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            color: #A9C1B3;
            padding: 28px 12px 12px;
            font-weight: 700;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            margin-bottom: 5px;
            border-radius: 9px;
            color: #D6E4DC;
            text-decoration: none;
            font-size: 13px;
            transition: .2s;
        }

        .menu a:hover,
        .menu a.active {
            background: rgba(255,255,255,.13);
            color: white;
        }

        .menu a.active {
            border-left: 3px solid var(--dourado);
        }

        .sidebar-footer {
            margin-top: 35px;
            padding: 15px 10px;
            border-top: 1px solid rgba(255,255,255,.12);
        }

        .sidebar-footer a {
            color: #D6E4DC;
            text-decoration: none;
            font-size: 13px;
        }

        .main {
            margin-left: 260px;
            padding: 30px 35px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
        }

        .topbar h1 {
            font-family: Manrope, sans-serif;
            font-size: 25px;
            font-weight: 800;
        }

        .topbar p {
            color: var(--cinza);
            font-size: 13px;
            margin-top: 5px;
        }

        .admin-info {
            display: flex;
            align-items: center;
            gap: 10px;
            background: white;
            padding: 9px 15px;
            border-radius: 12px;
            border: 1px solid var(--borda);
        }

        .admin-avatar {
            width: 35px;
            height: 35px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: #E7EFEA;
            color: var(--verde);
            font-weight: 800;
        }

        .admin-info strong {
            display: block;
            font-size: 12px;
        }

        .admin-info small {
            font-size: 11px;
            color: var(--cinza);
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            color: var(--verde);
            font-weight: 700;
            font-size: 13px;
            margin-bottom: 20px;
        }

        .content-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 300px;
            gap: 22px;
            align-items: start;
        }

        .card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
        }

        .card-header {
            padding-bottom: 18px;
            border-bottom: 1px solid var(--borda);
            margin-bottom: 22px;
        }

        .card-header h2 {
            font-family: Manrope, sans-serif;
            font-size: 17px;
            font-weight: 800;
        }

        .card-header p {
            font-size: 12px;
            color: var(--cinza);
            margin-top: 5px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 19px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .full {
            grid-column: 1 / -1;
        }

        label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .required {
            color: #D34B4B;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 12px 13px;
            border: 1px solid var(--borda);
            border-radius: 9px;
            outline: none;
            font-family: inherit;
            font-size: 13px;
            color: var(--texto);
            background: white;
            transition: .2s;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: var(--verde2);
            box-shadow: 0 0 0 3px rgba(40,102,77,.08);
        }

        textarea {
            min-height: 150px;
            resize: vertical;
        }

        .help {
            display: block;
            font-size: 11px;
            color: var(--cinza);
            margin-top: 7px;
        }

        .image-preview {
            width: 100%;
            height: 190px;
            border-radius: 12px;
            border: 1px dashed #CBD8CF;
            background: #F7F9F7;
            display: grid;
            place-items: center;
            overflow: hidden;
            margin-bottom: 15px;
        }

        .image-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .no-image {
            color: var(--cinza);
            font-size: 12px;
            text-align: center;
            padding: 20px;
        }

        .current-image-label {
            display: block;
            color: var(--cinza);
            font-size: 11px;
            margin-bottom: 8px;
        }

        .side-card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 15px;
            padding: 21px;
            margin-bottom: 20px;
        }

        .side-card h3 {
            font-family: Manrope, sans-serif;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .side-card p {
            font-size: 12px;
            line-height: 1.7;
            color: var(--cinza);
        }

        .event-status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            background: #EEF4EF;
            color: var(--verde);
        }

        .alert {
            padding: 14px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .alert-error {
            background: #FFF0F0;
            border: 1px solid #F4D0D0;
            color: #A53232;
        }

        .alert ul {
            padding-left: 18px;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding-top: 20px;
            border-top: 1px solid var(--borda);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 19px;
            border-radius: 9px;
            text-decoration: none;
            border: none;
            cursor: pointer;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            transition: .2s;
        }

        .btn-primary {
            background: var(--verde);
            color: white;
        }

        .btn-primary:hover {
            background: var(--verde2);
            transform: translateY(-1px);
        }

        .btn-light {
            background: #F0F3F0;
            color: var(--texto);
        }

        .btn-light:hover {
            background: #E4EAE5;
        }

        .menu-toggle {
            display: none;
            border: none;
            background: var(--verde);
            color: white;
            padding: 9px 12px;
            border-radius: 8px;
            font-size: 18px;
            cursor: pointer;
        }

        @media(max-width: 1100px) {
            .content-grid {
                grid-template-columns: 1fr;
            }

            .side-column {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 15px;
            }
        }

        @media(max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.open {
                transform: translateX(0);
            }

            .main {
                margin-left: 0;
                padding: 20px 15px;
            }

            .menu-toggle {
                display: block;
            }

            .topbar {
                align-items: flex-start;
            }

            .admin-info {
                display: none;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .full {
                grid-column: auto;
            }

            .side-column {
                grid-template-columns: 1fr;
            }

            .card {
                padding: 19px;
            }

            .form-actions {
                flex-direction: column;
            }

            .form-actions .btn {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="layout">

    <aside class="sidebar" id="sidebar">

        <div class="brand">
            <div class="brand-icon">NG</div>
            <div>
                <strong>ESCOLA NOVA GERAÇÃO</strong>
                <small>Painel administrativo</small>
            </div>
        </div>

        <div class="menu-label">Principal</div>

        <nav class="menu">
            <a href="../dashboard.php">▦ Dashboard</a>
            <a href="../matriculas/index.php">▤ Matrículas</a>
            <a href="../alunos/index.php">♙ Alunos</a>
            <a href="../noticias/index.php">▧ Notícias</a>
            <a href="../melhores-alunos/index.php">★ Melhores Alunos</a>
            <a href="index.php" class="active">◷ Eventos</a>
        </nav>

        <div class="menu-label">Sistema</div>

        <nav class="menu">
            <a href="../../index.php" target="_blank">⌂ Ver website</a>
            <a href="../logout.php">↪ Terminar sessão</a>
        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php">↪ Terminar sessão</a>
        </div>

    </aside>

    <main class="main">

        <header class="topbar">

            <div style="display:flex;align-items:center;gap:13px;">
                <button class="menu-toggle" id="menuToggle" type="button">☰</button>

                <div>
                    <h1>Editar evento</h1>
                    <p>Actualize as informações do evento escolar.</p>
                </div>
            </div>

            <div class="admin-info">
                <div class="admin-avatar">
                    <?= htmlspecialchars(mb_substr($admin['nome'], 0, 1)) ?>
                </div>
                <div>
                    <strong><?= htmlspecialchars($admin['nome']) ?></strong>
                    <small>Administrador</small>
                </div>
            </div>

        </header>

        <a href="index.php" class="back-link">← Voltar à lista de eventos</a>

        <?php if (!empty($erros)): ?>
            <div class="alert alert-error">
                <strong>Não foi possível actualizar o evento:</strong>
                <ul>
                    <?php foreach ($erros as $erro): ?>
                        <li><?= htmlspecialchars($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($csrfToken) ?>">

            <div class="content-grid">

                <div class="main-column">

                    <section class="card">

                        <div class="card-header">
                            <h2>Informações do evento</h2>
                            <p>Edite os dados principais do evento.</p>
                        </div>

                        <div class="form-grid">

                            <div class="form-group full">
                                <label for="titulo">
                                    Título do evento <span class="required">*</span>
                                </label>

                                <input
                                    type="text"
                                    id="titulo"
                                    name="titulo"
                                    maxlength="200"
                                    value="<?= htmlspecialchars($titulo) ?>"
                                    placeholder="Ex.: Cerimónia de abertura do ano lectivo"
                                    required
                                >
                            </div>

                            <div class="form-group full">
                                <label for="descricao">
                                    Descrição <span class="required">*</span>
                                </label>

                                <textarea
                                    id="descricao"
                                    name="descricao"
                                    placeholder="Descreva os detalhes do evento..."
                                    required
                                ><?= htmlspecialchars($descricao) ?></textarea>
                            </div>

                            <div class="form-group full">
                                <label for="local_evento">Local do evento</label>

                                <input
                                    type="text"
                                    id="local_evento"
                                    name="local_evento"
                                    maxlength="200"
                                    value="<?= htmlspecialchars($local_evento) ?>"
                                    placeholder="Ex.: Pátio principal da escola"
                                >
                            </div>

                            <div class="form-group">
                                <label for="data_inicio">
                                    Data e hora de início <span class="required">*</span>
                                </label>

                                <input
                                    type="datetime-local"
                                    id="data_inicio"
                                    name="data_inicio"
                                    value="<?= htmlspecialchars($data_inicio) ?>"
                                    required
                                >
                            </div>

                            <div class="form-group">
                                <label for="data_fim">Data e hora de fim</label>

                                <input
                                    type="datetime-local"
                                    id="data_fim"
                                    name="data_fim"
                                    value="<?= htmlspecialchars($data_fim) ?>"
                                >

                                <small class="help">Campo opcional.</small>
                            </div>

                            <div class="form-group full">
                                <label for="estado">Estado do evento</label>

                                <select name="estado" id="estado" required>
                                    <option value="Agendado" <?= $estado === 'Agendado' ? 'selected' : '' ?>>
                                        Agendado
                                    </option>

                                    <option value="Realizado" <?= $estado === 'Realizado' ? 'selected' : '' ?>>
                                        Realizado
                                    </option>

                                    <option value="Cancelado" <?= $estado === 'Cancelado' ? 'selected' : '' ?>>
                                        Cancelado
                                    </option>
                                </select>
                            </div>

                        </div>

                    </section>

                    <section class="card">

                        <div class="card-header">
                            <h2>Imagem do evento</h2>
                            <p>Substitua a imagem actual se necessário.</p>
                        </div>

                        <span class="current-image-label">Imagem actual / pré-visualização</span>

                        <div class="image-preview" id="imagePreview">

                            <?php if (!empty($evento['imagem'])): ?>

                                <img
                                    src="../../imagens/eventos/<?= rawurlencode(basename($evento['imagem'])) ?>"
                                    alt="Imagem actual do evento"
                                    id="previewImg"
                                >

                            <?php else: ?>

                                <div class="no-image" id="noImage">
                                    Nenhuma imagem associada a este evento.
                                </div>

                            <?php endif; ?>

                        </div>

                        <div class="form-group">
                            <label for="imagem">Escolher nova imagem</label>

                            <input
                                type="file"
                                name="imagem"
                                id="imagem"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            >

                            <small class="help">
                                Formatos permitidos: JPG, PNG e WEBP. Tamanho máximo: 4 MB.
                                Se não escolher uma nova imagem, a actual será mantida.
                            </small>
                        </div>

                    </section>

                    <div class="form-actions">
                        <a href="index.php" class="btn btn-light">Cancelar</a>

                        <button type="submit" class="btn btn-primary">
                            Guardar alterações
                        </button>
                    </div>

                </div>

                <aside class="side-column">

                    <div class="side-card">
                        <h3>Estado actual</h3>

                        <span class="event-status">
                            <?= htmlspecialchars($evento['estado']) ?>
                        </span>

                        <p style="margin-top:12px;">
                            O estado do evento determina se está agendado,
                            realizado ou cancelado.
                        </p>
                    </div>

                    <div class="side-card">
                        <h3>Dicas de edição</h3>

                        <p>
                            <strong>Título:</strong> utilize um nome claro e objectivo.
                        </p>

                        <p style="margin-top:10px;">
                            <strong>Descrição:</strong> informe os participantes
                            sobre os detalhes importantes.
                        </p>

                        <p style="margin-top:10px;">
                            <strong>Imagem:</strong> escolha uma fotografia
                            relacionada com o evento.
                        </p>
                    </div>

                </aside>

            </div>

        </form>

    </main>

</div>

<script>
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');

    menuToggle.addEventListener('click', function () {
        sidebar.classList.toggle('open');
    });

    const inputImagem = document.getElementById('imagem');
    const imagePreview = document.getElementById('imagePreview');

    inputImagem.addEventListener('change', function () {

        const ficheiro = this.files[0];

        if (!ficheiro) {
            return;
        }

        if (ficheiro.size > 4 * 1024 * 1024) {
            alert('A imagem não pode ultrapassar 4 MB.');
            this.value = '';
            return;
        }

        const tiposPermitidos = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        if (!tiposPermitidos.includes(ficheiro.type)) {
            alert('Formato inválido. Escolha JPG, PNG ou WEBP.');
            this.value = '';
            return;
        }

        const leitor = new FileReader();

        leitor.onload = function (e) {
            imagePreview.innerHTML = '';

            const img = document.createElement('img');
            img.src = e.target.result;
            img.alt = 'Pré-visualização da nova imagem';

            imagePreview.appendChild(img);
        };

        leitor.readAsDataURL(ficheiro);
    });

    const dataInicio = document.getElementById('data_inicio');
    const dataFim = document.getElementById('data_fim');

    dataInicio.addEventListener('change', function () {
        dataFim.min = this.value;

        if (dataFim.value && dataFim.value < this.value) {
            dataFim.value = '';
        }
    });

    dataFim.addEventListener('change', function () {
        if (this.value && dataInicio.value && this.value < dataInicio.value) {
            alert('A data de fim não pode ser anterior à data de início.');
            this.value = '';
        }
    });
</script>

</body>
</html>
