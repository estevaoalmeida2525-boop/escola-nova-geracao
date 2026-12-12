
<?php
session_start();

require_once __DIR__ . '/../../config/conexao.php';

// Verificar autenticação
if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// Confirmar administrador
$stmt = $pdo->prepare("
    SELECT id, nome, email, nivel
    FROM administradores
    WHERE id = ? AND estado = 'Ativo'
    LIMIT 1
");

$stmt->execute([$_SESSION['admin_id']]);
$admin = $stmt->fetch();

if (!$admin) {
    session_destroy();
    header('Location: ../login.php');
    exit;
}

// Identificar matrícula
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: index.php');
    exit;
}

// Token de segurança
if (empty($_SESSION['csrf_matriculas'])) {
    $_SESSION['csrf_matriculas'] = bin2hex(random_bytes(32));
}

$mensagem = $_SESSION['mensagem_matricula'] ?? '';
$tipoMensagem = $_SESSION['tipo_mensagem_matricula'] ?? '';

unset(
    $_SESSION['mensagem_matricula'],
    $_SESSION['tipo_mensagem_matricula']
);

// Processar aprovação ou rejeição
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $acao = $_POST['acao'] ?? '';

    if (!hash_equals($_SESSION['csrf_matriculas'], $token)) {

        $_SESSION['mensagem_matricula'] = 'Pedido inválido. Actualize a página e tente novamente.';
        $_SESSION['tipo_mensagem_matricula'] = 'erro';

    } elseif (!in_array($acao, ['aprovar', 'rejeitar'], true)) {

        $_SESSION['mensagem_matricula'] = 'Acção inválida.';
        $_SESSION['tipo_mensagem_matricula'] = 'erro';

    } else {

        try {

            $pdo->beginTransaction();

            // Bloquear matrícula durante o processamento
            $stmt = $pdo->prepare("
                SELECT *
                FROM matriculas
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$id]);
            $matricula = $stmt->fetch();

            if (!$matricula) {
                throw new Exception('Matrícula não encontrada.');
            }

            if ($matricula['estado'] !== 'Pendente') {
                throw new Exception('Esta matrícula já foi processada.');
            }

            if ($acao === 'aprovar') {

                // Gerar número de processo único
                $numeroProcesso = 'NG-' .
                    date('Y') . '-' .
                    str_pad($matricula['id'], 6, '0', STR_PAD_LEFT);

                // Criar aluno
                $stmt = $pdo->prepare("
                    INSERT INTO alunos (
                        numero_processo,
                        nome_completo,
                        data_nascimento,
                        genero,
                        classe,
                        ano_letivo,
                        nome_encarregado,
                        telefone_encarregado,
                        email_encarregado,
                        endereco,
                        estado
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Ativo'
                    )
                ");

                $stmt->execute([
                    $numeroProcesso,
                    $matricula['nome_aluno'],
                    $matricula['data_nascimento'],
                    $matricula['genero'],
                    $matricula['classe_pretendida'],
                    $matricula['ano_letivo'],
                    $matricula['nome_encarregado'],
                    $matricula['telefone'],
                    $matricula['email'] ?: null,
                    $matricula['endereco']
                ]);

                $alunoId = $pdo->lastInsertId();

                // Actualizar matrícula
                $stmt = $pdo->prepare("
                    UPDATE matriculas
                    SET estado = 'Aprovada',
                        aluno_id = ?
                    WHERE id = ?
                      AND estado = 'Pendente'
                ");

                $stmt->execute([$alunoId, $id]);

                if ($stmt->rowCount() !== 1) {
                    throw new Exception('Não foi possível actualizar a matrícula.');
                }

                $pdo->commit();

                $_SESSION['mensagem_matricula'] =
                    'Matrícula aprovada! O aluno foi registado com o processo ' .
                    $numeroProcesso . '.';

                $_SESSION['tipo_mensagem_matricula'] = 'sucesso';

            } else {

                // Rejeitar candidatura
                $stmt = $pdo->prepare("
                    UPDATE matriculas
                    SET estado = 'Rejeitada'
                    WHERE id = ?
                      AND estado = 'Pendente'
                ");

                $stmt->execute([$id]);

                if ($stmt->rowCount() !== 1) {
                    throw new Exception('Não foi possível rejeitar a matrícula.');
                }

                $pdo->commit();

                $_SESSION['mensagem_matricula'] =
                    'A candidatura foi rejeitada com sucesso.';

                $_SESSION['tipo_mensagem_matricula'] = 'sucesso';
            }

        } catch (Throwable $erro) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Erro ao processar matrícula: ' . $erro->getMessage());

            $_SESSION['mensagem_matricula'] =
                $erro instanceof Exception
                    ? $erro->getMessage()
                    : 'Ocorreu um erro ao processar a candidatura.';

            $_SESSION['tipo_mensagem_matricula'] = 'erro';
        }
    }

    header('Location: ver.php?id=' . $id);
    exit;
}

// Buscar matrícula
$stmt = $pdo->prepare("
    SELECT m.*, a.numero_processo
    FROM matriculas m
    LEFT JOIN alunos a ON a.id = m.aluno_id
    WHERE m.id = ?
    LIMIT 1
");

$stmt->execute([$id]);
$matricula = $stmt->fetch();

if (!$matricula) {
    header('Location: index.php');
    exit;
}

function e($valor) {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function estadoClasse($estado) {
    switch ($estado) {
        case 'Pendente':
            return 'pendente';
        case 'Aprovada':
            return 'aprovada';
        case 'Rejeitada':
            return 'rejeitada';
        default:
            return 'outro';
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Detalhes da Matrícula | Escola Nova Geração</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --verde: #174D3A;
            --verde-escuro: #103B2C;
            --verde-claro: #28664D;
            --dourado: #D9A441;
            --fundo: #F5F7F6;
            --cinza: #829087;
            --borda: #E8EEEA;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--fundo);
            color: #26352E;
        }

        a {
            text-decoration: none;
        }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            background: var(--verde-escuro);
            color: white;
            padding: 25px 17px;
            z-index: 1000;
            display: flex;
            flex-direction: column;
            transition: .3s;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 5px 10px 30px;
            border-bottom: 1px solid #ffffff18;
        }

        .logo-icon {
            width: 43px;
            height: 43px;
            border-radius: 12px;
            background: var(--dourado);
            color: var(--verde-escuro);
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: 'Manrope', sans-serif;
            font-weight: 800;
        }

        .logo-text strong {
            display: block;
            font-family: 'Manrope', sans-serif;
            font-size: 13px;
        }

        .logo-text small {
            display: block;
            font-size: 10px;
            color: #b6c9bf;
            margin-top: 4px;
        }

        .menu-titulo {
            color: #8fa99b;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.2px;
            padding: 28px 12px 12px;
        }

        .menu {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 13px;
            color: #c5d4cc;
            padding: 12px 13px;
            border-radius: 9px;
            font-size: 13px;
            transition: .2s;
        }

        .menu a:hover,
        .menu a.ativo {
            background: #ffffff17;
            color: white;
        }

        .menu a.ativo {
            border-left: 3px solid var(--dourado);
            padding-left: 10px;
        }

        .menu-icone {
            width: 20px;
            text-align: center;
            font-size: 17px;
        }

        .sidebar-rodape {
            margin-top: auto;
            padding: 17px 10px 5px;
            border-top: 1px solid #ffffff18;
        }

        .admin-info {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .admin-avatar {
            width: 38px;
            height: 38px;
            background: #28664D;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-weight: 800;
        }

        .admin-info strong {
            display: block;
            font-size: 12px;
        }

        .admin-info small {
            display: block;
            font-size: 10px;
            color: #a9beb3;
            margin-top: 3px;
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
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .topbar-esquerda {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .topbar h2 {
            font-family: 'Manrope', sans-serif;
            font-size: 17px;
            color: var(--verde);
        }

        .topbar small {
            color: var(--cinza);
            font-size: 12px;
        }

        .topbar-direita {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .data-hora {
            text-align: right;
        }

        .data-hora strong {
            display: block;
            color: var(--verde);
            font-size: 12px;
        }

        .data-hora span {
            color: var(--cinza);
            font-size: 11px;
        }

        .top-avatar {
            width: 39px;
            height: 39px;
            border-radius: 50%;
            background: var(--verde);
            color: white;
            display: flex;
            justify-content: center;
            align-items: center;
            font-weight: 800;
        }

        .menu-mobile {
            display: none;
            border: none;
            background: none;
            font-size: 24px;
            color: var(--verde);
            cursor: pointer;
        }

        .conteudo {
            padding: 32px 35px;
            max-width: 1600px;
            margin: auto;
        }

        .breadcrumb {
            color: var(--cinza);
            font-size: 11px;
            margin-bottom: 8px;
        }

        .breadcrumb span {
            color: var(--verde);
            font-weight: 700;
        }

        .pagina-cabecalho {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .pagina-cabecalho h1 {
            font-family: 'Manrope', sans-serif;
            font-size: 25px;
            color: var(--verde);
        }

        .pagina-cabecalho p {
            color: var(--cinza);
            font-size: 13px;
            margin-top: 6px;
        }

        .btn-voltar {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: white;
            color: var(--verde);
            border: 1px solid var(--borda);
            border-radius: 8px;
            padding: 11px 15px;
            font-size: 12px;
            font-weight: 700;
        }

        .alerta {
            padding: 15px 18px;
            border-radius: 9px;
            margin-bottom: 22px;
            font-size: 13px;
            font-weight: 600;
        }

        .alerta.sucesso {
            background: #e3f5eb;
            color: #23865b;
            border: 1px solid #c6e9d4;
        }

        .alerta.erro {
            background: #fdeaea;
            color: #bb4848;
            border: 1px solid #f3cece;
        }

        .estado-geral {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
            background: white;
            padding: 20px 23px;
            border: 1px solid var(--borda);
            border-radius: 12px;
            margin-bottom: 22px;
        }

        .estado-geral strong {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 14px;
        }

        .estado {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 800;
        }

        .estado::before {
            content: "";
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .estado.pendente {
            background: #fff4df;
            color: #b17b20;
        }

        .estado.aprovada {
            background: #e3f5eb;
            color: #23865b;
        }

        .estado.rejeitada {
            background: #fdeaea;
            color: #bb4848;
        }

        .estado.outro {
            background: #edf0ee;
            color: #68756d;
        }

        .grelha {
            display: grid;
            grid-template-columns: 1.5fr 1fr;
            gap: 20px;
            align-items: start;
        }

        .coluna {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .card {
            background: white;
            border: 1px solid var(--borda);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 15px #174d3a06;
        }

        .card-titulo {
            padding: 19px 22px;
            border-bottom: 1px solid var(--borda);
        }

        .card-titulo h2 {
            font-family: 'Manrope', sans-serif;
            font-size: 15px;
            color: var(--verde);
        }

        .card-titulo p {
            font-size: 11px;
            color: var(--cinza);
            margin-top: 5px;
        }

        .card-conteudo {
            padding: 22px;
        }

        .campo {
            margin-bottom: 21px;
        }

        .campo:last-child {
            margin-bottom: 0;
        }

        .campo label {
            display: block;
            color: #929e96;
            text-transform: uppercase;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: .6px;
            margin-bottom: 6px;
        }

        .campo p {
            color: #34483b;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .duas-colunas {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .observacoes {
            background: #f8faf8;
            border-radius: 8px;
            padding: 15px;
            color: #56645b;
            font-size: 12px;
            line-height: 1.7;
        }

        .processo {
            background: #edf4ef;
            border: 1px solid #dcebe0;
            padding: 16px;
            border-radius: 9px;
            margin-bottom: 20px;
        }

        .processo small {
            display: block;
            color: #829087;
            font-size: 10px;
            margin-bottom: 6px;
        }

        .processo strong {
            color: var(--verde);
            font-family: 'Manrope', sans-serif;
            font-size: 17px;
        }

        .acoes {
            display: flex;
            flex-direction: column;
            gap: 11px;
        }

        .btn-acao {
            border: none;
            border-radius: 8px;
            padding: 13px;
            width: 100%;
            font-family: inherit;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s;
        }

        .btn-aprovar {
            background: var(--verde);
            color: white;
        }

        .btn-aprovar:hover {
            background: var(--verde-claro);
        }

        .btn-rejeitar {
            background: #fff0f0;
            color: #bd4949;
            border: 1px solid #f3dada;
        }

        .btn-rejeitar:hover {
            background: #fde4e4;
        }

        .aviso {
            background: #fff8e9;
            border: 1px solid #f3e6c7;
            color: #92702c;
            padding: 13px;
            border-radius: 8px;
            font-size: 11px;
            line-height: 1.6;
            margin-bottom: 18px;
        }

        .overlay {
            display: none;
        }

        @media (max-width: 1100px) {
            .grelha {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 800px) {
            .sidebar {
                left: -270px;
            }

            .sidebar.aberto {
                left: 0;
            }

            .main {
                margin-left: 0;
            }

            .menu-mobile {
                display: block;
            }

            .overlay.ativo {
                display: block;
                position: fixed;
                inset: 0;
                background: #00000065;
                z-index: 900;
            }
        }

        @media (max-width: 600px) {
            .topbar {
                height: 66px;
                padding: 0 15px;
            }

            .topbar h2 {
                font-size: 14px;
            }

            .data-hora {
                display: none;
            }

            .conteudo {
                padding: 23px 14px;
            }

            .pagina-cabecalho h1 {
                font-size: 21px;
            }

            .card-conteudo {
                padding: 17px;
            }

            .card-titulo {
                padding: 17px;
            }

            .duas-colunas {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }

    </style>

</head>

<body>

<!-- MENU LATERAL -->

<aside class="sidebar" id="sidebar">

    <div class="logo">
        <div class="logo-icon">NG</div>

        <div class="logo-text">
            <strong>ESCOLA NOVA GERAÇÃO</strong>
            <small>Painel administrativo</small>
        </div>
    </div>

    <div class="menu-titulo">Menu principal</div>

    <nav class="menu">

        <a href="../dashboard.php">
            <span class="menu-icone">▦</span>
            Dashboard
        </a>

        <a href="index.php" class="ativo">
            <span class="menu-icone">▤</span>
            Matrículas
        </a>

        <a href="../alunos/index.php">
            <span class="menu-icone">♙</span>
            Alunos
        </a>

        <a href="../noticias/index.php">
            <span class="menu-icone">▧</span>
            Notícias
        </a>

        <a href="../melhores-alunos/index.php">
            <span class="menu-icone">★</span>
            Melhores alunos
        </a>

        <a href="../eventos/index.php">
            <span class="menu-icone">▦</span>
            Eventos
        </a>

        <a href="../mensagens/index.php">
            <span class="menu-icone">✉</span>
            Mensagens
        </a>

    </nav>

    <div class="menu-titulo">Conta</div>

    <nav class="menu">
        <a href="../logout.php">
            <span class="menu-icone">⇥</span>
            Terminar sessão
        </a>
    </nav>

    <div class="sidebar-rodape">

        <div class="admin-info">

            <div class="admin-avatar">
                <?= e(strtoupper(substr($admin['nome'], 0, 1))) ?>
            </div>

            <div>
                <strong><?= e($admin['nome']) ?></strong>
                <small><?= e($admin['nivel']) ?></small>
            </div>

        </div>

    </div>

</aside>

<div class="overlay" id="overlay" onclick="fecharMenu()"></div>

<!-- ÁREA PRINCIPAL -->

<div class="main">

    <header class="topbar">

        <div class="topbar-esquerda">

            <button class="menu-mobile" onclick="abrirMenu()">☰</button>

            <div>
                <h2>Detalhes da Matrícula</h2>
                <small>Escola Nova Geração</small>
            </div>

        </div>

        <div class="topbar-direita">

            <div class="data-hora">
                <strong id="hora">--:--:--</strong>
                <span id="data">A carregar data...</span>
            </div>

            <div class="top-avatar">
                <?= e(strtoupper(substr($admin['nome'], 0, 1))) ?>
            </div>

        </div>

    </header>

    <main class="conteudo">

        <section class="pagina-cabecalho">

            <div>

                <div class="breadcrumb">
                    Administração / Matrículas / <span>Detalhes</span>
                </div>

                <h1>Detalhes da candidatura</h1>

                <p>
                    Consulte as informações e tome uma decisão sobre esta matrícula.
                </p>

            </div>

            <a href="index.php" class="btn-voltar">
                ← Voltar às matrículas
            </a>

        </section>

        <?php if ($mensagem !== ''): ?>

            <div class="alerta <?= e($tipoMensagem) ?>">
                <?= e($mensagem) ?>
            </div>

        <?php endif; ?>

        <section class="estado-geral">

            <strong>
                Candidatura #<?= (int) $matricula['id'] ?>
            </strong>

            <span class="estado <?= estadoClasse($matricula['estado']) ?>">
                <?= e($matricula['estado']) ?>
            </span>

        </section>

        <section class="grelha">

            <!-- COLUNA ESQUERDA -->

            <div class="coluna">

                <div class="card">

                    <div class="card-titulo">
                        <h2>Informações do aluno</h2>
                        <p>Dados pessoais apresentados na candidatura.</p>
                    </div>

                    <div class="card-conteudo">

                        <div class="campo">
                            <label>Nome completo</label>
                            <p><?= e($matricula['nome_aluno']) ?></p>
                        </div>

                        <div class="duas-colunas">

                            <div class="campo">
                                <label>Data de nascimento</label>
                                <p>
                                    <?= !empty($matricula['data_nascimento'])
                                        ? date('d/m/Y', strtotime($matricula['data_nascimento']))
                                        : '—' ?>
                                </p>
                            </div>

                            <div class="campo">
                                <label>Género</label>
                                <p><?= e($matricula['genero']) ?></p>
                            </div>

                            <div class="campo">
                                <label>Classe pretendida</label>
                                <p><?= e($matricula['classe_pretendida']) ?></p>
                            </div>

                            <div class="campo">
                                <label>Ano lectivo</label>
                                <p><?= e($matricula['ano_letivo']) ?></p>
                            </div>

                        </div>

                    </div>

                </div>

                <div class="card">

                    <div class="card-titulo">
                        <h2>Informações do encarregado</h2>
                        <p>Dados de contacto e identificação do responsável.</p>
                    </div>

                    <div class="card-conteudo">

                        <div class="campo">
                            <label>Nome do encarregado</label>
                            <p><?= e($matricula['nome_encarregado']) ?></p>
                        </div>

                        <div class="duas-colunas">

                            <div class="campo">
                                <label>Parentesco</label>
                                <p><?= e($matricula['parentesco']) ?></p>
                            </div>

                            <div class="campo">
                                <label>Telefone</label>
                                <p><?= e($matricula['telefone']) ?></p>
                            </div>

                            <div class="campo">
                                <label>Email</label>
                                <p><?= e($matricula['email'] ?: 'Não informado') ?></p>
                            </div>

                        </div>

                        <div class="campo">
                            <label>Endereço</label>
                            <p><?= e($matricula['endereco']) ?></p>
                        </div>

                    </div>

                </div>

                <div class="card">

                    <div class="card-titulo">
                        <h2>Observações</h2>
                        <p>Informações adicionais da candidatura.</p>
                    </div>

                    <div class="card-conteudo">

                        <div class="observacoes">
                            <?= nl2br(e($matricula['observacoes'] ?: 'Nenhuma observação foi apresentada.')) ?>
                        </div>

                    </div>

                </div>

            </div>

            <!-- COLUNA DIREITA -->

            <div class="coluna">

                <div class="card">

                    <div class="card-titulo">
                        <h2>Resumo da candidatura</h2>
                        <p>Informações administrativas.</p>
                    </div>

                    <div class="card-conteudo">

                        <div class="campo">
                            <label>Número da candidatura</label>
                            <p>#<?= (int) $matricula['id'] ?></p>
                        </div>

                        <div class="campo">
                            <label>Data de submissão</label>
                            <p>
                                <?= !empty($matricula['data_submissao'])
                                    ? date('d/m/Y H:i', strtotime($matricula['data_submissao']))
                                    : '—' ?>
                            </p>
                        </div>

                        <div class="campo">
                            <label>Estado actual</label>
                            <p>
                                <span class="estado <?= estadoClasse($matricula['estado']) ?>">
                                    <?= e($matricula['estado']) ?>
                                </span>
                            </p>
                        </div>

                        <?php if (!empty($matricula['numero_processo'])): ?>

                            <div class="processo">
                                <small>Número de processo do aluno</small>
                                <strong><?= e($matricula['numero_processo']) ?></strong>
                            </div>

                        <?php endif; ?>

                    </div>

                </div>

                <div class="card">

                    <div class="card-titulo">
                        <h2>Decisão administrativa</h2>
                        <p>Acções disponíveis para esta candidatura.</p>
                    </div>

                    <div class="card-conteudo">

                        <?php if ($matricula['estado'] === 'Pendente'): ?>

                            <div class="aviso">
                                Ao aprovar, será criado automaticamente um registo
                                na área de alunos da escola. A candidatura passará
                                para o estado de aprovada.
                            </div>

                            <div class="acoes">

                                <form method="POST" onsubmit="return confirmarAprovacao()">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e($_SESSION['csrf_matriculas']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="acao"
                                        value="aprovar"
                                    >

                                    <button type="submit" class="btn-acao btn-aprovar">
                                        ✓ Aprovar matrícula
                                    </button>

                                </form>

                                <form method="POST" onsubmit="return confirmarRejeicao()">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e($_SESSION['csrf_matriculas']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="acao"
                                        value="rejeitar"
                                    >

                                    <button type="submit" class="btn-acao btn-rejeitar">
                                        ✕ Rejeitar candidatura
                                    </button>

                                </form>

                            </div>

                        <?php elseif ($matricula['estado'] === 'Aprovada'): ?>

                            <div class="aviso">
                                Esta candidatura já foi aprovada e o aluno foi
                                registado no sistema.
                            </div>

                        <?php else: ?>

                            <div class="aviso">
                                Esta candidatura foi rejeitada e não pode ser
                                processada novamente nesta página.
                            </div>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </section>

    </main>

</div>

<script>

    function abrirMenu() {
        document.getElementById('sidebar').classList.add('aberto');
        document.getElementById('overlay').classList.add('ativo');
    }

    function fecharMenu() {
        document.getElementById('sidebar').classList.remove('aberto');
        document.getElementById('overlay').classList.remove('ativo');
    }

    function atualizarDataHora() {

        const agora = new Date();

        document.getElementById('hora').textContent =
            agora.toLocaleTimeString('pt-PT');

        document.getElementById('data').textContent =
            agora.toLocaleDateString('pt-PT', {
                weekday: 'long',
                day: '2-digit',
                month: 'long',
                year: 'numeric'
            });
    }

    function confirmarAprovacao() {
        return confirm(
            'Tem a certeza de que deseja aprovar esta matrícula? O aluno será registado automaticamente.'
        );
    }

    function confirmarRejeicao() {
        return confirm(
            'Tem a certeza de que deseja rejeitar esta candidatura?'
        );
    }

    atualizarDataHora();
    setInterval(atualizarDataHora, 1000);

</script>

</body>
</html>
