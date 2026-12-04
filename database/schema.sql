PRAGMA foreign_keys = ON;

-- Mapeamento do diagrama de classes (herança por tabela da subclasse).
-- Campos extra preenchem atributos em branco no diagrama, no contexto do clube.

-- Usuário (idUsuario, Nome) + e-mail/senha/ativo para autenticação
CREATE TABLE IF NOT EXISTS usuarios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT CHECK (
        nome IS NULL
        OR (
            length(trim(nome)) BETWEEN 2 AND 20
            AND nome = trim(nome)
        )
    ),
    apelido TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE COLLATE NOCASE,
    senha_hash TEXT NOT NULL,
    ativo INTEGER NOT NULL DEFAULT 1 CHECK (ativo IN (0, 1)),
    email_verificado INTEGER NOT NULL DEFAULT 0 CHECK (email_verificado IN (0, 1)),
    emails_notificacao INTEGER NOT NULL DEFAULT 1 CHECK (emails_notificacao IN (0, 1)),
    criado_em TEXT NOT NULL DEFAULT (datetime('now')),
    atualizado_em TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS codigos_email (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id INTEGER NOT NULL,
    finalidade TEXT NOT NULL CHECK (finalidade IN ('verificar_email', 'redefinir_senha')),
    codigo_hash TEXT NOT NULL,
    tentativas INTEGER NOT NULL DEFAULT 0,
    expira_em TEXT NOT NULL,
    usado_em TEXT,
    criado_em TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_codigos_email_usuario
    ON codigos_email(usuario_id, finalidade);

-- Admin (especialização de Usuário)
CREATE TABLE IF NOT EXISTS admins (
    usuario_id INTEGER PRIMARY KEY,
    cargo TEXT NOT NULL DEFAULT 'administrador'
        CHECK (cargo IN ('administrador', 'moderador')),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

-- Participante (Foto, Bio, DataCadastro) + apelido e nível de jogo
CREATE TABLE IF NOT EXISTS participantes (
    usuario_id INTEGER PRIMARY KEY,
    foto TEXT,
    bio TEXT,
    mahjong_soul TEXT,
    riichi_city TEXT,
    tenhou TEXT,
    discord TEXT,
    data_cadastro TEXT NOT NULL DEFAULT (datetime('now')),
    apelido TEXT,
    nivel TEXT NOT NULL DEFAULT 'iniciante'
        CHECK (nivel IN ('iniciante', 'intermediario', 'avancado')),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

-- Evento (idEvento, Titulo, Descrição, Imagem, DataInicio, DataFim, Local)
-- Admin 1 — 0..* Evento (Cria)
-- tipo discrimina Torneio / Oficina / Encontro
CREATE TABLE IF NOT EXISTS eventos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    admin_id INTEGER NOT NULL,
    tipo TEXT NOT NULL CHECK (tipo IN ('torneio', 'oficina', 'encontro')),
    modalidade TEXT NOT NULL DEFAULT 'livre'
        CHECK (modalidade IN (
            'livre',
            '4_jogadores_leste',
            '4_jogadores_sul',
            '3_jogadores_leste',
            '3_jogadores_sul'
        )),
    titulo TEXT NOT NULL,
    descricao TEXT,
    imagem TEXT,
    data_inicio TEXT,
    data_fim TEXT,
    local TEXT,
    serie_id INTEGER,
    visivel INTEGER NOT NULL DEFAULT 1 CHECK (visivel IN (0, 1)),
    permite_partidas INTEGER NOT NULL DEFAULT 0 CHECK (permite_partidas IN (0, 1)),
    criado_em TEXT NOT NULL DEFAULT (datetime('now')),
    atualizado_em TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (admin_id) REFERENCES admins(usuario_id)
);

-- Cada linha é um dia do evento. data_inicio e data_fim do evento
-- guardam só o intervalo usado nas listagens.
CREATE TABLE IF NOT EXISTS evento_dias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    evento_id INTEGER NOT NULL,
    ordem INTEGER NOT NULL,
    data_inicio TEXT NOT NULL,
    data_fim TEXT,
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE,
    UNIQUE (evento_id, ordem)
);

CREATE INDEX IF NOT EXISTS idx_evento_dias_evento
    ON evento_dias(evento_id, data_inicio);

-- ListaParticipantes / Participa (N:N Evento ↔ Participante)
CREATE TABLE IF NOT EXISTS evento_participantes (
    evento_id INTEGER NOT NULL,
    participante_id INTEGER NOT NULL,
    inscrito_em TEXT NOT NULL DEFAULT (datetime('now')),
    status TEXT NOT NULL DEFAULT 'pendente'
        CHECK (status IN ('pendente', 'aprovado', 'cancelado')),
    suplente INTEGER NOT NULL DEFAULT 0 CHECK (suplente IN (0, 1)),
    ausente INTEGER NOT NULL DEFAULT 0 CHECK (ausente IN (0, 1)),
    PRIMARY KEY (evento_id, participante_id),
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE,
    FOREIGN KEY (participante_id) REFERENCES participantes(usuario_id)
);

-- Torneio: Regras, MaximoParticipantes, TaxaParticipacao + formato e premiação
CREATE TABLE IF NOT EXISTS torneios (
    evento_id INTEGER PRIMARY KEY,
    regras TEXT,
    maximo_participantes INTEGER,
    taxa_participacao REAL NOT NULL DEFAULT 0 CHECK (taxa_participacao >= 0),
    formato TEXT NOT NULL DEFAULT 'riichi'
        CHECK (formato IN ('riichi', 'hong_kong', 'sichuan', 'outro')),
    premiacao TEXT,
    pontuacao_inicial INTEGER NOT NULL DEFAULT 25000,
    pontuacao_retorno INTEGER NOT NULL DEFAULT 30000,
    uma TEXT,
    oka INTEGER,
    criterio_desempate TEXT NOT NULL DEFAULT 'pontuacao',
    jogadores_por_mesa INTEGER,
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE
);

-- Oficina: gerenciaPagamentos; tema, instrutor, vagas, carga horária, material, taxa
CREATE TABLE IF NOT EXISTS oficinas (
    evento_id INTEGER PRIMARY KEY,
    tema TEXT,
    instrutor TEXT,
    vagas INTEGER,
    carga_horaria_minutos INTEGER,
    material TEXT,
    taxa_inscricao REAL NOT NULL DEFAULT 0 CHECK (taxa_inscricao >= 0),
    premiacao TEXT,
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE
);

-- Encontro: ListaPartidas; mesas disponíveis e se é aberto ao público
CREATE TABLE IF NOT EXISTS encontros (
    evento_id INTEGER PRIMARY KEY,
    quantidade_mesas INTEGER,
    aberto_publico INTEGER NOT NULL DEFAULT 1 CHECK (aberto_publico IN (0, 1)),
    observacoes TEXT,
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE
);

-- Partida (idPartida, Modalidade) + status/mesa/observações
CREATE TABLE IF NOT EXISTS partidas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    modalidade TEXT NOT NULL DEFAULT 'riichi'
        CHECK (modalidade IN ('riichi', 'hong_kong', 'sichuan', 'outro')),
    tipo TEXT NOT NULL CHECK (tipo IN ('competitiva', 'casual')),
    status TEXT NOT NULL DEFAULT 'agendada'
        CHECK (status IN ('agendada', 'em_andamento', 'encerrada', 'cancelada')),
    mesa TEXT,
    observacoes TEXT,
    evento_id INTEGER,
    registrado_por INTEGER,
    formato TEXT CHECK (formato IS NULL OR formato IN (
        '4_jogadores_leste',
        '4_jogadores_sul',
        '3_jogadores_leste',
        '3_jogadores_sul'
    )),
    pontuacao_inicial INTEGER,
    palitos_riichi INTEGER,
    foto TEXT,
    criada_em TEXT NOT NULL DEFAULT (datetime('now')),
    atualizada_em TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (evento_id) REFERENCES eventos(id),
    FOREIGN KEY (registrado_por) REFERENCES usuarios(id)
);

-- Partida competitiva: HoraInicio, HoraFim + vínculo ao torneio e rodada
CREATE TABLE IF NOT EXISTS partidas_competitivas (
    partida_id INTEGER PRIMARY KEY,
    torneio_id INTEGER NOT NULL,
    hora_inicio TEXT,
    hora_fim TEXT,
    rodada INTEGER,
    FOREIGN KEY (partida_id) REFERENCES partidas(id) ON DELETE CASCADE,
    FOREIGN KEY (torneio_id) REFERENCES torneios(evento_id)
);

-- Convidado externo de um torneio. Não cria usuário na plataforma.
CREATE TABLE IF NOT EXISTS torneio_convidados (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    evento_id INTEGER NOT NULL,
    nome TEXT NOT NULL,
    apelido TEXT,
    observacoes TEXT,
    criado_por INTEGER,
    criado_em TEXT NOT NULL DEFAULT (datetime('now')),
    suplente INTEGER NOT NULL DEFAULT 0 CHECK (suplente IN (0, 1)),
    ausente INTEGER NOT NULL DEFAULT 0 CHECK (ausente IN (0, 1)),
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE,
    FOREIGN KEY (criado_por) REFERENCES usuarios(id)
);

CREATE INDEX IF NOT EXISTS idx_torneio_convidados_evento
    ON torneio_convidados(evento_id);

-- Liga um suplente ao jogador ausente que ele está substituindo.
CREATE TABLE IF NOT EXISTS torneio_substituicoes (
    evento_id INTEGER NOT NULL,
    suplente_chave TEXT NOT NULL,
    ausente_chave TEXT NOT NULL,
    PRIMARY KEY (evento_id, suplente_chave),
    UNIQUE (evento_id, ausente_chave),
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE
);

-- Rodada operacional do torneio.
CREATE TABLE IF NOT EXISTS torneio_rodadas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    evento_id INTEGER NOT NULL,
    numero INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'rascunho'
        CHECK (status IN ('rascunho', 'em_andamento', 'finalizada')),
    criada_em TEXT NOT NULL DEFAULT (datetime('now')),
    iniciada_em TEXT,
    finalizada_em TEXT,
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE,
    UNIQUE (evento_id, numero)
);

-- Mesa de uma rodada. O resultado fica na partida competitiva vinculada.
CREATE TABLE IF NOT EXISTS torneio_mesas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    rodada_id INTEGER NOT NULL,
    numero INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'aguardando'
        CHECK (status IN ('aguardando', 'em_andamento', 'aguardando_resultado', 'finalizada')),
    partida_id INTEGER,
    FOREIGN KEY (rodada_id) REFERENCES torneio_rodadas(id) ON DELETE CASCADE,
    FOREIGN KEY (partida_id) REFERENCES partidas(id),
    UNIQUE (rodada_id, numero)
);

CREATE TABLE IF NOT EXISTS torneio_mesa_lugares (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    mesa_id INTEGER NOT NULL,
    assento TEXT NOT NULL CHECK (assento IN ('leste', 'sul', 'oeste', 'norte')),
    participante_id INTEGER,
    convidado_id INTEGER,
    FOREIGN KEY (mesa_id) REFERENCES torneio_mesas(id) ON DELETE CASCADE,
    FOREIGN KEY (participante_id) REFERENCES participantes(usuario_id),
    FOREIGN KEY (convidado_id) REFERENCES torneio_convidados(id),
    UNIQUE (mesa_id, assento),
    CHECK (
        (participante_id IS NOT NULL AND convidado_id IS NULL)
        OR (participante_id IS NULL AND convidado_id IS NOT NULL)
    )
);

CREATE TABLE IF NOT EXISTS torneio_historico (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    evento_id INTEGER NOT NULL,
    usuario_id INTEGER,
    acao TEXT NOT NULL,
    detalhe TEXT NOT NULL,
    criado_em TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE INDEX IF NOT EXISTS idx_torneio_historico_evento
    ON torneio_historico(evento_id, id);

-- Partida casual: vínculo ao encontro (ListaPartidas do Encontro)
CREATE TABLE IF NOT EXISTS partidas_casuais (
    partida_id INTEGER PRIMARY KEY,
    encontro_id INTEGER NOT NULL,
    duracao_minutos INTEGER,
    FOREIGN KEY (partida_id) REFERENCES partidas(id) ON DELETE CASCADE,
    FOREIGN KEY (encontro_id) REFERENCES encontros(evento_id)
);

-- Jogadores de uma partida (resultado da mesa)
CREATE TABLE IF NOT EXISTS partida_jogadores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    partida_id INTEGER NOT NULL,
    participante_id INTEGER,
    nome_convidado TEXT,
    colocacao INTEGER,
    pontuacao INTEGER,
    validacao TEXT NOT NULL DEFAULT 'confirmada'
        CHECK (validacao IN ('pendente', 'confirmada', 'contestada')),
    motivo_contestacao TEXT,
    FOREIGN KEY (partida_id) REFERENCES partidas(id) ON DELETE CASCADE,
    FOREIGN KEY (participante_id) REFERENCES participantes(usuario_id),
    CHECK (
        (participante_id IS NOT NULL AND nome_convidado IS NULL)
        OR (
            participante_id IS NULL
            AND nome_convidado IS NOT NULL
            AND length(trim(nome_convidado)) > 0
        )
    )
);

-- Ranking (idUsuario, Pontuação) + posição e partidas jogadas
CREATE TABLE IF NOT EXISTS rankings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id INTEGER NOT NULL,
    pontuacao INTEGER NOT NULL DEFAULT 0,
    tipo TEXT NOT NULL CHECK (tipo IN ('competitivo', 'casual')),
    partidas_jogadas INTEGER NOT NULL DEFAULT 0,
    posicao INTEGER,
    atualizado_em TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Ranking competitivo: idTorneio (RankingTorneio)
CREATE TABLE IF NOT EXISTS rankings_competitivos (
    ranking_id INTEGER PRIMARY KEY,
    torneio_id INTEGER NOT NULL,
    usuario_id INTEGER NOT NULL,
    UNIQUE (torneio_id, usuario_id),
    FOREIGN KEY (ranking_id) REFERENCES rankings(id) ON DELETE CASCADE,
    FOREIGN KEY (torneio_id) REFERENCES torneios(evento_id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Ranking casual: idEncontro
CREATE TABLE IF NOT EXISTS rankings_casuais (
    ranking_id INTEGER PRIMARY KEY,
    encontro_id INTEGER NOT NULL,
    usuario_id INTEGER NOT NULL,
    UNIQUE (encontro_id, usuario_id),
    FOREIGN KEY (ranking_id) REFERENCES rankings(id) ON DELETE CASCADE,
    FOREIGN KEY (encontro_id) REFERENCES encontros(evento_id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- gerenciaPagamentos (Torneio e Oficina)
CREATE TABLE IF NOT EXISTS pagamentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    evento_id INTEGER NOT NULL,
    participante_id INTEGER NOT NULL,
    valor REAL NOT NULL CHECK (valor >= 0),
    status TEXT NOT NULL DEFAULT 'pendente'
        CHECK (status IN ('pendente', 'pago', 'isento', 'estornado')),
    forma TEXT CHECK (forma IS NULL OR forma IN ('pix', 'dinheiro', 'cartao', 'outro')),
    comprovante TEXT,
    pago_em TEXT,
    criado_em TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE,
    FOREIGN KEY (participante_id) REFERENCES participantes(usuario_id)
);

CREATE INDEX IF NOT EXISTS idx_eventos_admin ON eventos(admin_id);
CREATE INDEX IF NOT EXISTS idx_eventos_tipo ON eventos(tipo);
CREATE INDEX IF NOT EXISTS idx_evento_participantes_participante ON evento_participantes(participante_id);
CREATE INDEX IF NOT EXISTS idx_partidas_tipo ON partidas(tipo);
CREATE INDEX IF NOT EXISTS idx_partidas_competitivas_torneio ON partidas_competitivas(torneio_id);
CREATE INDEX IF NOT EXISTS idx_partidas_casuais_encontro ON partidas_casuais(encontro_id);
CREATE INDEX IF NOT EXISTS idx_partidas_evento ON partidas(evento_id);
CREATE INDEX IF NOT EXISTS idx_partida_jogadores_participante ON partida_jogadores(participante_id);
CREATE INDEX IF NOT EXISTS idx_rankings_usuario ON rankings(usuario_id);
CREATE INDEX IF NOT EXISTS idx_rankings_competitivos_torneio ON rankings_competitivos(torneio_id);
CREATE INDEX IF NOT EXISTS idx_rankings_casuais_encontro ON rankings_casuais(encontro_id);
CREATE INDEX IF NOT EXISTS idx_pagamentos_evento ON pagamentos(evento_id);

CREATE TABLE IF NOT EXISTS notificacoes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id INTEGER NOT NULL,
    chave TEXT NOT NULL,
    tipo TEXT NOT NULL,
    texto TEXT NOT NULL,
    href TEXT NOT NULL,
    ocorrido_em TEXT NOT NULL,
    dispensada_em TEXT,
    email_enviado INTEGER NOT NULL DEFAULT 0 CHECK (email_enviado IN (0, 1)),
    UNIQUE (usuario_id, chave),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_notificacoes_usuario ON notificacoes(usuario_id, ocorrido_em);

CREATE TABLE IF NOT EXISTS evento_fotos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    evento_id INTEGER NOT NULL,
    usuario_id INTEGER NOT NULL,
    mensagem TEXT NOT NULL,
    arquivo TEXT NOT NULL,
    criada_em TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_evento_fotos_evento ON evento_fotos(evento_id, id);

/*
-- ============================================
-- DADOS DE TESTE: PARTIDA CASUAL
-- ============================================

-- Criar encontro de teste, caso ainda não exista
INSERT INTO eventos (
    admin_id,
    tipo,
    titulo,
    descricao,
    local,
    permite_partidas
)
SELECT
    usuario_id,
    'encontro',
    'Encontro de teste',
    'Encontro criado para testar a tela de partidas.',
    'Sala do clube',
    1
FROM admins
WHERE NOT EXISTS (
    SELECT 1
    FROM eventos
    WHERE titulo = 'Encontro de teste'
      AND tipo = 'encontro'
)
ORDER BY usuario_id
LIMIT 1;

-- Criar o registro específico do encontro
INSERT INTO encontros (
    evento_id,
    quantidade_mesas,
    aberto_publico,
    observacoes
)
SELECT
    id,
    4,
    1,
    'Encontro para teste de partidas casuais.'
FROM eventos
WHERE titulo = 'Encontro de teste'
  AND tipo = 'encontro'
  AND NOT EXISTS (
      SELECT 1
      FROM encontros en
      WHERE en.evento_id = eventos.id
  );

-- Criar uma partida casual vinculada ao encontro

-- Criar uma partida casual de teste somente se ela não existir
INSERT INTO partidas (
    modalidade,
    tipo,
    status,
    mesa,
    observacoes
)
SELECT
    'riichi',
    'casual',
    'agendada',
    'Mesa 1',
    'Partida casual para teste da interface.'
WHERE NOT EXISTS (
    SELECT 1
    FROM partidas
    WHERE observacoes = 'Partida casual para teste da interface.'
      AND tipo = 'casual'
);

-- Vincular a partida ao encontro sem duplicar o vínculo
INSERT INTO partidas_casuais (
    partida_id,
    encontro_id,
    duracao_minutos
)
SELECT
    p.id,
    en.evento_id,
    60
FROM partidas p
JOIN encontros en
    ON en.observacoes = 'Encontro para teste de partidas casuais.'
WHERE p.observacoes = 'Partida casual para teste da interface.'
  AND p.tipo = 'casual'
  AND NOT EXISTS (
      SELECT 1
      FROM partidas_casuais pc
      WHERE pc.partida_id = p.id
  );
