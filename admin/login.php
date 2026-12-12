
<?php

session_start();

require_once __DIR__ . '/../config/conexao.php';

// Se já estiver autenticado, encaminhar para o painel
if (!empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$erro = '';
$email = '';

// Token CSRF
if (empty($_SESSION['csrf_login'])) {
    $_SESSION['csrf_login'] = bin2hex(random_bytes(32));
}

function limpar($valor) {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// Processar login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_login'], $token)) {

        $erro = 'Sessão inválida. Atualize a página e tente novamente.';

    } elseif ($email === '' || $senha === '') {

        $erro = 'Preencha o email e a palavra-passe.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $erro = 'Introduza um email válido.';

    } else {

        try {

            $sql = "SELECT id, nome, email, palavra_passe, nivel, estado
                    FROM administradores
                    WHERE email = :email
                    LIMIT 1";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([':email' => $email]);

            $admin = $stmt->fetch();

            if (
                $admin &&
                $admin['estado'] === 'Ativo' &&
                password_verify($senha, $admin['palavra_passe'])
            ) {

                // Regenerar ID da sessão
                session_regenerate_id(true);

                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_nome'] = $admin['nome'];
                $_SESSION['admin_email'] = $admin['email'];
                $_SESSION['admin_nivel'] = $admin['nivel'];

                // Atualizar último acesso
                $atualizar = $pdo->prepare(
                    "UPDATE administradores
                     SET ultimo_acesso = NOW()
                     WHERE id = :id"
                );

                $atualizar->execute([
                    ':id' => $admin['id']
                ]);

                // Renovar token
                $_SESSION['csrf_login'] = bin2hex(random_bytes(32));

                header('Location: dashboard.php');
                exit;

            } else {

                $erro = 'Email ou palavra-passe incorretos, ou conta inativa.';

            }

        } catch (PDOException $e) {

            error_log('Erro no login administrativo: ' . $e->getMessage());

            $erro = 'Ocorreu um erro ao iniciar sessão. Tente novamente.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="pt">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login Administrativo | Escola Nova Geração</title>

    <link rel="stylesheet" href="../css/style.css">

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: #f3f5f2;
            font-family: Arial, sans-serif;
        }

        .login-container {
            width: 100%;
            max-width: 440px;
            padding: 40px;
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 10px 35px rgba(0,0,0,.08);
        }

        .login-logo {
            width: 65px;
            height: 65px;
            margin: 0 auto 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #174D3A;
            color: #fff;
            border-radius: 12px;
            font-size: 24px;
            font-weight: bold;
        }

        .login-container h1 {
            text-align: center;
            color: #174D3A;
            font-size: 25px;
            margin: 0 0 8px;
        }

        .login-descricao {
            text-align: center;
            color: #777;
            margin-bottom: 30px;
            font-size: 14px;
        }

        .login-campo {
            margin-bottom: 20px;
        }

        .login-campo label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 600;
        }

        .login-campo input {
            width: 100%;
            padding: 14px;
            border: 1px solid #ddd;
            border-radius: 7px;
            font-size: 15px;
            outline: none;
        }

        .login-campo input:focus {
            border-color: #174D3A;
        }

        .login-botao {
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 7px;
            background: #174D3A;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: .3s;
        }

        .login-botao:hover {
            background: #28664D;
        }

        .login-erro {
            padding: 13px;
            margin-bottom: 20px;
            border-radius: 7px;
            background: #fde8e8;
            color: #a12626;
            font-size: 14px;
        }

        .login-voltar {
            display: block;
            margin-top: 25px;
            text-align: center;
            color: #174D3A;
            text-decoration: none;
            font-size: 14px;
        }

        .login-voltar:hover {
            text-decoration: underline;
        }

        @media (max-width: 480px) {
            .login-container {
                padding: 25px;
            }
        }

    </style>

</head>

<body>

    <div class="login-container">

        <div class="login-logo">
            NG
        </div>

        <h1>Painel Administrativo</h1>

        <p class="login-descricao">
            Escola Nova Geração — Acesso reservado
        </p>

        <?php if ($erro): ?>

            <div class="login-erro">
                <?= limpar($erro) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="login.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= limpar($_SESSION['csrf_login']) ?>"
            >

            <div class="login-campo">

                <label for="email">Email</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= limpar($email) ?>"
                    placeholder="Introduza o seu email"
                    maxlength="150"
                    autocomplete="username"
                    required
                >

            </div>

            <div class="login-campo">

                <label for="senha">Palavra-passe</label>

                <input
                    type="password"
                    id="senha"
                    name="senha"
                    placeholder="Introduza a sua palavra-passe"
                    autocomplete="current-password"
                    required
                >

            </div>

            <button type="submit" class="login-botao">
                Entrar no painel
            </button>

        </form>

        <a href="../index.php" class="login-voltar">
            ← Voltar ao site da escola
        </a>

    </div>

</body>
</html>
