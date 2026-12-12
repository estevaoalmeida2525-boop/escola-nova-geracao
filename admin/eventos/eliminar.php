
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

// Aceitar apenas pedidos POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Verificar token CSRF
$tokenRecebido = $_POST['csrf_token'] ?? '';
$tokenSessao = $_SESSION['csrf_eventos'] ?? '';

if (
    empty($tokenSessao) ||
    !is_string($tokenRecebido) ||
    !hash_equals($tokenSessao, $tokenRecebido)
) {
    $_SESSION['erro_eventos'] = 'Pedido inválido ou sessão expirada.';
    header('Location: index.php');
    exit;
}

// Validar ID
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    $_SESSION['erro_eventos'] = 'O evento seleccionado é inválido.';
    header('Location: index.php');
    exit;
}

try {

    // Buscar evento antes de eliminar
    $stmt = $pdo->prepare("
        SELECT id, titulo, imagem
        FROM eventos
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $evento = $stmt->fetch();

    if (!$evento) {
        $_SESSION['erro_eventos'] = 'O evento não foi encontrado.';
        header('Location: index.php');
        exit;
    }

    // Eliminar registo
    $stmtDelete = $pdo->prepare("
        DELETE FROM eventos
        WHERE id = ?
    ");

    $stmtDelete->execute([$id]);

    // Eliminar imagem associada, se existir
    if (!empty($evento['imagem'])) {

        $pastaImagens = __DIR__ . '/../../imagens/eventos/';

        $nomeImagem = basename($evento['imagem']);
        $caminhoImagem = $pastaImagens . $nomeImagem;

        if (is_file($caminhoImagem)) {
            if (!unlink($caminhoImagem)) {
                error_log('Não foi possível eliminar a imagem do evento ID: ' . $id);
            }
        }
    }

    $_SESSION['sucesso_eventos'] =
        'O evento "' . $evento['titulo'] . '" foi eliminado com sucesso!';

    header('Location: index.php');
    exit;

} catch (PDOException $e) {

    error_log('Erro ao eliminar evento: ' . $e->getMessage());

    $_SESSION['erro_eventos'] =
        'Não foi possível eliminar o evento. Tente novamente.';

    header('Location: index.php');
    exit;
}
