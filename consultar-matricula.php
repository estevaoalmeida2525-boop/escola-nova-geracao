<?php

require_once __DIR__ . '/config/conexao.php';

$numeroConsulta = '';
$erro = '';
$estado = null;

function limpar($valor) {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $numeroEnviado = $_POST['numero_consulta'] ?? '';
    $codigoEnviado = $_POST['codigo_consulta'] ?? '';
    $numeroConsulta = is_string($numeroEnviado) ? trim($numeroEnviado) : '';
    $codigoConsulta = is_string($codigoEnviado)
        ? strtoupper(trim($codigoEnviado))
        : '';

    if (
        !preg_match('/^MAT-\d{4}-\d{6,}$/', $numeroConsulta) ||
        !preg_match('/^[A-F0-9]{32}$/', $codigoConsulta)
    ) {
        $erro = 'Não foi possível encontrar uma matrícula com esses dados. Confira os dados e tente novamente.';
    } else {
        try {
            $stmt = $pdo->prepare("
                SELECT codigo_consulta_hash, estado
                FROM matriculas
                WHERE numero_consulta = :numero_consulta
                LIMIT 1
            ");
            $stmt->execute([':numero_consulta' => $numeroConsulta]);
            $matricula = $stmt->fetch();

            if (
                $matricula &&
                !empty($matricula['codigo_consulta_hash']) &&
                password_verify($codigoConsulta, $matricula['codigo_consulta_hash'])
            ) {
                $estado = $matricula['estado'];
            } else {
                $erro = 'Não foi possível encontrar uma matrícula com esses dados. Confira os dados e tente novamente.';
            }
        } catch (PDOException $e) {
            error_log('Erro ao consultar matrícula: ' . $e->getMessage());
            http_response_code(500);
            $erro = 'Não foi possível consultar a matrícula neste momento. Tente novamente mais tarde.';
        }
    }
}

$titulo = 'Consultar Matrícula';
require_once __DIR__ . '/includes/header.php';
?>

<section class="matricula-hero">
    <div class="container">
        <span class="section-tag">Acompanhe a sua candidatura</span>
        <h1>Consultar <span>matrícula</span></h1>
        <p>Introduza o número e o código de consulta que recebeu ao enviar a candidatura.</p>
    </div>
</section>

<section class="matricula-section">
    <div class="container matricula-container consulta-container">
        <div class="matricula-intro">
            <h2>Estado da candidatura</h2>
            <p>Por segurança, só apresentamos o estado da matrícula.</p>
        </div>

        <?php if ($erro !== ''): ?>
            <div class="matricula-alerta erro" role="alert">
                <?= limpar($erro) ?>
            </div>
        <?php endif; ?>

        <?php if ($estado !== null): ?>
            <div class="consulta-resultado" role="status">
                <span>Estado atual</span>
                <strong><?= limpar($estado) ?></strong>
            </div>
        <?php endif; ?>

        <form method="POST" action="consultar-matricula.php" class="matricula-form">
            <div class="form-campo">
                <label for="numero_consulta">Número de consulta</label>
                <input
                    type="text"
                    id="numero_consulta"
                    name="numero_consulta"
                    value="<?= limpar($numeroConsulta) ?>"
                    placeholder="MAT-2026-000001"
                    maxlength="32"
                    autocomplete="off"
                    required
                >
            </div>

            <div class="form-campo">
                <label for="codigo_consulta">Código de consulta</label>
                <input
                    type="text"
                    id="codigo_consulta"
                    name="codigo_consulta"
                    placeholder="Código de 32 caracteres"
                    maxlength="32"
                    pattern="[A-Fa-f0-9]{32}"
                    autocomplete="off"
                    required
                >
            </div>

            <button type="submit" class="btn-matricula">
                Consultar estado
                <span>→</span>
            </button>
        </form>

        <p class="consulta-voltar">
            Ainda não fez a candidatura?
            <a href="matriculas.php">Preencher formulário de matrícula</a>
        </p>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
