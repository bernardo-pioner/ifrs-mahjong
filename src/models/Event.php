<?php

declare(strict_types=1);

final class Event
{
    public static function count(): int
    {
        return (int) db()->query('SELECT COUNT(*) FROM eventos WHERE visivel = 1')->fetchColumn();
    }

    public static function countFutureInSeries(?int $serieId, ?string $dataInicio): int
    {
        return count(self::futureInSeries($serieId, $dataInicio));
    }

    /** @return list<array<string, mixed>> */
    public static function futureInSeries(?int $serieId, ?string $dataInicio): array
    {
        if ($serieId === null || $serieId <= 0 || $dataInicio === null || trim($dataInicio) === '') {
            return [];
        }

        $stmt = db()->prepare(
            'SELECT *
             FROM eventos
             WHERE serie_id = :serie
               AND data_inicio > :inicio
               AND visivel = 1
             ORDER BY data_inicio ASC, id ASC'
        );
        $stmt->execute([
            ':serie' => $serieId,
            ':inicio' => $dataInicio,
        ]);

        return $stmt->fetchAll();
    }

    public static function isEmAndamento(array $evento): bool
    {
        return self::status($evento) === 'em_andamento';
    }

    public static function isEncerrado(array $evento): bool
    {
        return self::status($evento) === 'encerrado';
    }

    public static function podeExcluir(array $evento): bool
    {
        return in_array(self::status($evento), ['aberto', 'fechado'], true);
    }

    public static function permitePartidas(array $evento): bool
    {
        return in_array((string) ($evento['tipo'] ?? ''), ['encontro', 'oficina'], true)
            && (int) ($evento['permite_partidas'] ?? 0) === 1;
    }

    public static function status(array $evento, ?DateTimeImmutable $agora = null): string
    {
        $agora ??= new DateTimeImmutable('now');
        $periodo = self::periodo($evento);
        $inicio = $periodo['inicio'];
        $fim = $periodo['fim'];

        if ($fim !== null && $agora > $fim) {
            return 'encerrado';
        }

        if ($inicio !== null && $agora >= $inicio) {
            return 'em_andamento';
        }

        $temVaga = array_key_exists('tem_vaga', $evento)
            ? (bool) $evento['tem_vaga']
            : self::hasCapacity($evento);

        return $temVaga ? 'aberto' : 'fechado';
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'fechado' => 'Fechado',
            'em_andamento' => 'Em andamento',
            'encerrado' => 'Encerrado',
            default => 'Aberto',
        };
    }

    public static function statusClass(string $status): string
    {
        return match ($status) {
            'fechado' => 'is-off',
            'em_andamento' => 'is-running',
            'encerrado' => 'is-ended',
            default => 'is-on',
        };
    }

    /** @return array{inicio: ?DateTimeImmutable, fim: ?DateTimeImmutable} */
    public static function periodo(array $evento): array
    {
        if (!isset($evento['dias']) && (int) ($evento['id'] ?? 0) > 0) {
            $evento['dias'] = self::daysFor((int) $evento['id']);
        }

        $inicios = [];
        $ultimoInicio = null;
        $ultimoFim = null;
        $dias = $evento['dias'] ?? null;
        if (is_array($dias)) {
            foreach ($dias as $dia) {
                if (!is_array($dia)) {
                    continue;
                }
                $inicio = self::parseMomento((string) ($dia['data_inicio'] ?? ''));
                if ($inicio === null) {
                    continue;
                }
                $inicios[] = $inicio;
                $fim = self::parseMomento((string) ($dia['data_fim'] ?? ''));
                if ($ultimoInicio === null || $inicio > $ultimoInicio) {
                    $ultimoInicio = $inicio;
                    $ultimoFim = $fim;
                }
            }
        }

        if ($inicios === []) {
            $inicio = self::parseMomento((string) ($evento['data_inicio'] ?? ''));
            $fim = self::parseMomento((string) ($evento['data_fim'] ?? ''));
            if ($inicio !== null) {
                $inicios[] = $inicio;
                $ultimoInicio = $inicio;
                $ultimoFim = $fim;
            }
        }

        if ($inicios === []) {
            return ['inicio' => null, 'fim' => null];
        }

        usort($inicios, static fn (DateTimeImmutable $a, DateTimeImmutable $b): int => $a <=> $b);
        $fimPeriodo = $ultimoFim ?? ($ultimoInicio !== null ? $ultimoInicio->setTime(23, 59, 59) : null);

        return [
            'inicio' => $inicios[0],
            'fim' => $fimPeriodo,
        ];
    }

    private static function parseMomento(string $valor): ?DateTimeImmutable
    {
        $valor = trim($valor);
        if ($valor === '') {
            return null;
        }

        foreach (['!Y-m-d H:i:s', '!Y-m-d H:i'] as $formato) {
            $momento = DateTimeImmutable::createFromFormat($formato, $valor);
            $erros = DateTimeImmutable::getLastErrors();
            if (
                $momento instanceof DateTimeImmutable
                && ($erros === false || ($erros['warning_count'] === 0 && $erros['error_count'] === 0))
            ) {
                return $momento;
            }
        }

        try {
            return new DateTimeImmutable($valor);
        } catch (Exception) {
            return null;
        }
    }

    public static function cancelarInscricoesPendentesEncerradas(): void
    {
        $referencia = "COALESCE(NULLIF(e.data_fim, ''), NULLIF(e.data_inicio, ''))";
        db()->exec(
            "UPDATE evento_participantes
             SET status = 'cancelado'
             WHERE status = 'pendente'
               AND evento_id IN (
                   SELECT e.id
                   FROM eventos e
                   WHERE e.visivel = 1
                     AND {$referencia} IS NOT NULL
                     AND datetime({$referencia}) <= datetime('now', 'localtime')
               )"
        );
    }

    /** @return list<array<string, mixed>> */
    public static function activeInSeries(?int $serieId): array
    {
        if ($serieId === null || $serieId <= 0) {
            return [];
        }

        $stmt = db()->prepare(
            'SELECT *
             FROM eventos
             WHERE serie_id = :serie
               AND visivel = 1
             ORDER BY data_inicio ASC, id ASC'
        );
        $stmt->execute([':serie' => $serieId]);
        $eventos = $stmt->fetchAll();
        self::attachDays($eventos);

        return array_values(array_filter(
            $eventos,
            static fn (array $evento): bool => !self::isEncerrado($evento)
        ));
    }

    public static function hasSeriesChoice(?int $serieId, ?string $dataInicio, int $eventoId): bool
    {
        if (self::countFutureInSeries($serieId, $dataInicio) > 0) {
            return true;
        }

        foreach (self::activeInSeries($serieId) as $ocorrencia) {
            if ((int) $ocorrencia['id'] !== $eventoId) {
                return true;
            }
        }

        return false;
    }

    public static function hasLinkedRecords(int $eventoId): bool
    {
        $stmt = db()->prepare(
            'SELECT
                (SELECT COUNT(*) FROM partidas_competitivas WHERE torneio_id = :torneio_partidas)
                +
                (SELECT COUNT(*) FROM partidas_casuais WHERE encontro_id = :encontro_partidas)
                +
                (SELECT COUNT(*) FROM partidas WHERE evento_id = :evento_partidas)
                +
                (SELECT COUNT(*) FROM rankings_competitivos WHERE torneio_id = :torneio_rankings)
                +
                (SELECT COUNT(*) FROM rankings_casuais WHERE encontro_id = :encontro_rankings)'
        );
        $stmt->execute([
            ':torneio_partidas' => $eventoId,
            ':encontro_partidas' => $eventoId,
            ':evento_partidas' => $eventoId,
            ':torneio_rankings' => $eventoId,
            ':encontro_rankings' => $eventoId,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public static function findById(int $id): ?array
    {
        $stmt = db()->prepare(
            'SELECT e.*, u.nome AS organizador
             FROM eventos e
             LEFT JOIN usuarios u ON u.id = e.admin_id
             WHERE e.id = :id
               AND e.visivel = 1'
        );
        $stmt->execute([':id' => $id]);
        $evento = $stmt->fetch();

        return $evento ?: null;
    }

    /** @return array{limite: ?int, taxa: float, premiacao: list<string>} */
    public static function typeDetails(array $evento): array
    {
        $id = (int) $evento['id'];
        $tipo = (string) $evento['tipo'];

        if ($tipo === 'torneio') {
            $stmt = db()->prepare(
                'SELECT maximo_participantes AS limite, taxa_participacao AS taxa, premiacao
                 FROM torneios WHERE evento_id = :id'
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch() ?: [];

            return [
                'limite' => isset($row['limite']) ? (int) $row['limite'] : null,
                'taxa' => (float) ($row['taxa'] ?? 0),
                'premiacao' => self::decodePremiacao($row['premiacao'] ?? null),
            ];
        }

        if ($tipo === 'oficina') {
            $stmt = db()->prepare(
                'SELECT vagas AS limite, taxa_inscricao AS taxa
                 FROM oficinas WHERE evento_id = :id'
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch() ?: [];

            return [
                'limite' => isset($row['limite']) ? (int) $row['limite'] : null,
                'taxa' => (float) ($row['taxa'] ?? 0),
                'premiacao' => [],
            ];
        }

        return ['limite' => null, 'taxa' => 0.0, 'premiacao' => []];
    }

    /** @return list<string> */
    public static function decodePremiacao(mixed $value): array
    {
        if (!is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        if (!is_array($decoded)) {
            return [];
        }

        $itens = [];
        foreach ($decoded as $item) {
            if (!is_string($item)) {
                continue;
            }
            $texto = trim($item);
            if ($texto !== '') {
                $itens[] = $texto;
            }
        }

        return array_slice($itens, 0, 10);
    }

    /** @param list<string> $premiacao */
    public static function encodePremiacao(array $premiacao): ?string
    {
        $itens = [];
        foreach ($premiacao as $item) {
            $texto = trim((string) $item);
            if ($texto !== '') {
                $itens[] = $texto;
            }
        }

        if ($itens === []) {
            return null;
        }

        return json_encode(array_values(array_slice($itens, 0, 10)), JSON_UNESCAPED_UNICODE);
    }

    public static function countActiveParticipants(int $eventoId): int
    {
        $stmt = db()->prepare(
            "SELECT COUNT(*) FROM evento_participantes
             WHERE evento_id = :id
               AND status = 'aprovado'
               AND suplente = 0
               AND ausente = 0"
        );
        $stmt->execute([':id' => $eventoId]);
        $total = (int) $stmt->fetchColumn();

        $convidados = db()->prepare(
            "SELECT COUNT(*) FROM torneio_convidados
             WHERE evento_id = :id
               AND suplente = 0
               AND ausente = 0"
        );
        $convidados->execute([':id' => $eventoId]);

        return $total + (int) $convidados->fetchColumn();
    }

    public static function hasCapacity(array $evento): bool
    {
        $details = self::typeDetails($evento);
        if ($details['limite'] === null || $details['limite'] < 1) {
            return true;
        }

        return self::countActiveParticipants((int) $evento['id']) < $details['limite'];
    }

    /** @param list<array<string, mixed>> $eventos */
    public static function attachCapacity(array &$eventos): void
    {
        if ($eventos === []) {
            return;
        }

        $ids = [];
        foreach ($eventos as $evento) {
            $id = (int) ($evento['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $ocupadas = [];
        $stmt = db()->prepare(
            "SELECT evento_id, COUNT(*) AS total
             FROM evento_participantes
             WHERE status = 'aprovado'
               AND suplente = 0
               AND ausente = 0
               AND evento_id IN ($placeholders)
             GROUP BY evento_id"
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $ocupadas[(int) $row['evento_id']] = (int) $row['total'];
        }
        $stmt = db()->prepare(
            "SELECT evento_id, COUNT(*) AS total
             FROM torneio_convidados
             WHERE suplente = 0
               AND ausente = 0
               AND evento_id IN ($placeholders)
             GROUP BY evento_id"
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $id = (int) $row['evento_id'];
            $ocupadas[$id] = ($ocupadas[$id] ?? 0) + (int) $row['total'];
        }

        $limites = [];
        foreach ([
            'SELECT evento_id, maximo_participantes AS limite FROM torneios WHERE evento_id IN (' . $placeholders . ')',
            'SELECT evento_id, vagas AS limite FROM oficinas WHERE evento_id IN (' . $placeholders . ')',
        ] as $sql) {
            $stmt = db()->prepare($sql);
            $stmt->execute($ids);
            foreach ($stmt->fetchAll() as $row) {
                if ($row['limite'] !== null) {
                    $limites[(int) $row['evento_id']] = (int) $row['limite'];
                }
            }
        }

        foreach ($eventos as &$evento) {
            $id = (int) ($evento['id'] ?? 0);
            $limite = $limites[$id] ?? null;
            $evento['tem_vaga'] = $limite === null || $limite < 1 || ($ocupadas[$id] ?? 0) < $limite;
        }
        unset($evento);
    }

    public static function findParticipation(int $eventoId, int $participanteId): ?array
    {
        $stmt = db()->prepare(
            'SELECT * FROM evento_participantes
             WHERE evento_id = :evento_id AND participante_id = :participante_id'
        );
        $stmt->execute([
            ':evento_id' => $eventoId,
            ':participante_id' => $participanteId,
        ]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return list<array<string, mixed>> */
    public static function listPhotos(int $eventoId): array
    {
        $stmt = db()->prepare(
            'SELECT f.id, f.usuario_id, f.mensagem, f.arquivo, f.criada_em,
                    u.apelido AS username, u.nome, p.foto AS photo
             FROM evento_fotos f
             INNER JOIN usuarios u ON u.id = f.usuario_id
             LEFT JOIN participantes p ON p.usuario_id = u.id
             WHERE f.evento_id = :evento_id
             ORDER BY f.id DESC'
        );
        $stmt->execute([':evento_id' => $eventoId]);

        return $stmt->fetchAll();
    }

    public static function addPhoto(int $eventoId, int $usuarioId, string $mensagem, string $arquivo): void
    {
        $stmt = db()->prepare(
            'INSERT INTO evento_fotos (evento_id, usuario_id, mensagem, arquivo)
             VALUES (:evento_id, :usuario_id, :mensagem, :arquivo)'
        );
        $stmt->execute([
            ':evento_id' => $eventoId,
            ':usuario_id' => $usuarioId,
            ':mensagem' => $mensagem,
            ':arquivo' => $arquivo,
        ]);
    }

    /** @return array{path: ?string, error: ?string} */
    public static function storePhotoUpload(int $eventoId, int $userId, string $field = 'foto'): array
    {
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
            return ['path' => null, 'error' => 'Escolha uma foto.'];
        }

        $error = (int) ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return ['path' => null, 'error' => 'Escolha uma foto.'];
        }
        if ($error !== UPLOAD_ERR_OK) {
            return ['path' => null, 'error' => 'Não foi possível enviar a foto. Tente novamente.'];
        }

        $tmp = (string) ($_FILES[$field]['tmp_name'] ?? '');
        $size = (int) ($_FILES[$field]['size'] ?? 0);
        if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0) {
            return ['path' => null, 'error' => 'Arquivo de foto inválido.'];
        }
        if ($size > 5 * 1024 * 1024) {
            return ['path' => null, 'error' => 'A foto deve ter no máximo 5 MB.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        if (!isset($extensions[$mime])) {
            return ['path' => null, 'error' => 'Use uma imagem JPG, PNG, WEBP ou GIF.'];
        }

        $directory = ROOT_PATH . '/public/uploads/eventos';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            return ['path' => null, 'error' => 'Não foi possível salvar a foto.'];
        }

        $filename = $eventoId . '-' . $userId . '-' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
        $destination = $directory . '/' . $filename;
        if (!move_uploaded_file($tmp, $destination)) {
            return ['path' => null, 'error' => 'Não foi possível salvar a foto.'];
        }

        return ['path' => '/uploads/eventos/' . $filename, 'error' => null];
    }

    public static function deletePhoto(int $eventoId, int $photoId, int $usuarioId, bool $asManager): ?string
    {
        $stmt = db()->prepare(
            'SELECT usuario_id, arquivo
             FROM evento_fotos
             WHERE id = :id AND evento_id = :evento_id'
        );
        $stmt->execute([
            ':id' => $photoId,
            ':evento_id' => $eventoId,
        ]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        if (!$asManager && (int) $row['usuario_id'] !== $usuarioId) {
            return null;
        }

        $delete = db()->prepare(
            'DELETE FROM evento_fotos WHERE id = :id AND evento_id = :evento_id'
        );
        $delete->execute([
            ':id' => $photoId,
            ':evento_id' => $eventoId,
        ]);

        return (string) $row['arquivo'];
    }

    /** @return list<array<string, mixed>> */
    public static function listParticipants(int $eventoId, ?int $currentUserId = null): array
    {
        $stmt = db()->prepare(
            'SELECT
                u.id AS usuario_id,
                u.apelido AS username,
                u.nome,
                u.criado_em AS created_at,
                p.apelido,
                p.bio,
                p.mahjong_soul,
                p.riichi_city,
                p.tenhou,
                p.discord,
                p.foto AS photo,
                p.nivel AS level,
                ep.status,
                ep.suplente,
                ep.ausente,
                ep.inscrito_em,
                pg.id AS pagamento_id,
                pg.valor AS pagamento_valor,
                pg.status AS pagamento_status,
                pg.comprovante
             FROM evento_participantes ep
             INNER JOIN participantes p ON p.usuario_id = ep.participante_id
             INNER JOIN usuarios u ON u.id = p.usuario_id
             LEFT JOIN pagamentos pg
                ON pg.evento_id = ep.evento_id
               AND pg.participante_id = ep.participante_id
             WHERE ep.evento_id = :evento_id
             ORDER BY
                CASE WHEN u.id = :current_user_id THEN 0 ELSE 1 END ASC,
                COALESCE(
                    NULLIF(TRIM(p.apelido), \'\'),
                    NULLIF(TRIM(u.nome), \'\'),
                    u.apelido
                ) COLLATE NOCASE ASC'
        );
        $stmt->execute([
            ':evento_id' => $eventoId,
            ':current_user_id' => $currentUserId ?? 0,
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Participantes ativos, ainda inscritos, que aceitaram e-mails da plataforma.
     *
     * @return list<array{email: string, nickname: string, username: string, name: string}>
     */
    public static function participantesParaEmail(int $eventoId): array
    {
        $stmt = db()->prepare(
            "SELECT
                u.email,
                u.nome AS name,
                u.apelido AS username,
                p.apelido AS nickname
             FROM evento_participantes ep
             INNER JOIN usuarios u ON u.id = ep.participante_id
             LEFT JOIN participantes p ON p.usuario_id = u.id
             WHERE ep.evento_id = :evento_id
               AND ep.status <> 'cancelado'
               AND u.ativo = 1
               AND u.emails_notificacao = 1"
        );
        $stmt->execute([':evento_id' => $eventoId]);

        $participantes = [];
        foreach ($stmt->fetchAll() as $row) {
            $email = trim((string) ($row['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $participantes[] = [
                'email' => $email,
                'nickname' => trim((string) ($row['nickname'] ?? '')),
                'username' => trim((string) ($row['username'] ?? '')),
                'name' => trim((string) ($row['name'] ?? '')),
            ];
        }

        return $participantes;
    }

    public static function findPayment(int $eventoId, int $participanteId): ?array
    {
        $stmt = db()->prepare(
            'SELECT *
             FROM pagamentos
             WHERE evento_id = :evento_id
               AND participante_id = :participante_id
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([
            ':evento_id' => $eventoId,
            ':participante_id' => $participanteId,
        ]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function resolveComprovantePath(?string $storedPath): ?string
    {
        if ($storedPath === null || trim($storedPath) === '') {
            return null;
        }

        $storedPath = str_replace('\\', '/', trim($storedPath));
        if (str_contains($storedPath, '..')) {
            return null;
        }

        $candidates = [];

        if (str_starts_with($storedPath, '/uploads/comprovantes/')) {
            $filename = basename($storedPath);
            $candidates[] = ROOT_PATH . '/storage/comprovantes/' . $filename;
            $candidates[] = ROOT_PATH . '/public/uploads/comprovantes/' . $filename;
        } elseif (str_starts_with($storedPath, 'storage/comprovantes/')) {
            $candidates[] = ROOT_PATH . '/' . $storedPath;
        } else {
            $filename = basename($storedPath);
            $candidates[] = ROOT_PATH . '/storage/comprovantes/' . $filename;
            $candidates[] = ROOT_PATH . '/public/uploads/comprovantes/' . $filename;
        }

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public static function daysFor(int $eventoId): array
    {
        $map = self::daysForMany([$eventoId]);

        return $map[$eventoId] ?? [];
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<array<string, mixed>>>
     */
    public static function daysForMany(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = db()->prepare(
            "SELECT evento_id, ordem, data_inicio, data_fim
             FROM evento_dias
             WHERE evento_id IN ($placeholders)
             ORDER BY evento_id ASC, ordem ASC, id ASC"
        );
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['evento_id']][] = $row;
        }

        return $map;
    }

    /** @param list<array<string, mixed>> $eventos */
    public static function attachDays(array &$eventos): void
    {
        if ($eventos === []) {
            return;
        }

        $ids = [];
        foreach ($eventos as $evento) {
            $ids[] = (int) ($evento['id'] ?? 0);
        }
        $map = self::daysForMany($ids);
        foreach ($eventos as &$evento) {
            $evento['dias'] = $map[(int) ($evento['id'] ?? 0)] ?? [];
        }
        unset($evento);
    }

    public static function dataMaisProxima(array $evento): ?string
    {
        $dias = $evento['dias'] ?? null;
        if (!is_array($dias) || $dias === []) {
            $inicio = trim((string) ($evento['data_inicio'] ?? ''));

            return $inicio !== '' ? $inicio : null;
        }

        $hoje = (new DateTimeImmutable('today'))->format('Y-m-d');
        $futura = null;
        $passada = null;
        foreach ($dias as $dia) {
            if (!is_array($dia)) {
                continue;
            }
            $inicio = trim((string) ($dia['data_inicio'] ?? ''));
            if ($inicio === '') {
                continue;
            }
            $data = substr($inicio, 0, 10);
            if ($data >= $hoje) {
                if ($futura === null || $inicio < $futura) {
                    $futura = $inicio;
                }
            } elseif ($passada === null || $inicio > $passada) {
                $passada = $inicio;
            }
        }

        return $futura ?? $passada;
    }

    /**
     * @param list<array<string, mixed>> $dias
     */
    public static function replaceDays(int $eventoId, array $dias): void
    {
        $rows = self::normalizeDayRows($dias);
        $pdo = db();
        $pdo->prepare('DELETE FROM evento_dias WHERE evento_id = :id')->execute([':id' => $eventoId]);
        self::insertDayRows($eventoId, $rows);
        $bounds = self::boundsFromRows($rows);
        $pdo->prepare(
            'UPDATE eventos
             SET data_inicio = :inicio,
                 data_fim = :fim,
                 atualizado_em = datetime(\'now\')
             WHERE id = :id'
        )->execute([
            ':inicio' => $bounds['data_inicio'],
            ':fim' => $bounds['data_fim'],
            ':id' => $eventoId,
        ]);
    }

    /**
     * @param array{
     *   admin_id: int,
     *   tipo: string,
     *   modalidade: string,
     *   titulo: string,
     *   descricao: ?string,
     *   data_inicio: string,
     *   data_fim: ?string,
     *   local: ?string,
     *   limite: ?int,
     *   taxa: float,
     *   premiacao: list<string>,
     *   dias?: list<array<string, mixed>>
     * } $data
     */
    public static function createOne(array $data): int
    {
        $pdo = db();
        $rows = self::normalizeDayRows($data['dias'] ?? [[
            'data_inicio' => $data['data_inicio'],
            'data_fim' => $data['data_fim'] ?? null,
        ]]);
        $bounds = self::boundsFromRows($rows);
        $dataInicio = $bounds['data_inicio'] ?? $data['data_inicio'];
        $dataFim = $bounds['data_fim'] ?? ($data['data_fim'] ?? null);

        $stmt = $pdo->prepare(
            'INSERT INTO eventos
                (admin_id, tipo, modalidade, titulo, descricao, data_inicio, data_fim, local, serie_id, permite_partidas)
             VALUES
                (:admin_id, :tipo, :modalidade, :titulo, :descricao, :data_inicio, :data_fim, :local, :serie_id, :permite_partidas)'
        );
        $stmt->execute([
            ':admin_id' => $data['admin_id'],
            ':tipo' => $data['tipo'],
            ':modalidade' => $data['modalidade'],
            ':titulo' => $data['titulo'],
            ':descricao' => $data['descricao'],
            ':data_inicio' => $dataInicio,
            ':data_fim' => $dataFim,
            ':local' => $data['local'],
            ':serie_id' => $data['serie_id'] ?? null,
            ':permite_partidas' => !empty($data['permite_partidas']) ? 1 : 0,
        ]);

        $eventoId = (int) $pdo->lastInsertId();
        self::insertDayRows($eventoId, $rows);
        self::insertTypeRow(
            $eventoId,
            $data['tipo'],
            $data['limite'],
            $data['taxa'],
            $data['premiacao'] ?? []
        );

        return $eventoId;
    }

    /**
     * @param list<array<string, mixed>> $dias
     * @return list<array{data_inicio: string, data_fim: ?string}>
     */
    private static function normalizeDayRows(array $dias): array
    {
        $rows = [];
        foreach ($dias as $dia) {
            if (!is_array($dia)) {
                continue;
            }
            $inicio = $dia['inicio'] ?? $dia['data_inicio'] ?? null;
            $fim = array_key_exists('fim', $dia) ? $dia['fim'] : ($dia['data_fim'] ?? null);
            if ($inicio instanceof DateTimeImmutable) {
                $inicioTexto = $inicio->format('Y-m-d H:i:s');
            } else {
                $inicioTexto = trim((string) $inicio);
            }
            if ($inicioTexto === '') {
                continue;
            }
            if ($fim instanceof DateTimeImmutable) {
                $fimTexto = $fim->format('Y-m-d H:i:s');
            } else {
                $fimTexto = trim((string) $fim);
                $fimTexto = $fimTexto !== '' ? $fimTexto : null;
            }
            $rows[] = [
                'data_inicio' => $inicioTexto,
                'data_fim' => $fimTexto,
            ];
        }

        usort(
            $rows,
            static fn (array $a, array $b): int => $a['data_inicio'] <=> $b['data_inicio']
        );

        return $rows;
    }

    /**
     * @param list<array{data_inicio: string, data_fim: ?string}> $rows
     * @return array{data_inicio: ?string, data_fim: ?string}
     */
    private static function boundsFromRows(array $rows): array
    {
        if ($rows === []) {
            return ['data_inicio' => null, 'data_fim' => null];
        }

        $hoje = (new DateTimeImmutable('today'))->format('Y-m-d');
        $proxima = null;
        $ultima = $rows[0];
        foreach ($rows as $row) {
            if ($row['data_inicio'] >= $ultima['data_inicio']) {
                $ultima = $row;
            }
            $data = substr($row['data_inicio'], 0, 10);
            if ($data >= $hoje && ($proxima === null || $row['data_inicio'] < $proxima['data_inicio'])) {
                $proxima = $row;
            }
        }

        $referencia = $proxima ?? $ultima;
        $fimUltimo = $ultima['data_fim'] ?: $ultima['data_inicio'];

        return [
            'data_inicio' => $referencia['data_inicio'],
            'data_fim' => $fimUltimo,
        ];
    }

    /** @param list<array{data_inicio: string, data_fim: ?string}> $rows */
    private static function insertDayRows(int $eventoId, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $values = [];
        $params = [];
        foreach ($rows as $indice => $row) {
            $values[] = '(?, ?, ?, ?)';
            array_push(
                $params,
                $eventoId,
                $indice + 1,
                $row['data_inicio'],
                $row['data_fim']
            );
        }

        db()->prepare(
            'INSERT INTO evento_dias (evento_id, ordem, data_inicio, data_fim) VALUES '
            . implode(', ', $values)
        )->execute($params);
    }

    /** @param list<string> $premiacao */
    public static function insertTypeRow(
        int $eventoId,
        string $tipo,
        ?int $limite,
        float $taxa,
        array $premiacao = []
    ): void {
        $pdo = db();
        $premiacaoJson = self::encodePremiacao($premiacao);

        if ($tipo === 'torneio') {
            $stmt = $pdo->prepare(
                'INSERT INTO torneios (evento_id, maximo_participantes, taxa_participacao, premiacao)
                 VALUES (:evento_id, :limite, :taxa, :premiacao)'
            );
            $stmt->execute([
                ':evento_id' => $eventoId,
                ':limite' => $limite,
                ':taxa' => $taxa,
                ':premiacao' => $premiacaoJson,
            ]);
            return;
        }

        if ($tipo === 'oficina') {
            $stmt = $pdo->prepare(
                'INSERT INTO oficinas (evento_id, vagas, taxa_inscricao, premiacao)
                 VALUES (:evento_id, :limite, :taxa, NULL)'
            );
            $stmt->execute([
                ':evento_id' => $eventoId,
                ':limite' => $limite,
                ':taxa' => $taxa,
            ]);
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO encontros (evento_id, aberto_publico)
             VALUES (:evento_id, 1)'
        );
        $stmt->execute([
            ':evento_id' => $eventoId,
        ]);
    }

    /**
     * @param array{
     *   admin_id: int,
     *   tipo: string,
     *   modalidade: string,
     *   titulo: string,
     *   descricao: ?string,
     *   data_inicio: string,
     *   data_fim: ?string,
     *   local: ?string,
     *   limite: ?int,
     *   taxa: float,
     *   premiacao: list<string>
     * } $base
     * @return list<int>
     */
    /**
     * @param list<array{
     *   admin_id: int,
     *   tipo: string,
     *   modalidade: string,
     *   titulo: string,
     *   descricao: ?string,
     *   data_inicio: string,
     *   data_fim: ?string,
     *   local: ?string,
     *   limite: ?int,
     *   taxa: float,
     *   premiacao: list<string>
     * }> $bases
     * @return list<int>
     */
    public static function createMany(array $bases): array
    {
        if ($bases === []) {
            return [];
        }

        $pdo = db();
        $pdo->beginTransaction();

        try {
            $ids = [];
            $serieId = null;
            $agrupar = count($bases) > 1;

            foreach ($bases as $base) {
                $base['serie_id'] = $agrupar ? $serieId : null;
                $eventoId = self::createOne($base);
                if ($agrupar && $serieId === null) {
                    $serieId = $eventoId;
                    $pdo->prepare('UPDATE eventos SET serie_id = :serie WHERE id = :id')->execute([
                        ':serie' => $serieId,
                        ':id' => $eventoId,
                    ]);
                }
                $ids[] = $eventoId;
            }

            $pdo->commit();

            return $ids;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function createWithRecurrence(
        array $base,
        int $intervaloDias,
        int $ocorrencias
    ): array {
        $pdo = db();
        $pdo->beginTransaction();

        try {
            $ids = [];
            $serieId = null;
            $inicio = new DateTimeImmutable($base['data_inicio']);
            $fim = $base['data_fim'] !== null
                ? new DateTimeImmutable($base['data_fim'])
                : null;
            $duracao = $fim !== null ? $inicio->diff($fim) : null;

            for ($i = 0; $i < $ocorrencias; $i++) {
                $offset = $intervaloDias * $i;
                $inicioAtual = $inicio->modify('+' . $offset . ' days');
                $fimAtual = null;
                if ($fim !== null && $duracao !== null) {
                    $fimAtual = $inicioAtual->add($duracao);
                }

                $payload = $base;
                $payload['serie_id'] = $serieId;
                $payload['data_inicio'] = $inicioAtual->format('Y-m-d H:i:s');
                $payload['data_fim'] = $fimAtual?->format('Y-m-d H:i:s');
                $eventoId = self::createOne($payload);
                if ($serieId === null) {
                    $serieId = $eventoId;
                    $pdo->prepare('UPDATE eventos SET serie_id = :serie WHERE id = :id')->execute([
                        ':serie' => $serieId,
                        ':id' => $eventoId,
                    ]);
                }
                $ids[] = $eventoId;
            }

            $pdo->commit();

            return $ids;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, error: ?string}
     */
    public static function register(array $evento, int $participanteId): array
    {
        if (self::isEncerrado($evento)) {
            return ['ok' => false, 'error' => 'Este evento já foi encerrado.'];
        }

        $existing = self::findParticipation((int) $evento['id'], $participanteId);
        if ($existing !== null && $existing['status'] !== 'cancelado') {
            return ['ok' => false, 'error' => 'Você já está inscrito neste evento.'];
        }

        if (!self::hasCapacity($evento)) {
            return ['ok' => false, 'error' => 'Não há mais vagas disponíveis neste evento.'];
        }

        $details = self::typeDetails($evento);
        $taxa = $details['taxa'];
        $tipo = (string) $evento['tipo'];
        $precisaPagamento = in_array($tipo, ['torneio', 'oficina'], true) && $taxa > 0;
        $status = in_array($tipo, ['torneio', 'oficina'], true) ? 'pendente' : 'aprovado';

        $pdo = db();
        $pdo->beginTransaction();

        try {
            if ($existing !== null) {
                $stmt = $pdo->prepare(
                    "UPDATE evento_participantes
                     SET status = :status, suplente = 0, inscrito_em = datetime('now')
                     WHERE evento_id = :evento_id AND participante_id = :participante_id"
                );
                $stmt->execute([
                    ':status' => $status,
                    ':evento_id' => (int) $evento['id'],
                    ':participante_id' => $participanteId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO evento_participantes (evento_id, participante_id, status)
                     VALUES (:evento_id, :participante_id, :status)'
                );
                $stmt->execute([
                    ':evento_id' => (int) $evento['id'],
                    ':participante_id' => $participanteId,
                    ':status' => $status,
                ]);
            }

            if ($precisaPagamento) {
                $stmt = $pdo->prepare(
                    'DELETE FROM pagamentos
                     WHERE evento_id = :evento_id AND participante_id = :participante_id'
                );
                $stmt->execute([
                    ':evento_id' => (int) $evento['id'],
                    ':participante_id' => $participanteId,
                ]);

                $stmt = $pdo->prepare(
                    'INSERT INTO pagamentos
                        (evento_id, participante_id, valor, status, comprovante)
                     VALUES
                        (:evento_id, :participante_id, :valor, :status, NULL)'
                );
                $stmt->execute([
                    ':evento_id' => (int) $evento['id'],
                    ':participante_id' => $participanteId,
                    ':valor' => $taxa,
                    ':status' => 'pendente',
                ]);
            }

            $pdo->commit();

            if ($status === 'pendente') {
                Notification::publishAdmins();
            }

            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function participantHasMatches(int $eventoId, int $participanteId): bool
    {
        if ($eventoId <= 0 || $participanteId <= 0) {
            return false;
        }

        $stmt = db()->prepare(
            'SELECT 1
             FROM partidas p
             LEFT JOIN partida_jogadores pj
                ON pj.partida_id = p.id
               AND pj.participante_id = :participante_id
             LEFT JOIN partidas_casuais pc
                ON pc.partida_id = p.id
             LEFT JOIN partidas_competitivas pcomp
                ON pcomp.partida_id = p.id
             WHERE (
                 p.evento_id = :evento_id
                 OR pc.encontro_id = :evento_id
                 OR pcomp.torneio_id = :evento_id
             )
               AND (pj.participante_id IS NOT NULL OR p.registrado_por = :participante_id)
             LIMIT 1'
        );
        $stmt->execute([
            ':evento_id' => $eventoId,
            ':participante_id' => $participanteId,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    public static function canUnregister(array $evento, ?array $participation): bool
    {
        if ($participation === null || ($participation['status'] ?? '') === 'cancelado') {
            return false;
        }

        if (self::isEmAndamento($evento) || self::isEncerrado($evento)) {
            return false;
        }

        $participanteId = (int) ($participation['participante_id'] ?? 0);
        if ($participanteId > 0 && self::participantHasMatches((int) ($evento['id'] ?? 0), $participanteId)) {
            return false;
        }

        $tipo = (string) ($evento['tipo'] ?? '');
        if ($tipo === 'encontro') {
            return true;
        }

        if (in_array($tipo, ['torneio', 'oficina'], true)) {
            return ($participation['status'] ?? '') === 'pendente';
        }

        return false;
    }

    /**
     * @return array{ok: bool, error: ?string}
     */
    public static function unregister(array $evento, int $participanteId): array
    {
        $participation = self::findParticipation((int) $evento['id'], $participanteId);
        if ($participation === null || ($participation['status'] ?? '') === 'cancelado') {
            return ['ok' => false, 'error' => 'Você não está inscrito neste evento.'];
        }

        if (self::participantHasMatches((int) $evento['id'], $participanteId)) {
            return ['ok' => false, 'error' => 'Não é possível cancelar a inscrição porque existem partidas associadas a você neste evento.'];
        }

        if (self::isEmAndamento($evento)) {
            return ['ok' => false, 'error' => 'Não é possível cancelar a inscrição de um evento em andamento.'];
        }

        $tipo = (string) ($evento['tipo'] ?? '');
        if ($tipo === 'encontro') {
            if (self::isEncerrado($evento)) {
                return ['ok' => false, 'error' => 'Não é possível cancelar a inscrição de um encontro encerrado.'];
            }
        } elseif (in_array($tipo, ['torneio', 'oficina'], true)) {
            if (($participation['status'] ?? '') !== 'pendente') {
                return ['ok' => false, 'error' => 'Só é possível cancelar a inscrição enquanto ela estiver pendente.'];
            }
        } else {
            return ['ok' => false, 'error' => 'Não é possível cancelar esta inscrição.'];
        }

        $stmt = db()->prepare(
            "UPDATE evento_participantes
             SET status = 'cancelado'
             WHERE evento_id = :evento_id AND participante_id = :participante_id"
        );
        $stmt->execute([
            ':evento_id' => (int) $evento['id'],
            ':participante_id' => $participanteId,
        ]);

        return ['ok' => true, 'error' => null];
    }

/**
 * @return array{ok: bool, error: ?string, previous_path: ?string}
 */
public static function upsertPaymentProof(
        array $evento,
        int $participanteId,
        string $comprovantePath
    ): array {
        $participation = self::findParticipation((int) $evento['id'], $participanteId);
        if ($participation === null || ($participation['status'] ?? '') === 'cancelado') {
            return [
                'ok' => false,
                'error' => 'Você precisa estar inscrito neste evento para enviar o comprovante.',
                'previous_path' => null,
            ];
        }

        if (($participation['status'] ?? '') === 'aprovado') {
            return [
                'ok' => false,
                'error' => 'A inscrição já foi aprovada. O comprovante não pode mais ser alterado.',
                'previous_path' => null,
            ];
        }

        $details = self::typeDetails($evento);
        $taxa = $details['taxa'];
        $tipo = (string) $evento['tipo'];
        $precisaPagamento = in_array($tipo, ['torneio', 'oficina'], true) && $taxa > 0;

        if (!$precisaPagamento) {
            return [
                'ok' => false,
                'error' => 'Este evento não exige comprovante de pagamento.',
                'previous_path' => null,
            ];
        }

        $existing = self::findPayment((int) $evento['id'], $participanteId);
        $previousPath = $existing !== null ? ($existing['comprovante'] ?? null) : null;

        $pdo = db();
        $pdo->beginTransaction();

        try {
            if ($existing !== null) {
                $stmt = $pdo->prepare(
                    "UPDATE pagamentos
                     SET comprovante = :comprovante,
                         status = 'pendente',
                         pago_em = NULL
                     WHERE id = :id"
                );
                $stmt->execute([
                    ':comprovante' => $comprovantePath,
                    ':id' => (int) $existing['id'],
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO pagamentos
                        (evento_id, participante_id, valor, status, comprovante)
                     VALUES
                        (:evento_id, :participante_id, :valor, :status, :comprovante)'
                );
                $stmt->execute([
                    ':evento_id' => (int) $evento['id'],
                    ':participante_id' => $participanteId,
                    ':valor' => $taxa,
                    ':status' => 'pendente',
                    ':comprovante' => $comprovantePath,
                ]);
            }

            $pdo->commit();

            return [
                'ok' => true,
                'error' => null,
                'previous_path' => is_string($previousPath) ? $previousPath : null,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, error: ?string}
     */
    public static function updateParticipantStatus(
        int $eventoId,
        int $participanteId,
        string $status
    ): array {
        if (!in_array($status, ['pendente', 'aprovado', 'cancelado'], true)) {
            return ['ok' => false, 'error' => 'Status de participação inválido.'];
        }

        $participation = self::findParticipation($eventoId, $participanteId);
        if ($participation === null) {
            return ['ok' => false, 'error' => 'Participação não encontrada.'];
        }

        $evento = self::findById($eventoId);
        if ($evento === null) {
            return ['ok' => false, 'error' => 'Evento não encontrado.'];
        }

        if (
            ($participation['status'] ?? '') === 'cancelado'
            && $status !== 'cancelado'
        ) {
            return ['ok' => false, 'error' => 'Não é possível alterar uma inscrição cancelada.'];
        }

        $ehSuplente = (int) ($participation['suplente'] ?? 0) === 1;
        if (
            $status === 'aprovado'
            && ($participation['status'] ?? '') !== 'aprovado'
            && !$ehSuplente
            && !self::hasCapacity($evento)
        ) {
            return ['ok' => false, 'error' => 'Não há mais vagas disponíveis para aprovar esta inscrição.'];
        }

        $pdo = db();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'UPDATE evento_participantes
                 SET status = :status
                 WHERE evento_id = :evento_id AND participante_id = :participante_id'
            );
            $stmt->execute([
                ':status' => $status,
                ':evento_id' => $eventoId,
                ':participante_id' => $participanteId,
            ]);

            if ($status === 'aprovado' && ($participation['status'] ?? '') !== 'aprovado') {
                Notification::dismissApprovedPending();
            }

            if ($status === 'aprovado') {
                $stmt = $pdo->prepare(
                    "UPDATE pagamentos
                     SET status = 'pago', pago_em = datetime('now')
                     WHERE evento_id = :evento_id
                       AND participante_id = :participante_id
                       AND status = 'pendente'"
                );
                $stmt->execute([
                    ':evento_id' => $eventoId,
                    ':participante_id' => $participanteId,
                ]);
            }

            $pdo->commit();

            if (in_array($status, ['aprovado', 'cancelado'], true) && ($participation['status'] ?? '') !== $status) {
                Notification::notifyRegistrationStatus($eventoId, $participanteId, $status);
            }

            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, error: ?string}
     */
    public static function setParticipantSuplente(
        int $eventoId,
        int $participanteId,
        bool $suplente
    ): array {
        $participation = self::findParticipation($eventoId, $participanteId);
        if ($participation === null) {
            return ['ok' => false, 'error' => 'Participação não encontrada.'];
        }

        $evento = self::findById($eventoId);
        if ($evento === null) {
            return ['ok' => false, 'error' => 'Evento não encontrado.'];
        }

        if (($participation['status'] ?? '') === 'cancelado') {
            return ['ok' => false, 'error' => 'Não é possível alterar uma inscrição cancelada.'];
        }
        if ((int) ($participation['ausente'] ?? 0) === 1) {
            return ['ok' => false, 'error' => 'Um jogador ausente não muda a tag de suplente.'];
        }

        $jaSuplente = (int) ($participation['suplente'] ?? 0) === 1;
        if (
            !$suplente
            && $jaSuplente
            && ($participation['status'] ?? '') === 'aprovado'
            && !self::hasCapacity($evento)
        ) {
            return ['ok' => false, 'error' => 'Não há mais vagas para incluir este participante no total.'];
        }

        $stmt = db()->prepare(
            'UPDATE evento_participantes
             SET suplente = :suplente
             WHERE evento_id = :evento_id AND participante_id = :participante_id'
        );
        $stmt->execute([
            ':suplente' => $suplente ? 1 : 0,
            ':evento_id' => $eventoId,
            ':participante_id' => $participanteId,
        ]);

        return ['ok' => true, 'error' => null];
    }

    /**
     * @return array{ok: bool, error: ?string, files: list<string>}
     */
    public static function removeParticipant(int $eventoId, int $participanteId): array
    {
        $participation = self::findParticipation($eventoId, $participanteId);
        if ($participation === null) {
            return ['ok' => false, 'error' => 'Inscrição não encontrada.', 'files' => []];
        }

        if (self::findById($eventoId) === null) {
            return ['ok' => false, 'error' => 'Evento não encontrado.', 'files' => []];
        }

        $stmt = db()->prepare(
            'SELECT comprovante
             FROM pagamentos
             WHERE evento_id = :evento_id AND participante_id = :participante_id'
        );
        $stmt->execute([
            ':evento_id' => $eventoId,
            ':participante_id' => $participanteId,
        ]);

        $files = [];
        foreach ($stmt->fetchAll() as $pagamento) {
            $path = self::resolveComprovantePath(
                isset($pagamento['comprovante']) ? (string) $pagamento['comprovante'] : null
            );
            if ($path !== null) {
                $files[] = $path;
            }
        }

        $pdo = db();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'DELETE FROM pagamentos
                 WHERE evento_id = :evento_id AND participante_id = :participante_id'
            );
            $stmt->execute([
                ':evento_id' => $eventoId,
                ':participante_id' => $participanteId,
            ]);

            $stmt = $pdo->prepare(
                'DELETE FROM evento_participantes
                 WHERE evento_id = :evento_id AND participante_id = :participante_id'
            );
            $stmt->execute([
                ':evento_id' => $eventoId,
                ':participante_id' => $participanteId,
            ]);

            $pdo->commit();

            return ['ok' => true, 'error' => null, 'files' => $files];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
