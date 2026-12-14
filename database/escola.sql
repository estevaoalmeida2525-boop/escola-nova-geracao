
-- =========================================================
-- ESCOLA NOVA GERAÇÃO
-- BASE DE DADOS COMPLETA DO SISTEMA
-- =========================================================

CREATE DATABASE IF NOT EXISTS escola_nova_geracao
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE escola_nova_geracao;

-- =========================================================
-- 1. TABELA DE ADMINISTRADORES
-- =========================================================

CREATE TABLE IF NOT EXISTS administradores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    palavra_passe VARCHAR(255) NOT NULL,
    nivel ENUM('superadmin', 'admin', 'editor') NOT NULL DEFAULT 'admin',
    estado ENUM('Ativo', 'Inativo') NOT NULL DEFAULT 'Ativo',
    ultimo_acesso DATETIME DEFAULT NULL,
    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================================
-- 2. TABELA DE ALUNOS
-- =========================================================

CREATE TABLE IF NOT EXISTS alunos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    numero_processo VARCHAR(50) NOT NULL UNIQUE,
    nome_completo VARCHAR(150) NOT NULL,
    data_nascimento DATE NOT NULL,
    genero VARCHAR(20) NOT NULL,
    classe VARCHAR(50) NOT NULL,
    ano_letivo VARCHAR(9) NOT NULL,
    nome_encarregado VARCHAR(150) NOT NULL,
    telefone_encarregado VARCHAR(30) NOT NULL,
    email_encarregado VARCHAR(150) DEFAULT NULL,
    endereco VARCHAR(255) NOT NULL,
    fotografia VARCHAR(255) DEFAULT NULL,
    estado ENUM('Ativo', 'Inativo', 'Transferido') NOT NULL DEFAULT 'Ativo',
    data_registo TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================================
-- 3. TABELA DE MATRÍCULAS
-- =========================================================

CREATE TABLE IF NOT EXISTS matriculas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    numero_consulta VARCHAR(32) DEFAULT NULL,
    codigo_consulta_hash VARCHAR(255) DEFAULT NULL,
    nome_aluno VARCHAR(150) NOT NULL,
    data_nascimento DATE NOT NULL,
    genero VARCHAR(20) NOT NULL,
    classe_pretendida VARCHAR(50) NOT NULL,
    ano_letivo VARCHAR(9) NOT NULL,
    nome_encarregado VARCHAR(150) NOT NULL,
    parentesco VARCHAR(50) NOT NULL,
    telefone VARCHAR(30) NOT NULL,
    email VARCHAR(150) DEFAULT NULL,
    endereco VARCHAR(255) NOT NULL,
    observacoes TEXT DEFAULT NULL,
    estado ENUM('Pendente', 'Aprovada', 'Rejeitada') NOT NULL DEFAULT 'Pendente',
    aluno_id INT UNSIGNED DEFAULT NULL,
    data_submissao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_matricula_aluno
        FOREIGN KEY (aluno_id)
        REFERENCES alunos(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    INDEX idx_matriculas_estado (estado),
    INDEX idx_matriculas_ano (ano_letivo),
    UNIQUE INDEX uq_matriculas_numero_consulta (numero_consulta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================================
-- 4. TABELA DE NOTÍCIAS
-- =========================================================

CREATE TABLE IF NOT EXISTS noticias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL UNIQUE,
    resumo TEXT DEFAULT NULL,
    conteudo LONGTEXT NOT NULL,
    imagem VARCHAR(255) DEFAULT NULL,
    estado ENUM('Rascunho', 'Publicado', 'Arquivado') NOT NULL DEFAULT 'Rascunho',
    autor_id INT UNSIGNED DEFAULT NULL,
    data_publicacao DATETIME DEFAULT NULL,
    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    data_actualizacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_noticia_admin
        FOREIGN KEY (autor_id)
        REFERENCES administradores(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    INDEX idx_noticias_estado (estado),
    INDEX idx_noticias_publicacao (data_publicacao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================================
-- 5. TABELA DE MELHORES ALUNOS
-- =========================================================

CREATE TABLE IF NOT EXISTS melhores_alunos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aluno_id INT UNSIGNED NOT NULL,
    media DECIMAL(5,2) NOT NULL,
    ano_letivo VARCHAR(9) NOT NULL,
    descricao TEXT DEFAULT NULL,
    estado ENUM('Publicado', 'Oculto') NOT NULL DEFAULT 'Publicado',
    data_registo TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_melhor_aluno
        FOREIGN KEY (aluno_id)
        REFERENCES alunos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    UNIQUE KEY uk_melhor_aluno_ano (aluno_id, ano_letivo),
    INDEX idx_melhores_ano (ano_letivo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================================
-- 6. TABELA DE EVENTOS
-- =========================================================

CREATE TABLE IF NOT EXISTS eventos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(200) NOT NULL,
    descricao LONGTEXT NOT NULL,
    local_evento VARCHAR(200) DEFAULT NULL,
    imagem VARCHAR(255) DEFAULT NULL,
    data_inicio DATETIME NOT NULL,
    data_fim DATETIME DEFAULT NULL,
    estado ENUM('Agendado', 'Realizado', 'Cancelado') NOT NULL DEFAULT 'Agendado',
    autor_id INT UNSIGNED DEFAULT NULL,
    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_evento_admin
        FOREIGN KEY (autor_id)
        REFERENCES administradores(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    INDEX idx_eventos_data (data_inicio),
    INDEX idx_eventos_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================================
-- 7. TABELA DE MENSAGENS DE CONTACTO
-- =========================================================

CREATE TABLE IF NOT EXISTS mensagens_contacto (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL,
    telefone VARCHAR(30) DEFAULT NULL,
    assunto VARCHAR(200) NOT NULL,
    mensagem TEXT NOT NULL,
    estado ENUM('Nova', 'Lida', 'Respondida', 'Arquivada') NOT NULL DEFAULT 'Nova',
    data_envio TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_mensagens_estado (estado),
    INDEX idx_mensagens_data (data_envio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================================
-- 8. TABELA DE CONFIGURAÇÕES DA ESCOLA
-- =========================================================

CREATE TABLE IF NOT EXISTS configuracoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome_escola VARCHAR(200) NOT NULL DEFAULT 'Escola Nova Geração',
    slogan VARCHAR(255) DEFAULT 'Educação que transforma',
    telefone VARCHAR(50) DEFAULT NULL,
    email VARCHAR(150) DEFAULT NULL,
    endereco VARCHAR(255) DEFAULT NULL,
    logotipo VARCHAR(255) DEFAULT NULL,
    facebook VARCHAR(255) DEFAULT NULL,
    instagram VARCHAR(255) DEFAULT NULL,
    whatsapp VARCHAR(50) DEFAULT NULL,
    data_actualizacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================================
-- 9. CONFIGURAÇÃO INICIAL DA ESCOLA
-- =========================================================

INSERT INTO configuracoes (
    nome_escola,
    slogan
)
SELECT
    'Escola Nova Geração',
    'Educação que transforma'
WHERE NOT EXISTS (
    SELECT 1 FROM configuracoes
);


-- =========================================================
-- FIM DA BASE DE DADOS
-- =========================================================
