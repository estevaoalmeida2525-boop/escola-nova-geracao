
<?php
$titulo = $titulo ?? 'Início';
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($titulo) ?> | Escola Nova Geração</title>

    <meta name="description" content="Escola Nova Geração - Educação de qualidade, formação e excelência académica.">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Lora:wght@400;500;600;700&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="css/style.css">
</head>

<body>

<div class="scroll-progress" id="scrollProgress"></div>

<header class="site-header" id="siteHeader">
    <div class="container nav-container">

        <a href="index.php" class="brand">
            <span class="brand-symbol">NG</span>
            <span class="brand-text">
                <strong>ESCOLA NOVA GERAÇÃO</strong>
                <small>EDUCAÇÃO E EXCELÊNCIA</small>
            </span>
        </a>

        <button class="menu-toggle" id="menuToggle"
                aria-label="Abrir menu" aria-expanded="false">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <nav class="main-nav" id="mainNav">
            <a href="index.php" class="active">Início</a>
            <a href="sobre.php">A Escola</a>
            <a href="classes.php">Ensino</a>
            <a href="noticias.php">Notícias</a>
            <a href="melhores-alunos.php">Excelência</a>
            <a href="contactos.php">Contactos</a>
            <a href="consultar-matricula.php">Consultar matrícula</a>
            <a href="matriculas.php" class="nav-button">Matricular-se</a>
        </nav>

    </div>
</header>

<main class="page-content">
