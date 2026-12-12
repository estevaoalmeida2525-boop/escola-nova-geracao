
<?php
session_start();

require_once __DIR__ . '/../../config/conexao.php';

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

$estados = ['Ativo', 'Inativo', 'Transferido'];

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM alunos WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$aluno = $stmt->fetch();

if (!$aluno) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['csrf_editar_aluno'])) {
    $_SESSION['csrf_editar_aluno'] = bin2hex(random_bytes(32));
}

$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_editar_aluno'], $token)) {
        $erros[] = 'A sessão do formulário expirou. Actualize a página e tente novamente.';
    }

    $nome = trim($_POST['nome_completo'] ?? '');
    $dataNascimento = trim($_POST['data_nascimento'] ?? '');
    $genero = trim($_POST['genero'] ?? '');
    $classe = trim($_POST['classe'] ?? '');
    $anoLetivo = trim($_POST['ano_letivo'] ?? '');
    $encarregado = trim($_POST['nome_encarregado'] ?? '');
    $telefone = trim($_POST['telefone_encarregado'] ?? '');
    $email = trim($_POST['email_encarregado'] ?? '');
    $endereco = trim($_POST['endereco'] ?? '');
    $estado = trim($_POST['estado'] ?? '');

    if ($nome === '' || mb_strlen($nome) < 3) {
        $erros[] = 'Informe o nome completo do aluno.';
    }

    $dataObj = DateTime::createFromFormat('!Y-m-d', $dataNascimento);
    $dataValida = $dataObj && $dataObj->format('Y-m-d') === $dataNascimento;

    if (!$dataValida || $dataNascimento > date('Y-m-d')) {
        $erros[] = 'Informe uma data de nascimento válida.';
    }

    if (!in_array($genero, ['Masculino', 'Feminino'], true)) {
        $erros[] = 'Seleccione um género válido.';
    }

    if (!in_array($classe, $classes, true)) {
        $erros[] = 'Seleccione uma classe válida.';
    }

    if ($anoLetivo === '' || mb_strlen($anoLetivo) > 20) {
        $erros[] = 'Informe um ano lectivo válido.';
    }

    if ($encarregado === '') {
        $erros[] = 'Informe o nome do encarregado de educação.';
    }

    if ($telefone === '' || mb_strlen($telefone) > 30) {
        $erros[] = 'Informe um telefone válido.';
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'O endereço de email não é válido.';
    }

    if ($endereco === '') {
        $erros[] = 'Informe a morada do aluno.';
    }

    if (!in_array($estado, $estados, true)) {
        $erros[] = 'Seleccione um estado válido.';
    }

    // Validar fotografia
    $novaFotografia = null;

    if (
        isset($_FILES['fotografia']) &&
        $_FILES['fotografia']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        if ($_FILES['fotografia']['error'] !== UPLOAD_ERR_OK) {
            $erros[] = 'Não foi possível carregar a fotografia.';
        } elseif ($_FILES['fotografia']['size'] > 2 * 1024 * 1024) {
            $erros[] = 'A fotografia não pode ultrapassar 2 MB.';
        } else {
            $temporario = $_FILES['fotografia']['tmp_name'];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($temporario);

            $tiposPermitidos = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($tiposPermitidos[$mime]) || getimagesize($temporario) === false) {
                $erros[] = 'A fotografia deve estar no formato JPG, PNG ou WEBP.';
            } else {
                $novaFotografia = bin2hex(random_bytes(16)) . '.' . $tiposPermitidos[$mime];
            }
        }
    }

    if (!$erros) {
        try {
            $pdo->beginTransaction();

            if ($novaFotografia !== null) {
                $pasta = __DIR__ . '/../../imagens/alunos/';

                if (!is_dir($pasta) && !mkdir($pasta, 0755, true)) {
                    throw new RuntimeException('Não foi possível preparar a pasta das fotografias.');
                }

                if (!is_writable($pasta)) {
                    throw new RuntimeException('A pasta das fotografias não permite gravação.');
                }

                $destino = $pasta . $novaFotografia;

                if (!move_uploaded_file($temporario, $destino)) {
                    throw new RuntimeException('Não foi possível guardar a fotografia.');
                }
            }

            if ($novaFotografia !== null) {
                $stmtUpdate = $pdo->prepare("
                    UPDATE alunos SET
                        nome_completo = ?,
                        data_nascimento = ?,
                        genero = ?,
                        classe = ?,
                        ano_letivo = ?,
                        nome_encarregado = ?,
                        telefone_encarregado = ?,
                        email_encarregado = ?,
                        endereco = ?,
                        estado = ?,
                        fotografia = ?
                    WHERE id = ?
                ");

                $stmtUpdate->execute([
                    $nome,
                    $dataNascimento,
                    $genero,
                    $classe,
                    $anoLetivo,
                    $encarregado,
                    $telefone,
                    $email !== '' ? $email : null,
                    $endereco,
                    $estado,
                    $novaFotografia,
                    $id
                ]);
            } else {
                $stmtUpdate = $pdo->prepare("
                    UPDATE alunos SET
                        nome_completo = ?,
                        data_nascimento = ?,
                        genero = ?,
                        classe = ?,
                        ano_letivo = ?,
                        nome_encarregado = ?,
                        telefone_encarregado = ?,
                        email_encarregado = ?,
                        endereco = ?,
                        estado = ?
                    WHERE id = ?
                ");

                $stmtUpdate->execute([
                    $nome,
                    $dataNascimento,
                    $genero,
                    $classe,
                    $anoLetivo,
                    $encarregado,
                    $telefone,
                    $email !== '' ? $email : null,
                    $endereco,
                    $estado,
                    $id
                ]);
            }

            $pdo->commit();

            unset($_SESSION['csrf_editar_aluno']);

            $_SESSION['sucesso_editar_aluno'] = 'Os dados do aluno foram actualizados com sucesso.';

            header('Location: ver.php?id=' . $id);
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if (isset($destino) && is_file($destino)) {
                unlink($destino);
            }

            error_log('Erro ao actualizar aluno: ' . $e->getMessage());
            $erros[] = 'Não foi possível actualizar os dados. Verifique as informações e tente novamente.';
        }
    }

    // Manter os dados preenchidos em caso de erro
    $aluno = array_merge($aluno, [
        'nome_completo' => $nome,
        'data_nascimento' => $dataNascimento,
        'genero' => $genero,
        'classe' => $classe,
        'ano_letivo' => $anoLetivo,
        'nome_encarregado' => $encarregado,
        'telefone_encarregado' => $telefone,
        'email_encarregado' => $email,
        'endereco' => $endereco,
        'estado' => $estado
    ]);
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Editar Aluno | Escola Nova Geração</title>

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
            z-index: 10;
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
            max-width: 1100px;
            margin: auto;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading h1 {
            font-family: Manrope, sans-serif;
            font-size: 25px;
            color: var(--verde-escuro);
            margin-bottom: 7px;
        }

        .heading p {
            color: var(--cinza);
            font-size: 13px;
        }

        .back {
            display: inline-block;
            color: var(--verde);
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 18px;
        }

        .form-card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 13px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(23,77,58,.05);
        }

        .form-section {
            padding: 25px;
            border-bottom: 1px solid var(--borda);
        }

        .form-section h2 {
            font-family: Manrope, sans-serif;
            font-size: 15px;
            color: var(--verde-escuro);
            margin-bottom: 5px;
        }

        .form-section > p {
            color: var(--cinza);
            font-size: 11px;
            margin-bottom: 22px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 19px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .field.full {
            grid-column: 1 / -1;
        }

        label {
            font-size: 12px;
            font-weight: 700;
            color: var(--texto);
        }

        input,
        select,
        textarea {
            width: 100%;
            min-height: 44px;
            border: 1px solid var(--borda);
            border-radius: 7px;
            padding: 11px 13px;
            font-family: inherit;
            font-size: 12px;
            color: var(--texto);
            outline: none;
            background: white;
        }

        textarea {
            min-height: 90px;
            resize: vertical;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: var(--verde);
            box-shadow: 0 0 0 3px rgba(23,77,58,.07);
        }

        .help {
            color: var(--cinza);
            font-size: 10px;
        }

        .photo-preview {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-bottom: 17px;
        }

        .photo-preview img,
        .photo-placeholder {
            width: 85px;
            height: 85px;
            border-radius: 50%;
            object-fit: cover;
            background: #E8F0EA;
            color: var(--verde);
            display: grid;
            place-items: center;
            font-size: 27px;
            font-weight: 800;
        }

        .photo-placeholder {
            display: flex;
        }

        .errors {
            background: #FFF0EF;
            border: 1px solid #F2CFCA;
            color: #A52D27;
            padding: 15px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 12px;
        }

        .errors ul {
            padding-left: 18px;
            margin-top: 7px;
        }

        .form-actions {
            padding: 20px 25px;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            background: #FAFBFA;
        }

        .btn {
            border: 0;
            border-radius: 7px;
            padding: 12px 20px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-primary {
            background: var(--verde);
            color: white;
        }

        .btn-primary:hover {
            background: var(--verde-escuro);
        }

        .btn-cancel {
            background: white;
            border: 1px solid var(--borda);
            color: var(--texto);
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

            .form-grid {
                grid-template-columns: 1fr;
            }

            .field.full {
                grid-column: auto;
            }

            .form-section {
                padding: 19px;
            }

            .form-actions {
                padding: 16px;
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
        <a href="index.php" class="active"><span class="menu-icon">♙</span><span>Alunos</span></a>
        <a href="../noticias/index.php"><span class="menu-icon">▧</span><span>Notícias</span></a>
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
        <small>Painel administrativo / Alunos / Editar</small>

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

        <a href="ver.php?id=<?= (int)$id ?>" class="back">← Voltar à ficha do aluno</a>

        <div class="heading">
            <h1>Editar dados do aluno</h1>
            <p>Actualize as informações e guarde as alterações.</p>
        </div>

        <?php if ($erros): ?>
            <div class="errors">
                <strong>Não foi possível guardar as alterações:</strong>
                <ul>
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="form-card">

            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_editar_aluno']) ?>">

            <div class="form-section">
                <h2>Dados pessoais</h2>
                <p>Informações de identificação do aluno.</p>

                <div class="form-grid">

                    <div class="field full">
                        <label>Nome completo *</label>
                        <input type="text" name="nome_completo" required maxlength="150" value="<?= e($aluno['nome_completo']) ?>">
                    </div>

                    <div class="field">
                        <label>Data de nascimento *</label>
                        <input type="date" name="data_nascimento" required value="<?= e($aluno['data_nascimento']) ?>" max="<?= date('Y-m-d') ?>">
                    </div>

                    <div class="field">
                        <label>Género *</label>
                        <select name="genero" required>
                            <option value="">Seleccione</option>
                            <option value="Masculino" <?= $aluno['genero'] === 'Masculino' ? 'selected' : '' ?>>Masculino</option>
                            <option value="Feminino" <?= $aluno['genero'] === 'Feminino' ? 'selected' : '' ?>>Feminino</option>
                        </select>
                    </div>

                    <div class="field full">
                        <label>Morada *</label>
                        <textarea name="endereco" required><?= e($aluno['endereco']) ?></textarea>
                    </div>

                </div>
            </div>

            <div class="form-section">
                <h2>Dados escolares</h2>
                <p>Actualize a classe, o ano lectivo e a situação escolar.</p>

                <div class="form-grid">

                    <div class="field">
                        <label>Classe *</label>
                        <select name="classe" required>
                            <option value="">Seleccione a classe</option>
                            <?php foreach ($classes as $classe): ?>
                                <option value="<?= e($classe) ?>" <?= $aluno['classe'] === $classe ? 'selected' : '' ?>>
                                    <?= e($classe) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Ano lectivo *</label>
                        <input type="text" name="ano_letivo" maxlength="20" required value="<?= e($aluno['ano_letivo']) ?>" placeholder="Ex.: 2026/2027">
                    </div>

                    <div class="field">
                        <label>Estado do aluno *</label>
                        <select name="estado" required>
                            <?php foreach ($estados as $estado): ?>
                                <option value="<?= e($estado) ?>" <?= $aluno['estado'] === $estado ? 'selected' : '' ?>>
                                    <?= e($estado) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Número de processo</label>
                        <input type="text" value="<?= e($aluno['numero_processo']) ?>" disabled>
                        <span class="help">O número de processo não pode ser alterado.</span>
                    </div>

                </div>
            </div>

            <div class="form-section">
                <h2>Encarregado de educação</h2>
                <p>Informações de contacto do responsável pelo aluno.</p>

                <div class="form-grid">

                    <div class="field full">
                        <label>Nome do encarregado *</label>
                        <input type="text" name="nome_encarregado" required maxlength="150" value="<?= e($aluno['nome_encarregado']) ?>">
                    </div>

                    <div class="field">
                        <label>Telefone *</label>
                        <input type="text" name="telefone_encarregado" required maxlength="30" value="<?= e($aluno['telefone_encarregado']) ?>">
                    </div>

                    <div class="field">
                        <label>Email</label>
                        <input type="email" name="email_encarregado" maxlength="150" value="<?= e($aluno['email_encarregado']) ?>">
                    </div>

                </div>
            </div>

            <div class="form-section">
                <h2>Fotografia do aluno</h2>
                <p>Carregue uma fotografia actualizada, se necessário.</p>

                <div class="photo-preview">

                    <?php if (!empty($aluno['fotografia'])): ?>
                        <img
                            src="../../imagens/alunos/<?= e(basename($aluno['fotografia'])) ?>"
                            alt="Fotografia actual"
                        >
                    <?php else: ?>
                        <div class="photo-placeholder">
                            <?= e(mb_strtoupper(mb_substr($aluno['nome_completo'], 0, 1, 'UTF-8'))) ?>
                        </div>
                    <?php endif; ?>

                    <div>
                        <strong style="font-size:12px;">Fotografia actual</strong>
                        <p class="help">Pode manter a actual ou carregar uma nova.</p>
                    </div>

                </div>

                <div class="field">
                    <label>Nova fotografia</label>
                    <input type="file" name="fotografia" accept="image/jpeg,image/png,image/webp">
                    <span class="help">Formatos permitidos: JPG, PNG e WEBP. Tamanho máximo: 2 MB.</span>
                </div>

            </div>

            <div class="form-actions">
                <a href="ver.php?id=<?= (int)$id ?>" class="btn btn-cancel">Cancelar</a>
                <button type="submit" class="btn btn-primary">Guardar alterações</button>
            </div>

        </form>

    </section>

</main>

</body>
</html>
