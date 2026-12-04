<?php

declare(strict_types=1);

final class GameMatch
{
    public static function count(): int
    {
        return (int) db()->query('SELECT COUNT(*) FROM partidas')->fetchColumn();
    }

    /** @return list<array{id: int, username: string, name: string}> */
    public static function playerChoices(): array
    {
        $rows = db()->query(
            'SELECT u.id, u.apelido AS username, u.nome AS name
             FROM usuarios u
             INNER JOIN participantes p ON p.usuario_id = u.id
             WHERE u.ativo = 1
             ORDER BY u.apelido COLLATE NOCASE'
        )->fetchAll();

        $choices = [];
        foreach ($rows as $row) {
            $choices[] = [
                'id' => (int) $row['id'],
                'username' => (string) $row['username'],
                'name' => trim((string) ($row['name'] ?? '')),
            ];
        }

        return $choices;
    }

    /** @return list<array<string, mixed>> */
    public static function forEvent(int $eventoId): array
    {
        $stmt = db()->prepare(
            'SELECT id, registrado_por
             FROM partidas
             WHERE evento_id = :evento_id
             ORDER BY id DESC'
        );
        $stmt->execute([':evento_id' => $eventoId]);

        return self::withPlayers($stmt->fetchAll());
    }

    /** @return list<array<string, mixed>> */
    public static function forPlayer(int $usuarioId): array
    {
        $stmt = db()->prepare(
            'SELECT p.id, p.formato, p.modalidade, p.foto, p.criada_em, p.evento_id, p.registrado_por,
                    e.titulo AS evento, e.tipo AS evento_tipo, pj.validacao,
                    EXISTS (
                        SELECT 1
                        FROM partida_jogadores outro
                        WHERE outro.partida_id = p.id
                          AND outro.participante_id IS NOT NULL
                          AND outro.participante_id != :usuario_outros
                          AND outro.validacao = \'pendente\'
                    ) AS outros_pendentes
             FROM partidas p
             INNER JOIN partida_jogadores pj
                ON pj.partida_id = p.id
               AND pj.participante_id = :usuario_id
             LEFT JOIN eventos e ON e.id = p.evento_id
             WHERE p.tipo = \'casual\'
             ORDER BY CASE WHEN pj.validacao = \'pendente\' THEN 0 ELSE 1 END, p.id DESC'
        );
        $stmt->execute([
            ':usuario_id' => $usuarioId,
            ':usuario_outros' => $usuarioId,
        ]);

        return self::withPlayers($stmt->fetchAll());
    }

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        $rows = db()->query(
            'SELECT p.id, p.formato, p.modalidade, p.foto, p.criada_em, p.evento_id, p.registrado_por,
                    e.titulo AS evento, e.tipo AS evento_tipo,
                    CASE
                        WHEN EXISTS (
                            SELECT 1
                            FROM partida_jogadores contestada
                            WHERE contestada.partida_id = p.id
                              AND contestada.validacao = \'contestada\'
                        ) THEN \'contestada\'
                        WHEN EXISTS (
                            SELECT 1
                            FROM partida_jogadores pendente
                            WHERE pendente.partida_id = p.id
                              AND pendente.participante_id IS NOT NULL
                              AND pendente.validacao = \'pendente\'
                        ) THEN \'pendente\'
                        ELSE \'confirmada\'
                    END AS validacao,
                    0 AS outros_pendentes
             FROM partidas p
             LEFT JOIN eventos e ON e.id = p.evento_id
             WHERE p.tipo = \'casual\'
             ORDER BY p.id DESC'
        )->fetchAll();

        return self::withPlayers($rows);
    }

    public static function find(int $id): ?array
    {
        $stmt = db()->prepare(
            'SELECT p.id, p.formato, p.modalidade, p.pontuacao_inicial, p.palitos_riichi,
                    p.foto, p.criada_em, p.evento_id, p.registrado_por,
                    e.titulo AS evento, e.tipo AS evento_tipo
             FROM partidas p
             LEFT JOIN eventos e ON e.id = p.evento_id
             WHERE p.id = :id'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $matches = self::withPlayers([$row]);

        return $matches[0] ?? null;
    }

    /**
     * @param list<array{jogador: string, convidado: string, pontuacao: string}> $seats
     * @return array{
     *   errors: list<string>,
     *   formato: string,
     *   pontuacao_inicial: ?int,
     *   palitos_riichi: ?int,
     *   jogadores: list<array<string, mixed>>,
     *   prepared: list<array{participante_id: ?int, nome_convidado: ?string, pontuacao: int}>
     * }
     */
    public static function preview(
        int $userId,
        string $formato,
        array $seats,
        string $pontuacaoInicial = '',
        string $palitosRiichi = '0'
    ): array {
        $built = self::buildRows($userId, $formato, $seats, $pontuacaoInicial, $palitosRiichi);
        $profiles = self::playerProfiles(array_values(array_filter(
            array_column($built['prepared'], 'participante_id')
        )));
        $ranks = $built['errors'] === []
            ? self::ranks(array_column($built['prepared'], 'pontuacao'))
            : [];
        $jogadores = [];

        foreach ($built['prepared'] as $index => $row) {
            $playerId = $row['participante_id'];
            $profile = $playerId !== null ? ($profiles[$playerId] ?? null) : null;
            $jogadores[] = [
                'nome' => $row['nome_convidado'] !== null
                    ? $row['nome_convidado']
                    : (string) ($profile['username'] ?? 'Participante'),
                'convidado' => $row['eh_convidado'],
                'pontuacao' => $row['pontuacao_valida'] ? (int) $row['pontuacao'] : null,
                'colocacao' => $ranks[$index] ?? null,
                'photo_url' => (string) ($profile['photo_url'] ?? ''),
            ];
        }

        if ($ranks !== []) {
            usort(
                $jogadores,
                static fn (array $a, array $b): int => ((int) $a['colocacao']) <=> ((int) $b['colocacao'])
            );
        }

        return [
            'errors' => $built['errors'],
            'formato' => $formato,
            'pontuacao_inicial' => $built['pontuacao_inicial'],
            'palitos_riichi' => $built['palitos_riichi'],
            'jogadores' => $jogadores,
            'prepared' => $built['errors'] === [] ? $built['prepared'] : [],
        ];
    }

    /**
     * @param list<array{jogador: string, convidado: string, pontuacao: string}> $seats
     * @return array{errors: list<string>, id: int}
     */
    public static function register(
        int $eventoId,
        string $tipo,
        int $userId,
        string $formato,
        array $seats,
        string $pontuacaoInicial = '',
        string $palitosRiichi = '0',
        ?string $foto = null
    ): array {
        $preview = self::preview($userId, $formato, $seats, $pontuacaoInicial, $palitosRiichi);
        if ($preview['errors'] !== []) {
            return ['errors' => $preview['errors'], 'id' => 0];
        }

        $prepared = $preview['prepared'];
        $ranks = self::ranks(array_column($prepared, 'pontuacao'));
        $now = date('Y-m-d H:i:s');
        $pdo = db();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO partidas
                    (modalidade, tipo, status, evento_id, formato, pontuacao_inicial, palitos_riichi, foto, registrado_por, criada_em, atualizada_em)
                 VALUES
                    (\'riichi\', \'casual\', \'encerrada\', :evento_id, :formato, :pontuacao_inicial, :palitos_riichi, :foto, :registrado_por, :agora, :agora)'
            );
            $stmt->execute([
                ':evento_id' => $eventoId,
                ':formato' => $formato,
                ':pontuacao_inicial' => $preview['pontuacao_inicial'],
                ':palitos_riichi' => $preview['palitos_riichi'],
                ':foto' => $foto,
                ':registrado_por' => $userId,
                ':agora' => $now,
            ]);
            $partidaId = (int) $pdo->lastInsertId();

            if ($tipo === 'encontro') {
                $link = $pdo->prepare(
                    'INSERT INTO partidas_casuais (partida_id, encontro_id)
                     VALUES (:partida_id, :encontro_id)'
                );
                $link->execute([
                    ':partida_id' => $partidaId,
                    ':encontro_id' => $eventoId,
                ]);
            }

            $player = $pdo->prepare(
                'INSERT INTO partida_jogadores
                    (partida_id, participante_id, nome_convidado, colocacao, pontuacao, validacao)
                 VALUES
                    (:partida_id, :participante_id, :nome_convidado, :colocacao, :pontuacao, :validacao)'
            );
            $selecionados = [];
            foreach ($prepared as $index => $row) {
                $participanteId = $row['participante_id'];
                $player->execute([
                    ':partida_id' => $partidaId,
                    ':participante_id' => $participanteId,
                    ':nome_convidado' => $row['nome_convidado'],
                    ':colocacao' => $ranks[$index],
                    ':pontuacao' => $row['pontuacao'],
                    ':validacao' => $participanteId !== null && (int) $participanteId !== $userId
                        ? 'pendente'
                        : 'confirmada',
                ]);
                if ($participanteId !== null && (int) $participanteId !== $userId) {
                    $selecionados[] = (int) $participanteId;
                }
            }

            $tituloStmt = $pdo->prepare('SELECT titulo FROM eventos WHERE id = :id');
            $tituloStmt->execute([':id' => $eventoId]);
            $titulo = (string) ($tituloStmt->fetchColumn() ?: '');

            $pdo->commit();

            Notification::notifyMatchValidation(
                $partidaId,
                $selecionados,
                $titulo,
                $now
            );
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return ['errors' => [], 'id' => $partidaId];
    }

    /**
     * @param list<array{jogador: string, convidado: string, pontuacao: string}> $seats
     * @return array{errors: list<string>, id: int}
     */
    public static function updateOwned(
        int $partidaId,
        int $eventoId,
        int $userId,
        string $formato,
        array $seats,
        string $pontuacaoInicial = '',
        string $palitosRiichi = '0',
        ?string $foto = null
    ): array {
        $preview = self::preview($userId, $formato, $seats, $pontuacaoInicial, $palitosRiichi);
        if ($preview['errors'] !== []) {
            return ['errors' => $preview['errors'], 'id' => 0];
        }

        $pdo = db();
        $dono = $pdo->prepare(
            'SELECT id
             FROM partidas
             WHERE id = :id
               AND evento_id = :evento_id
               AND registrado_por = :usuario_id'
        );
        $dono->execute([
            ':id' => $partidaId,
            ':evento_id' => $eventoId,
            ':usuario_id' => $userId,
        ]);
        if (!$dono->fetch()) {
            return ['errors' => ['Você só pode editar uma partida que você registrou.'], 'id' => 0];
        }

        if (!self::editavelPorId($partidaId)) {
            return ['errors' => ['Esta partida já foi confirmada por todos os jogadores e não pode mais ser editada.'], 'id' => 0];
        }

        $anterioresStmt = $pdo->prepare(
            'SELECT participante_id
             FROM partida_jogadores
             WHERE partida_id = :partida_id
               AND participante_id IS NOT NULL'
        );
        $anterioresStmt->execute([':partida_id' => $partidaId]);
        $anteriores = [];
        foreach ($anterioresStmt->fetchAll() as $row) {
            $anteriores[(int) $row['participante_id']] = true;
        }

        $prepared = $preview['prepared'];
        $ranks = self::ranks(array_column($prepared, 'pontuacao'));
        $now = date('Y-m-d H:i:s');
        $pdo->beginTransaction();

        try {
            $sql = 'UPDATE partidas
                    SET formato = :formato,
                        pontuacao_inicial = :pontuacao_inicial,
                        palitos_riichi = :palitos_riichi,
                        atualizada_em = :agora';
            $params = [
                ':formato' => $formato,
                ':pontuacao_inicial' => $preview['pontuacao_inicial'],
                ':palitos_riichi' => $preview['palitos_riichi'],
                ':agora' => $now,
                ':id' => $partidaId,
            ];
            if ($foto !== null) {
                $sql .= ', foto = :foto';
                $params[':foto'] = $foto;
            }
            $sql .= ' WHERE id = :id';
            $pdo->prepare($sql)->execute($params);

            $pdo->prepare('DELETE FROM partida_jogadores WHERE partida_id = :id')
                ->execute([':id' => $partidaId]);

            $player = $pdo->prepare(
                'INSERT INTO partida_jogadores
                    (partida_id, participante_id, nome_convidado, colocacao, pontuacao, validacao)
                 VALUES
                    (:partida_id, :participante_id, :nome_convidado, :colocacao, :pontuacao, :validacao)'
            );
            $notificar = [];
            foreach ($prepared as $index => $row) {
                $participanteId = $row['participante_id'];
                $validacao = 'confirmada';
                if ($participanteId !== null && (int) $participanteId !== $userId) {
                    $validacao = 'pendente';
                    $notificar[] = (int) $participanteId;
                }
                $player->execute([
                    ':partida_id' => $partidaId,
                    ':participante_id' => $participanteId,
                    ':nome_convidado' => $row['nome_convidado'],
                    ':colocacao' => $ranks[$index],
                    ':pontuacao' => $row['pontuacao'],
                    ':validacao' => $validacao,
                ]);
            }

            $tituloStmt = $pdo->prepare('SELECT titulo FROM eventos WHERE id = :id');
            $tituloStmt->execute([':id' => $eventoId]);
            $titulo = (string) ($tituloStmt->fetchColumn() ?: '');

            $pdo->commit();

            foreach (array_keys($anteriores) as $anteriorId) {
                Notification::dismiss(['id' => $anteriorId], 'validar-partida:' . $partidaId);
            }
            Notification::notifyMatchValidation($partidaId, $notificar, $titulo, $now);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return ['errors' => [], 'id' => $partidaId];
    }

    public static function deleteOwned(int $partidaId, int $eventoId, int $userId): bool
    {
        $stmt = db()->prepare(
            'SELECT id
             FROM partidas
             WHERE id = :id
               AND evento_id = :evento_id
               AND registrado_por = :usuario_id'
        );
        $stmt->execute([
            ':id' => $partidaId,
            ':evento_id' => $eventoId,
            ':usuario_id' => $userId,
        ]);
        if (!$stmt->fetch()) {
            return false;
        }

        $pdo = db();
        $pdo->beginTransaction();

        try {
            $clear = $pdo->prepare(
                'DELETE FROM notificacoes
                 WHERE chave = :validar OR chave = :partida'
            );
            $clear->execute([
                ':validar' => 'validar-partida:' . $partidaId,
                ':partida' => 'partida:' . $partidaId,
            ]);

            $delete = $pdo->prepare('DELETE FROM partidas WHERE id = :id');
            $delete->execute([':id' => $partidaId]);
            $removed = $delete->rowCount() > 0;
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return $removed;
    }

    public static function confirmParticipation(int $partidaId, int $userId): bool
    {
        $pdo = db();
        $stmt = $pdo->prepare(
            "UPDATE partida_jogadores
             SET validacao = 'confirmada'
             WHERE partida_id = :partida_id
               AND participante_id = :usuario_id
               AND validacao = 'pendente'"
        );
        $stmt->execute([
            ':partida_id' => $partidaId,
            ':usuario_id' => $userId,
        ]);
        if ($stmt->rowCount() < 1) {
            return false;
        }

        $eventoStmt = $pdo->prepare('SELECT evento_id FROM partidas WHERE id = :id');
        $eventoStmt->execute([':id' => $partidaId]);
        $eventoId = (int) ($eventoStmt->fetchColumn() ?: 0);

        if ($eventoId > 0) {
            $evento = Event::findById($eventoId);
            $participacao = Event::findParticipation($eventoId, $userId);
            if ($evento !== null && ($participacao === null || ($participacao['status'] ?? '') === 'cancelado')) {
                $details = Event::typeDetails($evento);
                $taxa = (float) ($details['taxa'] ?? 0);
                $precisaPagamento = in_array((string) ($evento['tipo'] ?? ''), ['torneio', 'oficina'], true)
                    && $taxa > 0;
                $statusInscricao = $precisaPagamento ? 'pendente' : 'aprovado';

                $inscrever = $pdo->prepare(
                    "INSERT INTO evento_participantes (evento_id, participante_id, status, suplente)
                     VALUES (:evento_id, :participante_id, :status, 0)
                     ON CONFLICT(evento_id, participante_id) DO UPDATE
                     SET status = :status, suplente = 0, inscrito_em = datetime('now')"
                );
                $inscrever->execute([
                    ':evento_id' => $eventoId,
                    ':participante_id' => $userId,
                    ':status' => $statusInscricao,
                ]);

                if ($precisaPagamento && Event::findPayment($eventoId, $userId) === null) {
                    $pagamento = $pdo->prepare(
                        "INSERT INTO pagamentos (evento_id, participante_id, valor, status, comprovante)
                         VALUES (:evento_id, :participante_id, :valor, 'pendente', NULL)"
                    );
                    $pagamento->execute([
                        ':evento_id' => $eventoId,
                        ':participante_id' => $userId,
                        ':valor' => $taxa,
                    ]);
                }

                if ($statusInscricao === 'pendente') {
                    Notification::publishAdmins();
                }
            }
        }

        Notification::dismiss(['id' => $userId], 'validar-partida:' . $partidaId);

        return true;
    }

    public static function approvePending(int $partidaId): bool
    {
        if ($partidaId <= 0) {
            return false;
        }

        $stmt = db()->prepare(
            "SELECT participante_id
             FROM partida_jogadores
             WHERE partida_id = :id
               AND participante_id IS NOT NULL
               AND validacao = 'pendente'"
        );
        $stmt->execute([':id' => $partidaId]);
        $ids = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $ids[] = (int) $id;
        }
        if ($ids === []) {
            return false;
        }

        $update = db()->prepare(
            "UPDATE partida_jogadores
             SET validacao = 'confirmada'
             WHERE partida_id = :id
               AND participante_id IS NOT NULL
               AND validacao = 'pendente'"
        );
        $update->execute([':id' => $partidaId]);
        foreach ($ids as $id) {
            Notification::dismiss(['id' => $id], 'validar-partida:' . $partidaId);
        }

        return true;
    }

    public static function contestParticipation(int $partidaId, int $userId, string $motivo): bool
    {
        $stmt = db()->prepare(
            'SELECT p.registrado_por, p.evento_id, e.titulo AS evento, u.apelido, u.nome
             FROM partidas p
             INNER JOIN partida_jogadores pj
                ON pj.partida_id = p.id
               AND pj.participante_id = :usuario_id
               AND pj.validacao = \'pendente\'
             INNER JOIN usuarios u ON u.id = pj.participante_id
             LEFT JOIN eventos e ON e.id = p.evento_id
             WHERE p.id = :partida_id'
        );
        $stmt->execute([
            ':partida_id' => $partidaId,
            ':usuario_id' => $userId,
        ]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }

        $update = db()->prepare(
            "UPDATE partida_jogadores
             SET motivo_contestacao = :motivo
             WHERE partida_id = :partida_id
               AND participante_id = :usuario_id
               AND validacao = 'pendente'"
        );
        $update->execute([
            ':motivo' => $motivo,
            ':partida_id' => $partidaId,
            ':usuario_id' => $userId,
        ]);

        $eventoId = (int) ($row['evento_id'] ?? 0);
        $href = $eventoId > 0 ? '/eventos/' . $eventoId . '?aba=partidas' : '/partidas';
        Notification::notifyMatchContest(
            (int) $row['registrado_por'],
            $partidaId,
            $userId,
            userDisplayName([
                'username' => (string) ($row['apelido'] ?? ''),
                'name' => (string) ($row['nome'] ?? ''),
            ]),
            (string) ($row['evento'] ?? ''),
            $motivo,
            $href
        );

        return true;
    }

    /** Aceita zero, negativos e zeros à esquerda ("001" vale 1). */
    public static function canonicalScore(string $value): string
    {
        $value = trim($value);
        $score = self::parseScore($value);

        return $score === null ? $value : (string) $score;
    }

    private static function parseScore(string $value): ?int
    {
        if (preg_match('/^[+-]?\d+$/', $value) !== 1) {
            return null;
        }

        $negative = str_starts_with($value, '-');
        $digits = ltrim($value, '+-');
        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return 0;
        }

        $number = (int) ($negative ? '-' . $digits : $digits);
        if ((string) abs($number) !== $digits) {
            return null;
        }

        return $number;
    }

    /**
     * @param list<array{jogador: string, convidado: string, pontuacao: string}> $seats
     * @return array{
     *   errors: list<string>,
     *   pontuacao_inicial: ?int,
     *   palitos_riichi: ?int,
     *   prepared: list<array{participante_id: ?int, nome_convidado: ?string, eh_convidado: bool, pontuacao: int, pontuacao_valida: bool}>
     * }
     */
    private static function buildRows(
        int $userId,
        string $formato,
        array $seats,
        string $pontuacaoInicialRaw = '',
        string $palitosRiichiRaw = '0'
    ): array {
        $formats = matchFormatOptions();
        $errors = [];
        $prepared = [];
        if (!isset($formats[$formato])) {
            return [
                'errors' => ['Selecione o tipo de partida.'],
                'pontuacao_inicial' => null,
                'palitos_riichi' => null,
                'prepared' => [],
            ];
        }

        $count = matchFormatSeatCount($formato);
        $pontuacaoInicial = self::parseScore(trim($pontuacaoInicialRaw));
        if ($pontuacaoInicial === null || $pontuacaoInicial < 0) {
            $errors[] = 'Informe a pontuação inicial com um número inteiro maior ou igual a zero.';
            $pontuacaoInicial = null;
        }

        $palitosRiichi = self::parseScore(trim($palitosRiichiRaw));
        if ($palitosRiichi === null || $palitosRiichi < 0 || $palitosRiichi > $count) {
            $errors[] = 'Selecione a quantidade de palitos de riichi restantes (de 0 a ' . $count . ').';
            $palitosRiichi = null;
        }

        $seats = array_slice(array_values($seats), 0, $count);
        if (count($seats) < $count) {
            $errors[] = 'Informe todos os jogadores da mesa.';
        }

        $choices = [];
        foreach (self::playerChoices() as $choice) {
            $choices[$choice['id']] = $choice;
        }

        $used = [];
        $includesSelf = false;
        $todasPontuacoesValidas = count($seats) === $count;
        $somaJogadores = 0;

        foreach ($seats as $index => $seat) {
            $label = 'Jogador ' . ($index + 1);
            $jogador = trim((string) ($seat['jogador'] ?? ''));
            $convidado = trim((string) ($seat['convidado'] ?? ''));
            $pontuacao = trim((string) ($seat['pontuacao'] ?? ''));
            $score = self::parseScore($pontuacao);
            $valida = $score !== null;

            if (!$valida) {
                $todasPontuacoesValidas = false;
                $errors[] = 'Informe a pontuação do ' . $label . ' com um número inteiro.';
            } else {
                $somaJogadores += $score;
            }

            if ($jogador === 'convidado') {
                if ($convidado === '') {
                    $errors[] = 'Informe o nome do convidado no ' . $label . '.';
                    $convidado = 'Convidado';
                } elseif (mb_strlen($convidado) > 40) {
                    $errors[] = 'O nome do convidado no ' . $label . ' deve ter no máximo 40 caracteres.';
                }
                $prepared[] = [
                    'participante_id' => null,
                    'nome_convidado' => $convidado,
                    'eh_convidado' => true,
                    'pontuacao' => $valida ? (int) $score : 0,
                    'pontuacao_valida' => $valida,
                ];
                continue;
            }

            if ($jogador === '' || !ctype_digit($jogador)) {
                $errors[] = 'Selecione o ' . $label . '.';
                $prepared[] = [
                    'participante_id' => null,
                    'nome_convidado' => 'Não selecionado',
                    'eh_convidado' => false,
                    'pontuacao' => $valida ? (int) $score : 0,
                    'pontuacao_valida' => $valida,
                ];
                continue;
            }

            $playerId = (int) $jogador;
            if (!isset($choices[$playerId])) {
                $errors[] = 'O ' . $label . ' não está cadastrado.';
                $prepared[] = [
                    'participante_id' => null,
                    'nome_convidado' => 'Não cadastrado',
                    'eh_convidado' => false,
                    'pontuacao' => $valida ? (int) $score : 0,
                    'pontuacao_valida' => $valida,
                ];
                continue;
            }
            if (isset($used[$playerId])) {
                $errors[] = 'O mesmo jogador não pode ocupar dois lugares.';
            }

            $used[$playerId] = true;
            if ($playerId === $userId) {
                $includesSelf = true;
            }
            $prepared[] = [
                'participante_id' => $playerId,
                'nome_convidado' => null,
                'eh_convidado' => false,
                'pontuacao' => $valida ? (int) $score : 0,
                'pontuacao_valida' => $valida,
            ];
        }

        if ($pontuacaoInicial !== null && $palitosRiichi !== null && $todasPontuacoesValidas) {
            $esperada = $pontuacaoInicial * $count;
            $total = $somaJogadores + ($palitosRiichi * 1000);
            if ($total !== $esperada) {
                $errors[] = 'Pontuação inválida! A somatória total é '
                    . formatarPontuacao($total)
                    . ' pontos, mas a somatória esperada é '
                    . formatarPontuacao($esperada)
                    . ' pontos.';
            }
        }

        if ($errors === [] && !$includesSelf) {
            $errors[] = 'Inclua você mesmo entre os jogadores da mesa.';
        }

        return [
            'errors' => $errors,
            'pontuacao_inicial' => $pontuacaoInicial,
            'palitos_riichi' => $palitosRiichi,
            'prepared' => $prepared,
        ];
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{username: string, photo_url: string}>
     */
    private static function playerProfiles(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            $ids,
            static fn (mixed $id): bool => is_int($id) && $id > 0
        )));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = db()->prepare(
            "SELECT u.id, u.apelido AS username, p.foto AS photo
             FROM usuarios u
             LEFT JOIN participantes p ON p.usuario_id = u.id
             WHERE u.id IN ($placeholders)"
        );
        $stmt->execute($ids);

        $profiles = [];
        foreach ($stmt->fetchAll() as $row) {
            $profiles[(int) $row['id']] = [
                'username' => (string) $row['username'],
                'photo_url' => (string) (userPhotoUrl($row) ?? ''),
            ];
        }

        return $profiles;
    }

    /**
     * @param list<int> $scores
     * @return list<int>
     */
    private static function ranks(array $scores): array
    {
        $order = $scores;
        arsort($order);
        $ranks = [];
        $seen = 0;
        $place = 0;
        $previous = null;

        foreach ($order as $index => $score) {
            $seen++;
            if ($previous === null || $score !== $previous) {
                $place = $seen;
                $previous = $score;
            }
            $ranks[(int) $index] = $place;
        }

        ksort($ranks);

        return array_values($ranks);
    }

    /**
     * Confere a soma da mesa com a mesma regra do registro de partidas.
     * Pontuação inicial × jogadores = soma das pontuações + 1.000 × palitos restantes.
     *
     * @param list<int> $pontuacoes
     * @return array{errors: list<string>, esperada: int, calculada: int, colocacoes: list<int>}
     */
    public static function conferirMesa(string $formato, array $pontuacoes, int $inicial, int $palitos): array
    {
        $count = matchFormatSeatCount($formato);
        $errors = [];
        if (!isset(matchFormatOptions()[$formato]) && !in_array($formato, ['3', '4'], true)) {
            $errors[] = 'Selecione o tipo de partida.';
        }
        if ($inicial < 0) {
            $errors[] = 'Informe a pontuação inicial com um número inteiro maior ou igual a zero.';
        }
        if ($palitos < 0 || $palitos > $count) {
            $errors[] = 'Selecione a quantidade de palitos de riichi restantes (de 0 a ' . $count . ').';
        }
        if (count($pontuacoes) !== $count) {
            $errors[] = 'Informe a pontuação de todos os jogadores da mesa.';
        }

        $soma = 0;
        foreach ($pontuacoes as $indice => $pontuacao) {
            if (!is_int($pontuacao)) {
                $errors[] = 'Informe a pontuação do jogador ' . ((int) $indice + 1) . ' com um número inteiro.';
                continue;
            }
            $soma += $pontuacao;
        }

        $esperada = $inicial * $count;
        $calculada = $soma + ($palitos * 1000);
        if ($errors === [] && $calculada !== $esperada) {
            $errors[] = 'Pontuação inválida! A somatória total é '
                . formatarPontuacao($calculada)
                . ' pontos, mas a somatória esperada é '
                . formatarPontuacao($esperada)
                . ' pontos.';
        }

        return [
            'errors' => $errors,
            'esperada' => $esperada,
            'calculada' => $calculada,
            'colocacoes' => $errors === [] ? self::ranks(array_values($pontuacoes)) : [],
        ];
    }

    /**
     * @param list<int> $scores
     * @return list<int>
     */
    public static function colocacoes(array $scores): array
    {
        return self::ranks(array_values($scores));
    }

    /**
     * A partida deixa de ser editável quando todo jogador cadastrado confirmou.
     *
     * @param list<array<string, mixed>> $jogadores
     */
    public static function editavel(array $jogadores): bool
    {
        foreach ($jogadores as $jogador) {
            if (!is_array($jogador) || ($jogador['usuario_id'] ?? null) === null) {
                continue;
            }
            if ((string) ($jogador['validacao'] ?? '') !== 'confirmada') {
                return true;
            }
        }

        return false;
    }

    private static function editavelPorId(int $partidaId): bool
    {
        $stmt = db()->prepare(
            "SELECT 1
             FROM partida_jogadores
             WHERE partida_id = :id
               AND participante_id IS NOT NULL
               AND validacao != 'confirmada'
             LIMIT 1"
        );
        $stmt->execute([':id' => $partidaId]);

        return (bool) $stmt->fetch();
    }

    private static function withPlayers(array $matches): array
    {
        if ($matches === []) {
            return [];
        }

        $ids = array_map(static fn (array $match): int => (int) $match['id'], $matches);
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = db()->prepare(
            "SELECT pj.partida_id, pj.participante_id, pj.nome_convidado,
                    pj.pontuacao, pj.colocacao, pj.validacao,
                    u.apelido AS username, u.nome AS real_name, u.criado_em AS created_at,
                    p.apelido AS nickname, p.bio, p.mahjong_soul, p.riichi_city,
                    p.tenhou, p.discord, p.foto AS photo, p.nivel AS level
             FROM partida_jogadores pj
             LEFT JOIN usuarios u ON u.id = pj.participante_id
             LEFT JOIN participantes p ON p.usuario_id = pj.participante_id
             WHERE pj.partida_id IN ($placeholders)
             ORDER BY pj.partida_id ASC, pj.pontuacao DESC, pj.colocacao ASC, pj.id ASC"
        );
        $stmt->execute($ids);

        $levels = levelLabels();
        $byMatch = [];
        foreach ($stmt->fetchAll() as $row) {
            $guest = $row['participante_id'] === null;
            $username = trim((string) ($row['username'] ?? ''));
            $nickname = trim((string) ($row['nickname'] ?? ''));
            if ($nickname === '') {
                $nickname = $username !== '' ? $username : 'Participante';
            }
            $level = (string) ($row['level'] ?? '');
            $byMatch[(int) $row['partida_id']][] = [
                'usuario_id' => $guest ? null : (int) $row['participante_id'],
                'nome' => $guest ? (string) $row['nome_convidado'] : ($username !== '' ? $username : 'Participante'),
                'convidado' => $guest,
                'pontuacao' => $row['pontuacao'] === null ? null : (int) $row['pontuacao'],
                'colocacao' => $row['colocacao'] === null ? null : (int) $row['colocacao'],
                'validacao' => (string) ($row['validacao'] ?? 'confirmada'),
                'username' => $username,
                'nickname' => $nickname,
                'real_name' => trim((string) ($row['real_name'] ?? '')),
                'bio' => trim((string) ($row['bio'] ?? '')),
                'mahjong_soul' => trim((string) ($row['mahjong_soul'] ?? '')),
                'riichi_city' => trim((string) ($row['riichi_city'] ?? '')),
                'tenhou' => trim((string) ($row['tenhou'] ?? '')),
                'discord' => trim((string) ($row['discord'] ?? '')),
                'photo_url' => $guest ? '' : (string) (userPhotoUrl($row) ?? ''),
                'member_since' => $guest ? '' : formatMemberSince(isset($row['created_at']) ? (string) $row['created_at'] : null),
                'level_label' => $guest ? '' : ($levels[$level] ?? ''),
            ];
        }

        foreach ($matches as &$match) {
            $jogadores = $byMatch[(int) $match['id']] ?? [];
            $match['jogadores'] = $jogadores;
            $match['editavel'] = self::editavel($jogadores);
        }
        unset($match);

        return $matches;
    }
}
