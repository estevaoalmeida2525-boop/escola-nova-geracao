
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
    SELECT id, nome, nivel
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

// Verificar ID
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    $_SESSION['erro_melhores_alunos'] = 'Registo inválido.';
    header('Location: index.php');
    exit;
}

// Buscar melhor aluno
$stmt = $pdo->prepare("
    SELECT
        ma.*,
        a.nome_completo,
        a.numero_processo,
        a.classe,
        a.fotografia
    FROM melhores_alunos ma
    INNER JOIN alunos a ON a.id = ma.aluno_id
    WHERE ma.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$melhorAluno = $stmt->fetch();

if (!$melhorAluno) {
    $_SESSION['erro_melhores_alunos'] = 'Melhor aluno não encontrado.';
    header('Location: index.php');
    exit;
}

// Criar token CSRF
if (empty($_SESSION['csrf_melhores_alunos'])) {
    $_SESSION['csrf_melhores_alunos'] = bin2hex(random_bytes(32));
}

$erro = '';

$media = $melhorAluno['media'];
$anoLetivo = $melhorAluno['ano_letivo'];
$descricao = $melhorAluno['descricao'];
$estado = $melhorAluno['estado'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_melhores_alunos'], $token)
    ) {
        $erro = 'A sessão expirou. Actualize a página e tente novamente.';
    } else {

        $media = str_replace(',', '.', trim($_POST['media'] ?? ''));
        $anoLetivo = trim($_POST['ano_letivo'] ?? '');
        $descricao = trim($_POST['descricao'] ?? '');
        $estado = trim($_POST['estado'] ?? '');

        // Validar média
        if (!is_numeric($media) || $media < 0 || $media > 20) {
            $erro = 'A média deve estar entre 0 e 20.';
        }

        // Validar ano lectivo
        elseif (
            !preg_match('/^(\d{4})\/(\d{4})$/', $anoLetivo, $matches) ||
            ((int)$matches[2] !== (int)$matches[1] + 1)
        ) {
            $erro = 'Introduza um ano lectivo válido. Exemplo: 2026/2027.';
        }

        // Validar descrição
        elseif (mb_strlen($descricao) > 1000) {
            $erro = 'A descrição não pode ultrapassar 1000 caracteres.';
        }

        // Validar estado conforme a base de dados
        elseif (!in_array($estado, ['Publicado', 'Oculto'], true)) {
            $erro = 'Seleccione um estado válido.';
        }

        else {
            try {

                // Verificar duplicação do aluno no mesmo ano lectivo
                $stmtDuplicado = $pdo->prepare("
                    SELECT id
                    FROM melhores_alunos
                    WHERE aluno_id = ?
                    AND ano_letivo = ?
                    AND id != ?
                    LIMIT 1
                ");

                $stmtDuplicado->execute([
                    $melhorAluno['aluno_id'],
                    $anoLetivo,
                    $id
                ]);

                if ($stmtDuplicado->fetch()) {
                    $erro = 'Este aluno já está registado como melhor aluno neste ano lectivo.';
                } else {

                    // Actualizar registo
                    $stmtUpdate = $pdo->prepare("
                        UPDATE melhores_alunos
                        SET
                            media = ?,
                            ano_letivo = ?,
                            descricao = ?,
                            estado = ?
                        WHERE id = ?
                    ");

                    $stmtUpdate->execute([
                        $media,
                        $anoLetivo,
                        $descricao !== '' ? $descricao : null,
                        $estado,
                        $id
                    ]);

                    $_SESSION['sucesso_melhores_alunos'] =
                        'Dados do melhor aluno actualizados com sucesso!';

                    header('Location: index.php');
                    exit;
                }

            } catch (PDOException $e) {
                error_log('Erro ao editar melhor aluno: ' . $e->getMessage());
                $erro = 'Ocorreu um erro ao actualizar os dados. Tente novamente.';
            }
        }
    }
}

$foto = !empty($melhorAluno['fotografia'])
    ? '../../imagens/alunos/' . basename($melhorAluno['fotografia'])
    : '../../imagens/aluno-padrao.png';

?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Editar Melhor Aluno | Escola Nova Geração</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --verde: #174D3A;
            --verde-escuro: #103B2C;
            --verde-claro: #EAF3EE;
            --dourado: #C69B54;
            --fundo: #F5F7F6;
            --branco: #FFFFFF;
            --texto: #25352D;
            --cinza: #7B8981;
            --borda: #E7ECE8;
            --erro: #B42318;
            --sucesso: #16804A;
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

        .pagina {
            max-width: 1100px;
            margin: 0 auto;
            padding: 35px 25px;
        }

        .topo {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }

        .topo h1 {
            font-family: 'Manrope', sans-serif;
            font-size: 27px;
            color: var(--verde-escuro);
            margin-bottom: 7px;
        }

        .topo p {
            color: var(--cinza);
            font-size: 14px;
        }

        .voltar {
            text-decoration: none;
            background: white;
            border: 1px solid var(--borda);
            color: var(--verde);
            padding: 12px 18px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 13px;
            transition: .2s;
        }

        .voltar:hover {
            background: var(--verde);
            color: white;
        }

        .layout {
            display: grid;
            grid-template-columns: 290px 1fr;
            gap: 25px;
            align-items: start;
        }

        .cartao {
            background: var(--branco);
            border: 1px solid var(--borda);
            border-radius: 17px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(20, 50, 35, .035);
        }

        .perfil {
            text-align: center;
        }

        .perfil img {
            width: 110px;
            height: 110px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid var(--verde-claro);
            margin-bottom: 15px;
        }

        .perfil h3 {
            font-family: 'Manrope', sans-serif;
            font-size: 17px;
            margin-bottom: 7px;
        }

        .perfil p {
            color: var(--cinza);
            font-size: 13px;
            margin-bottom: 8px;
        }

        .etiqueta {
            display: inline-block;
            background: var(--verde-claro);
            color: var(--verde);
            padding: 7px 12px;
            border-radius: 30px;
            font-size: 11px;
            font-weight: 800;
            margin-top: 8px;
        }

        .info {
            border-top: 1px solid var(--borda);
            margin-top: 22px;
            padding-top: 18px;
            text-align: left;
        }

        .info-item {
            margin-bottom: 15px;
        }

        .info-item small {
            display: block;
            color: var(--cinza);
            font-size: 11px;
            margin-bottom: 4px;
        }

        .info-item strong {
            font-size: 13px;
        }

        .formulario h2 {
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            margin-bottom: 7px;
        }

        .subtitulo {
            font-size: 13px;
            color: var(--cinza);
            margin-bottom: 25px;
        }

        .campo {
            margin-bottom: 20px;
        }

        .campo label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .campo input,
        .campo select,
        .campo textarea {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid var(--borda);
            border-radius: 10px;
            outline: none;
            font-family: inherit;
            font-size: 14px;
            color: var(--texto);
            background: #fff;
            transition: .2s;
        }

        .campo input:focus,
        .campo select:focus,
        .campo textarea:focus {
            border-color: var(--verde);
            box-shadow: 0 0 0 3px rgba(23, 77, 58, .08);
        }

        .campo textarea {
            resize: vertical;
            min-height: 120px;
        }

        .linha {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .ajuda {
            color: var(--cinza);
            font-size: 11px;
            margin-top: 6px;
        }

        .alerta {
            padding: 14px 16px;
            border-radius: 10px;
            font-size: 13px;
            margin-bottom: 22px;
        }

        .alerta.erro {
            background: #FEECEB;
            color: var(--erro);
            border: 1px solid #F7D1CE;
        }

        .botoes {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid var(--borda);
        }

        .btn {
            border: none;
            padding: 13px 20px;
            border-radius: 10px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            transition: .2s;
        }

        .btn-cancelar {
            background: #F0F2F1;
            color: #53635A;
        }

        .btn-guardar {
            background: var(--verde);
            color: white;
        }

        .btn-guardar:hover {
            background: var(--verde-escuro);
            transform: translateY(-1px);
        }

        @media(max-width: 750px) {
            .layout {
                grid-template-columns: 1fr;
            }

            .linha {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .pagina {
                padding: 22px 15px;
            }

            .topo h1 {
                font-size: 22px;
            }

            .botoes {
                flex-direction: column-reverse;
            }

            .btn {
                text-align: center;
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="pagina">

    <div class="topo">
        <div>
            <h1>Editar Melhor Aluno</h1>
            <p>Actualize as informações do aluno destacado.</p>
        </div>

        <a href="index.php" class="voltar">
            ← Voltar à lista
        </a>
    </div>

    <div class="layout">

        <div class="cartao perfil">

            <img
                src="<?= htmlspecialchars($foto) ?>"
                alt="Fotografia do aluno"
                onerror="this.src='../../imagens/aluno-padrao.png'"
            >

            <h3>
                <?= htmlspecialchars($melhorAluno['nome_completo']) ?>
            </h3>

            <p>
                <?= htmlspecialchars($melhorAluno['numero_processo']) ?>
            </p>

            <span class="etiqueta">
                <?= htmlspecialchars($melhorAluno['classe']) ?>
            </span>

            <div class="info">

                <div class="info-item">
                    <small>Aluno</small>
                    <strong><?= htmlspecialchars($melhorAluno['nome_completo']) ?></strong>
                </div>

                <div class="info-item">
                    <small>Número de processo</small>
                    <strong><?= htmlspecialchars($melhorAluno['numero_processo']) ?></strong>
                </div>

                <div class="info-item">
                    <small>Classe actual</small>
                    <strong><?= htmlspecialchars($melhorAluno['classe']) ?></strong>
                </div>

            </div>

        </div>

        <div class="cartao formulario">

            <h2>Informações académicas</h2>

            <p class="subtitulo">
                Altere os dados abaixo e guarde as modificações.
            </p>

            <?php if ($erro): ?>
                <div class="alerta erro">
                    <?= htmlspecialchars($erro) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_melhores_alunos']) ?>"
                >

                <div class="linha">

                    <div class="campo">
                        <label for="media">Média do aluno</label>

                        <input
                            type="number"
                            id="media"
                            name="media"
                            min="0"
                            max="20"
                            step="0.01"
                            value="<?= htmlspecialchars((string)$media) ?>"
                            required
                        >

                        <p class="ajuda">Valor permitido: 0 a 20 valores.</p>
                    </div>

                    <div class="campo">
                        <label for="ano_letivo">Ano lectivo</label>

                        <input
                            type="text"
                            id="ano_letivo"
                            name="ano_letivo"
                            placeholder="Ex.: 2026/2027"
                            value="<?= htmlspecialchars($anoLetivo) ?>"
                            pattern="[0-9]{4}/[0-9]{4}"
                            required
                        >

                        <p class="ajuda">Exemplo: 2026/2027.</p>
                    </div>

                </div>

                <div class="campo">
                    <label for="descricao">Descrição / Reconhecimento</label>

                    <textarea
                        id="descricao"
                        name="descricao"
                        maxlength="1000"
                        placeholder="Escreva uma breve descrição sobre o desempenho do aluno..."
                    ><?= htmlspecialchars($descricao ?? '') ?></textarea>

                    <p class="ajuda">Máximo de 1000 caracteres.</p>
                </div>

                <div class="campo">
                    <label for="estado">Estado do destaque</label>

                    <select name="estado" id="estado" required>

                        <option value="Publicado" <?= $estado === 'Publicado' ? 'selected' : '' ?>>
                            Publicado
                        </option>

                        <option value="Oculto" <?= $estado === 'Oculto' ? 'selected' : '' ?>>
                            Oculto
                        </option>

                    </select>

                    <p class="ajuda">
                        Publicado: aparece na página pública.
                        Oculto: fica escondido da página pública.
                    </p>
                </div>

                <div class="botoes">

                    <a href="index.php" class="btn btn-cancelar">
                        Cancelar
                    </a>

                    <button type="submit" class="btn btn-guardar">
                        Guardar alterações
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

</body>
</html>
