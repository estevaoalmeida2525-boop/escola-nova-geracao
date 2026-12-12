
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

$erros = [];

$alunoId = '';
$media = '';
$anoLetivo = '2026/2027';
$descricao = '';
$estado = 'Publicado';

// Buscar alunos activos
$stmtAlunos = $pdo->query("
    SELECT id, nome_completo, numero_processo, classe
    FROM alunos
    WHERE estado = 'Ativo'
    ORDER BY nome_completo ASC
");

$alunos = $stmtAlunos->fetchAll();

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_melhores_alunos'], $token)
    ) {
        $erros[] = 'A sessão do formulário expirou. Actualize a página e tente novamente.';
    }

    $alunoId = filter_var(
        $_POST['aluno_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $mediaInformada = trim($_POST['media'] ?? '');
    $media = str_replace(',', '.', $mediaInformada);

    $anoLetivo = trim($_POST['ano_letivo'] ?? '');
    $descricao = trim($_POST['descricao'] ?? '');
    $estado = $_POST['estado'] ?? 'Publicado';

    // Validar aluno
    if (!$alunoId || $alunoId < 1) {
        $erros[] = 'Seleccione um aluno válido.';
    } else {
        $stmt = $pdo->prepare("
            SELECT id
            FROM alunos
            WHERE id = ? AND estado = 'Ativo'
            LIMIT 1
        ");

        $stmt->execute([$alunoId]);

        if (!$stmt->fetch()) {
            $erros[] = 'O aluno seleccionado não existe ou não está activo.';
        }
    }

    // Validar média
    if (
        $media === '' ||
        !is_numeric($media) ||
        (float) $media < 0 ||
        (float) $media > 20
    ) {
        $erros[] = 'Informe uma média válida entre 0 e 20 valores.';
    }

    // Validar ano lectivo
    if (!preg_match('/^\d{4}\/\d{4}$/', $anoLetivo)) {
        $erros[] = 'Informe o ano lectivo no formato 2026/2027.';
    } else {
        $partesAno = explode('/', $anoLetivo);

        if ((int) $partesAno[1] !== (int) $partesAno[0] + 1) {
            $erros[] = 'O ano lectivo deve apresentar dois anos consecutivos.';
        }
    }

    // Validar descrição
    if (mb_strlen($descricao) > 1000) {
        $erros[] = 'A mensagem de reconhecimento não pode ultrapassar 1000 caracteres.';
    }

    // Validar estado conforme a base de dados
    if (!in_array($estado, ['Publicado', 'Oculto'], true)) {
        $erros[] = 'O estado seleccionado não é válido.';
    }

    if (empty($erros)) {

        try {

            // Verificar duplicação
            $stmt = $pdo->prepare("
                SELECT id
                FROM melhores_alunos
                WHERE aluno_id = ? AND ano_letivo = ?
                LIMIT 1
            ");

            $stmt->execute([$alunoId, $anoLetivo]);

            if ($stmt->fetch()) {

                $erros[] = 'Este aluno já foi destacado neste ano lectivo.';

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO melhores_alunos
                    (
                        aluno_id,
                        media,
                        ano_letivo,
                        descricao,
                        estado
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $alunoId,
                    $media,
                    $anoLetivo,
                    $descricao !== '' ? $descricao : null,
                    $estado
                ]);

                $_SESSION['sucesso_melhores_alunos'] =
                    'Aluno destacado com sucesso!';

                header('Location: index.php');
                exit;
            }

        } catch (PDOException $e) {

            error_log('Erro ao cadastrar melhor aluno: ' . $e->getMessage());

            if ($e->getCode() === '23000') {
                $erros[] = 'Este aluno já possui um registo para este ano lectivo.';
            } else {
                $erros[] = 'Não foi possível cadastrar o aluno. Tente novamente.';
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

    <title>Destacar Aluno | Escola Nova Geração</title>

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
            max-width: 1150px;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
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
            min-height: 130px;
        }

        .help {
            color: #8A968F;
            font-size: 11px;
            margin-top: 7px;
        }

        .student-preview {
            background: #F2F7F3;
            border: 1px solid #DCE9DF;
            border-radius: 11px;
            padding: 17px;
            margin-top: 12px;
            display: none;
        }

        .student-preview strong {
            color: #174D3A;
            font-size: 13px;
        }

        .student-preview p {
            color: #77857C;
            font-size: 11px;
            margin-top: 5px;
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

        .info-box {
            background: #F1F6F2;
            border-left: 4px solid #28664D;
            padding: 16px;
            border-radius: 8px;
            margin-top: 15px;
            font-size: 12px;
            color: #526057;
            line-height: 1.7;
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
                <h1>Destacar aluno</h1>
                <p>Adicione um aluno à lista dos melhores desempenhos académicos.</p>
            </div>

            <a href="index.php" class="back-link">
                ← Voltar à lista
            </a>

        </div>

        <?php if (!empty($erros)): ?>

            <div class="alert alert-error">

                <?php foreach ($erros as $erro): ?>
                    <div>• <?= htmlspecialchars($erro) ?></div>
                <?php endforeach; ?>

            </div>

        <?php endif; ?>

        <form method="POST" class="form-card">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_melhores_alunos']) ?>"
            >

            <h3 class="section-title">
                Identificação do aluno
            </h3>

            <div class="form-grid">

                <div class="field full">

                    <label for="aluno_id">Seleccionar aluno *</label>

                    <select name="aluno_id" id="aluno_id" required>

                        <option value="">Escolha um aluno</option>

                        <?php foreach ($alunos as $aluno): ?>

                            <option
                                value="<?= (int) $aluno['id'] ?>"
                                data-nome="<?= htmlspecialchars($aluno['nome_completo'], ENT_QUOTES, 'UTF-8') ?>"
                                data-processo="<?= htmlspecialchars($aluno['numero_processo'], ENT_QUOTES, 'UTF-8') ?>"
                                data-classe="<?= htmlspecialchars($aluno['classe'], ENT_QUOTES, 'UTF-8') ?>"
                                <?= (string) $alunoId === (string) $aluno['id'] ? 'selected' : '' ?>
                            >
                                <?= htmlspecialchars($aluno['nome_completo']) ?>
                                — <?= htmlspecialchars($aluno['classe']) ?>
                                (<?= htmlspecialchars($aluno['numero_processo']) ?>)
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <?php if (empty($alunos)): ?>
                        <p class="help">
                            Não existem alunos activos cadastrados.
                            Primeiro, cadastre ou active um aluno.
                        </p>
                    <?php else: ?>
                        <p class="help">
                            Seleccione um aluno já registado no sistema.
                        </p>
                    <?php endif; ?>

                    <div class="student-preview" id="studentPreview">
                        <strong id="previewNome"></strong>
                        <p id="previewDetalhes"></p>
                    </div>

                </div>

            </div>

            <h3 class="section-title" style="margin-top:15px">
                Desempenho académico
            </h3>

            <div class="form-grid">

                <div class="field">

                    <label for="media">Média final *</label>

                    <input
                        type="number"
                        name="media"
                        id="media"
                        min="0"
                        max="20"
                        step="0.01"
                        placeholder="Ex.: 18.50"
                        value="<?= htmlspecialchars($media) ?>"
                        required
                    >

                    <p class="help">
                        Informe a média do aluno numa escala de 0 a 20 valores.
                    </p>

                </div>

                <div class="field">

                    <label for="ano_letivo">Ano lectivo *</label>

                    <input
                        type="text"
                        name="ano_letivo"
                        id="ano_letivo"
                        placeholder="2026/2027"
                        pattern="\d{4}/\d{4}"
                        value="<?= htmlspecialchars($anoLetivo) ?>"
                        required
                    >

                    <p class="help">
                        Exemplo: 2026/2027.
                    </p>

                </div>

                <div class="field full">

                    <label for="descricao">
                        Mensagem de reconhecimento
                    </label>

                    <textarea
                        name="descricao"
                        id="descricao"
                        maxlength="1000"
                        placeholder="Escreva uma mensagem de reconhecimento pelo desempenho do aluno..."
                    ><?= htmlspecialchars($descricao) ?></textarea>

                    <p class="help">
                        Campo opcional. Máximo de 1000 caracteres.
                    </p>

                </div>

            </div>

            <h3 class="section-title" style="margin-top:15px">
                Estado do destaque
            </h3>

            <div class="field">

                <label for="estado">Estado *</label>

                <select name="estado" id="estado" required>

                    <option value="Publicado" <?= $estado === 'Publicado' ? 'selected' : '' ?>>
                        Publicado
                    </option>

                    <option value="Oculto" <?= $estado === 'Oculto' ? 'selected' : '' ?>>
                        Oculto
                    </option>

                </select>

                <p class="help">
                    Um destaque publicado será apresentado na página pública dos melhores alunos.
                    Um destaque oculto ficará escondido do público.
                </p>

            </div>

            <div class="info-box">
                <strong>Importante:</strong>
                Cada aluno poderá ter apenas um registo de destaque por ano lectivo.
                O sistema verifica automaticamente se já existe um registo.
            </div>

            <div class="form-actions">

                <a href="index.php" class="btn btn-cancel">
                    Cancelar
                </a>

                <button
                    type="submit"
                    class="btn btn-save"
                    <?= empty($alunos) ? 'disabled' : '' ?>
                >
                    Guardar destaque
                </button>

            </div>

        </form>

    </section>

</main>

<script>

    const selectAluno = document.getElementById('aluno_id');

    const studentPreview = document.getElementById('studentPreview');
    const previewNome = document.getElementById('previewNome');
    const previewDetalhes = document.getElementById('previewDetalhes');

    function actualizarAluno() {

        const opcao = selectAluno.options[selectAluno.selectedIndex];

        if (!opcao || !opcao.value) {
            studentPreview.style.display = 'none';
            return;
        }

        previewNome.textContent = opcao.dataset.nome;

        previewDetalhes.textContent =
            'Processo: ' + opcao.dataset.processo +
            ' | Classe: ' + opcao.dataset.classe;

        studentPreview.style.display = 'block';
    }

    selectAluno.addEventListener('change', actualizarAluno);

    actualizarAluno();

</script>

</body>
</html>
