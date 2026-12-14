
<?php
session_start();

require_once 'config/conexao.php';

$erros = [];
$sucesso = false;

$nome = '';
$email = '';
$telefone = '';
$assunto = '';
$mensagem = '';

// Token de segurança CSRF
if (empty($_SESSION['csrf_contactos'])) {
    $_SESSION['csrf_contactos'] = bin2hex(random_bytes(32));
}

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_contactos'], $token)
    ) {
        $erros[] = 'Pedido inválido. Actualize a página e tente novamente.';
    }

    $nome = trim($_POST['nome'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telefone = trim($_POST['telefone'] ?? '');
    $assunto = trim($_POST['assunto'] ?? '');
    $mensagem = trim($_POST['mensagem'] ?? '');

    // Validações
    if ($nome === '' || mb_strlen($nome) < 3) {
        $erros[] = 'Introduza o seu nome completo.';
    }

    if (mb_strlen($nome) > 150) {
        $erros[] = 'O nome não pode ultrapassar 150 caracteres.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Introduza um endereço de email válido.';
    }

    if (mb_strlen($email) > 150) {
        $erros[] = 'O email é demasiado longo.';
    }

    if ($telefone === '') {
        $erros[] = 'Introduza o seu número de telefone.';
    }

    if (mb_strlen($telefone) > 30) {
        $erros[] = 'O número de telefone é demasiado longo.';
    }

    if ($assunto === '') {
        $erros[] = 'Seleccione o assunto da mensagem.';
    }

    if (mb_strlen($assunto) > 150) {
        $erros[] = 'O assunto não pode ultrapassar 150 caracteres.';
    }

    if ($mensagem === '' || mb_strlen($mensagem) < 10) {
        $erros[] = 'A mensagem deve ter pelo menos 10 caracteres.';
    }

    if (mb_strlen($mensagem) > 5000) {
        $erros[] = 'A mensagem não pode ultrapassar 5000 caracteres.';
    }

    // Guardar mensagem
    if (empty($erros)) {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO mensagens_contacto
                (
                    nome,
                    email,
                    telefone,
                    assunto,
                    mensagem,
                    estado
                )
                VALUES (?, ?, ?, ?, ?, 'Nova')
            ");

            $stmt->execute([
                $nome,
                $email,
                $telefone,
                $assunto,
                $mensagem
            ]);

            // Limpar formulário após sucesso
            $nome = '';
            $email = '';
            $telefone = '';
            $assunto = '';
            $mensagem = '';

            $sucesso = true;

            // Renovar token
            $_SESSION['csrf_contactos'] = bin2hex(random_bytes(32));

        } catch (PDOException $e) {

            error_log('Erro ao guardar mensagem de contacto: ' . $e->getMessage());

            $erros[] = 'Não foi possível enviar a mensagem. Tente novamente mais tarde.';
        }
    }
}

require_once 'includes/header.php';
?>

<style>
    .contactos-page {
        background: #F8F9F6;
        padding-bottom: 80px;
    }

    /* HERO */

    .contactos-hero {
        min-height: 330px;
        display: flex;
        align-items: center;
        padding: 65px 20px;
        color: white;
        background:
            linear-gradient(90deg, rgba(13,49,36,.95), rgba(23,77,58,.78)),
            url('imagens/img1 (5).jpeg') center/cover no-repeat;
    }

    .contactos-hero-content {
        width: 100%;
        max-width: 1150px;
        margin: auto;
    }

    .contactos-hero span {
        color: #E6C58B;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 2px;
        text-transform: uppercase;
    }

    .contactos-hero h1 {
        font-family: 'Lora', serif;
        font-size: clamp(36px, 5vw, 54px);
        margin: 17px 0;
    }

    .contactos-hero p {
        max-width: 650px;
        font-size: 15px;
        line-height: 1.8;
        color: rgba(255,255,255,.84);
    }

    /* CONTEÚDO */

    .contactos-container {
        max-width: 1150px;
        margin: auto;
        padding: 70px 20px 0;
    }

    .contactos-intro {
        text-align: center;
        max-width: 700px;
        margin: 0 auto 45px;
    }

    .contactos-intro span {
        color: #B88C47;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 2px;
        text-transform: uppercase;
    }

    .contactos-intro h2 {
        font-family: 'Lora', serif;
        color: #174D3A;
        font-size: 34px;
        margin: 12px 0;
    }

    .contactos-intro p {
        color: #77847C;
        font-size: 14px;
        line-height: 1.8;
    }

    /* GRELHA */

    .contactos-grid {
        display: grid;
        grid-template-columns: .85fr 1.4fr;
        gap: 30px;
        align-items: start;
    }

    /* INFORMAÇÕES */

    .contactos-info {
        background: #174D3A;
        border-radius: 16px;
        padding: 32px;
        color: white;
    }

    .contactos-info h3 {
        font-family: 'Lora', serif;
        font-size: 24px;
        margin-bottom: 12px;
    }

    .contactos-info > p {
        color: #D4E2D9;
        font-size: 13px;
        line-height: 1.8;
        margin-bottom: 30px;
    }

    .contacto-item {
        display: flex;
        gap: 15px;
        margin-bottom: 25px;
        align-items: flex-start;
    }

    .contacto-icon {
        min-width: 42px;
        height: 42px;
        display: grid;
        place-items: center;
        background: rgba(255,255,255,.12);
        border-radius: 10px;
        color: #E6C58B;
        font-size: 18px;
    }

    .contacto-item h4 {
        font-size: 13px;
        margin-bottom: 6px;
    }

    .contacto-item p,
    .contacto-item a {
        font-size: 12px;
        line-height: 1.8;
        color: #D4E2D9;
        text-decoration: none;
        overflow-wrap: anywhere;
    }

    .contacto-item a:hover {
        color: #E6C58B;
    }

    .contactos-info-footer {
        border-top: 1px solid rgba(255,255,255,.16);
        margin-top: 25px;
        padding-top: 22px;
        color: #E6C58B;
        font-family: 'Lora', serif;
        font-size: 17px;
    }

    /* FORMULÁRIO */

    .contactos-form-card {
        background: white;
        padding: 35px;
        border-radius: 16px;
        border: 1px solid #E8ECE8;
        box-shadow: 0 8px 25px rgba(20,55,38,.05);
    }

    .contactos-form-card h3 {
        font-family: 'Lora', serif;
        font-size: 25px;
        color: #174D3A;
        margin-bottom: 8px;
    }

    .contactos-form-card > p {
        color: #77847C;
        font-size: 13px;
        line-height: 1.8;
        margin-bottom: 25px;
    }

    .form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }

    .form-group {
        margin-bottom: 19px;
    }

    .form-group.full {
        grid-column: 1 / -1;
    }

    .form-group label {
        display: block;
        color: #34483B;
        font-size: 12px;
        font-weight: 700;
        margin-bottom: 9px;
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
        width: 100%;
        padding: 13px 14px;
        border: 1px solid #DDE5DE;
        border-radius: 8px;
        background: #FCFDFC;
        color: #34483B;
        font-family: inherit;
        font-size: 13px;
        outline: none;
        transition: .2s;
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        border-color: #28664D;
        box-shadow: 0 0 0 3px rgba(40,102,77,.08);
    }

    .form-group textarea {
        min-height: 145px;
        resize: vertical;
    }

    .btn-enviar {
        width: 100%;
        padding: 15px;
        background: #174D3A;
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 800;
        cursor: pointer;
        transition: .25s;
    }

    .btn-enviar:hover {
        background: #28664D;
        transform: translateY(-2px);
    }

    /* ALERTAS */

    .contacto-alerta {
        padding: 15px 18px;
        border-radius: 9px;
        margin-bottom: 22px;
        font-size: 13px;
        line-height: 1.7;
    }

    .contacto-alerta.sucesso {
        background: #EAF5EC;
        border: 1px solid #BBDDC2;
        color: #24613A;
    }

    .contacto-alerta.erro {
        background: #FFF0EF;
        border: 1px solid #F1C5C1;
        color: #A3332B;
    }

    .contacto-alerta ul {
        margin: 8px 0 0 18px;
    }

    /* RESPONSIVO */

    @media(max-width: 850px) {
        .contactos-grid {
            grid-template-columns: 1fr;
        }
    }

    @media(max-width: 550px) {
        .contactos-hero {
            min-height: 280px;
        }

        .contactos-container {
            padding-top: 45px;
        }

        .contactos-intro h2 {
            font-size: 27px;
        }

        .contactos-info,
        .contactos-form-card {
            padding: 25px 20px;
        }

        .form-grid {
            grid-template-columns: 1fr;
            gap: 0;
        }

        .form-group.full {
            grid-column: auto;
        }
    }
</style>

<div class="contactos-page">

    <!-- HERO -->
    <section class="contactos-hero">

        <div class="contactos-hero-content">

            <span>Estamos disponíveis para si</span>

            <h1>Entre em contacto connosco</h1>

            <p>
                Tem alguma dúvida, sugestão ou pretende obter informações
                sobre as nossas matrículas? Estamos prontos para ajudar.
            </p>

        </div>

    </section>

    <section class="contactos-container">

        <div class="contactos-intro">

            <span>Fale connosco</span>

            <h2>Como podemos ajudar?</h2>

            <p>
                Entre em contacto com a Escola Nova Geração através
                dos nossos canais ou envie-nos uma mensagem directamente
                através do formulário.
            </p>

        </div>

        <div class="contactos-grid">

            <!-- INFORMAÇÕES -->
            <aside class="contactos-info">

                <h3>Informações de contacto</h3>

                <p>
                    Será um prazer receber a sua mensagem e ajudá-lo
                    com todas as informações necessárias.
                </p>

                <div class="contacto-item">

                    <div class="contacto-icon">⌖</div>

                    <div>
                        <h4>Localização</h4>
                        <p>
                            Angola<br>
                            Endereço da Escola Nova Geração
                        </p>
                    </div>

                </div>

                <div class="contacto-item">

                    <div class="contacto-icon">☎</div>

                    <div>
                        <h4>Telefone</h4>
                        <p>
                            <a href="tel:+244923000000">
                                +244 923 000 000
                            </a>
                        </p>
                    </div>

                </div>

                <div class="contacto-item">

                    <div class="contacto-icon">✉</div>

                    <div>
                        <h4>Email</h4>
                        <p>
                            <a href="mailto:contacto@escolanovageracao.ao">
                                contacto@escolanovageracao.ao
                            </a>
                        </p>
                    </div>

                </div>

                <div class="contacto-item">

                    <div class="contacto-icon">◷</div>

                    <div>
                        <h4>Horário de atendimento</h4>
                        <p>
                            Segunda a Sexta-feira<br>
                            08h00 às 16h00
                        </p>
                    </div>

                </div>

                <div class="contactos-info-footer">
                    Educação que transforma.
                </div>

            </aside>

            <!-- FORMULÁRIO -->
            <div class="contactos-form-card">

                <h3>Envie-nos uma mensagem</h3>

                <p>
                    Preencha os campos abaixo. A nossa equipa poderá
                    consultar a sua mensagem através do painel administrativo.
                </p>

                <?php if ($sucesso): ?>

                    <div class="contacto-alerta sucesso">
                        <strong>Mensagem enviada com sucesso!</strong>
                        <br>
                        Obrigado pelo seu contacto. A Escola Nova Geração
                        recebeu a sua mensagem.
                    </div>

                <?php endif; ?>

                <?php if (!empty($erros)): ?>

                    <div class="contacto-alerta erro">

                        <strong>Não foi possível enviar a mensagem:</strong>

                        <ul>
                            <?php foreach ($erros as $erro): ?>
                                <li><?= htmlspecialchars($erro) ?></li>
                            <?php endforeach; ?>
                        </ul>

                    </div>

                <?php endif; ?>

                <form method="POST" action="contactos.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_contactos']) ?>"
                    >

                    <div class="form-grid">

                        <div class="form-group">

                            <label for="nome">Nome completo *</label>

                            <input
                                type="text"
                                id="nome"
                                name="nome"
                                placeholder="O seu nome"
                                maxlength="150"
                                value="<?= htmlspecialchars($nome) ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label for="email">Email *</label>

                            <input
                                type="email"
                                id="email"
                                name="email"
                                placeholder="exemplo@email.com"
                                maxlength="150"
                                value="<?= htmlspecialchars($email) ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label for="telefone">Telefone *</label>

                            <input
                                type="tel"
                                id="telefone"
                                name="telefone"
                                placeholder="+244 9XX XXX XXX"
                                maxlength="30"
                                value="<?= htmlspecialchars($telefone) ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label for="assunto">Assunto *</label>

                            <select id="assunto" name="assunto" required>

                                <option value="">Seleccione o assunto</option>

                                <?php
                                $assuntos = [
                                    'Informações sobre matrículas',
                                    'Informações sobre classes',
                                    'Informações gerais',
                                    'Sugestões',
                                    'Reclamações',
                                    'Outros assuntos'
                                ];
                                ?>

                                <?php foreach ($assuntos as $opcao): ?>

                                    <option
                                        value="<?= htmlspecialchars($opcao) ?>"
                                        <?= $assunto === $opcao ? 'selected' : '' ?>
                                    >
                                        <?= htmlspecialchars($opcao) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="form-group full">

                            <label for="mensagem">A sua mensagem *</label>

                            <textarea
                                id="mensagem"
                                name="mensagem"
                                placeholder="Escreva aqui a sua mensagem..."
                                maxlength="5000"
                                required
                            ><?= htmlspecialchars($mensagem) ?></textarea>

                        </div>

                    </div>

                    <button type="submit" class="btn-enviar">
                        Enviar mensagem →
                    </button>

                </form>

            </div>

        </div>

    </section>

</div>

<?php require_once 'includes/footer.php'; ?>
