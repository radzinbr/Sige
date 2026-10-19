
-- =========================================================
-- SISTEMA ESCOLAR - BANCO PARA DESENVOLVIMENTO
-- MariaDB / MySQL
-- ATENCAO: use apenas em ambiente local de desenvolvimento.
-- =========================================================

CREATE DATABASE IF NOT EXISTS sistema_escolar
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE sistema_escolar;

-- Descomente APENAS se quiser apagar os dados e recriar tudo:
-- SET FOREIGN_KEY_CHECKS = 0;
-- DROP TABLE IF EXISTS presencas, chamadas, notas, avaliacoes,
--     matriculas, disciplinas_turmas, disciplinas, turmas,
--     alunos, professores;
-- SET FOREIGN_KEY_CHECKS = 1;

-- =========================================================
-- TABELA: ALUNOS
-- =========================================================

CREATE TABLE IF NOT EXISTS alunos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    matricula VARCHAR(30) NOT NULL UNIQUE,
    nome_completo VARCHAR(150) NOT NULL,
    data_nascimento DATE NULL,
    cpf VARCHAR(14) NULL UNIQUE,
    rg VARCHAR(20) NULL,
    sexo ENUM('M', 'F', 'Outro', 'Nao informado')
        NOT NULL DEFAULT 'Nao informado',
    email VARCHAR(150) NULL,
    telefone VARCHAR(25) NULL,
    cep VARCHAR(9) NULL,
    logradouro VARCHAR(150) NULL,
    numero VARCHAR(20) NULL,
    complemento VARCHAR(100) NULL,
    bairro VARCHAR(100) NULL,
    cidade VARCHAR(100) NULL,
    estado CHAR(2) NULL,
    status ENUM('ativo', 'inativo', 'transferido', 'concluido')
        NOT NULL DEFAULT 'ativo',
    excluido_em DATETIME NULL DEFAULT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =========================================================
-- TABELA: PROFESSORES
-- =========================================================

CREATE TABLE IF NOT EXISTS professores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome_completo VARCHAR(150) NOT NULL,
    cpf VARCHAR(14) NULL UNIQUE,
    email VARCHAR(150) NULL,
    telefone VARCHAR(25) NULL,
    especialidade VARCHAR(120) NULL,
    status ENUM('ativo', 'inativo')
        NOT NULL DEFAULT 'ativo',
    excluido_em DATETIME NULL DEFAULT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =========================================================
-- TABELA: TURMAS
-- =========================================================

CREATE TABLE IF NOT EXISTS turmas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(80) NOT NULL,
    ano_letivo YEAR NOT NULL,
    serie VARCHAR(50) NULL,
    turno ENUM('manha', 'tarde', 'noite', 'integral')
        NOT NULL DEFAULT 'manha',
    sala VARCHAR(30) NULL,
    capacidade SMALLINT UNSIGNED NULL,
    status ENUM('ativa', 'inativa', 'concluida')
        NOT NULL DEFAULT 'ativa',
    excluido_em DATETIME NULL DEFAULT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_turma_ano (nome, ano_letivo)
) ENGINE=InnoDB;

-- =========================================================
-- TABELA: DISCIPLINAS
-- =========================================================

CREATE TABLE IF NOT EXISTS disciplinas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE,
    descricao TEXT NULL,
    carga_horaria SMALLINT UNSIGNED NULL,
    status ENUM('ativa', 'inativa')
        NOT NULL DEFAULT 'ativa',
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =========================================================
-- TABELA: DISCIPLINAS_TURMAS
-- Relaciona disciplinas, turmas e professores.
-- =========================================================

CREATE TABLE IF NOT EXISTS disciplinas_turmas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    turma_id INT UNSIGNED NOT NULL,
    disciplina_id INT UNSIGNED NOT NULL,
    professor_id INT UNSIGNED NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_dt_turma
        FOREIGN KEY (turma_id)
        REFERENCES turmas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_dt_disciplina
        FOREIGN KEY (disciplina_id)
        REFERENCES disciplinas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_dt_professor
        FOREIGN KEY (professor_id)
        REFERENCES professores(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,

    UNIQUE KEY uq_turma_disciplina_professor
        (turma_id, disciplina_id, professor_id)
) ENGINE=InnoDB;

-- =========================================================
-- TABELA: MATRICULAS
-- =========================================================

CREATE TABLE IF NOT EXISTS matriculas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aluno_id INT UNSIGNED NOT NULL,
    turma_id INT UNSIGNED NOT NULL,
    ano_letivo YEAR NOT NULL,
    data_matricula DATE NOT NULL,
    status ENUM('ativa', 'trancada', 'cancelada', 'concluida')
        NOT NULL DEFAULT 'ativa',
    observacoes TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_matricula_aluno
        FOREIGN KEY (aluno_id)
        REFERENCES alunos(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_matricula_turma
        FOREIGN KEY (turma_id)
        REFERENCES turmas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    UNIQUE KEY uq_aluno_ano_letivo (aluno_id, ano_letivo)
) ENGINE=InnoDB;

-- =========================================================
-- TABELA: CHAMADAS
-- =========================================================

CREATE TABLE IF NOT EXISTS chamadas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    disciplina_turma_id INT UNSIGNED NOT NULL,
    data_aula DATE NOT NULL,
    conteudo VARCHAR(255) NULL,
    observacoes TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_chamada_disciplina_turma
        FOREIGN KEY (disciplina_turma_id)
        REFERENCES disciplinas_turmas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    UNIQUE KEY uq_chamada_aula
        (disciplina_turma_id, data_aula)
) ENGINE=InnoDB;

-- =========================================================
-- TABELA: PRESENCAS
-- =========================================================

CREATE TABLE IF NOT EXISTS presencas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chamada_id INT UNSIGNED NOT NULL,
    matricula_id INT UNSIGNED NOT NULL,
    status ENUM('presente', 'falta', 'justificada', 'atraso')
        NOT NULL DEFAULT 'presente',
    observacao VARCHAR(255) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_presenca_chamada
        FOREIGN KEY (chamada_id)
        REFERENCES chamadas(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    CONSTRAINT fk_presenca_matricula
        FOREIGN KEY (matricula_id)
        REFERENCES matriculas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    UNIQUE KEY uq_presenca_chamada_matricula
        (chamada_id, matricula_id)
) ENGINE=InnoDB;

-- =========================================================
-- TABELA: AVALIACOES
-- =========================================================

CREATE TABLE IF NOT EXISTS avaliacoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    disciplina_turma_id INT UNSIGNED NOT NULL,
    titulo VARCHAR(120) NOT NULL,
    tipo ENUM('prova', 'trabalho', 'atividade', 'participacao', 'outro')
        NOT NULL DEFAULT 'prova',
    data_avaliacao DATE NULL,
    valor_maximo DECIMAL(6,2) NOT NULL DEFAULT 10.00,
    descricao TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_avaliacao_disciplina_turma
        FOREIGN KEY (disciplina_turma_id)
        REFERENCES disciplinas_turmas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =========================================================
-- TABELA: NOTAS
-- =========================================================

CREATE TABLE IF NOT EXISTS notas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    avaliacao_id INT UNSIGNED NOT NULL,
    matricula_id INT UNSIGNED NOT NULL,
    nota DECIMAL(6,2) NULL,
    observacao VARCHAR(255) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_nota_avaliacao
        FOREIGN KEY (avaliacao_id)
        REFERENCES avaliacoes(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    CONSTRAINT fk_nota_matricula
        FOREIGN KEY (matricula_id)
        REFERENCES matriculas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    UNIQUE KEY uq_nota_avaliacao_matricula
        (avaliacao_id, matricula_id)
) ENGINE=InnoDB;

-- =========================================================
-- DADOS DE EXEMPLO OPCIONAIS
-- Descomente os INSERTs abaixo caso queira testar.
-- =========================================================

-- INSERT INTO alunos (
--     matricula, nome_completo, data_nascimento, email
-- ) VALUES (
--     '2026-0001', 'Aluno de Exemplo', '2008-05-15',
--     'aluno@example.com'
-- );

-- INSERT INTO professores (
--     nome_completo, email, especialidade
-- ) VALUES (
--     'Professor de Exemplo', 'professor@example.com',
--     'Matematica'
-- );

-- INSERT INTO turmas (
--     nome, ano_letivo, serie, turno
-- ) VALUES (
--     '1A', 2026, '1º Ano', 'manha'
-- );

-- INSERT INTO disciplinas (
--     nome, carga_horaria
-- ) VALUES (
--     'Matematica', 80
-- );
```
