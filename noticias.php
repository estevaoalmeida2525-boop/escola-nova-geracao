
<?php
require_once 'config/conexao.php';

// Separador seleccionado
$secao = $_GET['secao'] ?? 'noticias';

if (!in_array($secao, ['noticias', 'eventos'], true)) {
    $secao = 'noticias';
}

// Função para proteger a saída HTML
function escaparPublico($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// Função para formatar datas
function dataPublica($data)
{
    $meses = [
        1 => 'Janeiro',
        2 => 'Fevereiro',
        3 => 'Março',
        4 => 'Abril',
        5 => 'Maio',
        6 => 'Junho',
        7 => 'Julho',
        8 => 'Agosto',
        9 => 'Setembro',
        10 => 'Outubro',
        11 => 'Novembro',
        12 => 'Dezembro'
    ];

    $timestamp = strtotime($data);

    if (!$timestamp) {
        return 'Data não disponível';
    }

    return date('d', $timestamp) . ' de ' .
        $meses[(int) date('n', $timestamp)] . ' de ' .
        date('Y', $timestamp);
}

// Carregar notícias publicadas
try {
    $stmtNoticias = $pdo->prepare("
        SELECT
            id,
            titulo,
            slug,
            resumo,
            conteudo,
            imagem,
            estado,
            autor_id
        FROM noticias
        WHERE estado = 'Publicado'
        ORDER BY id DESC
    ");

    $stmtNoticias->execute();
    $noticias = $stmtNoticias->fetchAll();

} catch (PDOException $e) {
    error_log('Erro ao carregar notícias públicas: ' . $e->getMessage());
    $noticias = [];
}

// Carregar eventos públicos
try {
    $stmtEventos = $pdo->prepare("
        SELECT
            id,
            titulo,
            descricao,
            local_evento,
            imagem,
            data_inicio,
            data_fim,
            estado
        FROM eventos
        WHERE estado IN ('Agendado', 'Realizado')
        ORDER BY
            CASE
                WHEN estado = 'Agendado' AND data_inicio >= NOW() THEN 0
                WHEN estado = 'Agendado' THEN 1
                ELSE 2
            END,
            data_inicio ASC
    ");

    $stmtEventos->execute();
    $eventos = $stmtEventos->fetchAll();

} catch (PDOException $e) {
    error_log('Erro ao carregar eventos públicos: ' . $e->getMessage());
    $eventos = [];
}

require_once 'includes/header.php';
?>

<style>
    .noticias-page {
        background: #F8F9F6;
        padding-bottom: 80px;
    }

    /* HERO */

    .noticias-hero {
        min-height: 350px;
        background:
            linear-gradient(90deg, rgba(13,49,36,.94), rgba(23,77,58,.78)),
            url('imagens/escola.jpg') center/cover no-repeat;
        display: flex;
        align-items: center;
        padding: 65px 20px;
        color: white;
    }

    .noticias-hero-content {
        width: 100%;
        max-width: 1150px;
        margin: auto;
    }

    .noticias-hero .etiqueta {
        color: #E6C58B;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 2px;
        text-transform: uppercase;
        display: inline-block;
        margin-bottom: 17px;
    }

    .noticias-hero h1 {
        font-family: 'Lora', serif;
        font-size: clamp(35px, 5vw, 55px);
        line-height: 1.2;
        max-width: 750px;
        margin-bottom: 17px;
    }

    .noticias-hero p {
        color: rgba(255,255,255,.84);
        font-size: 15px;
        line-height: 1.8;
        max-width: 650px;
    }

    /* CONTEÚDO */

    .noticias-container {
        max-width: 1150px;
        margin: auto;
        padding: 65px 20px 0;
    }

    .noticias-intro {
        text-align: center;
        max-width: 700px;
        margin: 0 auto 35px;
    }

    .noticias-intro span {
        color: #B88C47;
        text-transform: uppercase;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 2px;
    }

    .noticias-intro h2 {
        font-family: 'Lora', serif;
        color: #174D3A;
        font-size: 34px;
        margin: 12px 0;
    }

    .noticias-intro p {
        color: #77847C;
        font-size: 14px;
        line-height: 1.8;
    }

    /* SEPARADORES */

    .noticias-tabs {
        display: flex;
        justify-content: center;
        gap: 12px;
        margin-bottom: 40px;
        flex-wrap: wrap;
    }

    .noticias-tab {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 9px;
        padding: 13px 25px;
        border: 1px solid #DDE5DE;
        border-radius: 9px;
        text-decoration: none;
        color: #526359;
        background: white;
        font-size: 13px;
        font-weight: 700;
        transition: .25s;
    }

    .noticias-tab:hover {
        border-color: #174D3A;
        color: #174D3A;
    }

    .noticias-tab.active {
        background: #174D3A;
        color: white;
        border-color: #174D3A;
        box-shadow: 0 6px 18px rgba(23,77,58,.15);
    }

    .tab-contador {
        min-width: 22px;
        height: 22px;
        padding: 0 6px;
        border-radius: 20px;
        background: rgba(255,255,255,.18);
        display: inline-grid;
        place-items: center;
        font-size: 10px;
    }

    .noticias-tab:not(.active) .tab-contador {
        background: #EEF3EF;
        color: #174D3A;
    }

    /* GRELHA */

    .publicacoes-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 25px;
    }

    .publicacao-card {
        background: white;
        border-radius: 15px;
        overflow: hidden;
        border: 1px solid #E8ECE8;
        box-shadow: 0 8px 25px rgba(20,55,38,.05);
        transition: .3s;
        display: flex;
        flex-direction: column;
    }

    .publicacao-card:hover {
        transform: translateY(-6px);
        box-shadow: 0 15px 35px rgba(20,55,38,.10);
    }

    .publicacao-imagem {
        height: 215px;
        position: relative;
        overflow: hidden;
        background: #E8EEE9;
    }

    .publicacao-imagem img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform .5s;
    }

    .publicacao-card:hover .publicacao-imagem img {
        transform: scale(1.05);
    }

    .publicacao-sem-imagem {
        width: 100%;
        height: 100%;
        display: grid;
        place-items: center;
        font-size: 48px;
        color: #174D3A;
        background: linear-gradient(135deg, #E9F0EA, #DCE8DE);
    }

    .publicacao-conteudo {
        padding: 23px;
        display: flex;
        flex-direction: column;
        flex: 1;
    }

    .publicacao-categoria {
        display: inline-flex;
        align-self: flex-start;
        padding: 6px 11px;
        background: #EDF4EF;
        color: #28664D;
        border-radius: 20px;
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
        margin-bottom: 14px;
    }

    .publicacao-categoria.evento {
        background: #FBF2E4;
        color: #A57832;
    }

    .publicacao-conteudo h3 {
        font-family: 'Lora', serif;
        color: #174D3A;
        font-size: 19px;
        line-height: 1.45;
        margin-bottom: 12px;
    }

    .publicacao-descricao {
        color: #77847C;
        font-size: 13px;
        line-height: 1.8;
        margin-bottom: 18px;
        overflow-wrap: anywhere;
        white-space: pre-line;
    }

    .publicacao-info {
        border-top: 1px solid #EDF0ED;
        padding-top: 14px;
        margin-top: auto;
        color: #66766B;
        font-size: 12px;
        line-height: 1.8;
    }

    .publicacao-info strong {
        color: #174D3A;
    }

    .publicacao-estado {
        display: inline-block;
        padding: 5px 10px;
        border-radius: 20px;
        font-size: 10px;
        font-weight: 800;
        background: #EAF4EC;
        color: #28664D;
        margin-bottom: 13px;
    }

    .publicacao-estado.realizado {
        background: #F0F1F0;
        color: #65716A;
    }

    /* VAZIO */

    .publicacoes-vazias {
        max-width: 650px;
        margin: auto;
        text-align: center;
        padding: 60px 25px;
        background: white;
        border: 1px solid #E8ECE8;
        border-radius: 16px;
    }

    .publicacoes-vazias .icone {
        font-size: 45px;
        margin-bottom: 15px;
    }

    .publicacoes-vazias h3 {
        font-family: 'Lora', serif;
        font-size: 23px;
        color: #174D3A;
        margin-bottom: 12px;
    }

    .publicacoes-vazias p {
        font-size: 13px;
        line-height: 1.8;
        color: #77847C;
    }

    /* CTA */

    .noticias-cta {
        margin-top: 65px;
        background: #174D3A;
        border-radius: 18px;
        padding: 45px 30px;
        text-align: center;
        color: white;
    }

    .noticias-cta h2 {
        font-family: 'Lora', serif;
        font-size: 28px;
        margin-bottom: 12px;
    }

    .noticias-cta p {
        color: #D6E4DC;
        font-size: 14px;
        line-height: 1.8;
        margin-bottom: 22px;
    }

    .noticias-cta a {
        display: inline-block;
        background: #C69B54;
        color: white;
        padding: 13px 24px;
        border-radius: 7px;
        text-decoration: none;
        font-size: 12px;
        font-weight: 800;
        transition: .2s;
    }

    .noticias-cta a:hover {
        background: #D9AD68;
        transform: translateY(-2px);
    }

    @media(max-width: 950px) {
        .publicacoes-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media(max-width: 600px) {
        .publicacoes-grid {
            grid-template-columns: 1fr;
        }

        .noticias-hero {
            min-height: 280px;
        }

        .noticias-container {
            padding-top: 45px;
        }

        .noticias-intro h2 {
            font-size: 27px;
        }

        .noticias-tabs {
            gap: 8px;
        }

        .noticias-tab {
            padding: 12px 16px;
            font-size: 12px;
        }

        .publicacao-imagem {
            height: 205px;
        }

        .noticias-cta h2 {
            font-size: 23px;
        }
    }
</style>

<div class="noticias-page">

    <!-- HERO -->
    <section class="noticias-hero">

        <div class="noticias-hero-content">

            <span class="etiqueta">Informação e comunidade</span>

            <h1>Notícias e Eventos da nossa escola</h1>

            <p>
                Fique por dentro das novidades, actividades,
                acontecimentos e momentos especiais da Escola Nova Geração.
            </p>

        </div>

    </section>

    <!-- CONTEÚDO -->
    <section class="noticias-container">

        <div class="noticias-intro">

            <span>Fique informado</span>

            <h2>O que acontece na nossa escola</h2>

            <p>
                Acompanhe as nossas publicações e descubra os eventos
                que fazem parte da vida da nossa comunidade escolar.
            </p>

        </div>

        <!-- SEPARADORES -->
        <nav class="noticias-tabs">

            <a
                href="noticias.php?secao=noticias"
                class="noticias-tab <?= $secao === 'noticias' ? 'active' : '' ?>"
            >
                Notícias
                <span class="tab-contador"><?= count($noticias) ?></span>
            </a>

            <a
                href="noticias.php?secao=eventos"
                class="noticias-tab <?= $secao === 'eventos' ? 'active' : '' ?>"
            >
                Eventos
                <span class="tab-contador"><?= count($eventos) ?></span>
            </a>

        </nav>

        <?php if ($secao === 'noticias'): ?>

            <!-- NOTÍCIAS -->

            <?php if (!empty($noticias)): ?>

                <div class="publicacoes-grid">

                    <?php foreach ($noticias as $noticia): ?>

                        <?php
                        $descricao = !empty($noticia['resumo'])
                            ? $noticia['resumo']
                            : strip_tags($noticia['conteudo']);

                        $descricao = trim($descricao);

                        if (mb_strlen($descricao) > 160) {
                            $descricao = mb_substr($descricao, 0, 160) . '...';
                        }

                        $imagemNoticia = !empty($noticia['imagem'])
                            ? 'imagens/noticias/' . rawurlencode(basename($noticia['imagem']))
                            : null;
                        ?>

                        <article class="publicacao-card">

                            <div class="publicacao-imagem">

                                <?php if ($imagemNoticia): ?>

                                    <img
                                        src="<?= escaparPublico($imagemNoticia) ?>"
                                        alt="<?= escaparPublico($noticia['titulo']) ?>"
                                        loading="lazy"
                                    >

                                <?php else: ?>

                                    <div class="publicacao-sem-imagem">
                                        ✦
                                    </div>

                                <?php endif; ?>

                            </div>

                            <div class="publicacao-conteudo">

                                <span class="publicacao-categoria">
                                    Notícia
                                </span>

                                <h3>
                                    <?= escaparPublico($noticia['titulo']) ?>
                                </h3>

                                <p class="publicacao-descricao">
                                    <?= escaparPublico($descricao) ?>
                                </p>

                                <div class="publicacao-info">
                                    <strong>Escola Nova Geração</strong>
                                    <br>
                                    Educação que transforma.
                                </div>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="publicacoes-vazias">

                    <div class="icone">📰</div>

                    <h3>Ainda não existem notícias publicadas</h3>

                    <p>
                        Estamos a preparar novidades para partilhar
                        consigo. Volte em breve para acompanhar as
                        notícias da nossa escola.
                    </p>

                </div>

            <?php endif; ?>

        <?php else: ?>

            <!-- EVENTOS -->

            <?php if (!empty($eventos)): ?>

                <div class="publicacoes-grid">

                    <?php foreach ($eventos as $evento): ?>

                        <?php
                        $timestamp = strtotime($evento['data_inicio']);

                        $mesesAbreviados = [
                            1 => 'Jan', 2 => 'Fev', 3 => 'Mar',
                            4 => 'Abr', 5 => 'Mai', 6 => 'Jun',
                            7 => 'Jul', 8 => 'Ago', 9 => 'Set',
                            10 => 'Out', 11 => 'Nov', 12 => 'Dez'
                        ];

                        $dia = date('d', $timestamp);
                        $mes = $mesesAbreviados[(int) date('n', $timestamp)];

                        $descricaoEvento = strip_tags($evento['descricao']);
                        $descricaoEvento = trim($descricaoEvento);

                        if (mb_strlen($descricaoEvento) > 160) {
                            $descricaoEvento = mb_substr($descricaoEvento, 0, 160) . '...';
                        }

                        $imagemEvento = !empty($evento['imagem'])
                            ? 'imagens/eventos/' . rawurlencode(basename($evento['imagem']))
                            : null;
                        ?>

                        <article class="publicacao-card">

                            <div class="publicacao-imagem">

                                <?php if ($imagemEvento): ?>

                                    <img
                                        src="<?= escaparPublico($imagemEvento) ?>"
                                        alt="<?= escaparPublico($evento['titulo']) ?>"
                                        loading="lazy"
                                    >

                                <?php else: ?>

                                    <div class="publicacao-sem-imagem">
                                        📅
                                    </div>

                                <?php endif; ?>

                            </div>

                            <div class="publicacao-conteudo">

                                <?php if ($evento['estado'] === 'Agendado'): ?>

                                    <span class="publicacao-estado">
                                        Evento agendado
                                    </span>

                                <?php else: ?>

                                    <span class="publicacao-estado realizado">
                                        Evento realizado
                                    </span>

                                <?php endif; ?>

                                <h3>
                                    <?= escaparPublico($evento['titulo']) ?>
                                </h3>

                                <p class="publicacao-descricao">
                                    <?= escaparPublico($descricaoEvento) ?>
                                </p>

                                <div class="publicacao-info">

                                    <strong>Data:</strong>
                                    <?= escaparPublico(dataPublica($evento['data_inicio'])) ?>

                                    <br>

                                    <strong>Hora:</strong>
                                    <?= date('H:i', $timestamp) ?>

                                    <?php if (!empty($evento['data_fim'])): ?>

                                        <br>

                                        <strong>Termina:</strong>
                                        <?= date('d/m/Y H:i', strtotime($evento['data_fim'])) ?>

                                    <?php endif; ?>

                                    <br>

                                    <strong>Local:</strong>

                                    <?= !empty($evento['local_evento'])
                                        ? escaparPublico($evento['local_evento'])
                                        : 'Local a anunciar' ?>

                                </div>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="publicacoes-vazias">

                    <div class="icone">📅</div>

                    <h3>Ainda não existem eventos publicados</h3>

                    <p>
                        Estamos a preparar novas actividades para a
                        nossa comunidade escolar. Volte em breve!
                    </p>

                </div>

            <?php endif; ?>

        <?php endif; ?>

        <!-- CHAMADA PARA MATRÍCULAS -->
        <div class="noticias-cta">

            <h2>Faça parte da Escola Nova Geração!</h2>

            <p>
                Proporcione aos seus filhos uma educação de qualidade,
                num ambiente de aprendizagem, crescimento e transformação.
            </p>

            <a href="matriculas.php">
                Solicitar matrícula
            </a>

        </div>

    </section>

</div>

<?php require_once 'includes/footer.php'; ?>
