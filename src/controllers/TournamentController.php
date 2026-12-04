<?php

declare(strict_types=1);

final class TournamentController extends Controller
{
    public function manage(string $id): void
    {
        [$user, $evento] = $this->abrir($id);
        $eventoId = (int) $evento['id'];
        $modalidade = (string) ($evento['modalidade'] ?? 'livre');
        $secao = (string) ($_GET['secao'] ?? 'dashboard');
        if (!in_array($secao, ['dashboard', 'participantes', 'rodadas', 'classificacao', 'regras'], true)) {
            $secao = 'dashboard';
        }
        $rodadaId = (int) ($_GET['rodada'] ?? 0);
        $rodadas = TournamentOps::rodadas($eventoId);
        if ($secao === 'dashboard') {
            $rodadaId = $this->rodadaDoDashboard($rodadas);
        } elseif ($rodadaId <= 0) {
            $emAndamento = null;
            $rascunho = null;
            foreach ($rodadas as $item) {
                if ($emAndamento === null && $item['status'] === 'em_andamento') {
                    $emAndamento = (int) $item['id'];
                }
                if ($rascunho === null && $item['status'] === 'rascunho') {
                    $rascunho = (int) $item['id'];
                }
            }
            if ($emAndamento !== null) {
                $rodadaId = $emAndamento;
            } elseif ($rascunho !== null) {
                $rodadaId = $rascunho;
            } elseif ($rodadas !== []) {
                $rodadaId = (int) $rodadas[array_key_last($rodadas)]['id'];
            }
        }
        $rodada = $rodadaId > 0 ? TournamentOps::rodadaCompleta($eventoId, $rodadaId, $modalidade) : null;
        $mesaId = (int) ($_GET['mesa'] ?? 0);
        $mesa = null;
        if ($rodada !== null && $mesaId > 0) {
            foreach ($rodada['mesas'] as $item) {
                if ((int) $item['id'] === $mesaId) {
                    $mesa = $item;
                    break;
                }
            }
        }
        $jogador = trim((string) ($_GET['jogador'] ?? ''));
        $rodadaFiltro = (int) ($_GET['rodada_classificacao'] ?? 0);

        $this->view('tournaments/manage', [
            'title' => 'Gerenciar ' . (string) $evento['titulo'],
            'user' => $user,
            'currentPath' => '/torneios',
            'evento' => $evento,
            'secao' => $secao,
            'regras' => TournamentOps::regras($eventoId, $modalidade),
            'participantes' => TournamentOps::participantes($eventoId),
            'indicadores' => TournamentOps::indicadores($eventoId, $rodada),
            'rodadas' => $rodadas,
            'rodada' => $rodada,
            'mesa' => $mesa,
            'pontuacaoInformada' => $this->lerPontuacaoInformada($eventoId, $mesaId),
            'classificacao' => TournamentOps::classificacao(
                $eventoId,
                $rodadaFiltro > 0 ? $rodadaFiltro : null
            ),
            'rodadaFiltro' => $rodadaFiltro,
            'historicoJogador' => $jogador !== '' ? TournamentOps::historicoJogador($eventoId, $jogador) : [],
            'jogador' => $jogador,
            'escolhas' => $secao === 'participantes' ? GameMatch::playerChoices() : [],
            'podeGerenciar' => canManageEvent($user, $evento),
        ]);
    }

    public function act(string $id): void
    {
        [$user, $evento] = $this->abrir($id, true);
        verifyCsrf();
        $eventoId = (int) $evento['id'];
        $userId = (int) $user['id'];
        $acao = (string) ($_POST['acao'] ?? '');
        $secao = (string) ($_POST['secao'] ?? 'dashboard');
        $destinoMesa = (int) ($_POST['mesa_id'] ?? 0);
        $destinoAssento = (string) ($_POST['assento'] ?? '');
        $destino = (string) ($_POST['destino'] ?? '');
        if ($acao === 'mover' && str_contains($destino, '|')) {
            [$destinoMesa, $destinoAssento] = explode('|', $destino, 2);
            $destinoMesa = (int) $destinoMesa;
        }
        $resultado = match ($acao) {
            'adicionar_pessoa' => TournamentOps::adicionarPessoa(
                $eventoId,
                $userId,
                (string) ($_POST['jogador'] ?? ''),
                (string) ($_POST['convidado'] ?? '')
            ),
            'remover_convidado' => TournamentOps::removerConvidado($eventoId, $userId, (int) ($_POST['convidado_id'] ?? 0)),
            'remover_participante' => TournamentOps::removerParticipante($eventoId, $userId, (int) ($_POST['usuario_id'] ?? 0)),
            'ausente' => TournamentOps::marcarAusente($eventoId, $userId, (string) ($_POST['chave'] ?? '')),
            'presenca' => TournamentOps::registrarPresenca($eventoId, $userId, (string) ($_POST['chave'] ?? '')),
            'suplente' => TournamentOps::tornarSuplente($eventoId, $userId, (string) ($_POST['chave'] ?? '')),
            'promover' => TournamentOps::removerSuplente($eventoId, $userId, (string) ($_POST['chave'] ?? '')),
            'remover' => TournamentOps::removerPessoa($eventoId, $userId, (string) ($_POST['chave'] ?? '')),
            'substituir' => TournamentOps::marcarSubstituicao(
                $eventoId,
                $userId,
                (string) ($_POST['chave'] ?? ''),
                (string) ($_POST['ausente_chave'] ?? '')
            ),
            'rodada' => TournamentOps::criarRodada($eventoId, $userId),
            'iniciar' => TournamentOps::iniciarRodada($eventoId, $userId, (int) ($_POST['rodada_id'] ?? 0), isset($_POST['forcar'])),
            'finalizar' => TournamentOps::finalizarRodada($eventoId, $userId, (int) ($_POST['rodada_id'] ?? 0)),
            'reabrir' => TournamentOps::reabrirRodada($eventoId, $userId, (int) ($_POST['rodada_id'] ?? 0), isset($_POST['confirmar'])),
            'excluir_rodada' => TournamentOps::excluirRodada($eventoId, $userId, (int) ($_POST['rodada_id'] ?? 0)),
            'mesa' => TournamentOps::criarMesa($eventoId, $userId, (int) ($_POST['rodada_id'] ?? 0)),
            'remover_mesa' => TournamentOps::removerMesa($eventoId, $userId, (int) ($_POST['mesa_id'] ?? 0)),
            'lugar' => TournamentOps::definirLugar(
                $eventoId,
                $userId,
                (int) ($_POST['mesa_id'] ?? 0),
                (string) ($_POST['assento'] ?? ''),
                (string) ($_POST['jogador'] ?? '')
            ),
            'remover_lugar' => TournamentOps::removerLugar($eventoId, $userId, (int) ($_POST['lugar_id'] ?? 0)),
            'mover' => TournamentOps::moverLugar(
                $eventoId,
                $userId,
                (int) ($_POST['lugar_id'] ?? 0),
                $destinoMesa,
                $destinoAssento
            ),
            'distribuir' => TournamentOps::distribuir(
                $eventoId,
                $userId,
                (int) ($_POST['rodada_id'] ?? 0),
                (string) ($_POST['modo'] ?? 'automatica'),
                ($_POST['usar_seed'] ?? '') === '1' ? mb_substr(trim((string) ($_POST['seed'] ?? '')), 0, 40) : '',
                ($_POST['usar_seed'] ?? '') === '1'
            ),
            'aguardando' => TournamentOps::marcarAguardando($eventoId, $userId, (int) ($_POST['mesa_id'] ?? 0)),
            'resultado' => $this->salvarResultado($eventoId, $userId),
            'regras' => $this->salvarRegras($eventoId, $userId, (string) ($evento['modalidade'] ?? 'livre')),
            default => ['ok' => false, 'erro' => 'Ação desconhecida.'],
        };

        if (empty($resultado['ok'])) {
            if ($acao === 'resultado') {
                $this->guardarPontuacaoInformada($eventoId);
            }
            flash('error', (string) ($resultado['erro'] ?? 'Não foi possível concluir a operação.'));
        } else {
            flash('success', 'Operação registrada.');
        }

        $params = ['secao' => $secao];
        $rodadaId = (int) ($_POST['rodada_id'] ?? 0);
        if ($acao === 'rodada' && !empty($resultado['id'])) {
            $rodadaId = (int) $resultado['id'];
            $params['secao'] = 'rodadas';
        }
        if ($acao === 'excluir_rodada' && !empty($resultado['ok'])) {
            $rodadaId = 0;
        }
        if ($rodadaId > 0) {
            $params['rodada'] = $rodadaId;
        }
        if ($acao === 'resultado' && empty($resultado['ok'])) {
            $params['mesa'] = (int) ($_POST['mesa_id'] ?? 0);
            $params['secao'] = 'rodadas';
        }
        if ($secao === 'classificacao' && (int) ($_POST['rodada_classificacao'] ?? 0) > 0) {
            $params['rodada_classificacao'] = (int) $_POST['rodada_classificacao'];
        }

        redirect('/torneios/' . $eventoId . '/gerenciar?' . http_build_query($params));
    }

    private function guardarPontuacaoInformada(int $eventoId): void
    {
        $brutos = $_POST['pontuacao'] ?? [];
        $pontuacao = [];
        if (is_array($brutos)) {
            foreach (['leste', 'sul', 'oeste', 'norte'] as $assento) {
                if (!isset($brutos[$assento]) || !is_scalar($brutos[$assento])) {
                    continue;
                }
                $pontuacao[$assento] = mb_substr(trim((string) $brutos[$assento]), 0, 12);
            }
        }
        $_SESSION['torneio_pontuacao'] = [
            'evento_id' => $eventoId,
            'mesa_id' => (int) ($_POST['mesa_id'] ?? 0),
            'pontuacao' => $pontuacao,
            'palitos' => mb_substr(trim((string) ($_POST['palitos_riichi'] ?? '0')), 0, 2),
        ];
    }

    /** @return array{pontuacao: array<string, string>, palitos: string}|null */
    private function lerPontuacaoInformada(int $eventoId, int $mesaId): ?array
    {
        $guardada = $_SESSION['torneio_pontuacao'] ?? null;
        unset($_SESSION['torneio_pontuacao']);
        if (
            !is_array($guardada)
            || (int) ($guardada['evento_id'] ?? 0) !== $eventoId
            || (int) ($guardada['mesa_id'] ?? 0) !== $mesaId
            || $mesaId <= 0
            || !is_array($guardada['pontuacao'] ?? null)
        ) {
            return null;
        }

        return [
            'pontuacao' => $guardada['pontuacao'],
            'palitos' => (string) ($guardada['palitos'] ?? '0'),
        ];
    }

    /** @return array{ok: bool, erro: string} */
    private function salvarResultado(int $eventoId, int $userId): array
    {
        $regras = TournamentOps::regras($eventoId, $this->modalidade($eventoId));
        $pontos = [];
        $brutos = $_POST['pontuacao'] ?? [];
        if (!is_array($brutos)) {
            $brutos = [];
        }
        foreach (TournamentOps::assentos($regras['jogadores_por_mesa']) as $assento) {
            $texto = trim((string) ($brutos[$assento] ?? ''));
            if (preg_match('/^[+-]?\d+$/', $texto) !== 1) {
                return ['ok' => false, 'erro' => 'Informe a pontuação de todos os jogadores com um número inteiro.'];
            }
            $pontos[$assento] = (int) GameMatch::canonicalScore($texto);
        }
        $palitos = (int) ($_POST['palitos_riichi'] ?? 0);

        return TournamentOps::salvarResultado($eventoId, $userId, (int) ($_POST['mesa_id'] ?? 0), $pontos, $palitos);
    }

    /** @return array{ok: bool, erro: string} */
    private function salvarRegras(int $eventoId, int $userId, string $modalidade): array
    {
        $regras = TournamentOps::regras($eventoId, $modalidade);
        $quantidade = $regras['modalidade_fixa']
            ? $regras['jogadores_por_mesa']
            : ((int) ($_POST['jogadores_por_mesa'] ?? 4) === 3 ? 3 : 4);
        $uma = [];
        $brutos = $_POST['uma'] ?? [];
        if (!is_array($brutos)) {
            $brutos = [];
        }
        for ($i = 0; $i < $quantidade; $i++) {
            $texto = trim((string) ($brutos[$i] ?? ''));
            if (preg_match('/^[+-]?\d+$/', $texto) !== 1) {
                return ['ok' => false, 'erro' => 'Informe a UMA de cada colocação com um número inteiro.'];
            }
            $uma[] = (int) GameMatch::canonicalScore($texto);
        }
        $inicial = trim((string) ($_POST['pontuacao_inicial'] ?? ''));
        $retorno = trim((string) ($_POST['pontuacao_retorno'] ?? ''));
        $oka = trim((string) ($_POST['oka'] ?? ''));
        foreach (['inicial' => $inicial, 'retorno' => $retorno, 'oka' => $oka] as $valor) {
            if (preg_match('/^[+-]?\d+$/', $valor) !== 1) {
                return ['ok' => false, 'erro' => 'Use números inteiros nas regras de pontuação.'];
            }
        }

        return TournamentOps::salvarRegras(
            $eventoId,
            $modalidade,
            $userId,
            (int) $inicial,
            (int) $retorno,
            $uma,
            (int) $oka,
            (int) ($_POST['jogadores_por_mesa'] ?? 4),
            isset($_POST['confirmar'])
        );
    }

    private function modalidade(int $eventoId): string
    {
        $evento = Event::findById($eventoId);

        return (string) ($evento['modalidade'] ?? 'livre');
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function abrir(string $id, bool $somenteGestor = false): array
    {
        $user = $this->requireAuth();
        if (!ctype_digit($id) || (int) $id <= 0) {
            http_response_code(404);
            echo 'Torneio não encontrado.';
            exit;
        }
        $evento = Event::findById((int) $id);
        if ($evento === null || ($evento['tipo'] ?? '') !== 'torneio') {
            http_response_code(404);
            echo 'Torneio não encontrado.';
            exit;
        }
        if ($somenteGestor && !canManageEvent($user, $evento)) {
            flash('error', 'Você não pode gerenciar este torneio.');
            redirect('/torneios/' . (int) $evento['id'] . '/gerenciar');
        }

        return [$user, $evento];
    }

    /** @param list<array<string, mixed>> $rodadas */
    private function rodadaDoDashboard(array $rodadas): int
    {
        $emAndamento = null;
        $ultimaFinalizada = null;
        $primeira = 0;
        foreach ($rodadas as $item) {
            $id = (int) $item['id'];
            if ($primeira === 0) {
                $primeira = $id;
            }
            if ($emAndamento === null && $item['status'] === 'em_andamento') {
                $emAndamento = $id;
            }
            if ($item['status'] === 'finalizada') {
                $ultimaFinalizada = $id;
            }
        }
        if ($emAndamento !== null) {
            return $emAndamento;
        }
        if ($ultimaFinalizada !== null) {
            return $ultimaFinalizada;
        }

        return $primeira;
    }
}
