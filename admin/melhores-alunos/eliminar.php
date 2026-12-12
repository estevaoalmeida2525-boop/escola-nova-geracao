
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
    SELECT id
    FROM administradores
    WHERE id = ? AND estado = 'Ativo'
    LIMIT 1
");
$stmtAdmin->execute([$_SESSION['admin_id']]);

if (!$stmtAdmin->fetch()) {
    session_destroy();
    header('Location: ../login.php');
    exit;
}

// Aceitar apenas POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Validar CSRF
$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    empty($_SESSION['csrf_melhores_alunos']) ||
    !hash_equals($_SESSION['csrf_melhores_alunos'], $token)
) {
    $_SESSION['erro_melhores_alunos'] = 'Sessão inválida. Actualize a página e tente novamente.';
    header('Location: index.php');
    exit;
}

// Validar ID
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    $_SESSION['erro_melhores_alunos'] = 'Registo inválido.';
    header('Location: index.php');
    exit;
}

try {
    // Confirmar existência
    $stmt = $pdo->prepare("
        SELECT id
        FROM melhores_alunos
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);

    if (!$stmt->fetch()) {
        $_SESSION['erro_melhores_alunos'] = 'Melhor aluno não encontrado.';
        header('Location: index.php');
        exit;
    }

    // Eliminar destaque, sem eliminar o aluno da escola
    $stmt = $pdo->prepare("
        DELETE FROM melhores_alunos
        WHERE id = ?
    ");
    $stmt->execute([$id]);

    $_SESSION['sucesso_melhores_alunos'] = 'Registo de Melhor Aluno eliminado com sucesso!';

} catch (PDOException $e) {
    error_log('Erro ao eliminar melhor aluno: ' . $e->getMessage());
    $_SESSION['erro_melhores_alunos'] = 'Não foi possível eliminar o registo. Tente novamente.';
}

header('Location: index.php');
exit;
