<?php

declare(strict_types=1);

final class MatchController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();

        $this->view('matches/index', [
            'title' => 'Partidas',
            'user' => $user,
            'currentPath' => '/partidas',
            'matches' => GameMatch::forPlayer((int) $user['id']),
        ]);
    }

    public function show(string $id): void
    {
        $user = $this->requireAuth();
        $match = GameMatch::find((int) $id);
        if ($match === null) {
            http_response_code(404);
            echo 'Partida não encontrada.';
            return;
        }

        $this->view('matches/show', [
            'title' => 'Partida',
            'user' => $user,
            'currentPath' => '/partidas',
            'match' => $match,
        ]);
    }

    public function create(string $eventoId): void
    {
        $user = $this->requireAuth();
        $evento = $this->casualEvent($eventoId);
        $this->denyPendingWorkshop($evento, $user);
        $choices = GameMatch::playerChoices();
        $draft = $this->draftFor((int) $evento['id']);
        $old = [
            'modalidade' => $this->suggestedFormat($evento),
            'pontuacao_inicial' => '',
            'palitos_riichi' => '0',
            'seats' => $this->blankSeats((int) $user['id']),
        ];
        if (request('editar') === '1' && $draft !== null) {
            $old = [
                'modalidade' => $draft['formato'],
                'pontuacao_inicial' => $draft['pontuacao_inicial'],
                'palitos_riichi' => $draft['palitos_riichi'],
                'seats' => $draft['seats'],
            ];
        }

        $this->view('matches/create', [
            'title' => 'Registrar partida',
            'user' => $user,
            'currentPath' => '/eventos',
            'evento' => $evento,
            'choices' => $choices,
            'errors' => [],
            'old' => $old,
            'selfListed' => $this->listsUser($choices, (int) $user['id']),
        ]);
    }

    public function store(string $eventoId): void
    {
        verifyCsrf();
        $user = $this->requireAuth();
        $evento = $this->casualEvent($eventoId);
        $this->denyPendingWorkshop($evento, $user);
        $choices = GameMatch::playerChoices();
        $userId = (int) $user['id'];
        $formato = request('modalidade');
        $pontuacaoInicial = GameMatch::canonicalScore(request('pontuacao_inicial'));
        $palitosRiichi = GameMatch::canonicalScore(request('palitos_riichi', '0'));
        $seats = $this->postedSeats();
        $old = [
            'modalidade' => $formato,
            'pontuacao_inicial' => $pontuacaoInicial,
            'palitos_riichi' => $palitosRiichi,
            'seats' => $seats,
        ];

        if (!$this->listsUser($choices, $userId)) {
            $this->view('matches/create', [
                'title' => 'Registrar partida',
                'user' => $user,
                'currentPath' => '/eventos',
                'evento' => $evento,
                'choices' => $choices,
                'errors' => ['Sua conta não está habilitada como participante.'],
                'old' => $old,
                'selfListed' => false,
            ]);
            return;
        }

        $preview = GameMatch::preview($userId, $formato, $seats, $pontuacaoInicial, $palitosRiichi);
        if ($preview['errors'] !== []) {
            http_response_code(422);
            $this->view('matches/create', [
                'title' => 'Registrar partida',
                'user' => $user,
                'currentPath' => '/eventos',
                'evento' => $evento,
                'choices' => $choices,
                'errors' => $preview['errors'],
                'old' => $old,
                'selfListed' => true,
            ]);
            return;
        }

        $_SESSION['match_draft'] = [
            'evento_id' => (int) $evento['id'],
            'formato' => $formato,
            'pontuacao_inicial' => $pontuacaoInicial,
            'palitos_riichi' => $palitosRiichi,
            'seats' => $seats,
        ];
        redirect('/eventos/' . (int) $evento['id'] . '/partidas/revisao');
    }

    public function review(string $eventoId): void
    {
        $user = $this->requireAuth();
        $evento = $this->casualEvent($eventoId);
        $this->denyPendingWorkshop($evento, $user);
        $draft = $this->draftFor((int) $evento['id']);
        if ($draft === null) {
            redirect('/eventos/' . (int) $evento['id'] . '/partidas/nova');
        }

        $preview = GameMatch::preview(
            (int) $user['id'],
            $draft['formato'],
            $draft['seats'],
            $draft['pontuacao_inicial'],
            $draft['palitos_riichi']
        );

        $this->view('matches/review', [
            'title' => 'Revisar partida',
            'user' => $user,
            'currentPath' => '/eventos',
            'evento' => $evento,
            'preview' => $preview,
        ]);
    }

    public function confirm(string $eventoId): void
    {
        verifyCsrf();
        $user = $this->requireAuth();
        $evento = $this->casualEvent($eventoId);
        $this->denyPendingWorkshop($evento, $user);
        $draft = $this->draftFor((int) $evento['id']);
        if ($draft === null) {
            flash('error', 'Não há uma partida para salvar.');
            redirect('/eventos/' . (int) $evento['id'] . '/partidas/nova');
        }

        $fotoPath = null;
        $fotoDescricao = trim((string) preg_replace('/\s+/', ' ', request('foto_descricao')));
        $temUploadFoto = isset($_FILES['foto'])
            && is_array($_FILES['foto'])
            && (int) ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if ($temUploadFoto) {
            if (mb_strlen($fotoDescricao) > 30) {
                flash('error', 'A legenda deve ter no máximo 30 caracteres.');
                redirect('/eventos/' . (int) $evento['id'] . '/partidas/revisao');
            }
            $upload = Event::storePhotoUpload((int) $evento['id'], (int) $user['id']);
            if ($upload['error'] !== null || $upload['path'] === null) {
                flash('error', $upload['error'] ?? 'Não foi possível enviar a foto.');
                redirect('/eventos/' . (int) $evento['id'] . '/partidas/revisao');
            }
            $fotoPath = $upload['path'];
        }

        $result = GameMatch::register(
            (int) $evento['id'],
            (string) $evento['tipo'],
            (int) $user['id'],
            $draft['formato'],
            $draft['seats'],
            $draft['pontuacao_inicial'],
            $draft['palitos_riichi'],
            $fotoPath
        );
        if ($result['errors'] !== []) {
            if ($fotoPath !== null && str_starts_with($fotoPath, '/uploads/eventos/')) {
                $absolute = ROOT_PATH . '/public/uploads/eventos/' . basename($fotoPath);
                if (is_file($absolute)) {
                    unlink($absolute);
                }
            }
            redirect('/eventos/' . (int) $evento['id'] . '/partidas/revisao');
        }

        if ($fotoPath !== null) {
            Event::addPhoto((int) $evento['id'], (int) $user['id'], $fotoDescricao, $fotoPath);
        }

        unset($_SESSION['match_draft']);
        flash('success', 'Partida registrada.');
        redirect('/eventos/' . (int) $evento['id'] . '?aba=partidas');
    }

    public function validate(string $id): void
    {
        verifyCsrf();
        $user = $this->requireAuth();
        if (!ctype_digit($id) || (int) $id <= 0) {
            flash('error', 'Partida não encontrada.');
            $this->redirectToMatches();
        }

        $confirmed = GameMatch::confirmParticipation((int) $id, (int) $user['id']);
        if ($confirmed) {
            flash('success', 'Participação confirmada.');
        } else {
            flash('error', 'Não foi possível validar esta partida.');
        }

        $this->redirectToMatches();
    }

    public function contest(string $id): void
    {
        verifyCsrf();
        $user = $this->requireAuth();
        if (!ctype_digit($id) || (int) $id <= 0) {
            flash('error', 'Partida não encontrada.');
            $this->redirectToMatches();
        }

        $motivo = trim((string) preg_replace('/\s+/u', ' ', request('motivo')));
        if ($motivo === '') {
            flash('error', 'Informe o motivo da contestação.');
            $this->redirectToMatches();
        }
        if (mb_strlen($motivo) > 500) {
            flash('error', 'O motivo deve ter no máximo 500 caracteres.');
            $this->redirectToMatches();
        }

        $contestada = GameMatch::contestParticipation((int) $id, (int) $user['id'], $motivo);
        if ($contestada) {
            flash('success', 'Participação contestada. Quem registrou a partida foi avisado.');
        } else {
            flash('error', 'Não foi possível contestar esta participação.');
        }

        $this->redirectToMatches();
    }

    private function redirectToMatches(): void
    {
        $params = [];

        $page = request('pagina');
        if (ctype_digit($page) && (int) $page > 0) {
            $params['pagina'] = (string) min((int) $page, 10000);
        }

        $pageSize = request('por_pagina');
        if (in_array($pageSize, ['10', '20', '50'], true)) {
            $params['por_pagina'] = $pageSize;
        }

        redirect('/partidas' . ($params === [] ? '' : '?' . http_build_query($params)));
    }

    public function discard(string $eventoId): void
    {
        verifyCsrf();
        $this->requireAuth();
        $evento = $this->casualEvent($eventoId);
        unset($_SESSION['match_draft']);
        redirect('/eventos/' . (int) $evento['id']);
    }

    public function destroy(string $eventoId, string $partidaId): void
    {
        verifyCsrf();
        $user = $this->requireAuth();
        $evento = $this->casualEvent($eventoId);
        $deleted = GameMatch::deleteOwned((int) $partidaId, (int) $evento['id'], (int) $user['id']);

        if ($deleted) {
            flash('success', 'Partida excluída.');
        } else {
            flash('error', 'Você só pode excluir uma partida que você registrou.');
        }

        redirect('/eventos/' . (int) $evento['id'] . '?aba=partidas');
    }

    /** @return array<string, mixed> */
    private function casualEvent(string $eventoId): array
    {
        if (!ctype_digit($eventoId) || (int) $eventoId <= 0) {
            http_response_code(404);
            echo 'Evento não encontrado.';
            exit;
        }

        $evento = Event::findById((int) $eventoId);
        if ($evento === null || !in_array($evento['tipo'], ['encontro', 'oficina'], true)) {
            http_response_code(404);
            echo 'Evento não encontrado.';
            exit;
        }

        return $evento;
    }

    /**
     * Jogador com inscrição pendente em oficina não registra partidas.
     *
     * @param array<string, mixed> $evento
     * @param array<string, mixed> $user
     */
    private function denyPendingWorkshop(array $evento, array $user): void
    {
        if (($evento['tipo'] ?? '') !== 'oficina') {
            return;
        }

        $participation = Event::findParticipation((int) $evento['id'], (int) $user['id']);
        if (($participation['status'] ?? '') !== 'pendente') {
            return;
        }

        $draft = $_SESSION['match_draft'] ?? null;
        if (is_array($draft) && (int) ($draft['evento_id'] ?? 0) === (int) $evento['id']) {
            unset($_SESSION['match_draft']);
        }

        flash('error', 'Não é possível registrar partidas enquanto sua inscrição na oficina estiver pendente.');
        redirect('/eventos/' . (int) $evento['id'] . '?aba=partidas');
    }

    /** @param array<string, mixed> $evento */
    private function suggestedFormat(array $evento): string
    {
        $formato = (string) ($evento['modalidade'] ?? '');

        return isset(matchFormatOptions()[$formato]) ? $formato : '';
    }

    /** @return list<array{jogador: string, convidado: string, pontuacao: string}> */
    private function blankSeats(int $userId): array
    {
        $seats = [];
        for ($i = 0; $i < 4; $i++) {
            $seats[] = [
                'jogador' => $i === 0 ? (string) $userId : '',
                'convidado' => '',
                'pontuacao' => '',
            ];
        }

        return $seats;
    }

    /** @return list<array{jogador: string, convidado: string, pontuacao: string}> */
    private function postedSeats(): array
    {
        $posted = $_POST['jogadores'] ?? [];
        if (!is_array($posted)) {
            return $this->blankSeats(0);
        }

        $seats = [];
        foreach (array_values($posted) as $seat) {
            if (!is_array($seat)) {
                continue;
            }
            $seats[] = [
                'jogador' => trim((string) ($seat['jogador'] ?? '')),
                'convidado' => trim((string) ($seat['convidado'] ?? '')),
                'pontuacao' => GameMatch::canonicalScore((string) ($seat['pontuacao'] ?? '')),
            ];
        }

        while (count($seats) < 4) {
            $seats[] = ['jogador' => '', 'convidado' => '', 'pontuacao' => ''];
        }

        return array_slice($seats, 0, 4);
    }

    /** @return array{formato: string, pontuacao_inicial: string, palitos_riichi: string, seats: list<array{jogador: string, convidado: string, pontuacao: string}>}|null */
    private function draftFor(int $eventoId): ?array
    {
        $draft = $_SESSION['match_draft'] ?? null;
        if (!is_array($draft) || (int) ($draft['evento_id'] ?? 0) !== $eventoId) {
            return null;
        }

        $formato = (string) ($draft['formato'] ?? '');
        $seats = $draft['seats'] ?? null;
        if (!is_array($seats)) {
            return null;
        }

        return [
            'formato' => $formato,
            'pontuacao_inicial' => (string) ($draft['pontuacao_inicial'] ?? ''),
            'palitos_riichi' => (string) ($draft['palitos_riichi'] ?? '0'),
            'seats' => array_values($seats),
        ];
    }

    /** @param list<array{id: int, username: string, name: string}> $choices */
    private function listsUser(array $choices, int $userId): bool
    {
        foreach ($choices as $choice) {
            if ($choice['id'] === $userId) {
                return true;
            }
        }

        return false;
    }
}
