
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
    header('Location: index.php');
    exit;
}

// Procurar notícia
$stmt = $pdo->prepare("SELECT * FROM noticias WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$noticia = $stmt->fetch();

if (!$noticia) {
    header('Location: index.php');
    exit;
}

// Token CSRF
if (empty($_SESSION['csrf_noticias'])) {
    $_SESSION['csrf_noticias'] = bin2hex(random_bytes(32));
}

$erros = [];

$titulo = $noticia['titulo'];
$slug = $noticia['slug'];
$resumo = $noticia['resumo'];
$conteudo = $noticia['conteudo'];
$estado = $noticia['estado'];
$imagemAtual = $noticia['imagem'];

// Gerar slug
function gerarSlug($texto)
{
    $texto = trim($texto);

    if (function_exists('iconv')) {
        $convertido = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);

        if ($convertido !== false) {
            $texto = $convertido;
        }
    }

    $texto = strtolower($texto);
    $texto = preg_replace('/[^a-z0-9]+/', '-', $texto);
    $texto = trim($texto, '-');

    return $texto ?: 'noticia';
}

// Garantir slug único, excluindo a notícia actual
function slugDisponivel($pdo, $slug, $id)
{
    $base = $slug;
    $contador = 1;

    while (true) {
        $stmt = $pdo->prepare("
            SELECT id
            FROM noticias
            WHERE slug = ? AND id != ?
            LIMIT 1
        ");

        $stmt->execute([$slug, $id]);

        if (!$stmt->fetch()) {
            return $slug;
        }

        $slug = $base . '-' . $contador;
        $contador++;
    }
}

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_noticias'], $token)
    ) {
        $erros[] = 'A sessão do formulário expirou. Actualize a página e tente novamente.';
    }

    $titulo = trim($_POST['titulo'] ?? '');
    $slug = trim($_POST['slug'] ?? '');
    $resumo = trim($_POST['resumo'] ?? '');
    $conteudo = trim($_POST['conteudo'] ?? '');
    $estado = $_POST['estado'] ?? '';

    $estadosPermitidos = ['Rascunho', 'Publicado', 'Arquivado'];

    if ($titulo === '') {
        $erros[] = 'O título da notícia é obrigatório.';
    }

    if ($resumo === '') {
        $erros[] = 'O resumo da notícia é obrigatório.';
    }

    if ($conteudo === '') {
        $erros[] = 'O conteúdo da notícia é obrigatório.';
    }

    if (!in_array($estado, $estadosPermitidos, true)) {
        $erros[] = 'O estado seleccionado não é válido.';
    }

    $slug = gerarSlug($slug !== '' ? $slug : $titulo);
    $slug = slugDisponivel($pdo, $slug, $id);

    // Processar nova imagem
    $novaImagem = null;

    if (
        isset($_FILES['imagem']) &&
        $_FILES['imagem']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        $ficheiro = $_FILES['imagem'];

        if ($ficheiro['error'] !== UPLOAD_ERR_OK) {
            $erros[] = 'Ocorreu um erro ao enviar a imagem.';
        } elseif ($ficheiro['size'] > 3 * 1024 * 1024) {
            $erros[] = 'A imagem não pode ultrapassar 3 MB.';
        } else {

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $tipo = $finfo->file($ficheiro['tmp_name']);

            $tiposPermitidos = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($tiposPermitidos[$tipo])) {
                $erros[] = 'Formato de imagem inválido. Utilize JPG, PNG ou WEBP.';
            } else {
                $novaImagem = bin2hex(random_bytes(16)) . '.' . $tiposPermitidos[$tipo];
            }
        }
    }

    if (empty($erros)) {

        $pastaImagens = '../../imagens/noticias/';
        $caminhoNovaImagem = null;

        if ($novaImagem !== null) {

            if (!is_dir($pastaImagens)) {
                if (!mkdir($pastaImagens, 0755, true)) {
                    $erros[] = 'Não foi possível criar a pasta de imagens.';
                }
            }

            if (empty($erros)) {

                $destino = $pastaImagens . $novaImagem;

                if (!move_uploaded_file($_FILES['imagem']['tmp_name'], $destino)) {
                    $erros[] = 'Não foi possível guardar a nova imagem.';
                } else {
                    $caminhoNovaImagem = $novaImagem;
                }
            }
        }

        if (empty($erros)) {

            $imagemFinal = $caminhoNovaImagem ?? $imagemAtual;

            try {

                $stmt = $pdo->prepare("
                    UPDATE noticias
                    SET
                        titulo = ?,
                        slug = ?,
                        resumo = ?,
                        conteudo = ?,
                        imagem = ?,
                        estado = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $titulo,
                    $slug,
                    $resumo,
                    $conteudo,
                    $imagemFinal,
                    $estado,
                    $id
                ]);

                // Apagar imagem anterior somente depois da actualização
                if (
                    $caminhoNovaImagem !== null &&
                    !empty($imagemAtual)
                ) {
                    $imagemAntiga = basename($imagemAtual);
                    $caminhoAntigo = $pastaImagens . $imagemAntiga;

                    if (
                        $imagemAntiga !== $novaImagem &&
                        is_file($caminhoAntigo)
                    ) {
                        unlink($caminhoAntigo);
                    }
                }

                $_SESSION['sucesso_noticias'] = 'Notícia actualizada com sucesso!';

                header('Location: index.php');
                exit;

            } catch (PDOException $e) {

                // Se falhar, apagar apenas a nova imagem enviada
                if (
                    $caminhoNovaImagem !== null &&
                    is_file($pastaImagens . $caminhoNovaImagem)
                ) {
                    unlink($pastaImagens . $caminhoNovaImagem);
                }

                error_log('Erro ao editar notícia: ' . $e->getMessage());

                $erros[] = 'Não foi possível actualizar a notícia. Tente novamente.';
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Editar Notícia | Escola Nova Geração</title>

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

        .topbar span {
            color: #718078;
            font-size: 12px;
        }

        .admin-info {
            display: flex;
            align-items: center;
            gap: 12px;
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
            max-width: 1150px;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            gap: 15px;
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

        .back-link {
            text-decoration: none;
            color: #174D3A;
            background: white;
            padding: 11px 16px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 700;
            border: 1px solid #E4EAE6;
        }

        .form-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            border: 1px solid #E8EEEA;
            box-shadow: 0 5px 20px rgba(20,60,40,.03);
        }

        .section-title {
            font-family: Manrope;
            font-size: 16px;
            color: #174D3A;
            margin-bottom: 22px;
            padding-bottom: 14px;
            border-bottom: 1px solid #EDF1EE;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .field {
            margin-bottom: 20px;
        }

        .field.full {
            grid-column: 1 / -1;
        }

        label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 9px;
            color: #435249;
        }

        input,
        textarea,
        select {
            width: 100%;
            border: 1px solid #DDE6E0;
            background: #FBFCFB;
            border-radius: 9px;
            padding: 13px 14px;
            font-family: inherit;
            font-size: 13px;
            color: #26352E;
            outline: none;
            transition: .2s;
        }

        input:focus,
        textarea:focus,
        select:focus {
            border-color: #28664D;
            box-shadow: 0 0 0 3px rgba(40,102,77,.08);
        }

        textarea {
            resize: vertical;
            min-height: 110px;
        }

        .conteudo {
            min-height: 260px;
        }

        .help {
            color: #8A968F;
            font-size: 11px;
            margin-top: 7px;
        }

        .upload-box {
            border: 2px dashed #D7E3DB;
            border-radius: 12px;
            padding: 22px;
            background: #FBFCFB;
        }

        .upload-box input {
            border: none;
            background: transparent;
            padding: 5px 0;
        }

        .preview {
            width: 180px;
            max-height: 130px;
            object-fit: cover;
            border-radius: 9px;
            margin-top: 15px;
            display: block;
        }

        .no-image {
            color: #8A968F;
            font-size: 12px;
            margin-top: 12px;
        }

        .alert {
            padding: 15px 18px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .alert-error {
            background: #FFF0EF;
            color: #A63A32;
            border: 1px solid #F4D4D1;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            margin-top: 25px;
            padding-top: 22px;
            border-top: 1px solid #EDF1EE;
        }

        .btn {
            border: none;
            padding: 13px 22px;
            border-radius: 9px;
            font-family: inherit;
            font-weight: 700;
            font-size: 12px;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-cancel {
            background: #F0F3F1;
            color: #526057;
        }

        .btn-save {
            background: #174D3A;
            color: white;
        }

        .btn-save:hover {
            background: #28664D;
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

            .form-card {
                padding: 20px;
            }

            .form-grid {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .field.full {
                grid-column: auto;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .form-actions {
                flex-direction: column;
            }

            .btn {
                text-align: center;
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
        <a href="index.php" class="active">▣ Notícias</a>
        <a href="../melhores-alunos/">★ Melhores alunos</a>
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
        <h2>Gestão de notícias</h2>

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
                <h1>Editar notícia</h1>
                <p>Actualize as informações desta publicação.</p>
            </div>

            <a href="index.php" class="back-link">← Voltar às notícias</a>
        </div>

        <?php if (!empty($erros)): ?>
            <div class="alert alert-error">
                <?php foreach ($erros as $erro): ?>
                    <div>• <?= htmlspecialchars($erro) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="form-card">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_noticias']) ?>"
            >

            <h3 class="section-title">Informações da notícia</h3>

            <div class="form-grid">

                <div class="field full">
                    <label for="titulo">Título da notícia *</label>

                    <input
                        type="text"
                        id="titulo"
                        name="titulo"
                        maxlength="255"
                        value="<?= htmlspecialchars($titulo) ?>"
                        required
                    >
                </div>

                <div class="field full">
                    <label for="slug">Endereço da notícia (Slug)</label>

                    <input
                        type="text"
                        id="slug"
                        name="slug"
                        value="<?= htmlspecialchars($slug) ?>"
                    >

                    <p class="help">
                        O endereço deve ser único. Se estiver vazio, será gerado a partir do título.
                    </p>
                </div>

                <div class="field full">
                    <label for="resumo">Resumo *</label>

                    <textarea
                        id="resumo"
                        name="resumo"
                        required
                    ><?= htmlspecialchars($resumo) ?></textarea>
                </div>

                <div class="field full">
                    <label for="conteudo">Conteúdo completo *</label>

                    <textarea
                        id="conteudo"
                        name="conteudo"
                        class="conteudo"
                        required
                    ><?= htmlspecialchars($conteudo) ?></textarea>
                </div>

            </div>

            <h3 class="section-title" style="margin-top:15px">
                Imagem e publicação
            </h3>

            <div class="form-grid">

                <div class="field">
                    <label for="imagem">Substituir imagem</label>

                    <div class="upload-box">

                        <input
                            type="file"
                            id="imagem"
                            name="imagem"
                            accept=".jpg,.jpeg,.png,.webp"
                        >

                        <p class="help">
                            Deixe vazio para manter a imagem actual.
                            Máximo de 3 MB.
                        </p>

                        <?php if (!empty($imagemAtual)): ?>
                            <img
                                id="preview"
                                class="preview"
                                src="../../imagens/noticias/<?= htmlspecialchars(basename($imagemAtual)) ?>"
                                alt="Imagem actual da notícia"
                            >
                        <?php else: ?>
                            <img
                                id="preview"
                                class="preview"
                                alt="Pré-visualização"
                                style="display:none"
                            >

                            <p class="no-image" id="semImagem">
                                Esta notícia ainda não possui imagem.
                            </p>
                        <?php endif; ?>

                    </div>
                </div>

                <div class="field">
                    <label for="estado">Estado da publicação *</label>

                    <select name="estado" id="estado" required>

                        <option value="Rascunho" <?= $estado === 'Rascunho' ? 'selected' : '' ?>>
                            Rascunho
                        </option>

                        <option value="Publicado" <?= $estado === 'Publicado' ? 'selected' : '' ?>>
                            Publicado
                        </option>

                        <option value="Arquivado" <?= $estado === 'Arquivado' ? 'selected' : '' ?>>
                            Arquivado
                        </option>

                    </select>

                    <p class="help">
                        Escolha se a notícia deve ser publicada, guardada ou arquivada.
                    </p>
                </div>

            </div>

            <div class="form-actions">

                <a href="index.php" class="btn btn-cancel">
                    Cancelar
                </a>

                <button type="submit" class="btn btn-save">
                    Guardar alterações
                </button>

            </div>

        </form>

    </section>

</main>

<script>
    const imagemInput = document.getElementById('imagem');
    const preview = document.getElementById('preview');
    const semImagem = document.getElementById('semImagem');

    imagemInput.addEventListener('change', function () {

        const ficheiro = this.files[0];

        if (!ficheiro) {
            return;
        }

        const tipos = ['image/jpeg', 'image/png', 'image/webp'];

        if (!tipos.includes(ficheiro.type)) {
            alert('Seleccione uma imagem JPG, PNG ou WEBP.');
            this.value = '';
            return;
        }

        if (ficheiro.size > 3 * 1024 * 1024) {
            alert('A imagem não pode ultrapassar 3 MB.');
            this.value = '';
            return;
        }

        preview.src = URL.createObjectURL(ficheiro);
        preview.style.display = 'block';

        if (semImagem) {
            semImagem.style.display = 'none';
        }
    });
</script>

</body>
</html>
