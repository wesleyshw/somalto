-- Somalto — Sistema de Controle Financeiro
-- Esquema do banco (MySQL 8+ / MariaDB 10.4+). Aplicado por database/instalar.php.
-- Regra RNF02: nenhum registro é apagado. Triggers BEFORE DELETE bloqueiam exclusões.

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Tabelas do documento: usuarios, categorias, fontes_renda, dividas, movimentacoes
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS usuarios (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome                 VARCHAR(120) NOT NULL,
    email                VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    senha_hash           VARCHAR(255) NOT NULL,
    saldo                DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    onboarding_concluido TINYINT(1)   NOT NULL DEFAULT 0,
    email_confirmado_em  DATETIME     NULL,
    lembrete_email       TINYINT(1)   NOT NULL DEFAULT 0,
    -- Troca de e-mail pedida ao admin: só vale após a carência, se o endereço atual não cancelar
    email_pendente       VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    email_pendente_ate   DATETIME     NULL,
    -- Conta de demonstração ("Experimentar sem cadastro"): dados fictícios, anonimizada após 24 h
    demo                 TINYINT(1)   NOT NULL DEFAULT 0,
    -- Prova do aceite (LGPD Art. 8º, § 2º; Art. 6º, X): versão dos Termos/Política e declaração de maioridade
    termos_versao        VARCHAR(20)  NULL,
    termos_aceitos_em    DATETIME     NULL,
    status               ENUM('ativo','suspenso','encerrado') NOT NULL DEFAULT 'ativo',
    versao_sessao        INT UNSIGNED NOT NULL DEFAULT 1,
    encerrado_em         DATETIME     NULL,
    criado_em            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usuarios_email (email),
    KEY ix_usuarios_demo (demo, status, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categorias (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id  INT UNSIGNED NOT NULL,
    nome        VARCHAR(60)  NOT NULL,
    orcamento   DECIMAL(14,2) NULL, -- limite de gastos por mês (opcional)
    status      ENUM('ativa','inativa') NOT NULL DEFAULT 'ativa',
    criado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categorias_usuario_nome (usuario_id, nome),
    UNIQUE KEY uq_categorias_id_dono (id, usuario_id),
    CONSTRAINT fk_categorias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fontes_renda (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id      INT UNSIGNED NOT NULL,
    nome            VARCHAR(120) NOT NULL,
    tipo            ENUM('salario','aluguel','autonomo','investimento','beneficio','outro') NOT NULL DEFAULT 'outro',
    valor_previsto  DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    dia_recebimento TINYINT UNSIGNED NULL,
    recorrente      TINYINT(1) NOT NULL DEFAULT 0,
    status          ENUM('ativa','inativa') NOT NULL DEFAULT 'ativa',
    inativada_em    DATETIME NULL,
    criado_em       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_fontes_usuario_status (usuario_id, status),
    UNIQUE KEY uq_fontes_id_dono (id, usuario_id),
    CONSTRAINT fk_fontes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dividas (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id          INT UNSIGNED NOT NULL,
    categoria_id        INT UNSIGNED NULL,
    descricao           VARCHAR(160) NOT NULL,
    credor              VARCHAR(120) NOT NULL,
    valor_total         DECIMAL(14,2) NOT NULL,
    num_parcelas        SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    valor_parcela       DECIMAL(14,2) NOT NULL,
    parcelas_pagas      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    pago_parcela_atual  DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    dia_vencimento      TINYINT UNSIGNED NOT NULL,
    vencimento          DATE NOT NULL,
    multa_pct           DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    juros_mes_pct       DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    recorrente          TINYINT(1) NOT NULL DEFAULT 0,
    recorrencia_ativa   TINYINT(1) NOT NULL DEFAULT 0,
    recorrencia_id      INT UNSIGNED NULL,
    referencia          CHAR(7) NULL,
    status              ENUM('pendente','liquidada','cancelada') NOT NULL DEFAULT 'pendente',
    liquidada_em        DATETIME NULL,
    cancelada_em        DATETIME NULL,
    criado_em           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_dividas_usuario_status (usuario_id, status, vencimento),
    UNIQUE KEY uq_dividas_recorrencia_ref (recorrencia_id, referencia),
    UNIQUE KEY uq_dividas_id_dono (id, usuario_id),
    -- Chaves compostas (id, usuario_id): o banco garante que a categoria/recorrência é do mesmo usuário.
    CONSTRAINT fk_dividas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT,
    CONSTRAINT fk_dividas_categoria_dono FOREIGN KEY (categoria_id, usuario_id) REFERENCES categorias (id, usuario_id) ON DELETE RESTRICT,
    CONSTRAINT fk_dividas_recorrencia_dono FOREIGN KEY (recorrencia_id, usuario_id) REFERENCES dividas (id, usuario_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Importação de extrato bancário (OFX/CSV): um registro por arquivo importado
CREATE TABLE IF NOT EXISTS importacoes (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id      INT UNSIGNED NOT NULL,
    formato         ENUM('ofx','csv','pdf') NOT NULL,
    arquivo_nome    VARCHAR(120) NOT NULL,
    arquivo_hash    CHAR(64) NOT NULL,
    qtd_lidas       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    qtd_importadas  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    total_entradas  DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_saidas    DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    criado_em       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_importacoes_usuario (usuario_id, criado_em),
    UNIQUE KEY uq_importacoes_id_dono (id, usuario_id),
    CONSTRAINT fk_importacoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS movimentacoes (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id        INT UNSIGNED NOT NULL,
    tipo              ENUM('saldo_inicial','recebimento','pagamento','estorno') NOT NULL,
    natureza          ENUM('entrada','saida') NOT NULL,
    valor             DECIMAL(14,2) NOT NULL,
    valor_principal   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    valor_encargos    DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    descricao         VARCHAR(200) NOT NULL,
    data_movimento    DATE NOT NULL,
    status            ENUM('efetivada','prevista','cancelada','estornada') NOT NULL DEFAULT 'efetivada',
    fonte_id          INT UNSIGNED NULL,
    divida_id         INT UNSIGNED NULL,
    categoria_id      INT UNSIGNED NULL,
    estorno_de_id     INT UNSIGNED NULL,
    referencia        CHAR(7) NULL,
    importacao_id     INT UNSIGNED NULL,
    -- Identidade da linha do extrato importado (evita importar duas vezes)
    import_chave      CHAR(64) NULL,
    -- Fotografia da dívida antes do pagamento (para estorno exato)
    divida_antes_parcelas_pagas     SMALLINT UNSIGNED NULL,
    divida_antes_pago_parcela_atual DECIMAL(14,2) NULL,
    divida_antes_vencimento         DATE NULL,
    divida_antes_status             VARCHAR(12) NULL,
    criado_em         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    efetivada_em      DATETIME NULL,
    atualizado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_mov_usuario_data (usuario_id, data_movimento, id),
    KEY ix_mov_usuario_status (usuario_id, status),
    KEY ix_mov_divida (divida_id, status),
    UNIQUE KEY uq_mov_fonte_ref (fonte_id, referencia),
    UNIQUE KEY uq_mov_estorno_de (estorno_de_id),
    UNIQUE KEY uq_mov_import (usuario_id, import_chave),
    UNIQUE KEY uq_mov_id_dono (id, usuario_id),
    -- Chaves compostas (id, usuario_id): nenhuma movimentação aponta para registro de outro usuário.
    CONSTRAINT fk_mov_usuario        FOREIGN KEY (usuario_id)                REFERENCES usuarios (id)                  ON DELETE RESTRICT,
    CONSTRAINT fk_mov_fonte_dono     FOREIGN KEY (fonte_id, usuario_id)      REFERENCES fontes_renda (id, usuario_id)  ON DELETE RESTRICT,
    CONSTRAINT fk_mov_divida_dono    FOREIGN KEY (divida_id, usuario_id)     REFERENCES dividas (id, usuario_id)       ON DELETE RESTRICT,
    CONSTRAINT fk_mov_categoria_dono FOREIGN KEY (categoria_id, usuario_id)  REFERENCES categorias (id, usuario_id)    ON DELETE RESTRICT,
    CONSTRAINT fk_mov_estorno_dono   FOREIGN KEY (estorno_de_id, usuario_id) REFERENCES movimentacoes (id, usuario_id) ON DELETE RESTRICT,
    CONSTRAINT fk_mov_importacao_dono FOREIGN KEY (importacao_id, usuario_id) REFERENCES importacoes (id, usuario_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Tabelas de evolução (produção): e-mail, auditoria, limites de tentativas
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS tokens_email (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id  INT UNSIGNED NOT NULL,
    tipo        ENUM('confirmacao','redefinicao','cancelar_email') NOT NULL,
    token_hash  CHAR(64) NOT NULL,
    expira_em   DATETIME NOT NULL,
    usado_em    DATETIME NULL,
    criado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tokens_hash (token_hash),
    KEY ix_tokens_usuario (usuario_id, tipo),
    CONSTRAINT fk_tokens_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Metas de economia (evolução): quanto a pessoa quer juntar e até quando. O dinheiro guardado
-- fica reservado dentro do saldo (não sai dele), e concluir ou cancelar a meta libera a reserva.
CREATE TABLE IF NOT EXISTS metas (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id    INT UNSIGNED NOT NULL,
    nome          VARCHAR(80) NOT NULL,
    valor_alvo    DECIMAL(14,2) NOT NULL,
    data_alvo     DATE NULL,
    status        ENUM('ativa','concluida','cancelada') NOT NULL DEFAULT 'ativa',
    encerrada_em  DATETIME NULL,
    criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_metas_usuario (usuario_id, status),
    UNIQUE KEY uq_metas_id_dono (id, usuario_id),
    CONSTRAINT fk_metas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Histórico de cada meta: guardar (soma) e retirar (subtrai). Nunca apagado (RNF02).
CREATE TABLE IF NOT EXISTS metas_movimentos (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id  INT UNSIGNED NOT NULL,
    meta_id     INT UNSIGNED NOT NULL,
    tipo        ENUM('guardar','retirar') NOT NULL,
    valor       DECIMAL(14,2) NOT NULL,
    data        DATE NOT NULL,
    criado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_metas_mov_meta (meta_id, data),
    CONSTRAINT fk_metas_mov_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT,
    CONSTRAINT fk_metas_mov_meta_dono FOREIGN KEY (meta_id, usuario_id) REFERENCES metas (id, usuario_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auditoria (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id  INT UNSIGNED NULL,
    acao        VARCHAR(60) NOT NULL,
    detalhes    TEXT NULL,
    ip          VARCHAR(45) NULL,
    user_agent  VARCHAR(255) NULL,
    criado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_auditoria_usuario (usuario_id, criado_em),
    CONSTRAINT fk_auditoria_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS limites (
    chave         CHAR(64) NOT NULL,
    contagem      INT UNSIGNED NOT NULL DEFAULT 0,
    janela_inicio DATETIME NOT NULL,
    bloqueado_ate DATETIME NULL,
    PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
