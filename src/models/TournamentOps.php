<?php

declare(strict_types=1);

/** Painel operacional de um torneio já cadastrado. */
final class TournamentOps
{
    /** @return array<string, string> */
    public static function rotulosAssento(): array
    {
        return [
            'leste' => 'Leste',
            'sul' => 'Sul',
            'oeste' => 'Oeste',
            'norte' => 'Norte',
        ];
    }

    /** @return list<string> */
    public static function assentos(int $jogadores): array
    {
        return $jogadores === 3
            ? ['leste', 'sul', 'oeste']
            : ['leste', 'sul', 'oeste', 'norte'];
    }

    public static function jogadoresDaModalidade(string $modalidade, ?int $configurado): int
    {
        if (str_starts_with($modalidade, '3_')) {
            return 3;
        }
        if (str_starts_with($modalidade, '4_')) {
            return 4;
        }

        return $configurado === 3 ? 3 : 4;
    }

    /** @return list<int> */
    public static function umaPadrao(int $jogadores): array
    {
        return $jogadores === 3
            ? [15000, 0, -15000]
            : [15000, 5000, -5000, -15000];
    }

    /**
     * Regras efetivas da mesa. Valores ainda não salvos usam o padrão Riichi do clube.
     *
     * @return array{
     *   pontuacao_inicial: int,
     *   pontuacao_retorno: int,
     *   uma: list<int>,
     *   oka: int,
     *   criterio_desempate: string,
     *   jogadores_por_mesa: int,
     *   modalidade_fixa: bool,
     *   usando_padrao: bool
     * }
     */
    public static function regras(int $eventoId, string $modalidade): array
    {
        $stmt = db()->prepare(
            'SELECT pontuacao_inicial, pontuacao_retorno, uma, oka, criterio_desempate, jogadores_por_mesa
             FROM torneios WHERE evento_id = :id'
        );
        $stmt->execute([':id' => $eventoId]);
        $row = $stmt->fetch() ?: [];
        $jogadores = self::jogadoresDaModalidade(
            $modalidade,
            isset($row['jogadores_por_mesa']) ? (int) $row['jogadores_por_mesa'] : null
        );
        $uma = self::lerUma($row['uma'] ?? null, $jogadores);
        $okaInformada = $row['oka'] ?? null;
        $inicial = (int) ($row['pontuacao_inicial'] ?? 25000);
        $retorno = (int) ($row['pontuacao_retorno'] ?? 30000);
        $oka = $okaInformada === null || $okaInformada === ''
            ? ($retorno - $inicial) * $jogadores
            : (int) $okaInformada;

        return [
            'pontuacao_inicial' => $inicial,
            'pontuacao_retorno' => $retorno,
            'uma' => $uma['valores'],
            'oka' => $oka,
            'criterio_desempate' => 'pontuacao',
            'jogadores_por_mesa' => $jogadores,
            'modalidade_fixa' => str_starts_with($modalidade, '3_') || str_starts_with($modalidade, '4_'),
            'usando_padrao' => $uma['padrao'] || $okaInformada === null || $okaInformada === '',
        ];
    }

    /**
     * @return array{ok: bool, erro: string}
     */
    public static function salvarRegras(
        int $eventoId,
        string $modalidade,
        int $userId,
        int $inicial,
        int $retorno,
        array $uma,
        int $oka,
        ?int $jogadores,
        bool $confirmar
    ): array {
        if ($inicial < 0 || $retorno < 0) {
            return self::falha('A pontuação inicial e a de retorno precisam ser zero ou maiores.');
        }
        $fixa = str_starts_with($modalidade, '3_') || str_starts_with($modalidade, '4_');
        $quantidade = $fixa
            ? self::jogadoresDaModalidade($modalidade, null)
            : ($jogadores === 3 ? 3 : 4);
        $limpa = [];
        foreach ($uma as $valor) {
            if (!is_int($valor)) {
                return self::falha('Informe a UMA de cada colocação com um número inteiro.');
            }
            $limpa[] = $valor;
        }
        if (count($limpa) !== $quantidade) {
            return self::falha('Informe a UMA de todas as colocações da mesa.');
        }
        if (self::temResultado($eventoId) && !$confirmar) {
            return self::falha('Confirme a alteração. Os resultados já registrados serão recalculados com as novas regras.');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE torneios
                 SET pontuacao_inicial = :inicial,
                     pontuacao_retorno = :retorno,
                     uma = :uma,
                     oka = :oka,
                     criterio_desempate = \'pontuacao\',
                     jogadores_por_mesa = :jogadores
                 WHERE evento_id = :id'
            )->execute([
                ':inicial' => $inicial,
                ':retorno' => $retorno,
                ':uma' => json_encode($limpa),
                ':oka' => $oka,
                ':jogadores' => $quantidade,
                ':id' => $eventoId,
            ]);
            $recalculadas = self::recalcularResultados($eventoId);
            $detalhe = 'Atualizou as regras de pontuação do torneio.';
            if ($recalculadas > 0) {
                $detalhe .= ' Recalculou ' . $recalculadas . ' partida(s) já registrada(s).';
            }
            self::registrar($eventoId, $userId, 'regras', $detalhe);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return self::ok();
    }

    /** @return list<array<string, mixed>> */
    public static function participantes(int $eventoId): array
    {
        $stmt = db()->prepare(
            'SELECT
                u.id AS usuario_id,
                u.apelido AS username,
                u.nome,
                p.apelido,
                p.foto AS photo,
                ep.status,
                ep.suplente,
                ep.ausente
             FROM evento_participantes ep
             INNER JOIN usuarios u ON u.id = ep.participante_id
             INNER JOIN participantes p ON p.usuario_id = u.id
             WHERE ep.evento_id = :evento_id
               AND ep.status = \'aprovado\'
             ORDER BY COALESCE(NULLIF(TRIM(p.apelido), \'\'), NULLIF(TRIM(u.nome), \'\'), u.apelido) COLLATE NOCASE'
        );
        $stmt->execute([':evento_id' => $eventoId]);
        $lista = [];
        foreach ($stmt->fetchAll() as $row) {
            $nome = userDisplayName([
                'nickname' => (string) ($row['apelido'] ?? ''),
                'username' => (string) ($row['username'] ?? ''),
                'name' => (string) ($row['nome'] ?? ''),
            ]);
            $lista[] = [
                'chave' => 'u:' . (int) $row['usuario_id'],
                'origem' => 'inscrito',
                'usuario_id' => (int) $row['usuario_id'],
                'convidado_id' => null,
                'nome' => $nome,
                'identificacao' => '@' . (string) ($row['username'] ?? ''),
                'photo_url' => (string) (userPhotoUrl($row) ?? ''),
                'suplente' => (int) ($row['suplente'] ?? 0) === 1,
                'ausente' => (int) ($row['ausente'] ?? 0) === 1,
                'status' => self::rotuloPresenca((int) ($row['ausente'] ?? 0) === 1, (int) ($row['suplente'] ?? 0) === 1, 'Confirmado'),
                'partidas' => 0,
                'competitiva' => 0,
            ];
        }

        $convidados = db()->prepare(
            'SELECT id, nome, apelido, observacoes, suplente, ausente
             FROM torneio_convidados
             WHERE evento_id = :evento_id
             ORDER BY nome COLLATE NOCASE, id'
        );
        $convidados->execute([':evento_id' => $eventoId]);
        foreach ($convidados->fetchAll() as $row) {
            $apelido = trim((string) ($row['apelido'] ?? ''));
            $nome = trim((string) $row['nome']);
            $lista[] = [
                'chave' => 'c:' . (int) $row['id'],
                'origem' => 'convidado',
                'usuario_id' => null,
                'convidado_id' => (int) $row['id'],
                'nome' => $apelido !== '' ? $apelido : $nome,
                'identificacao' => $apelido !== '' ? $nome : 'Convidado',
                'observacoes' => trim((string) ($row['observacoes'] ?? '')),
                'photo_url' => '',
                'suplente' => (int) ($row['suplente'] ?? 0) === 1,
                'ausente' => (int) ($row['ausente'] ?? 0) === 1,
                'status' => self::rotuloPresenca((int) ($row['ausente'] ?? 0) === 1, (int) ($row['suplente'] ?? 0) === 1, 'Convidado'),
                'partidas' => 0,
                'competitiva' => 0,
            ];
        }

        $porChave = [];
        foreach (self::classificacao($eventoId) as $linha) {
            $porChave[$linha['chave']] = $linha;
        }
        $alocados = self::chavesAlocadas($eventoId);
        $emJogo = self::chavesEmJogo($eventoId);
        foreach ($lista as &$pessoa) {
            $linha = $porChave[$pessoa['chave']] ?? null;
            if ($linha !== null) {
                $pessoa['partidas'] = $linha['partidas'];
                $pessoa['competitiva'] = $linha['competitiva'];
            }
            $pessoa['alocado'] = isset($alocados[$pessoa['chave']]);
            $pessoa['em_jogo'] = isset($emJogo[$pessoa['chave']]);
            $pessoa['substitui'] = '';
            $pessoa['substitui_nome'] = '';
        }
        unset($pessoa);
        $nomes = [];
        foreach ($lista as $pessoa) {
            $nomes[$pessoa['chave']] = (string) $pessoa['nome'];
        }
        $substituicoes = self::substituicoes($eventoId);
        foreach ($lista as &$pessoa) {
            $alvo = $substituicoes[$pessoa['chave']] ?? '';
            if ($alvo === '' || !isset($nomes[$alvo])) {
                continue;
            }
            $pessoa['substitui'] = $alvo;
            $pessoa['substitui_nome'] = $nomes[$alvo];
            if (!empty($pessoa['suplente'])) {
                $pessoa['status'] = 'Suplente de ' . $nomes[$alvo];
            }
        }
        unset($pessoa);
        usort($lista, static fn (array $a, array $b): int => strcasecmp((string) $a['nome'], (string) $b['nome']));

        return $lista;
    }

    /**
     * Inclui convidados do torneio e o nome de quem cada suplente substitui
     * na lista de inscritos da página do evento.
     *
     * @param list<array<string, mixed>> $inscritos
     * @return list<array<string, mixed>>
     */
    public static function complementarInscritos(int $eventoId, array $inscritos): array
    {
        $nomes = [];
        $chaves = [];
        foreach ($inscritos as $indice => $pessoa) {
            $chave = 'u:' . (int) ($pessoa['usuario_id'] ?? 0);
            $chaves[$indice] = $chave;
            $inscritos[$indice]['convidado'] = false;
            $inscritos[$indice]['substitui_nome'] = '';
            $nomes[$chave] = userDisplayName([
                'nickname' => (string) ($pessoa['apelido'] ?? ''),
                'username' => (string) ($pessoa['username'] ?? ''),
                'name' => (string) ($pessoa['nome'] ?? ''),
            ]);
        }

        $stmt = db()->prepare(
            'SELECT id, nome, apelido, suplente, ausente
             FROM torneio_convidados
             WHERE evento_id = :evento_id
             ORDER BY nome COLLATE NOCASE, id'
        );
        $stmt->execute([':evento_id' => $eventoId]);
        $convidados = [];
        foreach ($stmt->fetchAll() as $row) {
            $nome = trim((string) ($row['nome'] ?? ''));
            $apelido = trim((string) ($row['apelido'] ?? ''));
            if ($apelido === '') {
                $apelido = $nome;
            }
            $chave = 'c:' . (int) $row['id'];
            $nomes[$chave] = $apelido !== '' ? $apelido : $nome;
            $convidados[] = [
                'usuario_id' => 0,
                'username' => $apelido,
                'nome' => $nome !== '' ? $nome : $apelido,
                'apelido' => $apelido,
                'bio' => '',
                'mahjong_soul' => '',
                'riichi_city' => '',
                'tenhou' => '',
                'discord' => '',
                'photo' => null,
                'level' => '',
                'status' => 'convidado',
                'suplente' => (int) ($row['suplente'] ?? 0),
                'ausente' => (int) ($row['ausente'] ?? 0),
                'substitui_nome' => '',
                'convidado' => true,
                'created_at' => null,
                'comprovante' => null,
                '_chave' => $chave,
            ];
        }

        $substituicoes = self::substituicoes($eventoId);
        foreach ($inscritos as $indice => &$pessoa) {
            $alvo = $substituicoes[$chaves[$indice]] ?? '';
            $pessoa['substitui_nome'] = $nomes[$alvo] ?? '';
        }
        unset($pessoa);
        foreach ($convidados as &$pessoa) {
            $alvo = $substituicoes[$pessoa['_chave']] ?? '';
            $pessoa['substitui_nome'] = $nomes[$alvo] ?? '';
            unset($pessoa['_chave']);
        }
        unset($pessoa);

        return array_merge($inscritos, $convidados);
    }

    /** @return array{ok: bool, erro: string} */
    public static function adicionarConvidado(
        int $eventoId,
        int $userId,
        string $nome,
        string $apelido,
        string $observacoes
    ): array {
        $nome = trim($nome);
        $apelido = trim($apelido);
        $observacoes = trim($observacoes);
        if (mb_strlen($nome) < 2 || mb_strlen($nome) > 80) {
            return self::falha('Informe o nome do convidado com 2 a 80 caracteres.');
        }
        if (mb_strlen($apelido) > 40) {
            return self::falha('O apelido do convidado deve ter no máximo 40 caracteres.');
        }
        if (mb_strlen($observacoes) > 280) {
            return self::falha('As informações adicionais devem ter no máximo 280 caracteres.');
        }

        $suplente = self::entraComoSuplente($eventoId);
        db()->prepare(
            'INSERT INTO torneio_convidados (evento_id, nome, apelido, observacoes, criado_por, suplente, ausente)
             VALUES (:evento_id, :nome, :apelido, :observacoes, :criado_por, :suplente, 0)'
        )->execute([
            ':evento_id' => $eventoId,
            ':nome' => $nome,
            ':apelido' => $apelido !== '' ? $apelido : null,
            ':observacoes' => $observacoes !== '' ? $observacoes : null,
            ':criado_por' => $userId,
            ':suplente' => $suplente ? 1 : 0,
        ]);
        self::registrar(
            $eventoId,
            $userId,
            'convidado',
            'Adicionou o convidado ' . $nome . ($suplente ? ' como suplente.' : '.')
        );

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function removerConvidado(int $eventoId, int $userId, int $convidadoId): array
    {
        $convidado = self::convidadoDoTorneio($eventoId, $convidadoId);
        if ($convidado === null) {
            return self::falha('Convidado não encontrado.');
        }
        $uso = db()->prepare(
            'SELECT
                (SELECT COUNT(*) FROM torneio_mesa_lugares WHERE convidado_id = :id) AS mesas,
                (SELECT COUNT(*) FROM partida_jogadores WHERE convidado_id = :id_partida) AS partidas'
        );
        $uso->execute([':id' => $convidadoId, ':id_partida' => $convidadoId]);
        $row = $uso->fetch() ?: ['mesas' => 0, 'partidas' => 0];
        if ((int) $row['mesas'] > 0 || (int) $row['partidas'] > 0) {
            return self::falha('Este convidado já entrou em uma mesa e não pode ser removido.');
        }

        db()->prepare('DELETE FROM torneio_convidados WHERE id = :id AND evento_id = :evento_id')
            ->execute([':id' => $convidadoId, ':evento_id' => $eventoId]);
        self::registrar($eventoId, $userId, 'convidado', 'Removeu o convidado ' . $convidado['nome'] . '.');

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function adicionarPessoa(int $eventoId, int $userId, string $jogador, string $nomeConvidado): array
    {
        if ($jogador === 'convidado') {
            return self::adicionarConvidado($eventoId, $userId, $nomeConvidado, '', '');
        }
        if (preg_match('/^[1-9]\d*$/', $jogador) !== 1) {
            return self::falha('Escolha um participante ou um convidado.');
        }

        $stmt = db()->prepare(
            'SELECT u.id, u.apelido AS username, u.nome, p.apelido
             FROM usuarios u
             INNER JOIN participantes p ON p.usuario_id = u.id
             WHERE u.id = :id AND u.ativo = 1'
        );
        $stmt->execute([':id' => (int) $jogador]);
        $usuario = $stmt->fetch();
        if (!$usuario) {
            return self::falha('Participante não encontrado.');
        }

        $atual = db()->prepare(
            'SELECT status FROM evento_participantes WHERE evento_id = :evento_id AND participante_id = :id'
        );
        $atual->execute([':evento_id' => $eventoId, ':id' => (int) $usuario['id']]);
        $status = $atual->fetchColumn();
        if ($status === 'aprovado') {
            return self::falha('Este participante já está no torneio.');
        }
        $suplente = self::entraComoSuplente($eventoId);
        if ($status === false) {
            db()->prepare(
                'INSERT INTO evento_participantes (evento_id, participante_id, status, suplente, ausente)
                 VALUES (:evento_id, :participante_id, \'aprovado\', :suplente, 0)'
            )->execute([
                ':evento_id' => $eventoId,
                ':participante_id' => (int) $usuario['id'],
                ':suplente' => $suplente ? 1 : 0,
            ]);
        } else {
            db()->prepare(
                'UPDATE evento_participantes
                 SET status = \'aprovado\', suplente = :suplente, ausente = 0
                 WHERE evento_id = :evento_id AND participante_id = :id'
            )->execute([
                ':evento_id' => $eventoId,
                ':id' => (int) $usuario['id'],
                ':suplente' => $suplente ? 1 : 0,
            ]);
        }

        $nome = userDisplayName([
            'nickname' => (string) ($usuario['apelido'] ?? ''),
            'username' => (string) ($usuario['username'] ?? ''),
            'name' => (string) ($usuario['nome'] ?? ''),
        ]);
        self::registrar(
            $eventoId,
            $userId,
            'participante',
            'Adicionou o participante ' . $nome . ($suplente ? ' como suplente.' : '.')
        );

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function removerParticipante(int $eventoId, int $userId, int $participanteId): array
    {
        $stmt = db()->prepare(
            'SELECT u.apelido AS username, u.nome, p.apelido
             FROM evento_participantes ep
             INNER JOIN usuarios u ON u.id = ep.participante_id
             INNER JOIN participantes p ON p.usuario_id = u.id
             WHERE ep.evento_id = :evento_id AND ep.participante_id = :id AND ep.status = \'aprovado\''
        );
        $stmt->execute([':evento_id' => $eventoId, ':id' => $participanteId]);
        $usuario = $stmt->fetch();
        if (!$usuario) {
            return self::falha('Participante não encontrado.');
        }
        if (isset(self::chavesAlocadas($eventoId)['u:' . $participanteId])) {
            return self::falha('Este participante já entrou em uma mesa e não pode ser removido.');
        }
        $partidas = db()->prepare(
            'SELECT COUNT(*)
             FROM partida_jogadores pj
             INNER JOIN torneio_mesas m ON m.partida_id = pj.partida_id
             INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
             WHERE r.evento_id = :evento_id AND pj.participante_id = :id'
        );
        $partidas->execute([':evento_id' => $eventoId, ':id' => $participanteId]);
        if ((int) $partidas->fetchColumn() > 0) {
            return self::falha('Este participante já entrou em uma mesa e não pode ser removido.');
        }

        db()->prepare(
            'UPDATE evento_participantes
             SET status = \'cancelado\', suplente = 0, ausente = 0
             WHERE evento_id = :evento_id AND participante_id = :id'
        )->execute([':evento_id' => $eventoId, ':id' => $participanteId]);
        $nome = userDisplayName([
            'nickname' => (string) ($usuario['apelido'] ?? ''),
            'username' => (string) ($usuario['username'] ?? ''),
            'name' => (string) ($usuario['nome'] ?? ''),
        ]);
        self::registrar($eventoId, $userId, 'participante', 'Removeu o participante ' . $nome . '.');

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function marcarAusente(int $eventoId, int $userId, string $chave): array
    {
        $pessoa = self::pessoaPelaChave($eventoId, $chave);
        if ($pessoa === null || !empty($pessoa['ausente'])) {
            return self::falha('Jogador não encontrado.');
        }
        if ((int) $pessoa['partidas'] > 0 || self::emMesaIniciada($eventoId, $pessoa)) {
            return self::falha('Este jogador já tem resultado registrado e não pode ser marcado como ausente.');
        }

        self::retirarDeMesasSemResultado($eventoId, $pessoa);
        if ($pessoa['convidado_id'] !== null) {
            db()->prepare(
                'UPDATE torneio_convidados SET ausente = 1, suplente = 0 WHERE id = :id AND evento_id = :evento_id'
            )->execute([':id' => (int) $pessoa['convidado_id'], ':evento_id' => $eventoId]);
        } else {
            db()->prepare(
                'UPDATE evento_participantes
                 SET ausente = 1, suplente = 0
                 WHERE evento_id = :evento_id AND participante_id = :id'
            )->execute([':evento_id' => $eventoId, ':id' => (int) $pessoa['usuario_id']]);
        }
        self::registrar($eventoId, $userId, 'participante', 'Marcou ' . $pessoa['nome'] . ' como ausente.');
        self::sincronizarSubstituicao($eventoId, $chave, false, true);

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function removerSuplente(int $eventoId, int $userId, string $chave): array
    {
        $pessoa = self::pessoaPelaChave($eventoId, $chave);
        if ($pessoa === null || empty($pessoa['suplente']) || !empty($pessoa['ausente'])) {
            return self::falha('Suplente não encontrado.');
        }
        $evento = Event::findById($eventoId);
        if ((int) $pessoa['partidas'] === 0 && $evento !== null && !Event::hasCapacity($evento)) {
            return self::falha('Não há vaga para remover a tag de suplente. Marque um jogador como ausente.');
        }
        if ($pessoa['convidado_id'] !== null) {
            db()->prepare(
                'UPDATE torneio_convidados SET suplente = 0 WHERE id = :id AND evento_id = :evento_id'
            )->execute([':id' => (int) $pessoa['convidado_id'], ':evento_id' => $eventoId]);
        } else {
            db()->prepare(
                'UPDATE evento_participantes SET suplente = 0 WHERE evento_id = :evento_id AND participante_id = :id'
            )->execute([':evento_id' => $eventoId, ':id' => (int) $pessoa['usuario_id']]);
        }
        self::registrar($eventoId, $userId, 'participante', 'Removeu a tag de suplente de ' . $pessoa['nome'] . '.');
        self::sincronizarSubstituicao($eventoId, $chave, false, false);

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function registrarPresenca(int $eventoId, int $userId, string $chave): array
    {
        $pessoa = self::pessoaPelaChave($eventoId, $chave);
        if ($pessoa === null || empty($pessoa['ausente'])) {
            return self::falha('Jogador não encontrado.');
        }
        $suplente = self::entraComoSuplente($eventoId);
        self::definirPresenca($eventoId, $pessoa, $suplente, false);
        self::sincronizarSubstituicao($eventoId, $chave, $suplente, false);
        self::registrar(
            $eventoId,
            $userId,
            'participante',
            'Registrou a presença de ' . $pessoa['nome'] . ($suplente ? ' como suplente.' : '.')
        );

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function tornarSuplente(int $eventoId, int $userId, string $chave): array
    {
        $pessoa = self::pessoaPelaChave($eventoId, $chave);
        if ($pessoa === null) {
            return self::falha('Jogador não encontrado.');
        }
        if (!empty($pessoa['suplente'])) {
            return self::falha('Este jogador já é suplente.');
        }
        if (self::emMesaIniciada($eventoId, $pessoa)) {
            return self::falha('Este jogador está em uma mesa já iniciada e não pode virar suplente.');
        }
        self::retirarDeMesasSemResultado($eventoId, $pessoa);
        self::definirPresenca($eventoId, $pessoa, true, false);
        self::sincronizarSubstituicao($eventoId, $chave, true, false);
        self::registrar($eventoId, $userId, 'participante', 'Marcou ' . $pessoa['nome'] . ' como suplente.');

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function removerPessoa(int $eventoId, int $userId, string $chave): array
    {
        $pessoa = self::pessoaPelaChave($eventoId, $chave);
        if ($pessoa === null) {
            return self::falha('Jogador não encontrado.');
        }
        if ((int) $pessoa['partidas'] > 0 || self::emMesaIniciada($eventoId, $pessoa)) {
            return self::falha('Este jogador já entrou em uma mesa e não pode ser removido.');
        }
        self::retirarDeMesasSemResultado($eventoId, $pessoa);
        self::sincronizarSubstituicao($eventoId, $chave, false, false);
        if ($pessoa['convidado_id'] !== null) {
            return self::removerConvidado($eventoId, $userId, (int) $pessoa['convidado_id']);
        }

        return self::removerParticipante($eventoId, $userId, (int) $pessoa['usuario_id']);
    }

    /** @return array{ok: bool, erro: string} */
    public static function marcarSubstituicao(int $eventoId, int $userId, string $chave, string $ausenteChave): array
    {
        $pessoa = self::pessoaPelaChave($eventoId, $chave);
        if ($pessoa === null || empty($pessoa['suplente']) || !empty($pessoa['ausente'])) {
            return self::falha('Apenas um suplente pode substituir um jogador.');
        }
        $ausenteChave = trim($ausenteChave);
        if ($ausenteChave === '') {
            db()->prepare(
                'DELETE FROM torneio_substituicoes WHERE evento_id = :evento_id AND suplente_chave = :chave'
            )->execute([':evento_id' => $eventoId, ':chave' => $chave]);
            self::registrar($eventoId, $userId, 'participante', 'Removeu a substituição de ' . $pessoa['nome'] . '.');

            return self::ok();
        }
        if ($ausenteChave === $chave) {
            return self::falha('Um jogador não substitui a si mesmo.');
        }
        $ausente = self::pessoaPelaChave($eventoId, $ausenteChave);
        if ($ausente === null || empty($ausente['ausente'])) {
            return self::falha('Escolha um jogador ausente.');
        }
        $ocupada = db()->prepare(
            'SELECT suplente_chave FROM torneio_substituicoes
             WHERE evento_id = :evento_id AND ausente_chave = :ausente AND suplente_chave != :suplente'
        );
        $ocupada->execute([
            ':evento_id' => $eventoId,
            ':ausente' => $ausenteChave,
            ':suplente' => $chave,
        ]);
        $outro = $ocupada->fetchColumn();
        if ($outro !== false) {
            $substituto = self::pessoaPelaChave($eventoId, (string) $outro);

            return self::falha(
                $ausente['nome'] . ' já está sendo substituído por ' . ($substituto['nome'] ?? 'outro suplente') . '.'
            );
        }
        db()->prepare(
            'INSERT INTO torneio_substituicoes (evento_id, suplente_chave, ausente_chave)
             VALUES (:evento_id, :suplente, :ausente)
             ON CONFLICT(evento_id, suplente_chave) DO UPDATE SET ausente_chave = excluded.ausente_chave'
        )->execute([
            ':evento_id' => $eventoId,
            ':suplente' => $chave,
            ':ausente' => $ausenteChave,
        ]);
        self::registrar(
            $eventoId,
            $userId,
            'participante',
            'Marcou ' . $pessoa['nome'] . ' como substituto de ' . $ausente['nome'] . '.'
        );

        return self::ok();
    }

    /** @return array<string, string> */
    private static function substituicoes(int $eventoId): array
    {
        $stmt = db()->prepare(
            'SELECT suplente_chave, ausente_chave FROM torneio_substituicoes WHERE evento_id = :evento_id'
        );
        $stmt->execute([':evento_id' => $eventoId]);
        $mapa = [];
        foreach ($stmt->fetchAll() as $row) {
            $mapa[(string) $row['suplente_chave']] = (string) $row['ausente_chave'];
        }

        return $mapa;
    }

    private static function sincronizarSubstituicao(int $eventoId, string $chave, bool $suplente, bool $ausente): void
    {
        if (!$suplente) {
            db()->prepare(
                'DELETE FROM torneio_substituicoes WHERE evento_id = :evento_id AND suplente_chave = :chave'
            )->execute([':evento_id' => $eventoId, ':chave' => $chave]);
        }
        if (!$ausente) {
            db()->prepare(
                'DELETE FROM torneio_substituicoes WHERE evento_id = :evento_id AND ausente_chave = :chave'
            )->execute([':evento_id' => $eventoId, ':chave' => $chave]);
        }
    }

    /** @param array<string, mixed> $pessoa */
    private static function definirPresenca(int $eventoId, array $pessoa, bool $suplente, bool $ausente): void
    {
        if ($pessoa['convidado_id'] !== null) {
            db()->prepare(
                'UPDATE torneio_convidados
                 SET suplente = :suplente, ausente = :ausente
                 WHERE id = :id AND evento_id = :evento_id'
            )->execute([
                ':suplente' => $suplente ? 1 : 0,
                ':ausente' => $ausente ? 1 : 0,
                ':id' => (int) $pessoa['convidado_id'],
                ':evento_id' => $eventoId,
            ]);

            return;
        }
        db()->prepare(
            'UPDATE evento_participantes
             SET suplente = :suplente, ausente = :ausente
             WHERE evento_id = :evento_id AND participante_id = :id'
        )->execute([
            ':suplente' => $suplente ? 1 : 0,
            ':ausente' => $ausente ? 1 : 0,
            ':evento_id' => $eventoId,
            ':id' => (int) $pessoa['usuario_id'],
        ]);
    }

    private static function entraComoSuplente(int $eventoId): bool
    {
        $evento = Event::findById($eventoId);

        return $evento !== null && !Event::hasCapacity($evento);
    }

    private static function rotuloPresenca(bool $ausente, bool $suplente, string $normal): string
    {
        if ($ausente) {
            return 'Ausente';
        }
        if ($suplente) {
            return 'Suplente';
        }

        return $normal;
    }

    /** @param array<string, mixed> $pessoa */
    private static function retirarDeMesasSemResultado(int $eventoId, array $pessoa): void
    {
        $coluna = $pessoa['convidado_id'] !== null ? 'convidado_id' : 'participante_id';
        $id = $pessoa['convidado_id'] !== null ? (int) $pessoa['convidado_id'] : (int) $pessoa['usuario_id'];
        db()->prepare(
            "DELETE FROM torneio_mesa_lugares
             WHERE {$coluna} = :id
               AND mesa_id IN (
                    SELECT m.id
                    FROM torneio_mesas m
                    INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
                    WHERE r.evento_id = :evento_id AND m.partida_id IS NULL
               )"
        )->execute([':id' => $id, ':evento_id' => $eventoId]);
    }

    /** @return array<string, true> */
    private static function chavesAlocadas(int $eventoId): array
    {
        $stmt = db()->prepare(
            'SELECT l.participante_id, l.convidado_id
             FROM torneio_mesa_lugares l
             INNER JOIN torneio_mesas m ON m.id = l.mesa_id
             INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
             WHERE r.evento_id = :evento_id'
        );
        $stmt->execute([':evento_id' => $eventoId]);
        $chaves = [];
        foreach ($stmt->fetchAll() as $row) {
            if ($row['convidado_id'] !== null) {
                $chaves['c:' . (int) $row['convidado_id']] = true;
            } elseif ($row['participante_id'] !== null) {
                $chaves['u:' . (int) $row['participante_id']] = true;
            }
        }

        return $chaves;
    }

    /** @return array<string, true> */
    private static function chavesEmJogo(int $eventoId): array
    {
        $stmt = db()->prepare(
            'SELECT l.participante_id, l.convidado_id
             FROM torneio_mesa_lugares l
             INNER JOIN torneio_mesas m ON m.id = l.mesa_id
             INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
             WHERE r.evento_id = :evento_id
               AND m.partida_id IS NOT NULL
               AND m.status != \'finalizada\''
        );
        $stmt->execute([':evento_id' => $eventoId]);
        $chaves = [];
        foreach ($stmt->fetchAll() as $row) {
            if ($row['convidado_id'] !== null) {
                $chaves['c:' . (int) $row['convidado_id']] = true;
            } elseif ($row['participante_id'] !== null) {
                $chaves['u:' . (int) $row['participante_id']] = true;
            }
        }

        return $chaves;
    }

    /** @param array<string, mixed> $pessoa */
    private static function emMesaIniciada(int $eventoId, array $pessoa): bool
    {
        return isset(self::chavesEmJogo($eventoId)[$pessoa['chave']]);
    }

    /** @return list<array<string, mixed>> */
    public static function rodadas(int $eventoId): array
    {
        $stmt = db()->prepare(
            'SELECT id, numero, status, criada_em, iniciada_em, finalizada_em
             FROM torneio_rodadas
             WHERE evento_id = :evento_id
             ORDER BY numero ASC, id ASC'
        );
        $stmt->execute([':evento_id' => $eventoId]);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function rodadaCompleta(int $eventoId, int $rodadaId, string $modalidade): ?array
    {
        $stmt = db()->prepare(
            'SELECT * FROM torneio_rodadas WHERE id = :id AND evento_id = :evento_id'
        );
        $stmt->execute([':id' => $rodadaId, ':evento_id' => $eventoId]);
        $rodada = $stmt->fetch();
        if (!$rodada) {
            return null;
        }
        $regras = self::regras($eventoId, $modalidade);
        $rodada['mesas'] = self::mesas($rodadaId, $regras['jogadores_por_mesa']);
        $composicao = self::composicaoMesas($eventoId);
        foreach ($rodada['mesas'] as &$mesa) {
            $historico = self::historicoFiltrado($composicao, (int) $rodada['numero'], (int) $mesa['numero']);
            $pares = [];
            foreach ($historico as $id => $info) {
                $pares[$id] = $info['vezes'];
            }
            $mesa['repeticoes'] = self::repeticoes($mesa['lugares'], $pares);
            $mesa['encontros'] = self::encontrosDaMesa($mesa['lugares'], $historico);
        }
        unset($mesa);
        $rodada['pendentes'] = 0;
        foreach ($rodada['mesas'] as $mesa) {
            if ($mesa['status'] !== 'finalizada') {
                $rodada['pendentes']++;
            }
        }
        $alocados = [];
        foreach ($rodada['mesas'] as $mesa) {
            foreach ($mesa['lugares'] as $lugar) {
                if ($lugar['chave'] !== '') {
                    $alocados[$lugar['chave']] = true;
                }
            }
        }
        $rodada['sem_mesa'] = array_values(array_filter(
            self::participantes($eventoId),
            static fn (array $pessoa): bool => !isset($alocados[$pessoa['chave']])
                && empty($pessoa['suplente'])
                && empty($pessoa['ausente'])
        ));

        return $rodada;
    }

    /** @return array{ok: bool, erro: string, id: int} */
    public static function criarRodada(int $eventoId, int $userId): array
    {
        $maximo = db()->prepare('SELECT COALESCE(MAX(numero), 0) FROM torneio_rodadas WHERE evento_id = :evento_id');
        $maximo->execute([':evento_id' => $eventoId]);
        $numero = (int) $maximo->fetchColumn() + 1;

        db()->prepare(
            'INSERT INTO torneio_rodadas (evento_id, numero, status) VALUES (:evento_id, :numero, \'rascunho\')'
        )->execute([':evento_id' => $eventoId, ':numero' => $numero]);
        $id = (int) db()->lastInsertId();
        self::registrar($eventoId, $userId, 'rodada', 'Criou a rodada ' . $numero . '.');

        return self::ok() + ['id' => $id];
    }

    /** @return array{ok: bool, erro: string} */
    public static function iniciarRodada(int $eventoId, int $userId, int $rodadaId, bool $forcar): array
    {
        $rodada = self::rodadaDoTorneio($eventoId, $rodadaId);
        if ($rodada === null) {
            return self::falha('Rodada não encontrada.');
        }
        if ($rodada['status'] !== 'rascunho') {
            return self::falha('Esta rodada já foi iniciada.');
        }
        if (!$forcar && self::rodadaAnteriorPendente($eventoId, (int) $rodada['numero'])) {
            return self::falha('Ainda há mesas pendentes na rodada anterior. Confirme para iniciar mesmo assim.');
        }
        $mesas = db()->prepare('SELECT id, numero FROM torneio_mesas WHERE rodada_id = :id ORDER BY numero');
        $mesas->execute([':id' => $rodadaId]);
        $lista = $mesas->fetchAll();
        if ($lista === []) {
            return self::falha('Distribua as mesas antes de iniciar a rodada.');
        }
        $modalidade = self::modalidade($eventoId);
        $regras = self::regras($eventoId, $modalidade);
        foreach ($lista as $mesa) {
            $ocupados = self::contarLugares((int) $mesa['id']);
            if ($ocupados !== $regras['jogadores_por_mesa']) {
                return self::falha('A mesa ' . (int) $mesa['numero'] . ' ainda não está completa.');
            }
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE torneio_rodadas
                 SET status = \'em_andamento\', iniciada_em = :agora
                 WHERE id = :id'
            )->execute([':agora' => date('Y-m-d H:i:s'), ':id' => $rodadaId]);
            $pdo->prepare(
                'UPDATE torneio_mesas
                 SET status = \'em_andamento\'
                 WHERE rodada_id = :id AND status = \'aguardando\''
            )->execute([':id' => $rodadaId]);
            self::registrar($eventoId, $userId, 'rodada', 'Iniciou a rodada ' . (int) $rodada['numero'] . '.');
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function finalizarRodada(int $eventoId, int $userId, int $rodadaId): array
    {
        $rodada = self::rodadaDoTorneio($eventoId, $rodadaId);
        if ($rodada === null || $rodada['status'] !== 'em_andamento') {
            return self::falha('Só uma rodada em andamento pode ser finalizada.');
        }
        $contagem = db()->prepare(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status <> \'finalizada\' THEN 1 ELSE 0 END) AS pendentes
             FROM torneio_mesas
             WHERE rodada_id = :id'
        );
        $contagem->execute([':id' => $rodadaId]);
        $totais = $contagem->fetch() ?: ['total' => 0, 'pendentes' => 0];
        if ((int) $totais['total'] === 0) {
            return self::falha('Distribua as mesas antes de finalizar a rodada.');
        }
        if ((int) $totais['pendentes'] > 0) {
            return self::falha('Registre a pontuação de todas as mesas antes de finalizar a rodada.');
        }

        db()->prepare(
            'UPDATE torneio_rodadas
             SET status = \'finalizada\', finalizada_em = :agora
             WHERE id = :id'
        )->execute([':agora' => date('Y-m-d H:i:s'), ':id' => $rodadaId]);
        self::registrar($eventoId, $userId, 'rodada', 'Finalizou a rodada ' . (int) $rodada['numero'] . '.');

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function reabrirRodada(int $eventoId, int $userId, int $rodadaId, bool $confirmar): array
    {
        if (!$confirmar) {
            return self::falha('Confirme para reabrir a rodada.');
        }
        $rodada = self::rodadaDoTorneio($eventoId, $rodadaId);
        if ($rodada === null || $rodada['status'] !== 'finalizada') {
            return self::falha('Só uma rodada finalizada pode ser reaberta.');
        }
        db()->prepare(
            'UPDATE torneio_rodadas
             SET status = \'em_andamento\', finalizada_em = NULL
             WHERE id = :id'
        )->execute([':id' => $rodadaId]);
        self::registrar($eventoId, $userId, 'rodada', 'Reabriu a rodada ' . (int) $rodada['numero'] . '.');

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function excluirRodada(int $eventoId, int $userId, int $rodadaId): array
    {
        $rodada = self::rodadaDoTorneio($eventoId, $rodadaId);
        if ($rodada === null) {
            return self::falha('Rodada não encontrada.');
        }

        $partidas = db()->prepare(
            'SELECT partida_id FROM torneio_mesas WHERE rodada_id = :id AND partida_id IS NOT NULL'
        );
        $partidas->execute([':id' => $rodadaId]);
        $partidaIds = array_map('intval', $partidas->fetchAll(PDO::FETCH_COLUMN));

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $limpar = $pdo->prepare('DELETE FROM notificacoes WHERE chave = :validar OR chave = :partida');
            $apagarPartida = $pdo->prepare('DELETE FROM partidas WHERE id = :id');
            $pdo->prepare('DELETE FROM torneio_rodadas WHERE id = :id AND evento_id = :evento_id')->execute([
                ':id' => $rodadaId,
                ':evento_id' => $eventoId,
            ]);
            foreach ($partidaIds as $partidaId) {
                $limpar->execute([
                    ':validar' => 'validar-partida:' . $partidaId,
                    ':partida' => 'partida:' . $partidaId,
                ]);
                $apagarPartida->execute([':id' => $partidaId]);
            }
            self::renumerarRodadas($pdo, $eventoId);
            self::registrar(
                $eventoId,
                $userId,
                'rodada',
                'Excluiu a rodada ' . (int) $rodada['numero'] . '.'
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function criarMesa(int $eventoId, int $userId, int $rodadaId): array
    {
        $rodada = self::rodadaDoTorneio($eventoId, $rodadaId);
        if ($rodada === null || $rodada['status'] !== 'rascunho') {
            return self::falha('As mesas só podem ser alteradas antes de iniciar a rodada.');
        }
        $max = db()->prepare('SELECT COALESCE(MAX(numero), 0) FROM torneio_mesas WHERE rodada_id = :id');
        $max->execute([':id' => $rodadaId]);
        $numero = (int) $max->fetchColumn() + 1;
        $status = $rodada['status'] === 'em_andamento' ? 'em_andamento' : 'aguardando';
        db()->prepare(
            'INSERT INTO torneio_mesas (rodada_id, numero, status) VALUES (:rodada_id, :numero, :status)'
        )->execute([':rodada_id' => $rodadaId, ':numero' => $numero, ':status' => $status]);
        self::registrar(
            $eventoId,
            $userId,
            'mesa',
            'Criou a mesa ' . $numero . ' da rodada ' . (int) $rodada['numero'] . '.'
        );

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function removerMesa(int $eventoId, int $userId, int $mesaId): array
    {
        $mesa = self::mesaDoTorneio($eventoId, $mesaId);
        if ($mesa === null) {
            return self::falha('Mesa não encontrada.');
        }
        if ($mesa['rodada_status'] !== 'rascunho') {
            return self::falha('As mesas só podem ser alteradas antes de iniciar a rodada.');
        }
        if ($mesa['partida_id'] !== null) {
            return self::falha('Esta mesa já tem resultado e não pode ser removida.');
        }
        db()->prepare('DELETE FROM torneio_mesas WHERE id = :id')->execute([':id' => $mesaId]);
        self::registrar(
            $eventoId,
            $userId,
            'mesa',
            'Removeu a mesa ' . (int) $mesa['numero'] . ' da rodada ' . (int) $mesa['rodada_numero'] . '.'
        );

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function definirLugar(int $eventoId, int $userId, int $mesaId, string $assento, string $chave): array
    {
        $mesa = self::mesaDoTorneio($eventoId, $mesaId);
        if ($mesa === null) {
            return self::falha('Mesa não encontrada.');
        }
        if ($mesa['rodada_status'] !== 'rascunho' || $mesa['partida_id'] !== null) {
            return self::falha('A composição das mesas só pode mudar antes de iniciar a rodada.');
        }
        $regras = self::regras($eventoId, self::modalidade($eventoId));
        if (!in_array($assento, self::assentos($regras['jogadores_por_mesa']), true)) {
            return self::falha('Esta posição não existe nesta modalidade.');
        }
        $pessoa = self::pessoaPelaChave($eventoId, $chave);
        if ($pessoa === null) {
            return self::falha('Jogador não encontrado entre os participantes do torneio.');
        }
        if (!empty($pessoa['ausente'])) {
            return self::falha('Jogadores ausentes não entram nas mesas.');
        }
        if (!empty($pessoa['suplente'])) {
            return self::falha('Suplentes não entram nas mesas. Marque um jogador como ausente e remova a tag de suplente.');
        }
        if (self::jogadorNaRodada((int) $mesa['rodada_id'], $pessoa, 0)) {
            return self::falha($pessoa['nome'] . ' já está em outra mesa desta rodada.');
        }
        $ocupado = db()->prepare(
            'SELECT id FROM torneio_mesa_lugares WHERE mesa_id = :mesa_id AND assento = :assento'
        );
        $ocupado->execute([':mesa_id' => $mesaId, ':assento' => $assento]);
        if ($ocupado->fetch()) {
            return self::falha('Este lugar já está ocupado.');
        }

        db()->prepare(
            'INSERT INTO torneio_mesa_lugares (mesa_id, assento, participante_id, convidado_id)
             VALUES (:mesa_id, :assento, :participante_id, :convidado_id)'
        )->execute([
            ':mesa_id' => $mesaId,
            ':assento' => $assento,
            ':participante_id' => $pessoa['usuario_id'],
            ':convidado_id' => $pessoa['convidado_id'],
        ]);
        self::registrar(
            $eventoId,
            $userId,
            'mesa',
            'Colocou ' . $pessoa['nome'] . ' em ' . self::rotulosAssento()[$assento]
                . ' na mesa ' . (int) $mesa['numero'] . ' da rodada ' . (int) $mesa['rodada_numero'] . '.'
        );

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function removerLugar(int $eventoId, int $userId, int $lugarId): array
    {
        $lugar = self::lugarDoTorneio($eventoId, $lugarId);
        if ($lugar === null) {
            return self::falha('Lugar não encontrado.');
        }
        if (($lugar['rodada_status'] ?? '') !== 'rascunho' || $lugar['partida_id'] !== null) {
            return self::falha('A composição das mesas só pode mudar antes de iniciar a rodada.');
        }
        db()->prepare('DELETE FROM torneio_mesa_lugares WHERE id = :id')->execute([':id' => $lugarId]);
        self::registrar(
            $eventoId,
            $userId,
            'mesa',
            'Tirou ' . $lugar['nome'] . ' da mesa ' . (int) $lugar['mesa_numero']
                . ' da rodada ' . (int) $lugar['rodada_numero'] . '.'
        );

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function moverLugar(int $eventoId, int $userId, int $lugarId, int $mesaDestino, string $assento): array
    {
        $origem = self::lugarDoTorneio($eventoId, $lugarId);
        $destino = self::mesaDoTorneio($eventoId, $mesaDestino);
        if ($origem === null || $destino === null) {
            return self::falha('Não foi possível mover o jogador.');
        }
        if ((int) $origem['rodada_id'] !== (int) $destino['rodada_id']) {
            return self::falha('O jogador só pode mudar de mesa dentro da mesma rodada.');
        }
        if ($destino['rodada_status'] !== 'rascunho' || $origem['partida_id'] !== null || $destino['partida_id'] !== null) {
            return self::falha('A composição das mesas só pode mudar antes de iniciar a rodada.');
        }
        $regras = self::regras($eventoId, self::modalidade($eventoId));
        if (!in_array($assento, self::assentos($regras['jogadores_por_mesa']), true)) {
            return self::falha('Esta posição não existe nesta modalidade.');
        }

        $pdo = db();
        $alvo = $pdo->prepare(
            'SELECT id, participante_id, convidado_id FROM torneio_mesa_lugares
             WHERE mesa_id = :mesa_id AND assento = :assento'
        );
        $alvo->execute([':mesa_id' => $mesaDestino, ':assento' => $assento]);
        $ocupante = $alvo->fetch() ?: null;
        if ($ocupante && (int) $ocupante['id'] === $lugarId) {
            return self::ok();
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM torneio_mesa_lugares WHERE id = :id')->execute([':id' => $lugarId]);
            if ($ocupante) {
                $pdo->prepare('DELETE FROM torneio_mesa_lugares WHERE id = :id')
                    ->execute([':id' => (int) $ocupante['id']]);
            }
            $inserir = $pdo->prepare(
                'INSERT INTO torneio_mesa_lugares (mesa_id, assento, participante_id, convidado_id)
                 VALUES (:mesa_id, :assento, :participante_id, :convidado_id)'
            );
            $inserir->execute([
                ':mesa_id' => $mesaDestino,
                ':assento' => $assento,
                ':participante_id' => $origem['participante_id'],
                ':convidado_id' => $origem['convidado_id'],
            ]);
            if ($ocupante) {
                $inserir->execute([
                    ':mesa_id' => (int) $origem['mesa_id'],
                    ':assento' => (string) $origem['assento'],
                    ':participante_id' => $ocupante['participante_id'],
                    ':convidado_id' => $ocupante['convidado_id'],
                ]);
            }
            self::registrar(
                $eventoId,
                $userId,
                'mesa',
                'Moveu ' . $origem['nome'] . ' para ' . self::rotulosAssento()[$assento]
                    . ' na mesa ' . (int) $destino['numero'] . '.'
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function distribuir(
        int $eventoId,
        int $userId,
        int $rodadaId,
        string $modo = 'automatica',
        string $seed = '',
        bool $exigirSeed = false
    ): array {
        if ($modo !== 'ranking' && $exigirSeed && $seed === '') {
            return self::falha('Informe a seed ou embaralhe sem seed.');
        }
        $rodada = self::rodadaDoTorneio($eventoId, $rodadaId);
        if ($rodada === null || $rodada['status'] !== 'rascunho') {
            return self::falha('As mesas só podem ser distribuídas antes de iniciar a rodada.');
        }
        $comResultado = db()->prepare(
            'SELECT COUNT(*) FROM torneio_mesas WHERE rodada_id = :id AND partida_id IS NOT NULL'
        );
        $comResultado->execute([':id' => $rodadaId]);
        if ((int) $comResultado->fetchColumn() > 0) {
            return self::falha('Já há resultados nesta rodada. Ajuste as mesas manualmente.');
        }

        $modalidade = self::modalidade($eventoId);
        $regras = self::regras($eventoId, $modalidade);
        $porMesa = $regras['jogadores_por_mesa'];
        $pessoas = array_values(array_filter(
            self::participantes($eventoId),
            static fn (array $pessoa): bool => empty($pessoa['suplente']) && empty($pessoa['ausente'])
        ));
        $ordem = self::ordemEquilibrada($eventoId, $pessoas);
        $quantidadeMesas = intdiv(count($ordem), $porMesa);
        if ($quantidadeMesas < 1) {
            return self::falha('Não há jogadores suficientes para formar uma mesa.');
        }
        $porRanking = $modo === 'ranking';
        if ($porRanking) {
            $ativos = array_slice($ordem, 0, $quantidadeMesas * $porMesa);
            $mesas = array_chunk($ativos, $porMesa);
        } else {
            $mesas = self::embaralharMesas(
                $ordem,
                $quantidadeMesas,
                $porMesa,
                self::paresAnteriores($eventoId, $rodadaId),
                self::aleatorizador($seed)
            );
        }
        if (!self::desenhoValido($mesas)) {
            return self::falha('Não foi possível montar as mesas sem repetir um jogador.');
        }
        $assentos = self::assentos($porMesa);
        $ultimos = self::ultimosAssentos($eventoId, $rodadaId);

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM torneio_mesas WHERE rodada_id = :id')->execute([':id' => $rodadaId]);
            $criar = $pdo->prepare(
                'INSERT INTO torneio_mesas (rodada_id, numero, status) VALUES (:rodada_id, :numero, :status)'
            );
            $lugar = $pdo->prepare(
                'INSERT INTO torneio_mesa_lugares (mesa_id, assento, participante_id, convidado_id)
                 VALUES (:mesa_id, :assento, :participante_id, :convidado_id)'
            );
            $status = $rodada['status'] === 'em_andamento' ? 'em_andamento' : 'aguardando';
            foreach ($mesas as $indice => $grupo) {
                $criar->execute([
                    ':rodada_id' => $rodadaId,
                    ':numero' => $indice + 1,
                    ':status' => $status,
                ]);
                $mesaId = (int) $pdo->lastInsertId();
                $posicoes = $porRanking
                    ? array_combine($assentos, $grupo)
                    : self::escolherAssentos($grupo, $assentos, $ultimos);
                foreach ($posicoes as $assento => $pessoa) {
                    $lugar->execute([
                        ':mesa_id' => $mesaId,
                        ':assento' => $assento,
                        ':participante_id' => $pessoa['usuario_id'],
                        ':convidado_id' => $pessoa['convidado_id'],
                    ]);
                }
            }
            $deFora = count($ordem) - ($quantidadeMesas * $porMesa);
            $detalhe = $porRanking
                ? 'Distribuiu por ranking ' . $quantidadeMesas . ' mesas na rodada ' . (int) $rodada['numero']
                : 'Embaralhou ' . $quantidadeMesas . ' mesas na rodada ' . (int) $rodada['numero']
                    . ($seed === '' ? ' sem seed' : ' com a seed "' . $seed . '"');
            self::registrar(
                $eventoId,
                $userId,
                'mesa',
                $detalhe . ($deFora > 0 ? '. ' . $deFora . ' jogador(es) ficaram sem mesa.' : '.')
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return self::ok();
    }

    /** @return array{ok: bool, erro: string} */
    public static function marcarAguardando(int $eventoId, int $userId, int $mesaId): array
    {
        $mesa = self::mesaDoTorneio($eventoId, $mesaId);
        if ($mesa === null || $mesa['rodada_status'] !== 'em_andamento' || $mesa['status'] === 'finalizada') {
            return self::falha('Esta mesa não está em jogo.');
        }
        db()->prepare(
            'UPDATE torneio_mesas SET status = \'aguardando_resultado\' WHERE id = :id'
        )->execute([':id' => $mesaId]);

        return self::ok();
    }

    /**
     * @param array<string, int> $pontuacoes assento => pontos
     * @return array{ok: bool, erro: string, esperada: int, calculada: int}
     */
    public static function salvarResultado(
        int $eventoId,
        int $userId,
        int $mesaId,
        array $pontuacoes,
        int $palitos
    ): array {
        $mesa = self::mesaDoTorneio($eventoId, $mesaId);
        if ($mesa === null) {
            return self::falha('Mesa não encontrada.') + ['esperada' => 0, 'calculada' => 0];
        }
        if ($mesa['rodada_status'] !== 'em_andamento') {
            return self::falha('Inicie a rodada antes de registrar o resultado.') + ['esperada' => 0, 'calculada' => 0];
        }
        $regras = self::regras($eventoId, self::modalidade($eventoId));
        $assentos = self::assentos($regras['jogadores_por_mesa']);
        $lugares = self::lugaresDaMesa($mesaId);
        $porAssento = [];
        foreach ($lugares as $lugar) {
            $porAssento[$lugar['assento']] = $lugar;
        }
        $ordemPontos = [];
        $ordemLugares = [];
        foreach ($assentos as $assento) {
            if (!isset($porAssento[$assento])) {
                return self::falha('A mesa precisa estar completa para registrar o resultado.') + ['esperada' => 0, 'calculada' => 0];
            }
            if (!isset($pontuacoes[$assento]) || !is_int($pontuacoes[$assento])) {
                return self::falha('Informe a pontuação de todos os jogadores.') + ['esperada' => 0, 'calculada' => 0];
            }
            $ordemPontos[] = $pontuacoes[$assento];
            $ordemLugares[] = $porAssento[$assento];
        }

        $formato = $regras['jogadores_por_mesa'] === 3 ? '3_jogadores_leste' : '4_jogadores_leste';
        $conferencia = GameMatch::conferirMesa($formato, $ordemPontos, $regras['pontuacao_inicial'], $palitos);
        if ($conferencia['errors'] !== []) {
            return [
                'ok' => false,
                'erro' => $conferencia['errors'][0],
                'esperada' => $conferencia['esperada'],
                'calculada' => $conferencia['calculada'],
            ];
        }
        $colocacoes = $conferencia['colocacoes'];
        $competitivo = self::competitivo($regras, $ordemPontos, $colocacoes);
        $agora = date('Y-m-d H:i:s');
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $partidaId = $mesa['partida_id'] !== null ? (int) $mesa['partida_id'] : 0;
            $editando = $partidaId > 0;
            if ($editando) {
                $anterior = self::textoResultado($partidaId);
                $pdo->prepare(
                    'UPDATE partidas
                     SET formato = :formato,
                         pontuacao_inicial = :inicial,
                         palitos_riichi = :palitos,
                         status = \'encerrada\',
                         mesa = :mesa,
                         atualizada_em = :agora
                     WHERE id = :id'
                )->execute([
                    ':formato' => $formato,
                    ':inicial' => $regras['pontuacao_inicial'],
                    ':palitos' => $palitos,
                    ':mesa' => 'Mesa ' . (int) $mesa['numero'],
                    ':agora' => $agora,
                    ':id' => $partidaId,
                ]);
                $pdo->prepare('DELETE FROM partida_jogadores WHERE partida_id = :id')->execute([':id' => $partidaId]);
            } else {
                $pdo->prepare(
                    'INSERT INTO partidas
                        (modalidade, tipo, status, mesa, evento_id, registrado_por, formato, pontuacao_inicial, palitos_riichi, criada_em, atualizada_em)
                     VALUES
                        (\'riichi\', \'competitiva\', \'encerrada\', :mesa, :evento_id, :usuario, :formato, :inicial, :palitos, :agora, :agora)'
                )->execute([
                    ':mesa' => 'Mesa ' . (int) $mesa['numero'],
                    ':evento_id' => $eventoId,
                    ':usuario' => $userId,
                    ':formato' => $formato,
                    ':inicial' => $regras['pontuacao_inicial'],
                    ':palitos' => $palitos,
                    ':agora' => $agora,
                ]);
                $partidaId = (int) $pdo->lastInsertId();
                $pdo->prepare(
                    'INSERT INTO partidas_competitivas (partida_id, torneio_id, rodada)
                     VALUES (:partida_id, :torneio_id, :rodada)'
                )->execute([
                    ':partida_id' => $partidaId,
                    ':torneio_id' => $eventoId,
                    ':rodada' => (int) $mesa['rodada_numero'],
                ]);
            }

            $inserir = $pdo->prepare(
                'INSERT INTO partida_jogadores
                    (partida_id, participante_id, nome_convidado, convidado_id, colocacao, pontuacao, validacao, uma, oka, pontuacao_competitiva)
                 VALUES
                    (:partida_id, :participante_id, :nome_convidado, :convidado_id, :colocacao, :pontuacao, \'confirmada\', :uma, :oka, :competitiva)'
            );
            foreach ($ordemLugares as $indice => $lugar) {
                $conta = $competitivo[$indice];
                $inserir->execute([
                    ':partida_id' => $partidaId,
                    ':participante_id' => $lugar['participante_id'],
                    ':nome_convidado' => $lugar['participante_id'] === null ? $lugar['nome'] : null,
                    ':convidado_id' => $lugar['convidado_id'],
                    ':colocacao' => $colocacoes[$indice],
                    ':pontuacao' => $ordemPontos[$indice],
                    ':uma' => $conta['uma'],
                    ':oka' => $conta['oka'],
                    ':competitiva' => $conta['competitiva'],
                ]);
            }
            $pdo->prepare(
                'UPDATE torneio_mesas SET status = \'finalizada\', partida_id = :partida_id WHERE id = :id'
            )->execute([':partida_id' => $partidaId, ':id' => $mesaId]);

            $novo = self::textoResultado($partidaId);
            self::registrar(
                $eventoId,
                $userId,
                'resultado',
                ($editando ? 'Alterou' : 'Registrou') . ' o resultado da mesa ' . (int) $mesa['numero']
                    . ' da rodada ' . (int) $mesa['rodada_numero'] . '. '
                    . ($editando ? 'Antes: ' . $anterior . ' Agora: ' : '')
                    . $novo
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return self::ok() + ['esperada' => $conferencia['esperada'], 'calculada' => $conferencia['calculada']];
    }

    /** @return list<array<string, mixed>> */
    public static function classificacao(int $eventoId, ?int $rodadaId = null): array
    {
        $sql = 'SELECT
                pj.participante_id,
                pj.convidado_id,
                MAX(pj.nome_convidado) AS nome_convidado,
                COUNT(*) AS partidas,
                SUM(CASE WHEN pj.colocacao = 1 THEN 1 ELSE 0 END) AS primeiros,
                SUM(CASE WHEN pj.colocacao = 2 THEN 1 ELSE 0 END) AS segundos,
                SUM(CASE WHEN pj.colocacao = 3 THEN 1 ELSE 0 END) AS terceiros,
                SUM(CASE WHEN pj.colocacao = 4 THEN 1 ELSE 0 END) AS quartos,
                SUM(pj.pontuacao) AS bruta,
                SUM(COALESCE(pj.uma, 0)) AS uma,
                SUM(COALESCE(pj.oka, 0)) AS oka,
                SUM(COALESCE(pj.pontuacao_competitiva, 0)) AS competitiva
             FROM partida_jogadores pj
             INNER JOIN torneio_mesas m ON m.partida_id = pj.partida_id
             INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
             WHERE r.evento_id = :evento_id
               AND m.status = \'finalizada\'';
        $params = [':evento_id' => $eventoId];
        if ($rodadaId !== null) {
            $sql .= ' AND r.id = :rodada_id';
            $params[':rodada_id'] = $rodadaId;
        }
        $sql .= ' GROUP BY pj.participante_id, pj.convidado_id';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $agregado = [];
        foreach ($stmt->fetchAll() as $row) {
            $chave = $row['convidado_id'] !== null
                ? 'c:' . (int) $row['convidado_id']
                : 'u:' . (int) $row['participante_id'];
            $agregado[$chave] = $row;
        }

        $base = $rodadaId === null ? self::participantesSemPlacar($eventoId) : [];
        $presentes = [];
        foreach ($base as $pessoa) {
            $presentes[$pessoa['chave']] = true;
        }
        foreach ($agregado as $chave => $row) {
            if ($rodadaId !== null || !isset($presentes[$chave])) {
                $base[] = self::identidadeDoResultado($eventoId, $chave, $row);
            }
        }

        $linhas = [];
        foreach ($base as $pessoa) {
            $row = $agregado[$pessoa['chave']] ?? null;
            $linhas[] = $pessoa + [
                'partidas' => (int) ($row['partidas'] ?? 0),
                'primeiros' => (int) ($row['primeiros'] ?? 0),
                'segundos' => (int) ($row['segundos'] ?? 0),
                'terceiros' => (int) ($row['terceiros'] ?? 0),
                'quartos' => (int) ($row['quartos'] ?? 0),
                'bruta' => (int) ($row['bruta'] ?? 0),
                'uma' => (int) ($row['uma'] ?? 0),
                'oka' => (int) ($row['oka'] ?? 0),
                'competitiva' => (int) ($row['competitiva'] ?? 0),
            ];
        }
        usort($linhas, static function (array $a, array $b): int {
            if ($a['competitiva'] !== $b['competitiva']) {
                return $b['competitiva'] <=> $a['competitiva'];
            }
            if ($a['primeiros'] !== $b['primeiros']) {
                return $b['primeiros'] <=> $a['primeiros'];
            }

            return strcasecmp((string) $a['nome'], (string) $b['nome']);
        });
        $posicao = 0;
        $vistos = 0;
        $anterior = null;
        foreach ($linhas as &$linha) {
            $vistos++;
            if ($anterior === null || $linha['competitiva'] !== $anterior) {
                $posicao = $vistos;
                $anterior = $linha['competitiva'];
            }
            $linha['posicao'] = $posicao;
        }
        unset($linha);

        return $linhas;
    }

    /** @return list<array<string, mixed>> */
    public static function historicoJogador(int $eventoId, string $chave): array
    {
        $pessoa = self::pessoaPelaChave($eventoId, $chave);
        if ($pessoa === null) {
            return [];
        }
        $sql = 'SELECT r.numero AS rodada, m.numero AS mesa, l.assento,
                       pj.pontuacao, pj.colocacao, pj.uma, pj.oka, pj.pontuacao_competitiva
                FROM partida_jogadores pj
                INNER JOIN torneio_mesas m ON m.partida_id = pj.partida_id
                INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
                LEFT JOIN torneio_mesa_lugares l
                  ON l.mesa_id = m.id
                 AND (
                    (l.participante_id IS NOT NULL AND l.participante_id = pj.participante_id)
                    OR (l.convidado_id IS NOT NULL AND l.convidado_id = pj.convidado_id)
                 )
                WHERE r.evento_id = :evento_id
                  AND m.status = \'finalizada\'';
        $params = [':evento_id' => $eventoId];
        if ($pessoa['convidado_id'] !== null) {
            $sql .= ' AND pj.convidado_id = :convidado_id';
            $params[':convidado_id'] = $pessoa['convidado_id'];
        } else {
            $sql .= ' AND pj.participante_id = :participante_id';
            $params[':participante_id'] = $pessoa['usuario_id'];
        }
        $sql .= ' ORDER BY r.numero ASC, m.numero ASC';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $linhas = [];
        foreach ($stmt->fetchAll() as $row) {
            $row['assento_rotulo'] = self::rotulosAssento()[(string) ($row['assento'] ?? '')] ?? '—';
            $linhas[] = $row;
        }

        return $linhas;
    }

    /** @return list<array<string, mixed>> */
    public static function historico(int $eventoId): array
    {
        $stmt = db()->prepare(
            'SELECT h.acao, h.detalhe, h.criado_em, u.apelido AS username, u.nome
             FROM torneio_historico h
             LEFT JOIN usuarios u ON u.id = h.usuario_id
             WHERE h.evento_id = :evento_id
             ORDER BY h.id DESC
             LIMIT 120'
        );
        $stmt->execute([':evento_id' => $eventoId]);
        $linhas = [];
        foreach ($stmt->fetchAll() as $row) {
            $row['autor'] = userDisplayName([
                'username' => (string) ($row['username'] ?? ''),
                'name' => (string) ($row['nome'] ?? ''),
            ]);
            $linhas[] = $row;
        }

        return $linhas;
    }

    /** @return array<string, mixed> */
    public static function indicadores(int $eventoId, ?array $rodada): array
    {
        $contaInscritos = db()->prepare(
            'SELECT COUNT(*) FROM evento_participantes
             WHERE evento_id = :id AND status = \'aprovado\' AND ausente = 0'
        );
        $contaInscritos->execute([':id' => $eventoId]);
        $inscritos = (int) $contaInscritos->fetchColumn();
        $contaConvidados = db()->prepare(
            'SELECT COUNT(*) FROM torneio_convidados WHERE evento_id = :id AND ausente = 0'
        );
        $contaConvidados->execute([':id' => $eventoId]);
        $convidados = (int) $contaConvidados->fetchColumn();
        $rodadas = self::rodadas($eventoId);
        $realizadas = 0;
        $andamento = 0;
        foreach ($rodadas as $item) {
            if ($item['status'] === 'finalizada') {
                $realizadas++;
            } elseif ($item['status'] === 'em_andamento') {
                $andamento++;
            }
        }
        $finalizadas = 0;
        $pendentes = 0;
        if ($rodada !== null) {
            foreach ($rodada['mesas'] as $mesa) {
                if ($mesa['status'] === 'finalizada') {
                    $finalizadas++;
                } else {
                    $pendentes++;
                }
            }
        }
        $classificacao = self::classificacao($eventoId);
        $lider = null;
        foreach ($classificacao as $linha) {
            if ($linha['partidas'] > 0) {
                $lider = $linha;
                break;
            }
        }

        return [
            'inscritos' => $inscritos,
            'convidados' => $convidados,
            'total' => $inscritos + $convidados,
            'rodadas_realizadas' => $realizadas,
            'rodadas_andamento' => $andamento,
            'mesas_finalizadas' => $finalizadas,
            'mesas_pendentes' => $pendentes,
            'lider' => $lider,
        ];
    }

    /** @return array<string, mixed> */
    public static function resumo(int $eventoId, string $modalidade): array
    {
        $rodadas = self::rodadas($eventoId);
        $atual = null;
        foreach ($rodadas as $rodada) {
            if ($rodada['status'] !== 'finalizada') {
                $atual = $rodada;
            }
        }
        if ($atual === null && $rodadas !== []) {
            $atual = $rodadas[array_key_last($rodadas)];
        }
        $completa = $atual !== null
            ? self::rodadaCompleta($eventoId, (int) $atual['id'], $modalidade)
            : null;

        return [
            'regras' => self::regras($eventoId, $modalidade),
            'classificacao' => self::classificacao($eventoId),
            'rodada' => $completa,
            'placar' => self::placar($eventoId, $modalidade),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function placar(int $eventoId, string $modalidade): array
    {
        $rodadas = self::rodadas($eventoId);
        $lista = [];
        foreach ($rodadas as $rodada) {
            $completa = self::rodadaCompleta($eventoId, (int) $rodada['id'], $modalidade);
            if ($completa === null) {
                continue;
            }
            foreach ($completa['mesas'] as $mesa) {
                if ($mesa['status'] !== 'finalizada') {
                    continue;
                }
                $mesa['rodada_numero'] = (int) $rodada['numero'];
                $lista[] = $mesa;
            }
        }

        return $lista;
    }

    /**
     * @param list<int> $pontuacoes
     * @param list<int> $colocacoes
     * @param array<string, mixed> $regras
     * @return list<array{uma: int, oka: int, competitiva: int}>
     */
    public static function competitivo(array $regras, array $pontuacoes, array $colocacoes): array
    {
        $uma = $regras['uma'];
        $grupos = [];
        foreach ($colocacoes as $indice => $lugar) {
            $grupos[(int) $lugar][] = $indice;
        }
        $umaPorIndice = [];
        foreach ($grupos as $lugar => $indices) {
            $fatia = array_slice($uma, $lugar - 1, count($indices));
            $partes = self::dividir(array_sum($fatia), count($indices));
            foreach ($indices as $ordem => $indice) {
                $umaPorIndice[$indice] = $partes[$ordem];
            }
        }
        $primeiros = $grupos[1] ?? [];
        $okas = self::dividir((int) $regras['oka'], max(1, count($primeiros)));
        $saida = [];
        foreach ($pontuacoes as $indice => $pontos) {
            $oka = 0;
            if (($colocacoes[$indice] ?? 0) === 1) {
                $posicao = array_search($indice, $primeiros, true);
                $oka = $okas[$posicao] ?? 0;
            }
            $saida[] = [
                'uma' => $umaPorIndice[$indice] ?? 0,
                'oka' => $oka,
                'competitiva' => ($pontos - (int) $regras['pontuacao_inicial']) + ($umaPorIndice[$indice] ?? 0) + $oka,
            ];
        }

        return $saida;
    }

    /** @return list<int> */
    private static function dividir(int $total, int $partes): array
    {
        if ($partes < 1) {
            return [];
        }
        $base = intdiv($total, $partes);
        $resto = $total - ($base * $partes);
        if ($resto < 0) {
            $base--;
            $resto += $partes;
        }
        $valores = [];
        for ($i = 0; $i < $partes; $i++) {
            $valores[] = $base + ($i < $resto ? 1 : 0);
        }

        return $valores;
    }

    /** @return array{valores: list<int>, padrao: bool} */
    private static function lerUma(mixed $json, int $jogadores): array
    {
        $padrao = self::umaPadrao($jogadores);
        if (!is_string($json) || trim($json) === '') {
            return ['valores' => $padrao, 'padrao' => true];
        }
        $lista = json_decode($json, true);
        if (!is_array($lista) || count($lista) !== $jogadores) {
            return ['valores' => $padrao, 'padrao' => true];
        }
        $valores = [];
        foreach ($lista as $valor) {
            if (!is_int($valor) && !is_float($valor) && !ctype_digit((string) abs((int) $valor)) && !is_numeric($valor)) {
                return ['valores' => $padrao, 'padrao' => true];
            }
            $valores[] = (int) $valor;
        }

        return ['valores' => $valores, 'padrao' => false];
    }

    /** @return list<array<string, mixed>> */
    private static function participantesSemPlacar(int $eventoId, bool $incluirFora = false): array
    {
        $lista = [];
        $filtro = $incluirFora ? '' : ' AND ep.suplente = 0 AND ep.ausente = 0';
        $stmt = db()->prepare(
            'SELECT u.id AS usuario_id, u.apelido AS username, u.nome, p.apelido
             FROM evento_participantes ep
             INNER JOIN usuarios u ON u.id = ep.participante_id
             INNER JOIN participantes p ON p.usuario_id = u.id
             WHERE ep.evento_id = :evento_id
               AND ep.status = \'aprovado\'' . $filtro
        );
        $stmt->execute([':evento_id' => $eventoId]);
        foreach ($stmt->fetchAll() as $row) {
            $lista[] = [
                'chave' => 'u:' . (int) $row['usuario_id'],
                'origem' => 'inscrito',
                'nome' => userDisplayName([
                    'nickname' => (string) ($row['apelido'] ?? ''),
                    'username' => (string) ($row['username'] ?? ''),
                    'name' => (string) ($row['nome'] ?? ''),
                ]),
            ];
        }
        $filtroConvidado = $incluirFora ? '' : ' AND suplente = 0 AND ausente = 0';
        $convidados = db()->prepare(
            'SELECT id, nome, apelido FROM torneio_convidados
             WHERE evento_id = :evento_id' . $filtroConvidado
        );
        $convidados->execute([':evento_id' => $eventoId]);
        foreach ($convidados->fetchAll() as $row) {
            $apelido = trim((string) ($row['apelido'] ?? ''));
            $lista[] = [
                'chave' => 'c:' . (int) $row['id'],
                'origem' => 'convidado',
                'nome' => $apelido !== '' ? $apelido : (string) $row['nome'],
            ];
        }

        return $lista;
    }

    /** @param array<string, mixed> $row @return array{chave: string, origem: string, nome: string} */
    private static function identidadeDoResultado(int $eventoId, string $chave, array $row): array
    {
        foreach (self::participantesSemPlacar($eventoId, true) as $pessoa) {
            if ($pessoa['chave'] === $chave) {
                return $pessoa;
            }
        }

        return [
            'chave' => $chave,
            'origem' => str_starts_with($chave, 'c:') ? 'convidado' : 'inscrito',
            'nome' => trim((string) ($row['nome_convidado'] ?? 'Jogador')),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function mesas(int $rodadaId, int $jogadores): array
    {
        $stmt = db()->prepare(
            'SELECT m.*, p.palitos_riichi, p.pontuacao_inicial
             FROM torneio_mesas m
             LEFT JOIN partidas p ON p.id = m.partida_id
             WHERE m.rodada_id = :id
             ORDER BY m.numero ASC'
        );
        $stmt->execute([':id' => $rodadaId]);
        $mesas = [];
        foreach ($stmt->fetchAll() as $mesa) {
            $lugares = [];
            $gravados = [];
            foreach (self::lugaresDaMesa((int) $mesa['id']) as $lugar) {
                $gravados[$lugar['assento']] = $lugar;
            }
            $pontos = [];
            if ($mesa['partida_id'] !== null) {
                $pontosStmt = db()->prepare(
                    'SELECT participante_id, convidado_id, pontuacao, colocacao, uma, oka, pontuacao_competitiva
                     FROM partida_jogadores WHERE partida_id = :id'
                );
                $pontosStmt->execute([':id' => (int) $mesa['partida_id']]);
                foreach ($pontosStmt->fetchAll() as $ponto) {
                    $chave = $ponto['convidado_id'] !== null
                        ? 'c:' . (int) $ponto['convidado_id']
                        : 'u:' . (int) $ponto['participante_id'];
                    $pontos[$chave] = $ponto;
                }
            }
            foreach (self::assentos($jogadores) as $assento) {
                $lugar = $gravados[$assento] ?? [
                    'id' => null,
                    'assento' => $assento,
                    'chave' => '',
                    'nome' => '',
                    'origem' => '',
                    'participante_id' => null,
                    'convidado_id' => null,
                ];
                $ponto = $lugar['chave'] !== '' ? ($pontos[$lugar['chave']] ?? null) : null;
                $lugar['pontuacao'] = $ponto['pontuacao'] ?? null;
                $lugar['colocacao'] = $ponto['colocacao'] ?? null;
                $lugar['competitiva'] = $ponto['pontuacao_competitiva'] ?? null;
                $lugares[] = $lugar;
            }
            $mesa['lugares'] = $lugares;
            $mesa['palitos_riichi'] = $mesa['palitos_riichi'] === null ? 0 : (int) $mesa['palitos_riichi'];
            $mesas[] = $mesa;
        }

        return $mesas;
    }

    /** @return list<array<string, mixed>> */
    private static function lugaresDaMesa(int $mesaId): array
    {
        $stmt = db()->prepare(
            'SELECT l.id, l.mesa_id, l.assento, l.participante_id, l.convidado_id,
                    u.apelido AS username, u.nome, p.apelido, c.nome AS convidado_nome, c.apelido AS convidado_apelido
             FROM torneio_mesa_lugares l
             LEFT JOIN usuarios u ON u.id = l.participante_id
             LEFT JOIN participantes p ON p.usuario_id = l.participante_id
             LEFT JOIN torneio_convidados c ON c.id = l.convidado_id
             WHERE l.mesa_id = :mesa_id'
        );
        $stmt->execute([':mesa_id' => $mesaId]);
        $lista = [];
        foreach ($stmt->fetchAll() as $row) {
            if ($row['convidado_id'] !== null) {
                $apelido = trim((string) ($row['convidado_apelido'] ?? ''));
                $nome = $apelido !== '' ? $apelido : (string) $row['convidado_nome'];
                $origem = 'convidado';
                $chave = 'c:' . (int) $row['convidado_id'];
            } else {
                $nome = userDisplayName([
                    'nickname' => (string) ($row['apelido'] ?? ''),
                    'username' => (string) ($row['username'] ?? ''),
                    'name' => (string) ($row['nome'] ?? ''),
                ]);
                $origem = 'inscrito';
                $chave = 'u:' . (int) $row['participante_id'];
            }
            $lista[] = [
                'id' => (int) $row['id'],
                'mesa_id' => (int) $row['mesa_id'],
                'assento' => (string) $row['assento'],
                'participante_id' => $row['participante_id'] !== null ? (int) $row['participante_id'] : null,
                'convidado_id' => $row['convidado_id'] !== null ? (int) $row['convidado_id'] : null,
                'nome' => $nome,
                'origem' => $origem,
                'chave' => $chave,
            ];
        }

        return $lista;
    }

    /** @param list<array<string, mixed>> $pessoas @return list<array<string, mixed>> */
    private static function ordemEquilibrada(int $eventoId, array $pessoas): array
    {
        $posicao = [];
        foreach (self::classificacao($eventoId) as $linha) {
            $posicao[$linha['chave']] = $linha['partidas'] > 0 ? (int) $linha['posicao'] : 1000;
        }
        usort($pessoas, static function (array $a, array $b) use ($posicao): int {
            $pa = $posicao[$a['chave']] ?? 1000;
            $pb = $posicao[$b['chave']] ?? 1000;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return strcasecmp((string) $a['nome'], (string) $b['nome']);
        });

        return $pessoas;
    }

    private static function aleatorizador(string $seed): \Random\Randomizer
    {
        if ($seed === '') {
            return new \Random\Randomizer();
        }
        $numero = unpack('N', hash('crc32b', $seed, true))[1];

        return new \Random\Randomizer(new \Random\Engine\Mt19937($numero));
    }

    /**
     * @param list<array<string, mixed>> $pessoas
     * @param array<string, int> $pares
     * @return list<list<array<string, mixed>>>
     */
    private static function embaralharMesas(
        array $pessoas,
        int $quantidadeMesas,
        int $porMesa,
        array $pares,
        \Random\Randomizer $aleatorio
    ): array {
        $lugares = $quantidadeMesas * $porMesa;
        $tentativas = $pares === [] ? 1 : 48;
        $melhor = [];
        $melhorCusto = PHP_INT_MAX;
        for ($tentativa = 0; $tentativa < $tentativas; $tentativa++) {
            $mesas = array_chunk(array_slice($aleatorio->shuffleArray($pessoas), 0, $lugares), $porMesa);
            if ($pares !== []) {
                self::reduzirRepeticoes($mesas, $pares);
            }
            if (!self::desenhoValido($mesas)) {
                continue;
            }
            $custo = 0;
            foreach ($mesas as $mesa) {
                $custo += self::custo($mesa, $pares);
            }
            if ($custo < $melhorCusto) {
                $melhor = $mesas;
                $melhorCusto = $custo;
                if ($custo === 0) {
                    break;
                }
            }
        }

        return $melhor;
    }

    /** @param list<array<string, mixed>> $lugares @param array<string, int> $pares */
    private static function repeticoes(array $lugares, array $pares): int
    {
        $presentes = [];
        foreach ($lugares as $lugar) {
            if (($lugar['chave'] ?? '') !== '') {
                $presentes[] = ['chave' => $lugar['chave']];
            }
        }

        return self::custo($presentes, $pares);
    }

    /** @return array<string, int> */
    private static function paresAnteriores(int $eventoId, int $rodadaId): array
    {
        $stmt = db()->prepare('SELECT numero FROM torneio_rodadas WHERE id = :id');
        $stmt->execute([':id' => $rodadaId]);
        $numero = (int) $stmt->fetchColumn();
        $pares = [];
        foreach (self::historicoFiltrado(self::composicaoMesas($eventoId), $numero, 1) as $id => $info) {
            $pares[$id] = $info['vezes'];
        }

        return $pares;
    }

    /** @return list<array{rodada: int, mesa: int, chaves: list<string>}> */
    private static function composicaoMesas(int $eventoId): array
    {
        $stmt = db()->prepare(
            'SELECT l.mesa_id, l.participante_id, l.convidado_id, r.numero AS rodada, m.numero AS mesa
             FROM torneio_mesa_lugares l
             INNER JOIN torneio_mesas m ON m.id = l.mesa_id
             INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
             WHERE r.evento_id = :evento_id
             ORDER BY r.numero ASC, m.numero ASC, l.id ASC'
        );
        $stmt->execute([':evento_id' => $eventoId]);
        $porMesa = [];
        foreach ($stmt->fetchAll() as $row) {
            $mesaId = (int) $row['mesa_id'];
            $chave = $row['convidado_id'] !== null ? 'c:' . (int) $row['convidado_id'] : 'u:' . (int) $row['participante_id'];
            $porMesa[$mesaId]['rodada'] = (int) $row['rodada'];
            $porMesa[$mesaId]['mesa'] = (int) $row['mesa'];
            $porMesa[$mesaId]['chaves'][] = $chave;
        }

        return array_values($porMesa);
    }

    /**
     * @param list<array{rodada: int, mesa: int, chaves: list<string>}> $composicao
     * @return array<string, array{vezes: int, ocorrencias: list<array{rodada: int, mesa: int}>}>
     */
    private static function historicoFiltrado(array $composicao, int $rodadaNumero, int $mesaNumero): array
    {
        $pares = [];
        foreach ($composicao as $mesa) {
            $anterior = $mesa['rodada'] < $rodadaNumero
                || ($mesa['rodada'] === $rodadaNumero && $mesa['mesa'] < $mesaNumero);
            if (!$anterior) {
                continue;
            }
            $chaves = array_values(array_unique($mesa['chaves']));
            $total = count($chaves);
            for ($i = 0; $i < $total; $i++) {
                for ($j = $i + 1; $j < $total; $j++) {
                    $par = [$chaves[$i], $chaves[$j]];
                    sort($par);
                    $id = $par[0] . '|' . $par[1];
                    if (!isset($pares[$id])) {
                        $pares[$id] = ['vezes' => 0, 'ocorrencias' => []];
                    }
                    $pares[$id]['vezes']++;
                    $pares[$id]['ocorrencias'][] = [
                        'rodada' => $mesa['rodada'],
                        'mesa' => $mesa['mesa'],
                    ];
                }
            }
        }

        return $pares;
    }

    /**
     * @param list<array<string, mixed>> $lugares
     * @param array<string, array{vezes: int, ocorrencias: list<array{rodada: int, mesa: int}>}> $historico
     * @return list<array{a: string, b: string, vezes: int, ocorrencias: list<array{rodada: int, mesa: int}>}>
     */
    private static function encontrosDaMesa(array $lugares, array $historico): array
    {
        $nomes = [];
        $chaves = [];
        foreach ($lugares as $lugar) {
            $chave = (string) ($lugar['chave'] ?? '');
            if ($chave === '' || isset($nomes[$chave])) {
                continue;
            }
            $nomes[$chave] = (string) ($lugar['nome'] ?? '');
            $chaves[] = $chave;
        }
        $lista = [];
        $total = count($chaves);
        for ($i = 0; $i < $total; $i++) {
            for ($j = $i + 1; $j < $total; $j++) {
                $par = [$chaves[$i], $chaves[$j]];
                sort($par);
                $info = $historico[$par[0] . '|' . $par[1]] ?? null;
                if ($info === null || $info['vezes'] < 1) {
                    continue;
                }
                $lista[] = [
                    'a' => $nomes[$par[0]] !== '' ? $nomes[$par[0]] : $par[0],
                    'b' => $nomes[$par[1]] !== '' ? $nomes[$par[1]] : $par[1],
                    'vezes' => $info['vezes'],
                    'ocorrencias' => $info['ocorrencias'],
                ];
            }
        }
        usort($lista, static function (array $um, array $outro): int {
            if ($um['vezes'] !== $outro['vezes']) {
                return $outro['vezes'] <=> $um['vezes'];
            }

            return strcasecmp($um['a'] . $um['b'], $outro['a'] . $outro['b']);
        });

        return $lista;
    }

    /**
     * @param list<list<array<string, mixed>>> $mesas
     * @param array<string, int> $pares
     */
    private static function reduzirRepeticoes(array &$mesas, array $pares): void
    {
        $total = count($mesas);
        for ($volta = 0; $volta < 12; $volta++) {
            $melhorou = false;
            for ($a = 0; $a < $total && !$melhorou; $a++) {
                for ($b = $a + 1; $b < $total && !$melhorou; $b++) {
                    foreach (array_keys($mesas[$a]) as $ia) {
                        if ($melhorou) {
                            break;
                        }
                        foreach (array_keys($mesas[$b]) as $ib) {
                            $antes = self::custo($mesas[$a], $pares) + self::custo($mesas[$b], $pares);
                            $novaA = $mesas[$a];
                            $novaB = $mesas[$b];
                            $pa = $novaA[$ia];
                            $pb = $novaB[$ib];
                            if (($pa['chave'] ?? '') === ($pb['chave'] ?? '')) {
                                continue;
                            }
                            $novaA[$ia] = $pb;
                            $novaB[$ib] = $pa;
                            $depois = self::custo($novaA, $pares) + self::custo($novaB, $pares);
                            if ($depois < $antes) {
                                $mesas[$a] = $novaA;
                                $mesas[$b] = $novaB;
                                $melhorou = true;
                                break;
                            }
                        }
                    }
                }
            }
            if (!$melhorou) {
                return;
            }
        }
    }

    /** @param list<list<array<string, mixed>>> $mesas */
    private static function desenhoValido(array $mesas): bool
    {
        $vistos = [];
        foreach ($mesas as $mesa) {
            foreach ($mesa as $pessoa) {
                $chave = (string) ($pessoa['chave'] ?? '');
                if ($chave === '' || isset($vistos[$chave])) {
                    return false;
                }
                $vistos[$chave] = true;
            }
        }

        return $mesas !== [];
    }

    /** @param list<array<string, mixed>> $mesa @param array<string, int> $pares */
    private static function custo(array $mesa, array $pares): int
    {
        $custo = 0;
        $total = count($mesa);
        for ($i = 0; $i < $total; $i++) {
            for ($j = $i + 1; $j < $total; $j++) {
                $par = [$mesa[$i]['chave'], $mesa[$j]['chave']];
                sort($par);
                $custo += $pares[$par[0] . '|' . $par[1]] ?? 0;
            }
        }

        return $custo;
    }

    /** @return array<string, string> */
    private static function ultimosAssentos(int $eventoId, int $rodadaId): array
    {
        $stmt = db()->prepare(
            'SELECT l.assento, l.participante_id, l.convidado_id, r.numero, m.numero AS mesa
             FROM torneio_mesa_lugares l
             INNER JOIN torneio_mesas m ON m.id = l.mesa_id
             INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
             WHERE r.evento_id = :evento_id AND r.id <> :rodada_id
             ORDER BY r.numero ASC, m.numero ASC'
        );
        $stmt->execute([':evento_id' => $eventoId, ':rodada_id' => $rodadaId]);
        $ultimos = [];
        foreach ($stmt->fetchAll() as $row) {
            $chave = $row['convidado_id'] !== null ? 'c:' . (int) $row['convidado_id'] : 'u:' . (int) $row['participante_id'];
            $ultimos[$chave] = (string) $row['assento'];
        }

        return $ultimos;
    }

    /**
     * @param list<array<string, mixed>> $grupo
     * @param list<string> $assentos
     * @param array<string, string> $ultimos
     * @return array<string, array<string, mixed>>
     */
    private static function escolherAssentos(array $grupo, array $assentos, array $ultimos): array
    {
        $livres = $assentos;
        $escolhidos = [];
        $restantes = $grupo;
        usort($restantes, static function (array $a, array $b) use ($ultimos): int {
            return isset($ultimos[$b['chave']]) <=> isset($ultimos[$a['chave']]);
        });
        foreach ($restantes as $pessoa) {
            $evitar = $ultimos[$pessoa['chave']] ?? '';
            $escolha = $livres[0];
            foreach ($livres as $assento) {
                if ($assento !== $evitar) {
                    $escolha = $assento;
                    break;
                }
            }
            $escolhidos[$escolha] = $pessoa;
            $livres = array_values(array_filter(
                $livres,
                static fn (string $assento): bool => $assento !== $escolha
            ));
        }

        return $escolhidos;
    }

    /** @return array<string, mixed>|null */
    private static function pessoaPelaChave(int $eventoId, string $chave): ?array
    {
        foreach (self::participantes($eventoId) as $pessoa) {
            if ($pessoa['chave'] === $chave) {
                return $pessoa;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $pessoa */
    private static function jogadorNaRodada(int $rodadaId, array $pessoa, int $excetoMesa): bool
    {
        $sql = 'SELECT l.id
                FROM torneio_mesa_lugares l
                INNER JOIN torneio_mesas m ON m.id = l.mesa_id
                WHERE m.rodada_id = :rodada_id AND m.id <> :mesa_id AND ';
        $params = [':rodada_id' => $rodadaId, ':mesa_id' => $excetoMesa];
        if ($pessoa['convidado_id'] !== null) {
            $sql .= 'l.convidado_id = :id';
            $params[':id'] = $pessoa['convidado_id'];
        } else {
            $sql .= 'l.participante_id = :id';
            $params[':id'] = $pessoa['usuario_id'];
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($params);

        return (bool) $stmt->fetch();
    }

    private static function contarLugares(int $mesaId): int
    {
        $stmt = db()->prepare('SELECT COUNT(*) FROM torneio_mesa_lugares WHERE mesa_id = :id');
        $stmt->execute([':id' => $mesaId]);

        return (int) $stmt->fetchColumn();
    }

    private static function renumerarRodadas(PDO $pdo, int $eventoId): void
    {
        $stmt = $pdo->prepare(
            'SELECT id, numero
             FROM torneio_rodadas
             WHERE evento_id = :evento_id
             ORDER BY numero ASC, id ASC'
        );
        $stmt->execute([':evento_id' => $eventoId]);
        $atualizar = $pdo->prepare('UPDATE torneio_rodadas SET numero = :numero WHERE id = :id');
        $partidas = $pdo->prepare(
            'UPDATE partidas_competitivas
             SET rodada = :numero
             WHERE partida_id IN (
                 SELECT partida_id
                 FROM torneio_mesas
                 WHERE rodada_id = :rodada_id AND partida_id IS NOT NULL
             )'
        );
        $posicao = 1;
        foreach ($stmt->fetchAll() as $item) {
            if ((int) $item['numero'] !== $posicao) {
                $atualizar->execute([':numero' => $posicao, ':id' => (int) $item['id']]);
                $partidas->execute([':numero' => $posicao, ':rodada_id' => (int) $item['id']]);
            }
            $posicao++;
        }
    }

    private static function rodadaAnteriorPendente(int $eventoId, int $numero): bool
    {
        $stmt = db()->prepare(
            'SELECT r.id
             FROM torneio_rodadas r
             WHERE r.evento_id = :evento_id
               AND r.numero < :numero
               AND EXISTS (
                   SELECT 1 FROM torneio_mesas m
                   WHERE m.rodada_id = r.id AND m.status <> \'finalizada\'
               )'
        );
        $stmt->execute([':evento_id' => $eventoId, ':numero' => $numero]);

        return (bool) $stmt->fetch();
    }

    private static function recalcularResultados(int $eventoId): int
    {
        $regras = self::regras($eventoId, self::modalidade($eventoId));
        $stmt = db()->prepare(
            'SELECT pj.id, pj.partida_id, pj.pontuacao
             FROM partida_jogadores pj
             INNER JOIN partidas_competitivas pc ON pc.partida_id = pj.partida_id
             WHERE pc.torneio_id = :evento_id
             ORDER BY pj.partida_id ASC, pj.id ASC'
        );
        $stmt->execute([':evento_id' => $eventoId]);
        $porPartida = [];
        foreach ($stmt->fetchAll() as $row) {
            $porPartida[(int) $row['partida_id']][] = $row;
        }
        if ($porPartida === []) {
            return 0;
        }

        $atualizar = db()->prepare(
            'UPDATE partida_jogadores
             SET colocacao = :colocacao,
                 uma = :uma,
                 oka = :oka,
                 pontuacao_competitiva = :competitiva
             WHERE id = :id'
        );
        foreach ($porPartida as $linhas) {
            $pontos = [];
            foreach ($linhas as $linha) {
                $pontos[] = (int) $linha['pontuacao'];
            }
            $colocacoes = GameMatch::colocacoes($pontos);
            $contas = self::competitivo($regras, $pontos, $colocacoes);
            foreach ($linhas as $indice => $linha) {
                $atualizar->execute([
                    ':colocacao' => $colocacoes[$indice],
                    ':uma' => $contas[$indice]['uma'],
                    ':oka' => $contas[$indice]['oka'],
                    ':competitiva' => $contas[$indice]['competitiva'],
                    ':id' => (int) $linha['id'],
                ]);
            }
        }

        db()->prepare(
            'UPDATE partidas
             SET pontuacao_inicial = :inicial
             WHERE id IN (
                 SELECT partida_id FROM partidas_competitivas WHERE torneio_id = :evento_id
             )'
        )->execute([
            ':inicial' => $regras['pontuacao_inicial'],
            ':evento_id' => $eventoId,
        ]);

        return count($porPartida);
    }

    private static function temResultado(int $eventoId): bool
    {
        $stmt = db()->prepare(
            'SELECT 1
             FROM torneio_mesas m
             INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
             WHERE r.evento_id = :evento_id AND m.partida_id IS NOT NULL
             LIMIT 1'
        );
        $stmt->execute([':evento_id' => $eventoId]);

        return (bool) $stmt->fetch();
    }

    private static function modalidade(int $eventoId): string
    {
        $stmt = db()->prepare('SELECT modalidade FROM eventos WHERE id = :id');
        $stmt->execute([':id' => $eventoId]);

        return (string) ($stmt->fetchColumn() ?: 'livre');
    }

    /** @return array<string, mixed>|null */
    private static function rodadaDoTorneio(int $eventoId, int $rodadaId): ?array
    {
        $stmt = db()->prepare('SELECT * FROM torneio_rodadas WHERE id = :id AND evento_id = :evento_id');
        $stmt->execute([':id' => $rodadaId, ':evento_id' => $eventoId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return array<string, mixed>|null */
    private static function mesaDoTorneio(int $eventoId, int $mesaId): ?array
    {
        $stmt = db()->prepare(
            'SELECT m.*, r.numero AS rodada_numero, r.status AS rodada_status, r.evento_id
             FROM torneio_mesas m
             INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
             WHERE m.id = :id AND r.evento_id = :evento_id'
        );
        $stmt->execute([':id' => $mesaId, ':evento_id' => $eventoId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return array<string, mixed>|null */
    private static function lugarDoTorneio(int $eventoId, int $lugarId): ?array
    {
        $stmt = db()->prepare(
            'SELECT l.*, m.numero AS mesa_numero, m.partida_id, m.rodada_id,
                    r.numero AS rodada_numero, r.status AS rodada_status, r.evento_id
             FROM torneio_mesa_lugares l
             INNER JOIN torneio_mesas m ON m.id = l.mesa_id
             INNER JOIN torneio_rodadas r ON r.id = m.rodada_id
             WHERE l.id = :id AND r.evento_id = :evento_id'
        );
        $stmt->execute([':id' => $lugarId, ':evento_id' => $eventoId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        if ($row['convidado_id'] !== null) {
            $nome = db()->prepare('SELECT nome, apelido FROM torneio_convidados WHERE id = :id');
            $nome->execute([':id' => (int) $row['convidado_id']]);
            $convidado = $nome->fetch() ?: ['nome' => 'Convidado', 'apelido' => ''];
            $apelido = trim((string) ($convidado['apelido'] ?? ''));
            $row['nome'] = $apelido !== '' ? $apelido : (string) $convidado['nome'];
        } else {
            $nome = db()->prepare(
                'SELECT u.apelido AS username, u.nome, p.apelido
                 FROM usuarios u
                 LEFT JOIN participantes p ON p.usuario_id = u.id
                 WHERE u.id = :id'
            );
            $nome->execute([':id' => (int) $row['participante_id']]);
            $usuario = $nome->fetch() ?: [];
            $row['nome'] = userDisplayName([
                'nickname' => (string) ($usuario['apelido'] ?? ''),
                'username' => (string) ($usuario['username'] ?? ''),
                'name' => (string) ($usuario['nome'] ?? ''),
            ]);
        }

        return $row;
    }

    /** @return array{nome: string}|null */
    private static function convidadoDoTorneio(int $eventoId, int $convidadoId): ?array
    {
        $stmt = db()->prepare('SELECT nome FROM torneio_convidados WHERE id = :id AND evento_id = :evento_id');
        $stmt->execute([':id' => $convidadoId, ':evento_id' => $eventoId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    private static function textoResultado(int $partidaId): string
    {
        $stmt = db()->prepare(
            'SELECT COALESCE(pj.nome_convidado, u.apelido, u.nome) AS nome, pj.pontuacao, pj.colocacao
             FROM partida_jogadores pj
             LEFT JOIN usuarios u ON u.id = pj.participante_id
             WHERE pj.partida_id = :id
             ORDER BY pj.colocacao, pj.id'
        );
        $stmt->execute([':id' => $partidaId]);
        $partes = [];
        foreach ($stmt->fetchAll() as $row) {
            $nome = trim((string) ($row['nome'] ?? 'Jogador'));
            $partes[] = $row['colocacao'] . 'º ' . $nome . ' ' . formatarPontuacao((int) $row['pontuacao']);
        }

        return implode('; ', $partes);
    }

    private static function registrar(int $eventoId, int $userId, string $acao, string $detalhe): void
    {
        db()->prepare(
            'INSERT INTO torneio_historico (evento_id, usuario_id, acao, detalhe)
             VALUES (:evento_id, :usuario_id, :acao, :detalhe)'
        )->execute([
            ':evento_id' => $eventoId,
            ':usuario_id' => $userId,
            ':acao' => $acao,
            ':detalhe' => $detalhe,
        ]);
    }

    /** @return array{ok: true, erro: string} */
    private static function ok(): array
    {
        return ['ok' => true, 'erro' => ''];
    }

    /** @return array{ok: false, erro: string} */
    private static function falha(string $erro): array
    {
        return ['ok' => false, 'erro' => $erro];
    }
}
