
<?php
require_once 'config/conexao.php';

// Buscar melhores alunos activos
try {
    $stmt = $pdo->prepare("
        SELECT
            ma.id,
            ma.media,
            ma.ano_letivo,
            ma.descricao,
            a.nome_completo,
            a.classe,
            a.fotografia
        FROM melhores_alunos ma
        INNER JOIN alunos a ON a.id = ma.aluno_id
        WHERE ma.estado = 'Publicado'
        AND a.estado = 'Ativo'
        ORDER BY ma.ano_letivo DESC, ma.media DESC
    ");

    $stmt->execute();
    $melhoresAlunos = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log('Erro ao carregar melhores alunos: ' . $e->getMessage());
    $melhoresAlunos = [];
}

// Organizar alunos por ano lectivo
$alunosPorAno = [];

foreach ($melhoresAlunos as $aluno) {
    $ano = $aluno['ano_letivo'];
    $alunosPorAno[$ano][] = $aluno;
}

require_once 'includes/header.php';
?>

<style>
    .melhores-hero {
        background:
            linear-gradient(120deg, rgba(16,59,44,.96), rgba(23,77,58,.88)),
            url('imagens/escola-hero.jpg') center/cover;
        padding: 100px 20px;
        text-align: center;
        color: #fff;
        position: relative;
        overflow: hidden;
    }

    .melhores-hero::before {
        content: "";
        position: absolute;
        width: 300px;
        height: 300px;
        border: 1px solid rgba(255,255,255,.12);
        border-radius: 50%;
        top: -150px;
        right: -70px;
    }

    .melhores-hero .hero-label {
        display: inline-block;
        color: #F0C879;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 2px;
        text-transform: uppercase;
        margin-bottom: 18px;
    }

    .melhores-hero h1 {
        font-family: 'Lora', serif;
        font-size: clamp(34px, 5vw, 55px);
        margin-bottom: 18px;
        position: relative;
    }

    .melhores-hero p {
        max-width: 650px;
        margin: 0 auto;
        color: #E0EAE3;
        font-size: 16px;
        line-height: 1.8;
    }

    .melhores-intro {
        text-align: center;
        max-width: 750px;
        margin: 0 auto 45px;
    }

    .melhores-intro span {
        display: inline-block;
        color: #B4873D;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 2px;
        text-transform: uppercase;
        margin-bottom: 12px;
    }

    .melhores-intro h2 {
        color: #174D3A;
        font-family: 'Lora', serif;
        font-size: clamp(26px, 4vw, 36px);
        margin-bottom: 15px;
    }

    .melhores-intro p {
        color: #718078;
        font-size: 14px;
        line-height: 1.8;
    }

    .melhores-section {
        padding: 75px 20px;
        background: #F7F8F6;
    }

    .melhores-container {
        max-width: 1200px;
        margin: 0 auto;
    }

    .ano-bloco {
        margin-bottom: 65px;
    }

    .ano-heading {
        display: flex;
        align-items: center;
        gap: 15px;
        margin-bottom: 27px;
    }

    .ano-heading h3 {
        font-family: 'Lora', serif;
        color: #174D3A;
        font-size: 23px;
    }

    .ano-heading span {
        background: #E9E4D5;
        color: #82632F;
        padding: 7px 13px;
        border-radius: 30px;
        font-size: 11px;
        font-weight: 700;
    }

    .alunos-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 25px;
    }

    .aluno-card {
        background: #fff;
        border: 1px solid #E8ECE8;
        border-radius: 17px;
        overflow: hidden;
        transition: .3s ease;
        position: relative;
    }

    .aluno-card:hover {
        transform: translateY(-7px);
        box-shadow: 0 15px 35px rgba(23,77,58,.10);
    }

    .aluno-foto {
        height: 245px;
        background: #EAF1EC;
        position: relative;
        overflow: hidden;
    }

    .aluno-foto img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: .4s;
    }

    .aluno-card:hover .aluno-foto img {
        transform: scale(1.05);
    }

    .aluno-foto-placeholder {
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #174D3A;
        font-size: 65px;
        font-weight: 800;
        font-family: 'Lora', serif;
    }

    .aluno-classificacao {
        position: absolute;
        top: 15px;
        left: 15px;
        background: #D9A441;
        color: #174D3A;
        padding: 8px 13px;
        border-radius: 30px;
        font-size: 11px;
        font-weight: 800;
    }

    .aluno-info {
        padding: 24px;
    }

    .aluno-info h4 {
        color: #174D3A;
        font-family: 'Lora', serif;
        font-size: 20px;
        margin-bottom: 8px;
    }

    .aluno-classe {
        color: #8A958D;
        font-size: 12px;
        margin-bottom: 20px;
    }

    .aluno-dados {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 15px 0;
        border-top: 1px solid #EDF0ED;
        border-bottom: 1px solid #EDF0ED;
    }

    .aluno-dados small {
        display: block;
        color: #89948D;
        font-size: 10px;
        margin-bottom: 5px;
    }

    .aluno-dados strong {
        color: #174D3A;
        font-size: 17px;
        font-weight: 800;
    }

    .aluno-dados .media-destaque {
        color: #B4873D;
    }

    .aluno-descricao {
        color: #758178;
        font-size: 13px;
        line-height: 1.8;
        margin-top: 17px;
    }

    .sem-alunos {
        max-width: 650px;
        margin: 0 auto;
        background: white;
        border: 1px solid #E8ECE8;
        border-radius: 17px;
        padding: 55px 25px;
        text-align: center;
    }

    .sem-alunos .icone {
        font-size: 45px;
        margin-bottom: 18px;
    }

    .sem-alunos h3 {
        color: #174D3A;
        font-family: 'Lora', serif;
        font-size: 23px;
        margin-bottom: 12px;
    }

    .sem-alunos p {
        color: #7A887F;
        font-size: 14px;
        line-height: 1.8;
    }

    .mensagem-final {
        background: #174D3A;
        padding: 65px 20px;
        text-align: center;
        color: white;
    }

    .mensagem-final h2 {
        font-family: 'Lora', serif;
        font-size: clamp(25px, 4vw, 34px);
        margin-bottom: 15px;
    }

    .mensagem-final p {
        color: #D7E5DC;
        max-width: 650px;
        margin: 0 auto;
        line-height: 1.8;
        font-size: 14px;
    }

    @media(max-width: 900px) {
        .alunos-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media(max-width: 600px) {
        .melhores-hero {
            padding: 75px 20px;
        }

        .melhores-section {
            padding: 55px 15px;
        }

        .alunos-grid {
            grid-template-columns: 1fr;
        }

        .aluno-foto {
            height: 270px;
        }

        .ano-heading {
            flex-wrap: wrap;
        }
    }
</style>

<!-- Hero -->
<section class="melhores-hero">

    <span class="hero-label">Excelência e dedicação</span>

    <h1>Os Nossos Melhores Alunos</h1>

    <p>
        Celebramos o talento, a dedicação e o esforço dos nossos alunos,
        que diariamente demonstram que o sucesso é construído através
        do compromisso com a aprendizagem.
    </p>

</section>

<!-- Listagem -->
<section class="melhores-section">

    <div class="melhores-container">

        <div class="melhores-intro">
            <span>Orgulho da nossa escola</span>

            <h2>Excelência que merece reconhecimento</h2>

            <p>
                Conheça os alunos que se destacaram pelo seu desempenho
                académico e pelo compromisso com a sua formação.
                Cada conquista representa um motivo de orgulho para
                toda a comunidade escolar.
            </p>
        </div>

        <?php if (!empty($alunosPorAno)): ?>

            <?php foreach ($alunosPorAno as $ano => $alunos): ?>

                <div class="ano-bloco">

                    <div class="ano-heading">
                        <h3>Ano Lectivo <?= htmlspecialchars($ano) ?></h3>

                        <span>
                            <?= count($alunos) ?>
                            <?= count($alunos) === 1 ? 'aluno destacado' : 'alunos destacados' ?>
                        </span>
                    </div>

                    <div class="alunos-grid">

                        <?php foreach ($alunos as $indice => $aluno): ?>

                            <article class="aluno-card">

                                <div class="aluno-foto">

                                    <span class="aluno-classificacao">
                                        Destaque académico
                                    </span>

                                    <?php if (!empty($aluno['fotografia'])): ?>

                                        <img
                                            src="imagens/alunos/<?= htmlspecialchars(basename($aluno['fotografia'])) ?>"
                                            alt="<?= htmlspecialchars($aluno['nome_completo']) ?>"
                                            loading="lazy"
                                        >

                                    <?php else: ?>

                                        <div class="aluno-foto-placeholder">
                                            <?= htmlspecialchars(mb_strtoupper(mb_substr($aluno['nome_completo'], 0, 1))) ?>
                                        </div>

                                    <?php endif; ?>

                                </div>

                                <div class="aluno-info">

                                    <h4>
                                        <?= htmlspecialchars($aluno['nome_completo']) ?>
                                    </h4>

                                    <p class="aluno-classe">
                                        <?= htmlspecialchars($aluno['classe']) ?>
                                    </p>

                                    <div class="aluno-dados">

                                        <div>
                                            <small>Média final</small>

                                            <strong class="media-destaque">
                                                <?= number_format((float)$aluno['media'], 2, ',', '.') ?>
                                            </strong>
                                        </div>

                                        <div>
                                            <small>Reconhecimento</small>
                                            <strong>Excelência</strong>
                                        </div>

                                    </div>

                                    <?php if (!empty($aluno['descricao'])): ?>

                                        <p class="aluno-descricao">
                                            <?= nl2br(htmlspecialchars($aluno['descricao'])) ?>
                                        </p>

                                    <?php else: ?>

                                        <p class="aluno-descricao">
                                            Reconhecido pelo seu empenho,
                                            dedicação e excelente desempenho escolar.
                                        </p>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="sem-alunos">

                <div class="icone">🏆</div>

                <h3>Em breve, novos destaques!</h3>

                <p>
                    Estamos a preparar os próximos reconhecimentos
                    académicos. Volte em breve para conhecer os alunos
                    que se destacam na nossa escola.
                </p>

            </div>

        <?php endif; ?>

    </div>

</section>

<section class="mensagem-final">

    <h2>O sucesso começa com a educação</h2>

    <p>
        Na Escola Nova Geração, acreditamos no potencial de cada aluno.
        Continuamos empenhados em formar crianças e jovens preparados
        para construir um futuro de oportunidades e conquistas.
    </p>

</section>

<?php require_once 'includes/footer.php'; ?>
