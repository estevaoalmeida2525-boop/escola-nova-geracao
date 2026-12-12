
<?php
session_start();

require_once '../../config/conexao.php';

// Verificar sessão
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

// Criar token CSRF
if (empty($_SESSION['csrf_noticias'])) {
    $_SESSION['csrf_noticias'] = bin2hex(random_bytes(32));
}

$erros = [];

$titulo = '';
$slug = '';
$resumo = '';
$conteudo = '';
$estado = 'Rascunho';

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

// Verificar se slug já existe
function slugDisponivel($pdo, $slug)
{
    $base = $slug;
    $contador = 1;

    while (true) {
        $stmt = $pdo->prepare("
            SELECT id
            FROM noticias
            WHERE slug = ?
            LIMIT 1
        ");

        $stmt->execute([$slug]);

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
    $slugInformado = trim($_POST['slug'] ?? '');
    $resumo = trim($_POST['resumo'] ?? '');
    $conteudo = trim($_POST['conteudo'] ?? '');
    $estado = $_POST['estado'] ?? 'Rascunho';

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

    // Gerar slug automaticamente se estiver vazio
    $slug = gerarSlug($slugInformado !== '' ? $slugInformado : $titulo);

    // Validar imagem
    $nomeImagem = null;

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
                $nomeImagem = bin2hex(random_bytes(16)) . '.' . $tiposPermitidos[$tipo];
            }
        }
    }

    if (empty($erros)) {

        $slug = slugDisponivel($pdo, $slug);

        $pastaImagens = '../../imagens/noticias/';

        if (!is_dir($pastaImagens)) {
            if (!mkdir($pastaImagens, 0755, true)) {
                $erros[] = 'Não foi possível criar a pasta de imagens.';
            }
        }

        $caminhoImagem = null;

        if (empty($erros) && $nomeImagem !== null) {

            $destino = $pastaImagens . $nomeImagem;

            if (!move_uploaded_file($_FILES['imagem']['tmp_name'], $destino)) {
                $erros[] = 'Não foi possível guardar a imagem enviada.';
            } else {
                $caminhoImagem = $nomeImagem;
            }
        }

        if (empty($erros)) {

            try {

                $stmt = $pdo->prepare("
                    INSERT INTO noticias
                    (
                        titulo,
                        slug,
                        resumo,
                        conteudo,
                        imagem,
                        estado,
                        autor_id
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $titulo,
                    $slug,
                    $resumo,
                    $conteudo,
                    $caminhoImagem,
                    $estado,
                    $_SESSION['admin_id']
                ]);

                $_SESSION['sucesso_noticias'] = 'Notícia cadastrada com sucesso!';

                header('Location: index.php');
                exit;

            } catch (PDOException $e) {

                if ($caminhoImagem && file_exists($pastaImagens . $caminhoImagem)) {
                    unlink($pastaImagens . $caminhoImagem);
                }

                error_log('Erro ao criar notícia: ' . $e->getMessage());

                $erros[] = 'Não foi possível cadastrar a notícia. Verifique os dados e tente novamente.';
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

    <title>Nova Notícia | Escola Nova Geração</title>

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
            display: none;
            width: 180px;
            max-height: 120px;
            object-fit: cover;
            border-radius: 9px;
            margin-top: 15px;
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
                <h1>Criar nova notícia</h1>
                <p>Adicione informações e novidades da Escola Nova Geração.</p>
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

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_noticias']) ?>">

            <h3 class="section-title">Informações da notícia</h3>

            <div class="form-grid">

                <div class="field full">
                    <label for="titulo">Título da notícia *</label>

                    <input
                        type="text"
                        id="titulo"
                        name="titulo"
                        placeholder="Ex.: Escola Nova Geração realiza cerimónia de abertura"
                        value="<?= htmlspecialchars($titulo) ?>"
                        maxlength="255"
                        required
                    >
                </div>

                <div class="field full">
                    <label for="slug">Endereço da notícia (Slug)</label>

                    <input
                        type="text"
                        id="slug"
                        name="slug"
                        placeholder="Será gerado automaticamente a partir do título"
                        value="<?= htmlspecialchars($slugInformado ?? '') ?>"
                    >

                    <p class="help">Utilizado no endereço da notícia no website.</p>
                </div>

                <div class="field full">
                    <label for="resumo">Resumo *</label>

                    <textarea
                        id="resumo"
                        name="resumo"
                        placeholder="Escreva um pequeno resumo da notícia..."
                        required
                    ><?= htmlspecialchars($resumo) ?></textarea>
                </div>

                <div class="field full">
                    <label for="conteudo">Conteúdo completo *</label>

                    <textarea
                        id="conteudo"
                        name="conteudo"
                        class="conteudo"
                        placeholder="Escreva aqui o conteúdo completo da notícia..."
                        required
                    ><?= htmlspecialchars($conteudo) ?></textarea>
                </div>

            </div>

            <h3 class="section-title" style="margin-top:15px">
                Imagem e publicação
            </h3>

            <div class="form-grid">

                <div class="field">
                    <label for="imagem">Imagem da notícia</label>

                    <div class="upload-box">
                        <input
                            type="file"
                            id="imagem"
                            name="imagem"
                            accept=".jpg,.jpeg,.png,.webp"
                        >

                        <p class="help">JPG, PNG ou WEBP. Tamanho máximo: 3 MB.</p>

                        <img id="preview" class="preview" alt="Pré-visualização">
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
                        Publicado: disponível para apresentação no website.
                        Rascunho: guardado sem publicação.
                    </p>
                </div>

            </div>

            <div class="form-actions">

                <a href="index.php" class="btn btn-cancel">
                    Cancelar
                </a>

                <button type="submit" class="btn btn-save">
                    Guardar notícia
                </button>

            </div>

        </form>

    </section>

</main>

<script>
    // Gerar slug automaticamente a partir do título
    const tituloInput = document.getElementById('titulo');
    const slugInput = document.getElementById('slug');

    let slugEditado = false;

    slugInput.addEventListener('input', function () {
        slugEditado = this.value.trim() !== '';
    });

    tituloInput.addEventListener('input', function () {

        if (slugEditado) return;

        let slug = this.value
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '');

        slugInput.value = slug;
    });

    // Pré-visualização da imagem
    const imagemInput = document.getElementById('imagem');
    const preview = document.getElementById('preview');

    imagemInput.addEventListener('change', function () {

        const ficheiro = this.files[0];

        if (!ficheiro) {
            preview.style.display = 'none';
            preview.removeAttribute('src');
            return;
        }

        const tipos = ['image/jpeg', 'image/png', 'image/webp'];

        if (!tipos.includes(ficheiro.type)) {
            alert('Seleccione uma imagem JPG, PNG ou WEBP.');
            this.value = '';
            preview.style.display = 'none';
            return;
        }

        if (ficheiro.size > 3 * 1024 * 1024) {
            alert('A imagem não pode ultrapassar 3 MB.');
            this.value = '';
            preview.style.display = 'none';
            return;
        }

        preview.src = URL.createObjectURL(ficheiro);
        preview.style.display = 'block';
    });
</script>

</body>
</html>
