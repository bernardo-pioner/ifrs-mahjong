<?php

$tiposEvento = [
    'encontro' => 'Encontro',
    'oficina' => 'Oficina',
    'torneio' => 'Torneio',
];

$statusLabels = [
    'pendente' => 'Pendente',
    'aprovado' => 'Aprovado',
    'cancelado' => 'Cancelado',
];

$formatarData = static function (?string $data): string {
    if (!$data) {
        return 'Data a definir';
    }

    try {
        return (new DateTimeImmutable($data))->format('d/m/Y · H:i');
    } catch (Exception) {
        return $data;
    }
};

$ehAdmin = isAdmin($user);
$podeGerirEvento = canManageEvent($user, $evento);
$eventoId = (int) $evento['id'];
$perguntarSerie = $ehAdmin
    && !empty($evento['serie_id'])
    && Event::hasSeriesChoice(
        (int) $evento['serie_id'],
        isset($evento['data_inicio']) ? (string) $evento['data_inicio'] : null,
        $eventoId
    );
$userId = (int) ($user['id'] ?? 0);
$taxa = (float) ($details['taxa'] ?? 0);
$limite = $details['limite'] ?? null;
$premiacao = is_array($details['premiacao'] ?? null) ? $details['premiacao'] : [];
$situacaoEvento = Event::status($evento);
$eventoEncerrado = $situacaoEvento === 'encerrado';
$podeExcluirEvento = Event::podeExcluir($evento);
$precisaPagamento = in_array($evento['tipo'], ['torneio', 'oficina'], true) && $taxa > 0;
$jaInscrito = $minhaParticipacao !== null && ($minhaParticipacao['status'] ?? '') !== 'cancelado';
$statusInscricao = (string) ($minhaParticipacao['status'] ?? '');
$podeInscrever = !$eventoEncerrado && !$jaInscrito && $temVaga;
$podeCancelar = Event::canUnregister($evento, $minhaParticipacao);
$meuPagamento = $meuPagamento ?? null;
$temComprovante = is_array($meuPagamento) && !empty($meuPagamento['comprovante']);
$podeEnviarComprovante = $jaInscrito
    && $precisaPagamento
    && $statusInscricao === 'pendente';
$inscricaoAguarde = (int) ($inscricaoAguarde ?? 0);
$textoEsperaInscricao = static function (int $segundos): string {
    $unidade = $segundos === 1 ? 'segundo' : 'segundos';

    return 'Aguarde ' . $segundos . ' ' . $unidade . ' para alterar a inscrição.';
};

?>

<section class="event-form-page event-show-page">
    <header class="event-form-header">
        <a class="page-back" href="/eventos">← Voltar para eventos</a>
    </header>

    <article class="event-form-card">
        <h1><?= e($evento['titulo']) ?></h1>
        <div class="event-card-top">
            <span class="event-type">
                <?= e($tiposEvento[$evento['tipo']] ?? 'Outro') ?>
            </span>
            <span class="event-modality">
                <?= e(eventModalidadeLabel($evento['modalidade'] ?? null)) ?>
            </span>
            <span class="status <?= e(Event::statusClass($situacaoEvento)) ?>">
                <?= e(Event::statusLabel($situacaoEvento)) ?>
            </span>
        </div>

        <?php
        $diasEvento = is_array($evento['dias'] ?? null) ? $evento['dias'] : [];
        $linhasDias = [];
        foreach ($diasEvento as $indice => $dia) {
            if (!is_array($dia)) {
                continue;
            }
            $dataDia = formatEventDayDate(isset($dia['data_inicio']) ? (string) $dia['data_inicio'] : null);
            if ($dataDia === '') {
                continue;
            }
            $linhasDias[] = 'Dia ' . ($indice + 1) . ': ' . $dataDia;
        }
        ?>
        <div class="event-details">
            <?php if (count($linhasDias) > 1): ?>
                <div class="event-detail">
                    <span>
                        <strong>Datas:</strong>
                        <span class="event-day-list">
                            <?php foreach ($linhasDias as $linhaDia): ?>
                                <span><?= e($linhaDia) ?></span>
                            <?php endforeach; ?>
                        </span>
                    </span>
                </div>
            <?php else: ?>
                <div class="event-detail">
                    <span>
                        <strong>Data:</strong>
                        <?= e($formatarData($evento['data_inicio'] ?? null)) ?>
                    </span>
                </div>
            <?php endif; ?>

            <?php if (!empty($evento['local'])): ?>
                <div class="event-detail">
                    <span>
                        <strong>Local:</strong>
                        <?= e($evento['local']) ?>
                    </span>
                </div>
            <?php endif; ?>

            <div class="event-detail">
                <span>
                    <strong>Organizador:</strong>
                    <?php if (is_array($organizador ?? null)): ?>
                        <button
                            type="button"
                            class="event-participant-name"
                            data-open-bio
                            data-nickname="<?= e($organizador['nickname']) ?>"
                            data-username="<?= e($organizador['username']) ?>"
                            data-real-name="<?= e($organizador['name']) ?>"
                            data-bio="<?= e($organizador['bio']) ?>"
                            data-mahjong-soul="<?= e($organizador['mahjong_soul']) ?>"
                            data-riichi-city="<?= e($organizador['riichi_city']) ?>"
                            data-tenhou="<?= e($organizador['tenhou']) ?>"
                            data-discord="<?= e($organizador['discord']) ?>"
                            data-photo="<?= e((string) ($organizador['photo_url'] ?? '')) ?>"
                            data-member-since="<?= e($organizador['member_since']) ?>"
                            data-level="<?= e($organizador['level_label']) ?>"
                        >
                            <?= e($organizador['label']) ?>
                        </button>
                    <?php else: ?>
                        <?= e($evento['organizador'] ?? 'Clube de Mahjong') ?>
                    <?php endif; ?>
                </span>
            </div>

            <?php if ($limite !== null): ?>
                <div class="event-detail">
                    <span>
                        <strong>Vagas aprovadas:</strong>
                        <?= (int) $vagasOcupadas ?> / <?= (int) $limite ?>
                    </span>
                </div>
            <?php endif; ?>

            <?php if ($precisaPagamento): ?>
                <div class="event-detail">
                    <span>
                        <strong>Taxa:</strong>
                        R$ <?= e(number_format($taxa, 2, ',', '.')) ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($evento['descricao'])): ?>
            <div class="event-form-divider"></div>
            <div class="form-field">
                <div class="event-description"><?= formatEventDescription((string) $evento['descricao']) ?></div>
            </div>
        <?php endif; ?>

        <?php if (($evento['tipo'] ?? '') === 'torneio' && $premiacao !== []): ?>
            <div class="form-field event-premiacao-show">
                <h2>Premiação</h2>
                <ul class="event-premiacao-list">
                    <?php foreach ($premiacao as $indice => $premio): ?>
                        <li>
                            <strong><?= (int) $indice + 1 ?>º lugar:</strong>
                            <?= e($premio) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

            <div class="event-form-divider"></div>

            <section class="event-registration-box">
                <h2>Sua inscrição</h2>

                <?php if ($jaInscrito): ?>
                    <p>
                        Status:
                        <strong class="event-participant-status is-<?= e($statusInscricao) ?>">
                            <?= e($statusLabels[$statusInscricao] ?? $statusInscricao) ?>
                        </strong>
                        <?php if ((int) ($minhaParticipacao['suplente'] ?? 0) === 1): ?>
                            <strong class="event-participant-status is-suplente">Suplente</strong>
                        <?php endif; ?>
                    </p>

                    <?php if ($precisaPagamento): ?>
                        <?php if ($temComprovante): ?>
                            <p>
                                Comprovante enviado.
                                <a
                                    class="event-receipt-link"
                                    href="/eventos/<?= $eventoId ?>/comprovantes/<?= $userId ?>"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    Ver comprovante
                                </a>
                            </p>
                        <?php elseif ($statusInscricao === 'pendente'): ?>
                            <p>
                                Sua inscrição está pendente. Envie o comprovante de
                                <strong>R$ <?= e(number_format($taxa, 2, ',', '.')) ?></strong>
                                para o administrador analisar.
                            </p>
                        <?php endif; ?>

                        <?php if ($podeEnviarComprovante): ?>
                            <form
                                method="post"
                                action="/eventos/<?= $eventoId ?>/comprovante"
                                enctype="multipart/form-data"
                                class="event-register-form"
                            >
                                <?= csrfField() ?>

                                <div class="form-field">
                                    <span class="file-field-label">
                                        <?= $temComprovante
                                            ? 'Substituir comprovante (PDF, PNG ou JPEG)'
                                            : 'Enviar comprovante (PDF, PNG ou JPEG)' ?>
                                    </span>
                                    <label class="file-picker" for="comprovante">
                                        <input
                                            id="comprovante"
                                            name="comprovante"
                                            type="file"
                                            accept=".pdf,.png,.jpg,.jpeg,application/pdf,image/png,image/jpeg"
                                            data-file-picker
                                        >
                                        <span class="file-picker-button">Escolher arquivo</span>
                                        <span class="file-picker-name" data-file-name>
                                            Nenhum arquivo selecionado
                                        </span>
                                    </label>
                                    <p class="file-picker-error" data-file-error hidden>
                                        Anexe o comprovante de pagamento.
                                    </p>
                                </div>

                                <button class="button button-primary" type="submit">
                                    <?= $temComprovante ? 'Atualizar comprovante' : 'Enviar comprovante' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    <?php elseif ($statusInscricao === 'pendente'): ?>
                        <p>Aguarde a aprovação.</p>
                    <?php endif; ?>

                    <?php if ($podeCancelar): ?>
                        <form
                            method="post"
                            action="/eventos/<?= $eventoId ?>/desinscrever"
                            class="event-register-form"
                            id="unregister-form"
                            data-registration-form
                            data-registration-confirm
                        >
                            <?= csrfField() ?>
                            <button
                                class="button button-secondary event-registration-action"
                                type="submit"
                                data-registration-action
                                <?= $inscricaoAguarde > 0 ? 'disabled' : '' ?>
                            >
                                Cancelar inscrição
                            </button>
                            <p
                                class="hint"
                                id="registration-wait"
                                data-registration-wait="<?= $inscricaoAguarde ?>"
                                <?= $inscricaoAguarde > 0 ? '' : 'hidden' ?>
                            >
                                <?= $inscricaoAguarde > 0 ? e($textoEsperaInscricao($inscricaoAguarde)) : '' ?>
                            </p>
                        </form>
                    <?php endif; ?>
                <?php elseif ($eventoEncerrado): ?>
                    <p>Este evento já foi encerrado.</p>
                <?php elseif (!$temVaga): ?>
                    <p>Não há mais vagas disponíveis neste evento.</p>
                <?php elseif ($podeInscrever): ?>
                    <form
                        method="post"
                        action="/eventos/<?= $eventoId ?>/inscrever"
                        class="event-register-form"
                        data-registration-form
                    >
                        <?= csrfField() ?>

                        <?php if ($precisaPagamento): ?>
                            <p>
                                Este evento exige pagamento de
                                <strong>R$ <?= e(number_format($taxa, 2, ',', '.')) ?></strong>.
                                Ao se inscrever, o status ficará pendente e você poderá
                                enviar o comprovante nesta página.
                            </p>
                        <?php else: ?>
                            <p>Confirme sua inscrição neste evento.</p>
                        <?php endif; ?>

                        <button
                            class="button button-primary event-registration-action"
                            type="submit"
                            data-registration-action
                            <?= $inscricaoAguarde > 0 ? 'disabled' : '' ?>
                        >
                            Inscrever-se
                        </button>
                        <p
                            class="hint"
                            id="registration-wait"
                            data-registration-wait="<?= $inscricaoAguarde ?>"
                            <?= $inscricaoAguarde > 0 ? '' : 'hidden' ?>
                        >
                            <?= $inscricaoAguarde > 0 ? e($textoEsperaInscricao($inscricaoAguarde)) : '' ?>
                        </p>
                    </form>
                <?php endif; ?>
            </section>

            <div
                id="unregister-modal"
                class="series-choice-modal"
                hidden
                aria-hidden="true"
            >
                <div class="series-choice-backdrop" data-close-unregister></div>
                <div
                    class="series-choice-dialog"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="unregister-title"
                    aria-describedby="unregister-text"
                >
                    <button type="button" class="user-details-close" data-close-unregister aria-label="Fechar">×</button>
                    <h2 id="unregister-title">Cancelar inscrição</h2>
                    <p id="unregister-text">Tem certeza que deseja cancelar sua inscrição neste evento?</p>
                    <div class="series-choice-actions">
                        <button type="button" class="button button-secondary" data-close-unregister>Voltar</button>
                        <button type="button" class="button button-primary" id="unregister-confirm">Cancelar inscrição</button>
                    </div>
                </div>
            </div>

        <?php
        $mostraPartidas = in_array($evento['tipo'], ['encontro', 'oficina'], true);
        $abasEvento = ['inscritos'];
        if ($mostraPartidas) {
            $abasEvento[] = 'partidas';
        }
        $abasEvento[] = 'fotos';
        $abaPedido = request('aba');
        $abaAtual = in_array($abaPedido, $abasEvento, true) ? $abaPedido : 'inscritos';
        $inscricaoOficinaPendente = ($evento['tipo'] ?? '') === 'oficina'
            && $statusInscricao === 'pendente';
        $totalInscritos = 0;
        $pendentes = [];
        $demaisParticipantes = [];
        foreach ($participantes ?? [] as $inscrito) {
            if ((int) ($inscrito['suplente'] ?? 0) !== 1) {
                $totalInscritos++;
            }
            if ($podeGerirEvento && ($inscrito['status'] ?? '') === 'pendente') {
                $pendentes[] = $inscrito;
                continue;
            }
            $demaisParticipantes[] = $inscrito;
        }

        $renderInscrito = static function (array $participante) use ($eventoId, $podeGerirEvento, $statusLabels): void {
            $username = trim((string) ($participante['username'] ?? ''));
            $nickname = trim((string) ($participante['apelido'] ?? ''));
            if ($nickname === '') {
                $nickname = $username !== '' ? $username : 'Participante';
            }
            $displayName = trim((string) ($participante['nome'] ?? ''));
            if ($displayName === '') {
                $displayName = $nickname;
            }
            $bio = trim((string) ($participante['bio'] ?? ''));
            $mahjongSoul = trim((string) ($participante['mahjong_soul'] ?? ''));
            $riichiCity = trim((string) ($participante['riichi_city'] ?? ''));
            $tenhou = trim((string) ($participante['tenhou'] ?? ''));
            $discord = trim((string) ($participante['discord'] ?? ''));
            $photoUrl = (string) ($participante['photo_url'] ?? '');
            $memberSince = (string) ($participante['member_since'] ?? '');
            $levelLabel = (string) ($participante['level_label'] ?? '');
            $aguardando = ($participante['status'] ?? '') === 'pendente';
            ?>
            <div
                class="event-participant"
                data-username="<?= e($username) ?>"
                data-name="<?= e((string) ($participante['nome'] ?? '')) ?>"
                <?= $aguardando ? 'data-pending="1"' : '' ?>
            >
                <div class="event-participant-main">
                    <span class="user-table-avatar" aria-hidden="true">
                        <?php if ($photoUrl !== ''): ?>
                            <img src="<?= e($photoUrl) ?>" alt="">
                        <?php else: ?>
                            <span class="icon icon-user"></span>
                        <?php endif; ?>
                    </span>
                    <div>
                        <button
                            type="button"
                            class="event-participant-name"
                            data-open-bio
                            data-nickname="<?= e($nickname) ?>"
                            data-username="<?= e($username) ?>"
                            data-real-name="<?= e((string) ($participante['nome'] ?? '')) ?>"
                            data-bio="<?= e($bio) ?>"
                            data-mahjong-soul="<?= e($mahjongSoul) ?>"
                            data-riichi-city="<?= e($riichiCity) ?>"
                            data-tenhou="<?= e($tenhou) ?>"
                            data-discord="<?= e($discord) ?>"
                            data-photo="<?= e($photoUrl) ?>"
                            data-member-since="<?= e($memberSince) ?>"
                            data-level="<?= e($levelLabel) ?>"
                        >
                            <?= e($displayName) ?>
                            <?php if ($nickname !== '' && $nickname !== $displayName): ?>
                                <small>(<?= e($nickname) ?>)</small>
                            <?php endif; ?>
                        </button>

                        <div class="event-participant-meta">
                            <span class="event-participant-status is-<?= e($participante['status']) ?>">
                                <?= e($statusLabels[$participante['status']] ?? $participante['status']) ?>
                            </span>
                            <?php if ((int) ($participante['suplente'] ?? 0) === 1): ?>
                                <span class="event-participant-status is-suplente">Suplente</span>
                            <?php endif; ?>

                            <?php if (!empty($participante['pode_ver_comprovante'])): ?>
                                <a
                                    class="event-receipt-link"
                                    href="/eventos/<?= $eventoId ?>/comprovantes/<?= (int) $participante['usuario_id'] ?>"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    Ver comprovante
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if ($podeGerirEvento): ?>
                    <?php
                    $rotuloAcao = $displayName;
                    if ($nickname !== '' && $nickname !== $displayName) {
                        $rotuloAcao .= ' (' . $nickname . ')';
                    }
                    ?>
                    <button
                        type="button"
                        class="user-actions-trigger event-actions-trigger"
                        aria-haspopup="menu"
                        aria-expanded="false"
                        aria-label="Ações de <?= e($displayName) ?>"
                        data-event-id="<?= $eventoId ?>"
                        data-participant-id="<?= (int) $participante['usuario_id'] ?>"
                        data-label="<?= e($rotuloAcao) ?>"
                        data-status="<?= e((string) $participante['status']) ?>"
                        data-suplente="<?= (int) ($participante['suplente'] ?? 0) === 1 ? '1' : '0' ?>"
                    >
                        <span class="user-actions-dots" aria-hidden="true"></span>
                    </button>
                <?php endif; ?>
            </div>
            <?php
        };
        ?>

        <div class="event-form-divider"></div>
        <div class="event-show-tabs" role="tablist" aria-label="Conteúdo do evento">
            <button
                type="button"
                class="event-show-tab"
                id="tab-inscritos"
                role="tab"
                data-tab="inscritos"
                aria-controls="panel-inscritos"
                aria-selected="<?= $abaAtual === 'inscritos' ? 'true' : 'false' ?>"
                tabindex="<?= $abaAtual === 'inscritos' ? '0' : '-1' ?>"
            >
                Inscritos
            </button>
            <?php if ($mostraPartidas): ?>
                <button
                    type="button"
                    class="event-show-tab"
                    id="tab-partidas"
                    role="tab"
                    data-tab="partidas"
                    aria-controls="panel-partidas"
                    aria-selected="<?= $abaAtual === 'partidas' ? 'true' : 'false' ?>"
                    tabindex="<?= $abaAtual === 'partidas' ? '0' : '-1' ?>"
                >
                    Partidas
                </button>
            <?php endif; ?>
            <button
                type="button"
                class="event-show-tab"
                id="tab-fotos"
                role="tab"
                data-tab="fotos"
                aria-controls="panel-fotos"
                aria-selected="<?= $abaAtual === 'fotos' ? 'true' : 'false' ?>"
                tabindex="<?= $abaAtual === 'fotos' ? '0' : '-1' ?>"
            >
                Fotos
            </button>
        </div>

        <section
            class="event-participants"
            id="panel-inscritos"
            role="tabpanel"
            aria-labelledby="tab-inscritos"
            data-event-panel="inscritos"
            <?= $abaAtual === 'inscritos' ? '' : 'hidden' ?>
        >
            <?php if (!$mostraPartidas): ?>
                <h2>Participantes inscritos (<?= $totalInscritos ?>)</h2>
            <?php endif; ?>

            <?php if (empty($participantes)): ?>
                <p class="event-participants-empty">
                    Nenhum participante inscrito neste evento.
                </p>
            <?php else: ?>
                <div class="event-participant-search-wrap">
                    <label class="event-participant-search">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="11" cy="11" r="6.25"></circle>
                            <path d="M16 16.25 20 20.25"></path>
                        </svg>
                        <input
                            type="search"
                            id="participant-search"
                            aria-label="Buscar por apelido ou nome"
                            placeholder="Buscar por apelido ou nome"
                            autocomplete="off"
                            spellcheck="false"
                            enterkeyhint="search"
                        >
                    </label>
                <div class="event-participants-list">
                    <?php if ($pendentes !== []): ?>
                        <section class="event-pending-group" id="pending-group">
                            <h3>Aguardando aprovação</h3>
                            <div class="event-participants-list">
                                <?php foreach ($pendentes as $participante): ?>
                                    <?php $renderInscrito($participante); ?>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>
                    <?php foreach ($demaisParticipantes as $participante): ?>
                        <?php $renderInscrito($participante); ?>
                    <?php endforeach; ?>
                    <p class="event-participants-empty" id="participant-search-empty" hidden>
                        Nenhum inscrito encontrado.
                    </p>
                </div>
                    <nav class="event-pager" id="participant-pager" aria-label="Paginação de inscritos" hidden></nav>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($mostraPartidas): ?>
            <section
                class="event-participants"
                id="panel-partidas"
                role="tabpanel"
                aria-labelledby="tab-partidas"
                data-event-panel="partidas"
                <?= $abaAtual === 'partidas' ? '' : 'hidden' ?>
            >
                <div class="event-match-list">
                    <?php if ($inscricaoOficinaPendente): ?>
                        <p class="event-participants-empty">
                            Sua inscrição está pendente. Não é possível registrar partidas até a aprovação.
                        </p>
                    <?php else: ?>
                        <a class="event-match-add" href="/eventos/<?= $eventoId ?>/partidas/nova">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M12 5v14M5 12h14"></path>
                            </svg>
                            Nova partida
                        </a>
                    <?php endif; ?>

                <?php if (($partidas ?? []) === []): ?>
                    <p class="event-participants-empty">Nenhuma partida registrada neste evento.</p>
                <?php else: ?>
                        <?php foreach ($partidas as $partida): ?>
                            <?php
                            $formatoPartida = (string) ($partida['formato'] ?? '');
                            $rotuloPartida = $formatoPartida !== ''
                                ? eventModalidadeLabel($formatoPartida)
                                : (string) ($partida['modalidade'] ?? '');
                            $quandoPartida = $formatarData(
                                isset($partida['criada_em']) ? (string) $partida['criada_em'] : null
                            );
                            $partidaPropria = (int) ($partida['registrado_por'] ?? 0) === $userId;
                            ?>
                            <article class="event-match-card<?= $partidaPropria ? ' is-owned' : '' ?>">
                                <?php if ($partidaPropria): ?>
                                    <button
                                        type="button"
                                        class="event-match-delete"
                                        data-delete-match="<?= (int) $partida['id'] ?>"
                                        aria-label="Excluir partida"
                                    >
                                        <svg viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M9.2 5V3.4a1 1 0 0 1 1-1h3.6a1 1 0 0 1 1 1V5"></path>
                                            <path d="M4.2 6.2h15.6"></path>
                                            <path d="M6.4 6.2l.9 12.4a1.4 1.4 0 0 0 1.4 1.3h6.6a1.4 1.4 0 0 0 1.4-1.3l.9-12.4"></path>
                                            <path d="M10 9.2v7.4"></path>
                                            <path d="M12 9.2v7.4"></path>
                                            <path d="M14 9.2v7.4"></path>
                                        </svg>
                                    </button>
                                <?php endif; ?>
                                <header class="event-match-head">
                                    <span><?= e($rotuloPartida) ?></span>
                                    <time datetime="<?= e((string) ($partida['criada_em'] ?? '')) ?>"><?= e($quandoPartida) ?></time>
                                </header>
                                <div class="event-match-table">
                                    <?php foreach ($partida['jogadores'] as $jogadorPartida): ?>
                                        <?php $jogadorAtual = (int) ($jogadorPartida['usuario_id'] ?? 0) === $userId; ?>
                                        <span class="event-match-place">
                                            <?= $jogadorPartida['colocacao'] === null ? '—' : e((string) $jogadorPartida['colocacao']) . '°' ?>
                                        </span>
                                        <?php if (!empty($jogadorPartida['convidado'])): ?>
                                            <span class="event-match-name">
                                                <span class="user-table-avatar" aria-hidden="true">
                                                    <span class="icon icon-user"></span>
                                                </span>
                                                <?= e((string) $jogadorPartida['nome']) ?>
                                                <span class="event-participant-status is-suplente">Convidado</span>
                                            </span>
                                        <?php else: ?>
                                            <button
                                                type="button"
                                                class="event-match-name event-participant-name<?= $jogadorAtual ? ' is-self' : '' ?>"
                                                data-open-bio
                                                data-nickname="<?= e((string) ($jogadorPartida['nickname'] ?? '')) ?>"
                                                data-username="<?= e((string) ($jogadorPartida['username'] ?? '')) ?>"
                                                data-real-name="<?= e((string) ($jogadorPartida['real_name'] ?? '')) ?>"
                                                data-bio="<?= e((string) ($jogadorPartida['bio'] ?? '')) ?>"
                                                data-mahjong-soul="<?= e((string) ($jogadorPartida['mahjong_soul'] ?? '')) ?>"
                                                data-riichi-city="<?= e((string) ($jogadorPartida['riichi_city'] ?? '')) ?>"
                                                data-tenhou="<?= e((string) ($jogadorPartida['tenhou'] ?? '')) ?>"
                                                data-discord="<?= e((string) ($jogadorPartida['discord'] ?? '')) ?>"
                                                data-photo="<?= e((string) ($jogadorPartida['photo_url'] ?? '')) ?>"
                                                data-member-since="<?= e((string) ($jogadorPartida['member_since'] ?? '')) ?>"
                                                data-level="<?= e((string) ($jogadorPartida['level_label'] ?? '')) ?>"
                                            >
                                                <span class="user-table-avatar" aria-hidden="true">
                                                    <?php if (!empty($jogadorPartida['photo_url'])): ?>
                                                        <img src="<?= e((string) $jogadorPartida['photo_url']) ?>" alt="">
                                                    <?php else: ?>
                                                        <span class="icon icon-user"></span>
                                                    <?php endif; ?>
                                                </span>
                                                <?= e((string) $jogadorPartida['nome']) ?>
                                            </button>
                                        <?php endif; ?>
                                        <span class="event-match-score">
                                            <?= e(formatarPontuacao($jogadorPartida['pontuacao'])) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                        <nav class="event-pager" id="match-pager" aria-label="Paginação de partidas" hidden></nav>
                <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <section
            class="event-participants"
            id="panel-fotos"
            role="tabpanel"
            aria-labelledby="tab-fotos"
            data-event-panel="fotos"
            <?= $abaAtual === 'fotos' ? '' : 'hidden' ?>
        >
            <div class="event-match-list">
                <?php if ($jaInscrito): ?>
                    <a class="event-match-add" href="/eventos/<?= $eventoId ?>/fotos/nova">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 5v14M5 12h14"></path>
                        </svg>
                        Nova foto
                    </a>
                <?php endif; ?>

                <?php if (($fotos ?? []) === []): ?>
                    <p class="event-participants-empty">
                        <?= $jaInscrito
                            ? 'Nenhuma foto neste evento.'
                            : 'Inscreva-se no evento para adicionar fotos.' ?>
                    </p>
                <?php else: ?>
                    <div class="event-photo-mosaic">
                        <?php foreach ($fotos as $foto): ?>
                            <?php
                            $nomeFoto = trim((string) ($foto['username'] ?? ''));
                            if ($nomeFoto === '') {
                                $nomeFoto = trim((string) ($foto['nome'] ?? ''));
                            }
                            if ($nomeFoto === '') {
                                $nomeFoto = 'Participante';
                            }
                            $descricaoFoto = trim((string) preg_replace('/\s+/u', ' ', (string) ($foto['mensagem'] ?? '')));
                            if (mb_strlen($descricaoFoto) > 30) {
                                $descricaoFoto = mb_substr($descricaoFoto, 0, 30);
                            }
                            $avatarFoto = userPhotoUrl(['photo' => (string) ($foto['photo'] ?? '')]) ?? '';
                            $podeExcluirFoto = (int) ($foto['usuario_id'] ?? 0) === $userId
                                || $ehAdmin
                                || isModerator($user);
                            $excluirFotoUrl = '/eventos/' . $eventoId . '/fotos/' . (int) $foto['id'] . '/excluir';
                            ?>
                            <div class="event-photo-tile-wrap">
                                <button
                                    type="button"
                                    class="event-photo-tile"
                                    data-photo-open
                                    data-src="<?= e((string) $foto['arquivo']) ?>"
                                    data-name="<?= e($nomeFoto) ?>"
                                    data-avatar="<?= e($avatarFoto) ?>"
                                    data-description="<?= e($descricaoFoto) ?>"
                                    <?php if ($podeExcluirFoto): ?>
                                        data-delete="<?= e($excluirFotoUrl) ?>"
                                    <?php endif; ?>
                                    aria-label="Abrir foto de <?= e($nomeFoto) ?>"
                                >
                                    <img src="<?= e((string) $foto['arquivo']) ?>" alt="">
                                </button>
                                <?php if ($podeExcluirFoto): ?>
                                    <button
                                        type="button"
                                        class="event-photo-trash"
                                        data-delete-photo="<?= e($excluirFotoUrl) ?>"
                                        aria-label="Excluir foto de <?= e($nomeFoto) ?>"
                                    >
                                        <svg viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M9.2 5V3.4a1 1 0 0 1 1-1h3.6a1 1 0 0 1 1 1V5"></path>
                                            <path d="M4.2 6.2h15.6"></path>
                                            <path d="M6.4 6.2l.9 12.4a1.4 1.4 0 0 0 1.4 1.3h6.6a1.4 1.4 0 0 0 1.4-1.3l.9-12.4"></path>
                                            <path d="M10 9.2v7.4"></path>
                                            <path d="M12 9.2v7.4"></path>
                                            <path d="M14 9.2v7.4"></path>
                                        </svg>
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (($fotosPaginas ?? 1) > 1): ?>
                        <?php
                        $fotosPagina = (int) ($fotosPagina ?? 1);
                        $fotosPaginas = (int) $fotosPaginas;
                        $linkFotos = static function (int $pagina) use ($eventoId): string {
                            $url = '/eventos/' . $eventoId . '?aba=fotos';
                            if ($pagina > 1) {
                                $url .= '&pagina=' . $pagina;
                            }
                            return $url;
                        };
                        ?>
                        <nav class="notice-pager event-photo-pager" aria-label="Paginação de fotos">
                            <?php if ($fotosPagina > 1): ?>
                                <a href="<?= e($linkFotos($fotosPagina - 1)) ?>">Anterior</a>
                            <?php else: ?>
                                <button type="button" disabled>Anterior</button>
                            <?php endif; ?>
                            <span class="notice-pager-status">
                                Página
                                <select data-photo-page aria-label="Página">
                                    <?php for ($numero = 1; $numero <= $fotosPaginas; $numero++): ?>
                                        <option value="<?= e($linkFotos($numero)) ?>" <?= $numero === $fotosPagina ? 'selected' : '' ?>><?= $numero ?></option>
                                    <?php endfor; ?>
                                </select>
                                de <?= $fotosPaginas ?>
                            </span>
                            <?php if ($fotosPagina < $fotosPaginas): ?>
                                <a href="<?= e($linkFotos($fotosPagina + 1)) ?>">Próxima</a>
                            <?php else: ?>
                                <button type="button" disabled>Próxima</button>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>

        <div id="event-photo-modal" class="event-photo-modal" hidden aria-hidden="true">
            <div class="event-photo-backdrop" data-close-photo></div>
            <button type="button" class="event-photo-nav event-photo-nav--prev" data-photo-step="-1" hidden aria-label="Foto anterior">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M15 6l-6 6 6 6"></path>
                </svg>
            </button>
            <div
                class="event-photo-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="event-photo-title"
            >
                <header class="event-photo-head">
                    <span class="user-table-avatar" aria-hidden="true">
                        <img id="event-photo-avatar" alt="" hidden>
                        <span id="event-photo-avatar-icon" class="icon icon-user"></span>
                    </span>
                    <h2 id="event-photo-title"></h2>
                    <button type="button" class="user-details-close" data-close-photo aria-label="Fechar">×</button>
                </header>
                <img id="event-photo-image" alt="">
                <div class="event-photo-caption" id="event-photo-caption" hidden>
                    <p id="event-photo-text" hidden></p>
                    <form id="event-photo-delete" method="post" action="#" hidden>
                        <?= csrfField() ?>
                        <button type="submit" class="event-photo-delete">Excluir</button>
                    </form>
                </div>
            </div>
            <button type="button" class="event-photo-nav event-photo-nav--next" data-photo-step="1" hidden aria-label="Próxima foto">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M9 6l6 6-6 6"></path>
                </svg>
            </button>
        </div>

        <div
            id="photo-delete-modal"
            class="series-choice-modal event-photo-confirm"
            hidden
            aria-hidden="true"
        >
            <div class="series-choice-backdrop" data-close-photo-delete></div>
            <div
                class="series-choice-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="photo-delete-title"
            >
                <button type="button" class="user-details-close" data-close-photo-delete aria-label="Fechar">×</button>
                <h2 id="photo-delete-title">Excluir foto</h2>
                <p>Esta ação não poderá ser desfeita.</p>
                <form
                    id="photo-delete-form"
                    method="post"
                    action="#"
                    class="series-choice-actions"
                >
                    <?= csrfField() ?>
                    <input type="hidden" name="pagina" value="<?= (int) ($fotosPagina ?? 1) ?>">
                    <button type="button" class="button button-secondary" data-close-photo-delete>Cancelar</button>
                    <button type="submit" class="button button-primary">Excluir</button>
                </form>
            </div>
        </div>

        <?php if ($podeGerirEvento && !empty($participantes)): ?>
            <div
                id="participant-actions-menu"
                class="user-actions-menu"
                role="menu"
                hidden
            >
                <form
                    method="post"
                    action="#"
                    class="user-actions-form"
                    id="participant-approve-form"
                >
                    <?= csrfField() ?>
                    <input type="hidden" name="status" value="aprovado">
                    <button type="submit" class="user-actions-item" role="menuitem">
                        Aprovar
                    </button>
                </form>
                <form
                    method="post"
                    action="#"
                    class="user-actions-form"
                    id="participant-pending-form"
                >
                    <?= csrfField() ?>
                    <input type="hidden" name="status" value="pendente">
                    <button type="submit" class="user-actions-item" role="menuitem">
                        Tornar pendente
                    </button>
                </form>
                <form
                    method="post"
                    action="#"
                    class="user-actions-form"
                    id="participant-suplente-form"
                >
                    <?= csrfField() ?>
                    <input type="hidden" name="suplente" id="participant-suplente-value" value="1">
                    <button type="submit" class="user-actions-item" role="menuitem" id="participant-suplente-button">
                        Marcar como suplente
                    </button>
                </form>
                <button type="button" class="user-actions-item" role="menuitem" id="participant-remove-button">
                    Remover inscrição
                </button>
            </div>

            <div
                id="participant-remove-modal"
                class="series-choice-modal"
                hidden
                aria-hidden="true"
            >
                <div class="series-choice-backdrop" data-close-participant-remove></div>
                <div
                    class="series-choice-dialog"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="participant-remove-title"
                >
                    <button type="button" class="user-details-close" data-close-participant-remove aria-label="Fechar">×</button>
                    <h2 id="participant-remove-title">Remover inscrição</h2>
                    <p>Tem certeza que deseja remover “<strong id="participant-remove-name"></strong>” do evento?</p>
                    <form
                        id="participant-remove-form"
                        method="post"
                        action="#"
                        class="series-choice-actions"
                    >
                        <?= csrfField() ?>
                        <button type="button" class="button button-secondary" data-close-participant-remove>Cancelar</button>
                        <button type="submit" class="button button-primary">Remover</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($podeGerirEvento && !$eventoEncerrado): ?>
            <div class="event-form-divider"></div>

            <div class="event-form-actions">
                <a
                    class="button button-secondary"
                    href="/eventos/<?= $eventoId ?>/editar"
                >
                    Editar evento
                </a>

                <?php if ($podeExcluirEvento): ?>
                    <form
                        id="form-excluir-evento"
                        method="post"
                        action="/eventos/<?= $eventoId ?>/excluir"
                    >
                        <?= csrfField() ?>
                        <?php if ($perguntarSerie): ?>
                            <input type="hidden" name="excluir_serie" id="excluir_serie" value="atual">
                        <?php endif; ?>

                        <button
                            class="button button-secondary"
                            type="submit"
                        >
                            Excluir evento
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <?php if ($podeExcluirEvento): ?>
            <div
                id="delete-choice-modal"
                class="series-choice-modal"
                hidden
                aria-hidden="true"
            >
                <div class="series-choice-backdrop" data-close-delete-choice></div>
                <div
                    class="series-choice-dialog"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="delete-choice-title"
                >
                    <button
                        type="button"
                        class="user-details-close"
                        data-close-delete-choice
                        aria-label="Fechar"
                    >×</button>
                    <?php if ($perguntarSerie): ?>
                        <h2 id="delete-choice-title">Excluir recorrência</h2>
                        <p>Ocorrências em andamento ou encerradas permanecem. O que você deseja excluir?</p>
                        <div class="series-choice-actions is-stacked">
                            <button type="button" class="button button-secondary" id="delete-choice-current">
                                Apenas esta ocorrência
                            </button>
                            <button type="button" class="button button-secondary" id="delete-choice-future">
                                Esta e as seguintes
                            </button>
                            <button type="button" class="button button-primary" id="delete-choice-active">
                                Todas as ocorrências ativas
                            </button>
                        </div>
                    <?php else: ?>
                        <h2 id="delete-choice-title">Excluir evento</h2>
                        <p>Esta ação não poderá ser desfeita.</p>
                        <div class="series-choice-actions">
                            <button type="button" class="button button-secondary" data-close-delete-choice>
                                Cancelar
                            </button>
                            <button type="button" class="button button-primary" id="delete-choice-confirm">
                                Excluir
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </article>

    <div
        id="participant-bio-modal"
        class="user-details-modal"
        hidden
        aria-hidden="true"
    >
        <div class="user-details-backdrop" data-close-bio></div>
        <div
            class="user-details-dialog profile-card"
            role="dialog"
            aria-modal="true"
            aria-labelledby="participant-bio-title"
        >
            <button
                type="button"
                class="user-details-close"
                aria-label="Fechar bio"
                data-close-bio
            >
                ×
            </button>

            <div class="profile-photo-field user-details-header">
                <span class="profile-photo-preview" aria-hidden="true">
                    <img id="participant-bio-photo" src="" alt="" hidden>
                    <span class="icon icon-user" id="participant-bio-photo-fallback"></span>
                </span>
                <div class="user-details-heading">
                    <h2 id="participant-bio-title"></h2>
                    <p id="participant-bio-username" class="lede"></p>
                    <p id="participant-bio-member-since" class="member-since"></p>
                </div>
            </div>

            <div class="profile-current-data">
                <div>
                    <span class="profile-label">Nome</span>
                    <p id="participant-bio-name"></p>
                </div>
                <div>
                    <span class="profile-label">Nível</span>
                    <p id="participant-bio-level"></p>
                </div>
                <div>
                    <span class="profile-label">ID/Nome Mahjong Soul</span>
                    <p id="participant-bio-mahjong-soul"></p>
                </div>
                <div>
                    <span class="profile-label">ID/Nome Riichi City</span>
                    <p id="participant-bio-riichi-city"></p>
                </div>
                <div>
                    <span class="profile-label">ID/Nome Tenhou</span>
                    <p id="participant-bio-tenhou"></p>
                </div>
                <div>
                    <span class="profile-label">Discord</span>
                    <p id="participant-bio-discord"></p>
                </div>
            </div>

            <div class="user-details-bio">
                <span class="profile-label">Bio</span>
                <p id="participant-bio-text"></p>
            </div>
        </div>
    </div>

    <?php if ($mostraPartidas): ?>
        <div
            id="match-delete-modal"
            class="series-choice-modal"
            hidden
            aria-hidden="true"
        >
            <div class="series-choice-backdrop" data-close-match-delete></div>
            <div
                class="series-choice-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="match-delete-title"
            >
                <button type="button" class="user-details-close" data-close-match-delete aria-label="Fechar">×</button>
                <h2 id="match-delete-title">Excluir partida</h2>
                <p>Esta ação não poderá ser desfeita.</p>
                <form
                    id="match-delete-form"
                    method="post"
                    action="#"
                    class="series-choice-actions"
                >
                    <?= csrfField() ?>
                    <button type="button" class="button button-secondary" data-close-match-delete>Cancelar</button>
                    <button type="submit" class="button button-primary">Excluir</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const formExcluir = document.getElementById('form-excluir-evento');
        const deleteModal = document.getElementById('delete-choice-modal');
        if (!formExcluir || !deleteModal) {
            return;
        }

        function abrirExclusao() {
            deleteModal.hidden = false;
            deleteModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('series-choice-open');
            const foco = document.getElementById('delete-choice-active')
                || document.getElementById('delete-choice-confirm');
            if (foco) {
                foco.focus();
            }
        }

        function fecharExclusao() {
            deleteModal.hidden = true;
            deleteModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('series-choice-open');
        }

        function enviarExclusao(escopo) {
            const input = document.getElementById('excluir_serie');
            if (input) {
                input.value = escopo;
            }
            fecharExclusao();
            formExcluir.submit();
        }

        formExcluir.addEventListener('submit', function (event) {
            event.preventDefault();
            abrirExclusao();
        });

        const apenasAtual = document.getElementById('delete-choice-current');
        const seguintes = document.getElementById('delete-choice-future');
        const ativas = document.getElementById('delete-choice-active');
        const confirmar = document.getElementById('delete-choice-confirm');
        if (apenasAtual) {
            apenasAtual.addEventListener('click', function () {
                enviarExclusao('atual');
            });
        }
        if (seguintes) {
            seguintes.addEventListener('click', function () {
                enviarExclusao('seguintes');
            });
        }
        if (ativas) {
            ativas.addEventListener('click', function () {
                enviarExclusao('ativas');
            });
        }
        if (confirmar) {
            confirmar.addEventListener('click', function () {
                enviarExclusao('atual');
            });
        }
        deleteModal.querySelectorAll('[data-close-delete-choice]').forEach(function (el) {
            el.addEventListener('click', fecharExclusao);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !deleteModal.hidden) {
                fecharExclusao();
            }
        });
    });

    document.addEventListener('DOMContentLoaded', function () {
        function paintPager(nav, page, pages, onPick) {
            if (!nav) {
                return;
            }
            nav.hidden = pages < 2;
            nav.innerHTML = '';
            if (pages < 2) {
                return;
            }

            function addButton(label, picked, current, disabled) {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = label;
                if (current) {
                    button.setAttribute('aria-current', 'page');
                }
                if (disabled) {
                    button.disabled = true;
                } else {
                    button.addEventListener('click', function () {
                        onPick(picked);
                    });
                }
                nav.appendChild(button);
            }

            addButton('Anterior', page - 1, false, page <= 1);
            for (let number = 1; number <= pages; number += 1) {
                addButton(String(number), number, number === page, false);
            }
            addButton('Próxima', page + 1, false, page >= pages);
        }

        function showPage(items, matched, pageSize, page) {
            const pages = Math.max(1, Math.ceil(matched.length / pageSize));
            const safePage = Math.min(Math.max(page, 1), pages);
            const start = (safePage - 1) * pageSize;
            items.forEach(function (item) {
                const index = matched.indexOf(item);
                item.hidden = index < 0 || index < start || index >= start + pageSize;
            });
            return { page: safePage, pages: pages };
        }

        function closeRowActions() {
            const actionsMenu = document.getElementById('participant-actions-menu');
            if (actionsMenu) {
                actionsMenu.hidden = true;
            }
            document.querySelectorAll('.event-actions-trigger[aria-expanded="true"]').forEach(function (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            });
        }

        const participantSearch = document.getElementById('participant-search');
        const participantSearchEmpty = document.getElementById('participant-search-empty');
        const participantPager = document.getElementById('participant-pager');
        if (participantSearch && participantPager) {
            const participantList = document.querySelector('#panel-inscritos .event-participants-list');
            const participantRows = Array.prototype.slice.call(
                document.querySelectorAll('#panel-inscritos .event-participant:not([data-pending])')
            );
            const pendingRows = Array.prototype.slice.call(
                document.querySelectorAll('#panel-inscritos .event-participant[data-pending]')
            );
            const pendingGroup = document.getElementById('pending-group');
            let participantPage = 1;

            function fold(value) {
                return (value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
            }

            function rank(row, term) {
                const username = fold(row.dataset.username);
                const name = fold(row.dataset.name);
                if (username === term) {
                    return 0;
                }
                if (name === term) {
                    return 1;
                }
                if (username.indexOf(term) === 0) {
                    return 2;
                }
                if (name.indexOf(term) === 0) {
                    return 3;
                }
                return 4;
            }

            function matchedRows(rows) {
                return rows.filter(function (row) {
                    return row.dataset.matched !== '0';
                });
            }

            function orderedParticipants() {
                return matchedRows(pendingRows).concat(matchedRows(participantRows));
            }

            function applyParticipants(page, scroll) {
                const ordered = orderedParticipants();
                const state = showPage(pendingRows.concat(participantRows), ordered, 8, page);
                participantPage = state.page;
                if (pendingGroup) {
                    pendingGroup.hidden = !pendingRows.some(function (row) {
                        return !row.hidden;
                    });
                }
                paintPager(participantPager, state.page, state.pages, function (picked) {
                    applyParticipants(picked, true);
                    closeRowActions();
                });
                if (scroll) {
                    participantSearch.scrollIntoView({ block: 'start', behavior: 'smooth' });
                }
            }

            function filterParticipants() {
                const term = fold(participantSearch.value.trim());
                let visible = 0;
                function matches(row) {
                    const username = fold(row.dataset.username);
                    const name = fold(row.dataset.name);
                    return term === ''
                        || username.indexOf(term) !== -1
                        || name.indexOf(term) !== -1;
                }
                pendingRows.forEach(function (row) {
                    const match = matches(row);
                    row.dataset.matched = match ? '1' : '0';
                    if (match) {
                        visible += 1;
                    }
                });
                participantRows.forEach(function (row, index) {
                    const match = matches(row);
                    row.dataset.matched = match ? '1' : '0';
                    row.dataset.order = String(index);
                    if (match) {
                        visible += 1;
                    }
                });
                participantRows.sort(function (a, b) {
                    if (term === '') {
                        return Number(a.dataset.order) - Number(b.dataset.order);
                    }
                    const matchDiff = Number(a.dataset.matched) - Number(b.dataset.matched);
                    if (matchDiff !== 0) {
                        return matchDiff * -1;
                    }
                    return rank(a, term) - rank(b, term);
                });
                if (participantList) {
                    participantRows.forEach(function (row) {
                        participantList.insertBefore(row, participantSearchEmpty);
                    });
                }
                if (participantSearchEmpty) {
                    participantSearchEmpty.hidden = term === '' || visible > 0;
                }
                applyParticipants(1, false);
                closeRowActions();
            }

            participantSearch.addEventListener('input', filterParticipants);
            filterParticipants();
        }

        const matchPager = document.getElementById('match-pager');
        if (matchPager) {
            const matchCards = Array.prototype.slice.call(
                document.querySelectorAll('#panel-partidas .event-match-card')
            );
            let matchPage = 1;

            function applyMatches(page, scroll) {
                const state = showPage(matchCards, matchCards, 5, page);
                matchPage = state.page;
                paintPager(matchPager, state.page, state.pages, function (picked) {
                    applyMatches(picked, true);
                });
                if (scroll) {
                    const anchor = document.querySelector('.event-match-add');
                    if (anchor) {
                        anchor.scrollIntoView({ block: 'start', behavior: 'smooth' });
                    }
                }
            }

            applyMatches(1, false);
        }

        const modal = document.getElementById('participant-bio-modal');
        if (!modal) {
            return;
        }

        function fillText(id, value, fallback) {
            const el = document.getElementById(id);
            if (!el) {
                return;
            }
            const text = (value || '').trim();
            el.textContent = text !== '' ? text : fallback;
            el.classList.toggle('is-empty', text === '');
        }

        function openBio(trigger) {
            const nickname = (trigger.dataset.nickname || trigger.dataset.username || '').trim();
            const realName = (trigger.dataset.realName || '').trim();
            const photo = (trigger.dataset.photo || '').trim();
            const since = (trigger.dataset.memberSince || '').trim();
            const photoImg = document.getElementById('participant-bio-photo');
            const photoFallback = document.getElementById('participant-bio-photo-fallback');
            const memberSinceEl = document.getElementById('participant-bio-member-since');

            fillText('participant-bio-title', realName !== '' ? realName : nickname, 'Participante');
            fillText('participant-bio-username', nickname !== '' ? '@' + nickname : '', '');
            fillText('participant-bio-name', realName, 'Não informado');
            fillText('participant-bio-level', trigger.dataset.level, 'Não informado');
            fillText('participant-bio-mahjong-soul', trigger.dataset.mahjongSoul, 'Não informado');
            fillText('participant-bio-riichi-city', trigger.dataset.riichiCity, 'Não informado');
            fillText('participant-bio-tenhou', trigger.dataset.tenhou, 'Não informado');
            fillText('participant-bio-discord', trigger.dataset.discord, 'Não informado');
            fillText(
                'participant-bio-text',
                trigger.dataset.bio,
                'Este usuário ainda não escreveu uma bio.'
            );

            if (memberSinceEl) {
                memberSinceEl.textContent = since !== '' ? 'Membro desde ' + since : '';
                memberSinceEl.hidden = since === '';
            }

            if (photoImg && photoFallback) {
                if (photo) {
                    photoImg.src = photo;
                    photoImg.hidden = false;
                    photoFallback.hidden = true;
                } else {
                    photoImg.removeAttribute('src');
                    photoImg.hidden = true;
                    photoFallback.hidden = false;
                }
            }

            document.body.appendChild(modal);
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('user-details-open');
        }

        function closeBio() {
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('user-details-open');
        }

        document.querySelectorAll('[data-open-bio]').forEach(function (button) {
            button.addEventListener('click', function () {
                openBio(button);
            });
        });

        modal.addEventListener('click', function (event) {
            if (event.target.closest('[data-close-bio]')) {
                closeBio();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modal.hidden) {
                closeBio();
            }
        });

        const actionsMenu = document.getElementById('participant-actions-menu');
        const approveForm = document.getElementById('participant-approve-form');
        const pendingForm = document.getElementById('participant-pending-form');
        const suplenteForm = document.getElementById('participant-suplente-form');
        const suplenteInput = document.getElementById('participant-suplente-value');
        const suplenteButton = document.getElementById('participant-suplente-button');
        let activeActionsTrigger = null;

        function closeParticipantActions() {
            if (!actionsMenu) {
                return;
            }
            actionsMenu.hidden = true;
            if (activeActionsTrigger) {
                activeActionsTrigger.setAttribute('aria-expanded', 'false');
                activeActionsTrigger = null;
            }
        }

        function openParticipantActions(trigger) {
            if (!actionsMenu || !approveForm || !pendingForm || !suplenteForm || !suplenteInput || !suplenteButton) {
                return;
            }
            const action = '/eventos/' + trigger.dataset.eventId
                + '/participantes/' + trigger.dataset.participantId
                + '/status';
            const status = trigger.dataset.status || '';
            const cancelada = status === 'cancelado';
            const suplente = trigger.dataset.suplente === '1';

            approveForm.action = action;
            pendingForm.action = action;
            suplenteForm.action = action;
            approveForm.hidden = cancelada || status === 'aprovado';
            pendingForm.hidden = cancelada || status === 'pendente';
            suplenteForm.hidden = cancelada;
            suplenteInput.value = suplente ? '0' : '1';
            suplenteButton.textContent = suplente ? 'Remover suplente' : 'Marcar como suplente';

            if (activeActionsTrigger && activeActionsTrigger !== trigger) {
                activeActionsTrigger.setAttribute('aria-expanded', 'false');
            }

            actionsMenu.hidden = false;
            const rect = trigger.getBoundingClientRect();
            const menuWidth = actionsMenu.offsetWidth;
            const menuHeight = actionsMenu.offsetHeight;
            let left = rect.right - menuWidth;
            let top = rect.bottom + 6;

            if (left < 8) {
                left = 8;
            }
            if (left + menuWidth > window.innerWidth - 8) {
                left = window.innerWidth - menuWidth - 8;
            }
            if (top + menuHeight > window.innerHeight - 8) {
                top = rect.top - menuHeight - 6;
            }

            actionsMenu.style.left = left + 'px';
            actionsMenu.style.top = top + 'px';
            activeActionsTrigger = trigger;
            trigger.setAttribute('aria-expanded', 'true');
        }

        document.querySelectorAll('.event-actions-trigger').forEach(function (trigger) {
            trigger.addEventListener('click', function (event) {
                event.stopPropagation();
                if (activeActionsTrigger === trigger && actionsMenu && !actionsMenu.hidden) {
                    closeParticipantActions();
                    return;
                }
                openParticipantActions(trigger);
            });
        });

        document.addEventListener('click', function (event) {
            if (
                !actionsMenu ||
                actionsMenu.hidden ||
                event.target.closest('#participant-actions-menu') ||
                event.target.closest('.event-actions-trigger')
            ) {
                return;
            }
            closeParticipantActions();
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeParticipantActions();
            }
        });

        window.addEventListener('resize', closeParticipantActions);
        window.addEventListener('scroll', closeParticipantActions, true);

        const removeButton = document.getElementById('participant-remove-button');
        const removeModal = document.getElementById('participant-remove-modal');
        const removeForm = document.getElementById('participant-remove-form');
        const removeName = document.getElementById('participant-remove-name');

        function closeParticipantRemove() {
            if (!removeModal) {
                return;
            }
            removeModal.hidden = true;
            removeModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('series-choice-open');
        }

        function openParticipantRemove() {
            if (!activeActionsTrigger || !removeModal || !removeForm || !removeName) {
                return;
            }
            const trigger = activeActionsTrigger;
            removeForm.action = '/eventos/' + trigger.dataset.eventId
                + '/participantes/' + trigger.dataset.participantId
                + '/remover';
            removeName.textContent = trigger.dataset.label || 'este usuário';
            closeParticipantActions();
            removeModal.hidden = false;
            removeModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('series-choice-open');
            const confirm = removeForm.querySelector('[type="submit"]');
            if (confirm) {
                confirm.focus();
            }
        }

        if (removeButton) {
            removeButton.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                openParticipantRemove();
            });
        }

        if (removeModal) {
            removeModal.addEventListener('click', function (event) {
                if (event.target.closest('[data-close-participant-remove]')) {
                    closeParticipantRemove();
                }
            });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeParticipantRemove();
            }
        });

        const unregisterModal = document.getElementById('unregister-modal');
        const unregisterForm = document.getElementById('unregister-form');
        const unregisterConfirm = document.getElementById('unregister-confirm');

        function closeUnregister() {
            if (!unregisterModal || unregisterModal.hidden) {
                return;
            }
            unregisterModal.hidden = true;
            unregisterModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('series-choice-open');
            const trigger = unregisterForm ? unregisterForm.querySelector('[data-registration-action]') : null;
            if (trigger) {
                trigger.focus();
            }
        }

        function openUnregister() {
            if (!unregisterModal) {
                return;
            }
            unregisterModal.hidden = false;
            unregisterModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('series-choice-open');
            const back = unregisterModal.querySelector('.button-secondary');
            if (back) {
                back.focus();
            }
        }

        if (unregisterModal) {
            unregisterModal.addEventListener('click', function (event) {
                if (event.target.closest('[data-close-unregister]')) {
                    closeUnregister();
                }
            });
        }

        if (unregisterConfirm && unregisterForm) {
            unregisterConfirm.addEventListener('click', function () {
                unregisterForm.dataset.confirmed = '1';
                if (typeof unregisterForm.requestSubmit === 'function') {
                    unregisterForm.requestSubmit();
                } else {
                    unregisterForm.submit();
                }
            });
        }

        document.querySelectorAll('[data-registration-form]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.hasAttribute('data-registration-confirm') && form.dataset.confirmed !== '1') {
                    event.preventDefault();
                    openUnregister();
                    return;
                }
                if (form.dataset.sent === '1') {
                    event.preventDefault();
                    return;
                }
                form.dataset.sent = '1';
                window.setTimeout(function () {
                    form.querySelectorAll('button').forEach(function (button) {
                        button.disabled = true;
                    });
                    if (unregisterConfirm) {
                        unregisterConfirm.disabled = true;
                    }
                }, 0);
            });
        });

        const registrationWait = document.querySelector('[data-registration-wait]');
        const registrationAction = document.querySelector('[data-registration-action]');
        if (registrationWait && registrationAction) {
            let restante = Number(registrationWait.dataset.registrationWait) || 0;
            function textoEspera(segundos) {
                return 'Aguarde ' + segundos + ' ' + (segundos === 1 ? 'segundo' : 'segundos') + ' para alterar a inscrição.';
            }
            function atualizarEspera() {
                if (restante <= 0) {
                    registrationAction.disabled = false;
                    registrationWait.hidden = true;
                    registrationWait.textContent = '';
                    return;
                }
                registrationAction.disabled = true;
                registrationWait.hidden = false;
                registrationWait.textContent = textoEspera(restante);
            }
            atualizarEspera();
            if (restante > 0) {
                const esperaTimer = window.setInterval(function () {
                    restante -= 1;
                    atualizarEspera();
                    if (restante <= 0) {
                        window.clearInterval(esperaTimer);
                    }
                }, 1000);
            }
        }

        const eventTabs = Array.from(document.querySelectorAll('.event-show-tab'));
        const eventPanels = Array.from(document.querySelectorAll('[data-event-panel]'));

        function selecionarAba(nome) {
            eventTabs.forEach(function (tab) {
                const ativo = tab.dataset.tab === nome;
                tab.setAttribute('aria-selected', ativo ? 'true' : 'false');
                tab.tabIndex = ativo ? 0 : -1;
            });
            eventPanels.forEach(function (panel) {
                panel.hidden = panel.dataset.eventPanel !== nome;
            });
        }

        eventTabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                selecionarAba(tab.dataset.tab || 'inscritos');
            });
        });

        const photoModal = document.getElementById('event-photo-modal');
        const photoImage = document.getElementById('event-photo-image');
        const photoTitle = document.getElementById('event-photo-title');
        const photoText = document.getElementById('event-photo-text');
        const photoCaption = document.getElementById('event-photo-caption');
        const photoDelete = document.getElementById('event-photo-delete');
        const photoAvatar = document.getElementById('event-photo-avatar');
        const photoAvatarIcon = document.getElementById('event-photo-avatar-icon');
        const photoPrev = photoModal ? photoModal.querySelector('.event-photo-nav--prev') : null;
        const photoNext = photoModal ? photoModal.querySelector('.event-photo-nav--next') : null;
        const photoTiles = Array.from(document.querySelectorAll('[data-photo-open]'));
        let photoIndex = -1;

        function showPhoto(index) {
            const button = photoTiles[index];
            if (!photoModal || !photoImage || !photoTitle || !photoText || !photoCaption || !photoDelete || !button) {
                return;
            }
            photoIndex = index;
            const name = button.dataset.name || 'Participante';
            const description = button.dataset.description || '';
            const avatar = button.dataset.avatar || '';
            photoImage.src = button.dataset.src || '';
            photoImage.alt = 'Foto enviada por ' + name;
            photoTitle.textContent = name;
            photoText.textContent = description;
            photoText.hidden = description === '';
            if (photoAvatar && photoAvatarIcon) {
                if (avatar !== '') {
                    photoAvatar.src = avatar;
                    photoAvatar.hidden = false;
                    photoAvatarIcon.hidden = true;
                } else {
                    photoAvatar.removeAttribute('src');
                    photoAvatar.hidden = true;
                    photoAvatarIcon.hidden = false;
                }
            }
            if (button.dataset.delete) {
                photoDelete.action = button.dataset.delete;
                photoDelete.hidden = false;
            } else {
                photoDelete.action = '#';
                photoDelete.hidden = true;
            }
            photoCaption.hidden = description === '' && photoDelete.hidden;
            if (photoPrev) {
                photoPrev.hidden = index <= 0;
            }
            if (photoNext) {
                photoNext.hidden = index >= photoTiles.length - 1;
            }
        }

        function openPhoto(button) {
            const index = photoTiles.indexOf(button);
            if (!photoModal || index < 0) {
                return;
            }
            showPhoto(index);
            photoModal.hidden = false;
            photoModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('series-choice-open');
            const close = photoModal.querySelector('.user-details-close');
            if (close) {
                close.focus();
            }
        }

        function stepPhoto(step) {
            const target = photoIndex + step;
            if (target < 0 || target >= photoTiles.length) {
                return;
            }
            showPhoto(target);
        }

        function closePhoto() {
            if (!photoModal) {
                return;
            }
            photoModal.hidden = true;
            photoModal.setAttribute('aria-hidden', 'true');
            if (photoImage) {
                photoImage.removeAttribute('src');
            }
            document.body.classList.remove('series-choice-open');
        }

        photoTiles.forEach(function (button) {
            button.addEventListener('click', function () {
                openPhoto(button);
            });
        });

        document.querySelectorAll('[data-photo-page]').forEach(function (select) {
            select.addEventListener('change', function () {
                if (select.value) {
                    window.location.href = select.value;
                }
            });
        });

        const photoDeleteModal = document.getElementById('photo-delete-modal');
        const photoDeleteForm = document.getElementById('photo-delete-form');

        function openPhotoDelete(action) {
            if (!photoDeleteModal || !photoDeleteForm || !action) {
                return;
            }
            photoDeleteForm.action = action;
            photoDeleteModal.hidden = false;
            photoDeleteModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('series-choice-open');
            const cancel = photoDeleteModal.querySelector('.button-secondary');
            if (cancel) {
                cancel.focus();
            }
        }

        function closePhotoDelete() {
            if (!photoDeleteModal) {
                return;
            }
            photoDeleteModal.hidden = true;
            photoDeleteModal.setAttribute('aria-hidden', 'true');
            if (!photoModal || photoModal.hidden) {
                document.body.classList.remove('series-choice-open');
            }
        }

        document.querySelectorAll('[data-delete-photo]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                openPhotoDelete(button.dataset.deletePhoto || '');
            });
        });

        if (photoDelete) {
            photoDelete.addEventListener('submit', function (event) {
                event.preventDefault();
                openPhotoDelete(photoDelete.action || '');
            });
        }

        if (photoDeleteModal) {
            photoDeleteModal.addEventListener('click', function (event) {
                if (event.target.closest('[data-close-photo-delete]')) {
                    closePhotoDelete();
                }
            });
        }

        if (photoModal) {
            photoModal.addEventListener('click', function (event) {
                const stepButton = event.target.closest('[data-photo-step]');
                if (stepButton) {
                    const step = Number(stepButton.dataset.photoStep);
                    stepPhoto(step);
                    if (stepButton.hidden) {
                        const other = step < 0 ? photoNext : photoPrev;
                        const close = photoModal.querySelector('.user-details-close');
                        if (other && !other.hidden) {
                            other.focus();
                        } else if (close) {
                            close.focus();
                        }
                    }
                    return;
                }
                if (event.target.closest('[data-close-photo]')) {
                    closePhoto();
                }
            });
        }

        const matchDeleteModal = document.getElementById('match-delete-modal');
        const matchDeleteForm = document.getElementById('match-delete-form');

        function openMatchDelete(id) {
            if (!matchDeleteModal || !matchDeleteForm) {
                return;
            }
            matchDeleteForm.action = '/eventos/<?= $eventoId ?>/partidas/' + id + '/excluir';
            matchDeleteModal.hidden = false;
            matchDeleteModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('series-choice-open');
        }

        function closeMatchDelete() {
            if (!matchDeleteModal) {
                return;
            }
            matchDeleteModal.hidden = true;
            matchDeleteModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('series-choice-open');
        }

        document.querySelectorAll('[data-delete-match]').forEach(function (button) {
            button.addEventListener('click', function () {
                openMatchDelete(button.dataset.deleteMatch || '');
            });
        });

        if (matchDeleteModal) {
            matchDeleteModal.addEventListener('click', function (event) {
                if (event.target.closest('[data-close-match-delete]')) {
                    closeMatchDelete();
                }
            });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                if (unregisterModal && !unregisterModal.hidden) {
                    closeUnregister();
                    return;
                }
                if (photoDeleteModal && !photoDeleteModal.hidden) {
                    closePhotoDelete();
                    return;
                }
                closeMatchDelete();
                closePhoto();
                return;
            }
            if (photoDeleteModal && !photoDeleteModal.hidden) {
                return;
            }
            if (!photoModal || photoModal.hidden) {
                return;
            }
            if (event.key === 'ArrowLeft') {
                stepPhoto(-1);
            } else if (event.key === 'ArrowRight') {
                stepPhoto(1);
            }
        });

        document.querySelectorAll('[data-file-picker]').forEach(function (input) {
            const picker = input.closest('.file-picker');
            const nameEl = picker ? picker.querySelector('[data-file-name]') : null;
            const form = input.closest('form');
            const errorEl = form ? form.querySelector('[data-file-error]') : null;

            input.addEventListener('change', function () {
                const file = input.files && input.files[0];
                if (nameEl) {
                    nameEl.textContent = file ? file.name : 'Nenhum arquivo selecionado';
                }
                if (errorEl && file) {
                    errorEl.hidden = true;
                }
            });

            if (!form || !form.querySelector('[data-file-error]')) {
                return;
            }

            form.addEventListener('submit', function (event) {
                const file = input.files && input.files[0];
                if (file) {
                    return;
                }

                event.preventDefault();
                if (errorEl) {
                    errorEl.hidden = false;
                }
            });
        });
    });
</script>
