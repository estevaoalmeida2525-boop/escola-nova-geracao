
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

// Validar token CSRF
$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    empty($_SESSION['csrf_noticias']) ||
    !hash_equals($_SESSION['csrf_noticias'], $token)
) {
    $_SESSION['erro_noticias'] = 'Pedido inválido ou sessão expirada. Tente novamente.';
    header('Location: index.php');
    exit;
}

// Validar ID
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['erro_noticias'] = 'Notícia não identificada.';
    header('Location: index.php');
    exit;
}

try {

    // Procurar notícia
    $stmt = $pdo->prepare("
        SELECT id, titulo, imagem
        FROM noticias
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $noticia = $stmt->fetch();

    if (!$noticia) {
        $_SESSION['erro_noticias'] = 'A notícia seleccionada não existe.';
        header('Location: index.php');
        exit;
    }

    // Eliminar registo da base de dados
    $stmt = $pdo->prepare("
        DELETE FROM noticias
        WHERE id = ?
    ");

    $stmt->execute([$id]);

    // Apagar imagem associada, se existir
    if (!empty($noticia['imagem'])) {

        $nomeImagem = basename($noticia['imagem']);
        $caminhoImagem = '../../imagens/noticias/' . $nomeImagem;

        if (is_file($caminhoImagem)) {
            unlink($caminhoImagem);
        }
    }

    $_SESSION['sucesso_noticias'] = 'Notícia eliminada com sucesso!';

} catch (PDOException $e) {

    error_log('Erro ao eliminar notícia: ' . $e->getMessage());

    $_SESSION['erro_noticias'] = 'Não foi possível eliminar a notícia. Tente novamente.';
}

header('Location: index.php');
exit;
