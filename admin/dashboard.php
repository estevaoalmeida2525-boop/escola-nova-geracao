
<?php

session_start();

require_once __DIR__ . '/../config/conexao.php';

// Proteger o painel
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

// Confirmar administrador
$stmt = $pdo->prepare("
    SELECT id, nome, email, nivel, estado
    FROM administradores
    WHERE id = :id
    LIMIT 1
");

$stmt->execute([':id' => $_SESSION['admin_id']]);
$admin = $stmt->fetch();

if (!$admin || $admin['estado'] !== 'Ativo') {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

$_SESSION['admin_nome'] = $admin['nome'];
$_SESSION['admin_nivel'] = $admin['nivel'];

function limpar($valor) {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function contar($pdo, $sql, $parametros = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return (int) $stmt->fetchColumn();
}

function formatarData($data) {
    if (!$data) {
        return '—';
    }

    return date('d/m/Y · H:i', strtotime($data));
}

try {

    // ESTATÍSTICAS DAS MATRÍCULAS

    $totalMatriculas = contar(
        $pdo,
        "SELECT COUNT(*) FROM matriculas"
    );

    $pendentes = contar(
        $pdo,
        "SELECT COUNT(*) FROM matriculas WHERE estado = 'Pendente'"
    );

    $aprovadas = contar(
        $pdo,
        "SELECT COUNT(*) FROM matriculas WHERE estado = 'Aprovada'"
    );

    $rejeitadas = contar(
        $pdo,
        "SELECT COUNT(*) FROM matriculas WHERE estado = 'Rejeitada'"
    );

    // ESTATÍSTICAS GERAIS

    $totalAlunos = contar(
        $pdo,
        "SELECT COUNT(*) FROM alunos"
    );

    $totalNoticias = contar(
        $pdo,
        "SELECT COUNT(*) FROM noticias"
    );

    // ESTATÍSTICAS DAS MENSAGENS

    $totalMensagens = contar(
        $pdo,
        "SELECT COUNT(*) FROM mensagens_contacto"
    );

    $mensagensNovas = contar(
        $pdo,
        "SELECT COUNT(*) FROM mensagens_contacto WHERE estado = 'Nova'"
    );

    $mensagensLidas = contar(
        $pdo,
        "SELECT COUNT(*) FROM mensagens_contacto WHERE estado = 'Lida'"
    );

    $mensagensRespondidas = contar(
        $pdo,
        "SELECT COUNT(*) FROM mensagens_contacto WHERE estado = 'Respondida'"
    );

    $mensagensArquivadas = contar(
        $pdo,
        "SELECT COUNT(*) FROM mensagens_contacto WHERE estado = 'Arquivada'"
    );

    // Matrículas dos últimos 30 dias

    $matriculasMes = contar(
        $pdo,
        "SELECT COUNT(*) FROM matriculas
         WHERE data_submissao >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
    );

    // MATRÍCULAS RECENTES

    $stmt = $pdo->query("
        SELECT
            id,
            nome_aluno,
            classe_pretendida,
            nome_encarregado,
            telefone,
            estado,
            data_submissao
        FROM matriculas
        ORDER BY data_submissao DESC
        LIMIT 10
    ");

    $matriculasRecentes = $stmt->fetchAll();

    // DISTRIBUIÇÃO POR CLASSE

    $stmt = $pdo->query("
        SELECT classe_pretendida, COUNT(*) AS total
        FROM matriculas
        GROUP BY classe_pretendida
        ORDER BY COUNT(*) DESC
    ");

    $distribuicaoClasses = $stmt->fetchAll();

    // ÚLTIMAS MENSAGENS RECEBIDAS

    $stmt = $pdo->query("
        SELECT
            id,
            nome,
            email,
            telefone,
            assunto,
            mensagem,
            estado,
            data_envio
        FROM mensagens_contacto
        ORDER BY data_envio DESC
        LIMIT 5
    ");

    $mensagensRecentes = $stmt->fetchAll();

} catch (PDOException $e) {

    error_log('Erro ao carregar dashboard: ' . $e->getMessage());

    exit('Não foi possível carregar os dados do painel administrativo.');
}

// PERCENTAGENS DAS MATRÍCULAS

$percentagemPendente = $totalMatriculas > 0
    ? round(($pendentes / $totalMatriculas) * 100)
    : 0;

$percentagemAprovada = $totalMatriculas > 0
    ? round(($aprovadas / $totalMatriculas) * 100)
    : 0;

$percentagemRejeitada = $totalMatriculas > 0
    ? round(($rejeitadas / $totalMatriculas) * 100)
    : 0;

// GRÁFICO CIRCULAR

$inicio = 0;

$anguloPendente = $percentagemPendente * 3.6;
$anguloAprovada = $percentagemAprovada * 3.6;

$fimPendente = $inicio + $anguloPendente;
$fimAprovada = $fimPendente + $anguloAprovada;

$graficoCircular = "conic-gradient(
    #d9a441 0deg {$fimPendente}deg,
    #27966b {$fimPendente}deg {$fimAprovada}deg,
    #d65c5c {$fimAprovada}deg 360deg
)";

$classesJson = json_encode(
    $distribuicaoClasses,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

$iniciais = strtoupper(
    mb_substr($admin['nome'], 0, 1, 'UTF-8')
);

// CLASSES VISUAIS DOS ESTADOS DAS MENSAGENS

$classeEstadoMensagem = [
    'Nova' => 'status-nova',
    'Lida' => 'status-lida',
    'Respondida' => 'status-respondida',
    'Arquivada' => 'status-arquivada'
];

?>

<!DOCTYPE html>
<html lang="pt">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | Escola Nova Geração</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>

        :root {
            --verde: #174D3A;
            --verde-escuro: #103b2c;
            --verde-claro: #eaf3ee;
            --verde-medio: #27966b;
            --dourado: #d9a441;
            --vermelho: #d65c5c;
            --fundo: #f5f7f6;
            --branco: #ffffff;
            --texto: #24332c;
            --cinza: #87928c;
            --borda: #e9eeeb;
            --sombra: 0 5px 25px rgba(24, 57, 41, .045);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--fundo);
            color: var(--texto);
        }

        button, input, select {
            font: inherit;
        }

        a {
            text-decoration: none;
        }

        /* ESTRUTURA */

        .app {
            min-height: 100vh;
        }

        .sidebar {
            width: 260px;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            z-index: 100;
            display: flex;
            flex-direction: column;
            background: var(--verde-escuro);
            color: white;
            padding: 27px 18px;
            transition: transform .3s ease;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 8px 27px;
            border-bottom: 1px solid rgba(255,255,255,.12);
        }

        .brand-icon {
            width: 45px;
            height: 45px;
            display: grid;
            place-items: center;
            border-radius: 12px;
            background: var(--dourado);
            color: white;
            font-family: 'Manrope', sans-serif;
            font-weight: 800;
            font-size: 17px;
        }

        .brand-text strong {
            display: block;
            font-size: 12px;
            letter-spacing: .4px;
        }

        .brand-text small {
            display: block;
            color: #b9cec2;
            font-size: 10px;
            margin-top: 5px;
        }

        .menu-label {
            color: #91b09e;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.5px;
            margin: 30px 12px 13px;
        }

        .menu {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 13px 14px;
            border-radius: 9px;
            color: #c8d9cf;
            font-size: 13px;
            font-weight: 500;
            transition: .2s;
        }

        .menu a:hover,
        .menu a.active {
            background: rgba(255,255,255,.12);
            color: white;
        }

        .menu a.active {
            box-shadow: inset 3px 0 var(--dourado);
        }

        .menu-icon {
            width: 20px;
            text-align: center;
            font-size: 17px;
        }

        .menu-badge {
            margin-left: auto;
            min-width: 22px;
            height: 22px;
            padding: 0 5px;
            display: grid;
            place-items: center;
            border-radius: 20px;
            background: var(--dourado);
            color: white;
            font-size: 10px;
            font-weight: 700;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 20px;
            border-top: 1px solid rgba(255,255,255,.12);
        }

        .sidebar-school {
            padding: 13px;
            margin-bottom: 12px;
            border-radius: 10px;
            background: rgba(255,255,255,.08);
        }

        .sidebar-school strong {
            display: block;
            font-size: 11px;
            margin-bottom: 5px;
        }

        .sidebar-school small {
            color: #b9cec2;
            font-size: 10px;
        }

        .logout {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px;
            color: #ffd6d6;
            font-size: 13px;
            border-radius: 8px;
        }

        .logout:hover {
            background: rgba(255,255,255,.08);
        }

        /* CONTEÚDO */

        .main {
            margin-left: 260px;
            min-height: 100vh;
            padding: 30px 36px 40px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 32px;
        }

        .page-title h1 {
            font-family: 'Manrope', sans-serif;
            color: var(--verde);
            font-size: 25px;
            font-weight: 800;
            letter-spacing: -.8px;
        }

        .page-title p {
            color: var(--cinza);
            font-size: 13px;
            margin-top: 6px;
        }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .date-box {
            text-align: right;
        }

        .date-box strong {
            display: block;
            color: var(--texto);
            font-size: 12px;
        }

        .date-box small {
            display: block;
            color: var(--cinza);
            font-size: 11px;
            margin-top: 4px;
        }

        .profile {
            display: flex;
            align-items: center;
            gap: 10px;
            padding-left: 17px;
            border-left: 1px solid var(--borda);
        }

        .profile-avatar {
            width: 42px;
            height: 42px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: var(--verde);
            color: white;
            font-weight: 700;
        }

        .profile-info strong {
            display: block;
            font-size: 12px;
        }

        .profile-info small {
            display: block;
            margin-top: 4px;
            color: var(--cinza);
            font-size: 10px;
            text-transform: capitalize;
        }

        .mobile-menu {
            display: none;
            width: 40px;
            height: 40px;
            border: 0;
            border-radius: 9px;
            background: white;
            color: var(--verde);
            font-size: 21px;
            cursor: pointer;
        }

        /* BOAS-VINDAS */

        .welcome {
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            padding: 27px 30px;
            margin-bottom: 28px;
            border-radius: 15px;
            background: linear-gradient(115deg, #174d3a, #28664d);
            color: white;
        }

        .welcome::after {
            content: "";
            position: absolute;
            width: 230px;
            height: 230px;
            right: 60px;
            top: -120px;
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 50%;
            box-shadow: 0 0 0 25px rgba(255,255,255,.035),
                        0 0 0 50px rgba(255,255,255,.025);
        }

        .welcome-content {
            position: relative;
            z-index: 1;
        }

        .welcome small {
            color: #d3e5da;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .welcome h2 {
            font-family: 'Manrope', sans-serif;
            font-size: 23px;
            margin: 8px 0;
        }

        .welcome p {
            color: #d3e5da;
            font-size: 12px;
        }

        .welcome-link {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 17px;
            border-radius: 8px;
            background: white;
            color: var(--verde);
            font-size: 12px;
            font-weight: 700;
            transition: .2s;
        }

        .welcome-link:hover {
            transform: translateY(-2px);
        }

        /* SECÇÕES */

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 17px;
        }

        .section-heading h2 {
            font-family: 'Manrope', sans-serif;
            color: var(--texto);
            font-size: 16px;
            font-weight: 800;
        }

        .section-heading p {
            color: var(--cinza);
            font-size: 11px;
            margin-top: 5px;
        }

        .section-heading a {
            color: var(--verde);
            font-size: 11px;
            font-weight: 700;
        }

        /* CARTÕES */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 29px;
        }

        .stat-card {
            padding: 20px;
            background: white;
            border: 1px solid var(--borda);
            border-radius: 13px;
            box-shadow: var(--sombra);
            transition: transform .25s, box-shadow .25s;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 28px rgba(24,57,41,.08);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 17px;
        }

        .stat-label {
            color: var(--cinza);
            font-size: 11px;
            font-weight: 600;
        }

        .stat-icon {
            width: 38px;
            height: 38px;
            display: grid;
            place-items: center;
            border-radius: 10px;
            background: var(--verde-claro);
            color: var(--verde);
            font-size: 17px;
        }

        .stat-card.gold .stat-icon {
            background: #fff4df;
            color: #bd8521;
        }

        .stat-card.red .stat-icon {
            background: #fff0f0;
            color: var(--vermelho);
        }

        .stat-number {
            display: block;
            color: var(--texto);
            font-family: 'Manrope', sans-serif;
            font-size: 29px;
            font-weight: 800;
            line-height: 1;
        }

        .stat-bottom {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            margin-top: 13px;
            color: var(--cinza);
            font-size: 10px;
        }

        .stat-bottom strong {
            color: var(--verde-medio);
            font-weight: 700;
        }

        .stat-link {
            display: inline-block;
            margin-top: 12px;
            color: var(--verde);
            font-size: 11px;
            font-weight: 700;
        }

        /* GRÁFICOS */

        .analytics-grid {
            display: grid;
            grid-template-columns: 1fr 1.4fr;
            gap: 17px;
            margin-bottom: 29px;
        }

        .panel {
            padding: 23px;
            border: 1px solid var(--borda);
            border-radius: 13px;
            background: white;
            box-shadow: var(--sombra);
        }

        .panel-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            margin-bottom: 22px;
        }

        .panel-header h3 {
            font-family: 'Manrope', sans-serif;
            font-size: 14px;
            color: var(--texto);
        }

        .panel-header p {
            margin-top: 5px;
            color: var(--cinza);
            font-size: 10px;
        }

        .chart-area {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 28px;
            min-height: 185px;
        }

        .donut {
            width: 155px;
            height: 155px;
            flex-shrink: 0;
            position: relative;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: <?= $graficoCircular ?>;
        }

        .donut::after {
            content: "";
            position: absolute;
            width: 112px;
            height: 112px;
            border-radius: 50%;
            background: white;
        }

        .donut-center {
            position: relative;
            z-index: 1;
            text-align: center;
        }

        .donut-center strong {
            display: block;
            color: var(--texto);
            font-family: 'Manrope', sans-serif;
            font-size: 25px;
        }

        .donut-center small {
            color: var(--cinza);
            font-size: 9px;
        }

        .legend {
            display: flex;
            flex-direction: column;
            gap: 17px;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 9px;
            color: var(--cinza);
            font-size: 11px;
        }

        .legend-dot {
            width: 9px;
            height: 9px;
            flex-shrink: 0;
            border-radius: 50%;
        }

        .legend-item strong {
            display: block;
            color: var(--texto);
            font-size: 13px;
            margin-top: 3px;
        }

        .bar-chart {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .bar-item {
            display: grid;
            grid-template-columns: 95px 1fr 30px;
            align-items: center;
            gap: 12px;
        }

        .bar-name {
            color: #68756e;
            font-size: 11px;
        }

        .bar-track {
            height: 9px;
            overflow: hidden;
            border-radius: 20px;
            background: #edf2ef;
        }

        .bar-fill {
            height: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg, #174d3a, #58a47d);
            transition: width .7s ease;
        }

        .bar-value {
            color: var(--texto);
            font-size: 11px;
            font-weight: 700;
            text-align: right;
        }

        .empty-chart {
            padding: 35px 10px;
            text-align: center;
            color: var(--cinza);
            font-size: 12px;
        }

        /* TABELAS */

        .table-panel {
            padding: 23px;
            border: 1px solid var(--borda);
            border-radius: 13px;
            background: white;
            box-shadow: var(--sombra);
        }

        .table-tools {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .search-box input,
        .filter-select {
            height: 37px;
            padding: 0 12px;
            border: 1px solid var(--borda);
            border-radius: 7px;
            outline: none;
            background: white;
            color: var(--texto);
            font-size: 11px;
        }

        .search-box input {
            width: 190px;
        }

        .search-box input:focus,
        .filter-select:focus {
            border-color: var(--verde);
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 720px;
        }

        .data-table th {
            padding: 13px 12px;
            text-align: left;
            color: var(--cinza);
            background: #f8faf9;
            border-bottom: 1px solid var(--borda);
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
        }

        .data-table td {
            padding: 15px 12px;
            border-bottom: 1px solid #f0f3f1;
            color: #56635c;
            font-size: 11px;
        }

        .data-table tbody tr {
            transition: background .2s;
        }

        .data-table tbody tr:hover {
            background: #f8fbf9;
        }

        .student-name {
            color: var(--texto);
            font-weight: 700;
        }

        .student-contact {
            display: block;
            color: var(--cinza);
            font-size: 10px;
            margin-top: 4px;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-pendente {
            background: #fff4df;
            color: #a87517;
        }

        .status-aprovada {
            background: #e6f5eb;
            color: #21804b;
        }

        .status-rejeitada {
            background: #fff0f0;
            color: #c04e4e;
        }

        /* ESTADOS DAS MENSAGENS */

        .status-nova {
            background: #fff4df;
            color: #a87517;
        }

        .status-lida {
            background: #eaf3ee;
            color: #174d3a;
        }

        .status-respondida {
            background: #e8f1ff;
            color: #3264a0;
        }

        .status-arquivada {
            background: #f0f0f0;
            color: #777;
        }

        .table-empty {
            padding: 35px !important;
            text-align: center;
            color: var(--cinza) !important;
        }

        .table-footer {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            padding-top: 17px;
            color: var(--cinza);
            font-size: 10px;
        }

        .message-row-new {
            background: #fffdf8;
        }

        .message-row-new td:first-child {
            border-left: 3px solid var(--dourado);
        }

        .message-action {
            display: inline-block;
            padding: 7px 11px;
            border-radius: 6px;
            background: var(--verde-claro);
            color: var(--verde);
            font-size: 10px;
            font-weight: 700;
            transition: .2s;
        }

        .message-action:hover {
            background: var(--verde);
            color: white;
        }

        /* ATALHOS */

        .quick-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-top: 27px;
        }

        .quick-card {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 17px;
            border: 1px solid var(--borda);
            border-radius: 11px;
            background: white;
            transition: .2s;
        }

        .quick-card:hover {
            border-color: #b7d3c2;
            transform: translateY(-3px);
        }

        .quick-icon {
            width: 39px;
            height: 39px;
            display: grid;
            place-items: center;
            border-radius: 10px;
            background: var(--verde-claro);
            color: var(--verde);
            font-size: 17px;
        }

        .quick-card strong {
            display: block;
            color: var(--texto);
            font-size: 11px;
        }

        .quick-card small {
            display: block;
            color: var(--cinza);
            font-size: 10px;
            margin-top: 4px;
        }

        .footer {
            padding-top: 30px;
            text-align: center;
            color: #9aa49e;
            font-size: 10px;
        }

        /* RESPONSIVIDADE */

        @media(max-width: 1200px) {

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .analytics-grid {
                grid-template-columns: 1fr;
            }

        }

        @media(max-width: 800px) {

            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.open {
                transform: translateX(0);
            }

            .main {
                margin-left: 0;
                padding: 22px 18px;
            }

            .mobile-menu {
                display: block;
            }

            .topbar {
                align-items: flex-start;
            }

            .topbar-left {
                display: flex;
                align-items: center;
                gap: 12px;
            }

            .date-box {
                display: none;
            }

        }

        @media(max-width: 550px) {

            .main {
                padding: 18px 12px;
            }

            .page-title h1 {
                font-size: 19px;
            }

            .page-title p {
                font-size: 11px;
            }

            .profile {
                padding-left: 9px;
            }

            .profile-info {
                display: none;
            }

            .welcome {
                align-items: flex-start;
                flex-direction: column;
                padding: 23px;
            }

            .welcome h2 {
                font-size: 19px;
            }

            .stats-grid {
                gap: 10px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-number {
                font-size: 24px;
            }

            .stat-label {
                font-size: 10px;
            }

            .stat-icon {
                width: 32px;
                height: 32px;
            }

            .chart-area {
                flex-direction: column;
                padding: 10px 0;
            }

            .legend {
                flex-direction: row;
                flex-wrap: wrap;
                justify-content: center;
                gap: 15px;
            }

            .bar-item {
                grid-template-columns: 80px 1fr 25px;
            }

            .panel,
            .table-panel {
                padding: 16px;
            }

            .table-tools {
                align-items: stretch;
                flex-direction: column;
                width: 100%;
            }

            .search-box input,
            .filter-select {
                width: 100%;
            }

            .section-heading {
                align-items: flex-start;
            }

            .quick-grid {
                grid-template-columns: 1fr;
            }

            .table-footer {
                flex-direction: column;
            }

        }

    </style>

</head>

<body>

<div class="app">

    <!-- MENU LATERAL -->

    <aside class="sidebar" id="sidebar">

        <div class="brand">

            <div class="brand-icon">NG</div>

            <div class="brand-text">
                <strong>ESCOLA NOVA GERAÇÃO</strong>
                <small>Gestão escolar</small>
            </div>

        </div>

        <p class="menu-label">MENU PRINCIPAL</p>

        <nav class="menu">

            <a href="dashboard.php" class="active">
                <span class="menu-icon">▦</span>
                Dashboard
            </a>

            <a href="matriculas/index.php">
                <span class="menu-icon">▤</span>
                Matrículas

                <?php if ($pendentes > 0): ?>
                    <span class="menu-badge">
                        <?= $pendentes > 99 ? '99+' : $pendentes ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="alunos/index.php">
                <span class="menu-icon">♙</span>
                Alunos
            </a>

            <a href="noticias/index.php">
                <span class="menu-icon">▧</span>
                Notícias
            </a>

            <a href="melhores-alunos/index.php">
                <span class="menu-icon">☆</span>
                Melhores alunos
            </a>

            <a href="eventos/index.php">
                <span class="menu-icon">▣</span>
                Eventos
            </a>

            <a href="mensagens/index.php">
                <span class="menu-icon">✉</span>
                Mensagens

                <?php if ($mensagensNovas > 0): ?>
                    <span class="menu-badge">
                        <?= $mensagensNovas > 99 ? '99+' : $mensagensNovas ?>
                    </span>
                <?php endif; ?>

            </a>

        </nav>

        <p class="menu-label">SISTEMA</p>

        <nav class="menu">

            <a href="../index.php" target="_blank" rel="noopener noreferrer">
                <span class="menu-icon">↗</span>
                Visitar website
            </a>

        </nav>

        <div class="sidebar-bottom">

            <div class="sidebar-school">
                <strong>Escola Nova Geração</strong>
                <small>Educação que transforma</small>
            </div>

            <a href="logout.php" class="logout">
                <span>⇥</span>
                Terminar sessão
            </a>

        </div>

    </aside>

    <!-- CONTEÚDO -->

    <main class="main">

        <!-- TOPO -->

        <header class="topbar">

            <div class="topbar-left">

                <button class="mobile-menu" id="mobileMenu" aria-label="Abrir menu">
                    ☰
                </button>

                <div class="page-title">
                    <h1>Dashboard</h1>
                    <p>Visão geral da administração escolar.</p>
                </div>

            </div>

            <div class="topbar-right">

                <div class="date-box">
                    <strong id="clock">--:--:--</strong>
                    <small id="date">A carregar data...</small>
                </div>

                <div class="profile">

                    <div class="profile-avatar">
                        <?= limpar($iniciais) ?>
                    </div>

                    <div class="profile-info">
                        <strong><?= limpar($admin['nome']) ?></strong>
                        <small><?= limpar($admin['nivel']) ?></small>
                    </div>

                </div>

            </div>

        </header>

        <!-- BOAS-VINDAS -->

        <section class="welcome">

            <div class="welcome-content">

                <small>Área administrativa</small>

                <h2>Olá, <?= limpar($admin['nome']) ?>! 👋</h2>

                <p>
                    Aqui está o resumo da actividade da sua escola.
                    Tenha um excelente dia de trabalho!
                </p>

            </div>

            <a href="matriculas/index.php" class="welcome-link">
                Gerir matrículas
                <span>→</span>
            </a>

        </section>

        <!-- ESTATÍSTICAS -->

        <div class="section-heading">

            <div>
                <h2>Indicadores gerais</h2>
                <p>Resumo dos principais dados da instituição.</p>
            </div>

        </div>

        <section class="stats-grid">

            <article class="stat-card">

                <div class="stat-top">
                    <span class="stat-label">Total de matrículas</span>
                    <span class="stat-icon">▤</span>
                </div>

                <strong class="stat-number"><?= $totalMatriculas ?></strong>

                <div class="stat-bottom">
                    <strong><?= $matriculasMes ?></strong>
                    candidaturas nos últimos 30 dias
                </div>

            </article>

            <article class="stat-card gold">

                <div class="stat-top">
                    <span class="stat-label">Matrículas pendentes</span>
                    <span class="stat-icon">◷</span>
                </div>

                <strong class="stat-number"><?= $pendentes ?></strong>

                <div class="stat-bottom">
                    <strong><?= $percentagemPendente ?>%</strong>
                    do total de candidaturas
                </div>

            </article>

            <article class="stat-card">

                <div class="stat-top">
                    <span class="stat-label">Matrículas aprovadas</span>
                    <span class="stat-icon">✓</span>
                </div>

                <strong class="stat-number"><?= $aprovadas ?></strong>

                <div class="stat-bottom">
                    <strong><?= $percentagemAprovada ?>%</strong>
                    do total de candidaturas
                </div>

            </article>

            <article class="stat-card red">

                <div class="stat-top">
                    <span class="stat-label">Matrículas rejeitadas</span>
                    <span class="stat-icon">×</span>
                </div>

                <strong class="stat-number"><?= $rejeitadas ?></strong>

                <div class="stat-bottom">
                    <strong><?= $percentagemRejeitada ?>%</strong>
                    do total de candidaturas
                </div>

            </article>

            <article class="stat-card">

                <div class="stat-top">
                    <span class="stat-label">Alunos registados</span>
                    <span class="stat-icon">♙</span>
                </div>

                <strong class="stat-number"><?= $totalAlunos ?></strong>

                <div class="stat-bottom">
                    Total de alunos na instituição
                </div>

            </article>

            <article class="stat-card">

                <div class="stat-top">
                    <span class="stat-label">Notícias registadas</span>
                    <span class="stat-icon">▧</span>
                </div>

                <strong class="stat-number"><?= $totalNoticias ?></strong>

                <div class="stat-bottom">
                    Conteúdos registados no sistema
                </div>

            </article>

            <!-- CARTÃO DE MENSAGENS -->

            <article class="stat-card <?= $mensagensNovas > 0 ? 'gold' : '' ?>">

                <div class="stat-top">
                    <span class="stat-label">Mensagens recebidas</span>
                    <span class="stat-icon">✉</span>
                </div>

                <strong class="stat-number">
                    <?= $totalMensagens ?>
                </strong>

                <div class="stat-bottom">

                    <?php if ($mensagensNovas > 0): ?>

                        <strong><?= $mensagensNovas ?> novas</strong>
                        aguardam leitura

                    <?php else: ?>

                        <strong>Tudo em dia</strong>
                        não existem mensagens novas

                    <?php endif; ?>

                </div>

                <a href="mensagens/index.php" class="stat-link">
                    Consultar mensagens →
                </a>

            </article>

        </section>

        <!-- GRÁFICOS -->

        <div class="section-heading">

            <div>
                <h2>Análise das matrículas</h2>
                <p>Visualização da situação das candidaturas.</p>
            </div>

        </div>

        <section class="analytics-grid">

            <!-- GRÁFICO CIRCULAR -->

            <article class="panel">

                <div class="panel-header">
                    <div>
                        <h3>Situação das matrículas</h3>
                        <p>Distribuição por estado de candidatura.</p>
                    </div>
                </div>

                <div class="chart-area">

                    <div class="donut">

                        <div class="donut-center">
                            <strong><?= $totalMatriculas ?></strong>
                            <small>Matrículas</small>
                        </div>

                    </div>

                    <div class="legend">

                        <div class="legend-item">
                            <span class="legend-dot" style="background:#d9a441"></span>
                            <div>
                                Pendentes
                                <strong><?= $pendentes ?></strong>
                            </div>
                        </div>

                        <div class="legend-item">
                            <span class="legend-dot" style="background:#27966b"></span>
                            <div>
                                Aprovadas
                                <strong><?= $aprovadas ?></strong>
                            </div>
                        </div>

                        <div class="legend-item">
                            <span class="legend-dot" style="background:#d65c5c"></span>
                            <div>
                                Rejeitadas
                                <strong><?= $rejeitadas ?></strong>
                            </div>
                        </div>

                    </div>

                </div>

            </article>

            <!-- DISTRIBUIÇÃO POR CLASSES -->

            <article class="panel">

                <div class="panel-header">
                    <div>
                        <h3>Matrículas por classe</h3>
                        <p>Distribuição das candidaturas recebidas.</p>
                    </div>
                </div>

                <div class="bar-chart" id="classChart">

                    <?php if (!empty($distribuicaoClasses)): ?>

                        <?php
                        $maiorTotal = max(array_column($distribuicaoClasses, 'total'));
                        ?>

                        <?php foreach ($distribuicaoClasses as $item): ?>

                            <?php
                            $largura = $maiorTotal > 0
                                ? ($item['total'] / $maiorTotal) * 100
                                : 0;
                            ?>

                            <div class="bar-item">

                                <span class="bar-name">
                                    <?= limpar($item['classe_pretendida']) ?>
                                </span>

                                <div class="bar-track">
                                    <div
                                        class="bar-fill"
                                        style="width: <?= $largura ?>%"
                                    ></div>
                                </div>

                                <span class="bar-value">
                                    <?= (int) $item['total'] ?>
                                </span>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty-chart">
                            Ainda não existem matrículas para apresentar.
                        </div>

                    <?php endif; ?>

                </div>

            </article>

        </section>

        <!-- TABELA DE MATRÍCULAS -->

        <section class="table-panel">

            <div class="section-heading">

                <div>
                    <h2>Matrículas recentes</h2>
                    <p>Últimas candidaturas submetidas à escola.</p>
                </div>

                <a href="matriculas/index.php">
                    Ver todas →
                </a>

            </div>

            <div class="table-tools" style="margin-bottom:18px">

                <div class="search-box">
                    <input
                        type="search"
                        id="searchTable"
                        placeholder="Pesquisar aluno ou encarregado..."
                    >
                </div>

                <select id="filterStatus" class="filter-select">
                    <option value="">Todos os estados</option>
                    <option value="Pendente">Pendente</option>
                    <option value="Aprovada">Aprovada</option>
                    <option value="Rejeitada">Rejeitada</option>
                </select>

            </div>

            <div class="table-wrapper">

                <table class="data-table" id="matriculasTable">

                    <thead>
                        <tr>
                            <th>Aluno</th>
                            <th>Classe pretendida</th>
                            <th>Encarregado</th>
                            <th>Data de envio</th>
                            <th>Estado</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (!empty($matriculasRecentes)): ?>

                            <?php foreach ($matriculasRecentes as $matricula): ?>

                                <tr
                                    data-search="<?= limpar($matricula['nome_aluno'] . ' ' . $matricula['nome_encarregado']) ?>"
                                    data-status="<?= limpar($matricula['estado']) ?>"
                                >

                                    <td>
                                        <span class="student-name">
                                            <?= limpar($matricula['nome_aluno']) ?>
                                        </span>

                                        <span class="student-contact">
                                            <?= limpar($matricula['telefone']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= limpar($matricula['classe_pretendida']) ?>
                                    </td>

                                    <td>
                                        <?= limpar($matricula['nome_encarregado']) ?>
                                    </td>

                                    <td>
                                        <?= formatarData($matricula['data_submissao']) ?>
                                    </td>

                                    <td>
                                        <span class="status status-<?= strtolower(limpar($matricula['estado'])) ?>">
                                            <?= limpar($matricula['estado']) ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5" class="table-empty">
                                    Ainda não existem matrículas registadas.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="table-footer">
                <span id="tableCount">
                    A apresentar <?= count($matriculasRecentes) ?> registos recentes.
                </span>

                <span>Escola Nova Geração</span>
            </div>

        </section>

        <!-- ÚLTIMAS MENSAGENS -->

        <section class="table-panel" style="margin-top:28px">

            <div class="section-heading">

                <div>
                    <h2>Últimas mensagens recebidas</h2>
                    <p>Contactos enviados pelos visitantes do website.</p>
                </div>

                <a href="mensagens/index.php">
                    Ver todas →
                </a>

            </div>

            <div class="table-wrapper">

                <table class="data-table">

                    <thead>

                        <tr>
                            <th>Remetente</th>
                            <th>Assunto</th>
                            <th>Data de envio</th>
                            <th>Estado</th>
                            <th>Acção</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (!empty($mensagensRecentes)): ?>

                            <?php foreach ($mensagensRecentes as $mensagem): ?>

                                <tr class="<?= $mensagem['estado'] === 'Nova' ? 'message-row-new' : '' ?>">

                                    <td>

                                        <span class="student-name">
                                            <?= limpar($mensagem['nome']) ?>
                                        </span>

                                        <span class="student-contact">
                                            <?= limpar($mensagem['email']) ?>
                                        </span>

                                    </td>

                                    <td>
                                        <?= limpar($mensagem['assunto']) ?>
                                    </td>

                                    <td>
                                        <?= formatarData($mensagem['data_envio']) ?>
                                    </td>

                                    <td>

                                        <?php
                                        $classeEstado = $classeEstadoMensagem[$mensagem['estado']] ?? 'status-arquivada';
                                        ?>

                                        <span class="status <?= $classeEstado ?>">
                                            <?= limpar($mensagem['estado']) ?>
                                        </span>

                                    </td>

                                    <td>

                                        <a
                                            href="mensagens/ver.php?id=<?= (int) $mensagem['id'] ?>"
                                            class="message-action"
                                        >
                                            Consultar →
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5" class="table-empty">
                                    Ainda não existem mensagens recebidas.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="table-footer">

                <span>
                    A apresentar <?= count($mensagensRecentes) ?> mensagens recentes.
                </span>

                <span>
                    <?= $mensagensNovas ?> mensagens por ler
                </span>

            </div>

        </section>

        <!-- ATALHOS -->

        <div class="section-heading" style="margin-top:30px">

            <div>
                <h2>Acessos rápidos</h2>
                <p>Atalhos para as áreas de gestão.</p>
            </div>

        </div>

        <section class="quick-grid">

            <a href="matriculas/index.php" class="quick-card">

                <span class="quick-icon">▤</span>

                <span>
                    <strong>Gerir matrículas</strong>
                    <small>Consultar candidaturas</small>
                </span>

            </a>

            <a href="alunos/index.php" class="quick-card">

                <span class="quick-icon">♙</span>

                <span>
                    <strong>Gerir alunos</strong>
                    <small>Consultar estudantes</small>
                </span>

            </a>

            <a href="noticias/index.php" class="quick-card">

                <span class="quick-icon">▧</span>

                <span>
                    <strong>Gerir notícias</strong>
                    <small>Publicar conteúdos</small>
                </span>

            </a>

            <a href="mensagens/index.php" class="quick-card">

                <span class="quick-icon">✉</span>

                <span>
                    <strong>Gerir mensagens</strong>

                    <small>
                        <?= $mensagensNovas ?> mensagens novas
                    </small>
                </span>

            </a>

        </section>

        <footer class="footer">
            © <?= date('Y') ?> Escola Nova Geração · Educação que transforma.
        </footer>

    </main>

</div>

<script>

// RELÓGIO E DATA

function atualizarRelogio() {

    const agora = new Date();

    document.getElementById('clock').textContent =
        agora.toLocaleTimeString('pt-PT');

    document.getElementById('date').textContent =
        agora.toLocaleDateString('pt-PT', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric'
        });

}

atualizarRelogio();
setInterval(atualizarRelogio, 1000);


// MENU PARA TELEMÓVEIS

const sidebar = document.getElementById('sidebar');
const mobileMenu = document.getElementById('mobileMenu');

mobileMenu.addEventListener('click', function() {
    sidebar.classList.toggle('open');
});


// FECHAR MENU AO CLICAR FORA DELE

document.addEventListener('click', function(event) {

    if (
        window.innerWidth <= 800 &&
        !sidebar.contains(event.target) &&
        !mobileMenu.contains(event.target)
    ) {
        sidebar.classList.remove('open');
    }

});


// PESQUISA E FILTRO DA TABELA DE MATRÍCULAS

const searchInput = document.getElementById('searchTable');
const filterStatus = document.getElementById('filterStatus');
const tableRows = document.querySelectorAll('#matriculasTable tbody tr[data-search]');
const tableCount = document.getElementById('tableCount');

function filtrarTabela() {

    const pesquisa = searchInput.value.toLowerCase().trim();
    const estado = filterStatus.value;

    let visiveis = 0;

    tableRows.forEach(function(linha) {

        const texto = linha.dataset.search.toLowerCase();
        const estadoLinha = linha.dataset.status;

        const correspondePesquisa = texto.includes(pesquisa);
        const correspondeEstado = !estado || estadoLinha === estado;

        if (correspondePesquisa && correspondeEstado) {

            linha.style.display = '';
            visiveis++;

        } else {

            linha.style.display = 'none';

        }

    });

    tableCount.textContent =
        'A apresentar ' + visiveis + ' de ' + tableRows.length + ' registos recentes.';

}

searchInput.addEventListener('input', filtrarTabela);
filterStatus.addEventListener('change', filtrarTabela);

</script>

</body>
</html>
