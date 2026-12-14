<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

// Token de segurança
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$erros = [];

$dados = [
    'nome_aluno' => '',
    'data_nascimento' => '',
    'genero' => '',
    'classe_pretendida' => '',
    'ano_letivo' => '',
    'nome_encarregado' => '',
    'parentesco' => '',
    'telefone' => '',
    'email' => '',
    'endereco' => '',
    'observacoes' => ''
];

// Classes disponíveis para matrícula
$classesPermitidas = [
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

$sucesso = $_SESSION['matricula_sucesso'] ?? null;
unset($_SESSION['matricula_sucesso']);

function limpar($valor) {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// Processamento do formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($dados as $campo => $valor) {
        $dados[$campo] = trim($_POST[$campo] ?? '');
    }

    // Verificar token CSRF
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $erros[] = 'A sessão do formulário expirou. Atualize a página e tente novamente.';
    }

    // Validar campos obrigatórios
    $obrigatorios = [
        'nome_aluno',
        'data_nascimento',
        'genero',
        'classe_pretendida',
        'ano_letivo',
        'nome_encarregado',
        'parentesco',
        'telefone',
        'endereco'
    ];

    foreach ($obrigatorios as $campo) {
        if ($dados[$campo] === '') {
            $erros[] = 'Preencha todos os campos obrigatórios.';
            break;
        }
    }

    // Validar nome do aluno
    if (
        $dados['nome_aluno'] !== '' &&
        mb_strlen($dados['nome_aluno']) > 150
    ) {
        $erros[] = 'O nome do aluno é demasiado longo.';
    }

    // Validar data de nascimento
    if ($dados['data_nascimento'] !== '') {
        $data = DateTime::createFromFormat('!Y-m-d', $dados['data_nascimento']);

        if (
            !$data ||
            $data->format('Y-m-d') !== $dados['data_nascimento'] ||
            $data > new DateTime('today')
        ) {
            $erros[] = 'Introduza uma data de nascimento válida.';
        }
    }

    // Validar género
    if (
        $dados['genero'] !== '' &&
        !in_array($dados['genero'], ['Masculino', 'Feminino'], true)
    ) {
        $erros[] = 'Selecione um género válido.';
    }

    // Validar classe
    if (
        $dados['classe_pretendida'] !== '' &&
        !in_array($dados['classe_pretendida'], $classesPermitidas, true)
    ) {
        $erros[] = 'Selecione uma classe válida.';
    }

    // Validar ano letivo
    if (
        $dados['ano_letivo'] !== '' &&
        !preg_match('/^\d{4}\/\d{4}$/', $dados['ano_letivo'])
    ) {
        $erros[] = 'O ano letivo deve ter o formato 2026/2027.';
    }

    // Validar email, caso tenha sido preenchido
    if (
        $dados['email'] !== '' &&
        !filter_var($dados['email'], FILTER_VALIDATE_EMAIL)
    ) {
        $erros[] = 'Introduza um endereço de email válido.';
    }

    // Validar comprimento dos campos
    $limites = [
        'genero' => 20,
        'classe_pretendida' => 50,
        'ano_letivo' => 9,
        'nome_encarregado' => 150,
        'parentesco' => 50,
        'telefone' => 30,
        'email' => 150,
        'endereco' => 255
    ];

    foreach ($limites as $campo => $limite) {
        if (mb_strlen($dados[$campo]) > $limite) {
            $erros[] = 'Um ou mais campos ultrapassam o limite permitido.';
            break;
        }
    }

    // Validar observações
    if (mb_strlen($dados['observacoes']) > 5000) {
        $erros[] = 'As observações não podem ultrapassar 5000 caracteres.';
    }

    // Guardar matrícula
    if (empty($erros)) {
        try {

            $novoTokenCsrf = bin2hex(random_bytes(32));
            $pdo->beginTransaction();

            $sql = "INSERT INTO matriculas (
                nome_aluno,
                data_nascimento,
                genero,
                classe_pretendida,
                ano_letivo,
                nome_encarregado,
                parentesco,
                telefone,
                email,
                endereco,
                observacoes
            ) VALUES (
                :nome_aluno,
                :data_nascimento,
                :genero,
                :classe_pretendida,
                :ano_letivo,
                :nome_encarregado,
                :parentesco,
                :telefone,
                :email,
                :endereco,
                :observacoes
            )";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ':nome_aluno' => $dados['nome_aluno'],
                ':data_nascimento' => $dados['data_nascimento'],
                ':genero' => $dados['genero'],
                ':classe_pretendida' => $dados['classe_pretendida'],
                ':ano_letivo' => $dados['ano_letivo'],
                ':nome_encarregado' => $dados['nome_encarregado'],
                ':parentesco' => $dados['parentesco'],
                ':telefone' => $dados['telefone'],
                ':email' => $dados['email'] !== '' ? $dados['email'] : null,
                ':endereco' => $dados['endereco'],
                ':observacoes' => $dados['observacoes'] !== '' ? $dados['observacoes'] : null
            ]);

            $matriculaId = (int) $pdo->lastInsertId();
            $numeroConsulta = 'MAT-' . date('Y') . '-' .
                str_pad((string) $matriculaId, 6, '0', STR_PAD_LEFT);
            $codigoConsulta = strtoupper(bin2hex(random_bytes(16)));
            $codigoConsultaHash = password_hash($codigoConsulta, PASSWORD_DEFAULT);

            $stmtConsulta = $pdo->prepare("
                UPDATE matriculas
                SET numero_consulta = :numero_consulta,
                    codigo_consulta_hash = :codigo_consulta_hash
                WHERE id = :id
            ");
            $stmtConsulta->execute([
                ':numero_consulta' => $numeroConsulta,
                ':codigo_consulta_hash' => $codigoConsultaHash,
                ':id' => $matriculaId
            ]);

            if ($stmtConsulta->rowCount() !== 1) {
                throw new RuntimeException('Não foi possível gerar os dados de consulta.');
            }

            $pdo->commit();

            $_SESSION['matricula_sucesso'] = [
                'numero_consulta' => $numeroConsulta,
                'codigo_consulta' => $codigoConsulta
            ];
            $_SESSION['csrf_token'] = $novoTokenCsrf;

            header('Location: matriculas.php');
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Erro ao registar matrícula: ' . $e->getMessage());

            $erros[] = 'Não foi possível registar a matrícula. Tente novamente mais tarde.';
        }
    }
}

$titulo = 'Matrículas Online';

require_once __DIR__ . '/includes/header.php';

?>

<section class="matricula-hero">
    <div class="container">
        <span class="section-tag">Faça parte da nossa escola</span>

        <h1>Matrículas <span>Online</span></h1>

        <p>
            Dê o primeiro passo para um futuro de oportunidades.
            Preencha o formulário e envie a candidatura do aluno.
        </p>

        <a href="consultar-matricula.php" class="btn btn-outline">
            Consultar matrícula
        </a>
    </div>
</section>

<section class="matricula-section">
    <div class="container matricula-container">

        <div class="matricula-intro">
            <h2>Formulário de matrícula</h2>

            <p>
                Preencha cuidadosamente os dados abaixo.
                Os campos assinalados com * são obrigatórios.
            </p>
        </div>

        <?php if (is_array($sucesso)): ?>
            <div class="matricula-alerta sucesso" role="status">
                <h3>Candidatura enviada com sucesso!</h3>
                <p>Guarde estes dados: serão necessários para consultar o estado da matrícula.</p>
                <p><strong>Número de consulta:</strong>
                    <code><?= limpar($sucesso['numero_consulta']) ?></code>
                </p>
                <p><strong>Código de consulta:</strong>
                    <code><?= limpar($sucesso['codigo_consulta']) ?></code>
                </p>
                <a href="consultar-matricula.php">Consultar o estado da candidatura</a>
            </div>
        <?php elseif (is_string($sucesso) && $sucesso !== ''): ?>
            <div class="matricula-alerta sucesso">
                <?= limpar($sucesso) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($erros)): ?>
            <div class="matricula-alerta erro">
                <strong>Verifique os seguintes problemas:</strong>

                <ul>
                    <?php foreach ($erros as $erro): ?>
                        <li><?= limpar($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="matriculas.php" class="matricula-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= limpar($_SESSION['csrf_token']) ?>"
            >

            <div class="form-grupo-titulo">
                <span>01</span>

                <div>
                    <h3>Dados do aluno</h3>
                    <p>Informações pessoais do estudante.</p>
                </div>
            </div>

            <div class="form-grid">

                <div class="form-campo campo-completo">
                    <label for="nome_aluno">Nome completo do aluno *</label>

                    <input
                        type="text"
                        id="nome_aluno"
                        name="nome_aluno"
                        maxlength="150"
                        value="<?= limpar($dados['nome_aluno']) ?>"
                        placeholder="Nome completo do aluno"
                        required
                    >
                </div>

                <div class="form-campo">
                    <label for="data_nascimento">Data de nascimento *</label>

                    <input
                        type="date"
                        id="data_nascimento"
                        name="data_nascimento"
                        value="<?= limpar($dados['data_nascimento']) ?>"
                        required
                    >
                </div>

                <div class="form-campo">
                    <label for="genero">Género *</label>

                    <select id="genero" name="genero" required>
                        <option value="">Selecione</option>

                        <option value="Masculino" <?= $dados['genero'] === 'Masculino' ? 'selected' : '' ?>>
                            Masculino
                        </option>

                        <option value="Feminino" <?= $dados['genero'] === 'Feminino' ? 'selected' : '' ?>>
                            Feminino
                        </option>
                    </select>
                </div>

                <div class="form-campo">
                    <label for="classe_pretendida">Classe pretendida *</label>

                    <select id="classe_pretendida" name="classe_pretendida" required>
                        <option value="">Selecione a classe</option>

                        <?php foreach ($classesPermitidas as $classe): ?>
                            <option
                                value="<?= limpar($classe) ?>"
                                <?= $dados['classe_pretendida'] === $classe ? 'selected' : '' ?>
                            >
                                <?= limpar($classe) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-campo">
                    <label for="ano_letivo">Ano letivo *</label>

                    <input
                        type="text"
                        id="ano_letivo"
                        name="ano_letivo"
                        maxlength="9"
                        pattern="[0-9]{4}/[0-9]{4}"
                        value="<?= limpar($dados['ano_letivo']) ?>"
                        placeholder="2026/2027"
                        required
                    >
                </div>

            </div>

            <div class="form-grupo-titulo">
                <span>02</span>

                <div>
                    <h3>Dados do encarregado</h3>
                    <p>Informações da pessoa responsável pelo aluno.</p>
                </div>
            </div>

            <div class="form-grid">

                <div class="form-campo">
                    <label for="nome_encarregado">Nome do encarregado *</label>

                    <input
                        type="text"
                        id="nome_encarregado"
                        name="nome_encarregado"
                        maxlength="150"
                        value="<?= limpar($dados['nome_encarregado']) ?>"
                        placeholder="Nome do encarregado"
                        required
                    >
                </div>

                <div class="form-campo">
                    <label for="parentesco">Grau de parentesco *</label>

                    <select id="parentesco" name="parentesco" required>
                        <option value="">Selecione</option>

                        <?php
                        $parentescos = [
                            'Pai',
                            'Mãe',
                            'Avô',
                            'Avó',
                            'Tio',
                            'Tia',
                            'Tutor legal',
                            'Outro'
                        ];

                        foreach ($parentescos as $parentesco):
                        ?>
                            <option
                                value="<?= limpar($parentesco) ?>"
                                <?= $dados['parentesco'] === $parentesco ? 'selected' : '' ?>
                            >
                                <?= limpar($parentesco) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-campo">
                    <label for="telefone">Telefone *</label>

                    <input
                        type="tel"
                        id="telefone"
                        name="telefone"
                        maxlength="30"
                        value="<?= limpar($dados['telefone']) ?>"
                        placeholder="Ex.: 9XXXXXXXX"
                        required
                    >
                </div>

                <div class="form-campo">
                    <label for="email">Email</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="150"
                        value="<?= limpar($dados['email']) ?>"
                        placeholder="exemplo@email.com"
                    >
                </div>

                <div class="form-campo campo-completo">
                    <label for="endereco">Endereço completo *</label>

                    <input
                        type="text"
                        id="endereco"
                        name="endereco"
                        maxlength="255"
                        value="<?= limpar($dados['endereco']) ?>"
                        placeholder="Província, município, bairro e rua"
                        required
                    >
                </div>

            </div>

            <div class="form-grupo-titulo">
                <span>03</span>

                <div>
                    <h3>Informações adicionais</h3>
                    <p>Outras informações importantes sobre a candidatura.</p>
                </div>
            </div>

            <div class="form-campo">
                <label for="observacoes">Observações</label>

                <textarea
                    id="observacoes"
                    name="observacoes"
                    rows="5"
                    maxlength="5000"
                    placeholder="Escreva aqui alguma informação adicional..."
                ><?= limpar($dados['observacoes']) ?></textarea>
            </div>

            <div class="matricula-nota">
                <strong>Importante:</strong>

                O envio deste formulário representa uma candidatura.
                A matrícula só será confirmada após a análise e aprovação
                pela administração da escola.
            </div>

            <button type="submit" class="btn-matricula">
                Enviar candidatura
                <span>→</span>
            </button>

        </form>

    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>