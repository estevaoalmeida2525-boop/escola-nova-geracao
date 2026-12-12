<?php

session_start();

require_once __DIR__ . '/../config/conexao.php';

// Verificar se já existe um administrador
$stmt = $pdo->query("SELECT COUNT(*) FROM administradores");
$totalAdministradores = (int) $stmt->fetchColumn();

$mensagem = '';
$erro = '';

// Token de segurança
if (empty($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $totalAdministradores === 0) {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_admin'], $_POST['csrf_token'])
    ) {
        $erro = 'Sessão inválida. Atualize a página.';
    } else {

        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $senha = $_POST['senha'] ?? '';
        $confirmarSenha = $_POST['confirmar_senha'] ?? '';

        if ($nome === '' || $email === '' || $senha === '') {
            $erro = 'Preencha todos os campos.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erro = 'Introduza um email válido.';
        } elseif (strlen($senha) < 8) {
            $erro = 'A palavra-passe deve ter pelo menos 8 caracteres.';
        } elseif ($senha !== $confirmarSenha) {
            $erro = 'As palavras-passe não coincidem.';
        } else {

            try {

                // Proteger a palavra-passe
                $senhaSegura = password_hash($senha, PASSWORD_DEFAULT);

                // Criar primeiro administrador
                $sql = "INSERT INTO administradores
                        (nome, email, palavra_passe, nivel)
                        VALUES
                        (:nome, :email, :senha, 'superadmin')";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    ':nome' => $nome,
                    ':email' => $email,
                    ':senha' => $senhaSegura
                ]);

                $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));

                $mensagem = 'Administrador criado com sucesso! Já pode avançar para o login.';

                $totalAdministradores = 1;

            } catch (PDOException $e) {

                error_log('Erro ao criar administrador: ' . $e->getMessage());

                $erro = 'Não foi possível criar o administrador. Verifique os dados e tente novamente.';
            }
        }
    }
}

function limpar($valor) {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Criar Administrador | Escola Nova Geração</title>

    <link rel="stylesheet" href="../css/style.css">

    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f3f5f2;
            padding: 20px;
        }

        .admin-criar {
            width: 100%;
            max-width: 480px;
            background: #fff;
            padding: 40px;
            border-radius: 14px;
            box-shadow: 0 10px 35px rgba(0,0,0,.08);
        }

        .admin-criar h1 {
            color: #174D3A;
            margin-bottom: 10px;
        }

        .admin-criar p {
            color: #666;
            margin-bottom: 25px;
        }

        .admin-criar label {
            display: block;
            margin: 15px 0 7px;
            font-weight: 600;
        }

        .admin-criar input {
            width: 100%;
            padding: 13px;
            border: 1px solid #ddd;
            border-radius: 7px;
            font-size: 15px;
        }

        .admin-criar button {
            width: 100%;
            padding: 14px;
            margin-top: 25px;
            border: none;
            border-radius: 7px;
            background: #174D3A;
            color: white;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
        }

        .admin-criar button:hover {
            background: #28664D;
        }

        .mensagem {
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 20px;
            background: #e5f5e9;
            color: #17652e;
        }

        .erro {
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 20px;
            background: #fde8e8;
            color: #a12626;
        }

        @media(max-width: 500px) {
            .admin-criar {
                padding: 25px;
            }
        }
    </style>
</head>

<body>

<div class="admin-criar">

    <h1>Escola Nova Geração</h1>

    <p>Configuração do primeiro administrador.</p>

    <?php if ($mensagem): ?>

        <div class="mensagem">
            <?= limpar($mensagem) ?>
        </div>

        <p>Guarde os seus dados de acesso. O próximo passo será criar a página de login.</p>

    <?php elseif ($totalAdministradores > 0): ?>

        <div class="mensagem">
            Já existe um administrador registado.
        </div>

        <p>Por segurança, a criação inicial está bloqueada.</p>

    <?php else: ?>

        <?php if ($erro): ?>
            <div class="erro">
                <?= limpar($erro) ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= limpar($_SESSION['csrf_admin']) ?>"
            >

            <label for="nome">Nome completo</label>

            <input
                type="text"
                id="nome"
                name="nome"
                maxlength="150"
                required
            >

            <label for="email">Email</label>

            <input
                type="email"
                id="email"
                name="email"
                maxlength="150"
                required
            >

            <label for="senha">Palavra-passe</label>

            <input
                type="password"
                id="senha"
                name="senha"
                minlength="8"
                required
            >

            <label for="confirmar_senha">Confirmar palavra-passe</label>

            <input
                type="password"
                id="confirmar_senha"
                name="confirmar_senha"
                minlength="8"
                required
            >

            <button type="submit">
                Criar administrador
            </button>

        </form>

    <?php endif; ?>

</div>

</body>
</html>