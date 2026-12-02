<?php
/** @var list<array<string, mixed>> $matches */
$detalhes = [];
$pendentes = [];
$aguardandoOutros = [];
$confirmadas = [];
$usuarioAtual = (int) ($user['id'] ?? 0);
foreach ($matches as $match) {
    $criou = (int) ($match['registrado_por'] ?? 0) === $usuarioAtual;
    $outrosPendentes = (int) ($match['outros_pendentes'] ?? 0) === 1;
    if (($match['validacao'] ?? '') === 'pendente') {
        $pendentes[] = $match;
    } elseif ($criou && $outrosPendentes) {
        $aguardandoOutros[] = $match;
    } else {
        $confirmadas[] = $match;
    }
}

$renderPartida = static function (array $match) use (&$detalhes): void {
    $formato = (string) ($match['formato'] ?? '');
    $modalidade = $formato !== ''
        ? eventModalidadeLabel($formato)
        : (string) ($match['modalidade'] ?? '');
    $quando = '—';
    if (!empty($match['criada_em'])) {
        try {
            $quando = (new DateTimeImmutable((string) $match['criada_em']))->format('d/m/Y · H:i');
        } catch (Exception) {
            $quando = (string) $match['criada_em'];
        }
    }
    $jogadoresMesa = $match['jogadores'];
    usort(
        $jogadoresMesa,
        static function (array $a, array $b): int {
            $colocacaoA = $a['colocacao'] ?? PHP_INT_MAX;
            $colocacaoB = $b['colocacao'] ?? PHP_INT_MAX;

            return ((int) $colocacaoA) <=> ((int) $colocacaoB);
        }
    );
    $nomes = [];
    foreach ($jogadoresMesa as $jogador) {
        $nomes[] = (string) $jogador['nome'];
    }
    $pendente = ($match['validacao'] ?? '') === 'pendente';
    $nomeEvento = (string) ($match['evento'] ?? '—');
    $matchId = (int) $match['id'];
    $jogadoresDetalhe = [];
    foreach ($match['jogadores'] as $jogador) {
        $jogadoresDetalhe[] = [
            'nome' => (string) $jogador['nome'],
            'pontuacao' => formatarPontuacao($jogador['pontuacao']),
            'colocacao' => $jogador['colocacao'] === null
                ? '—'
                : (string) $jogador['colocacao'] . 'º',
        ];
    }
    $fotoPartida = trim((string) ($match['foto'] ?? ''));
    if (
        $fotoPartida === ''
        || str_contains($fotoPartida, '..')
        || !str_starts_with($fotoPartida, '/uploads/eventos/')
    ) {
        $fotoPartida = '';
    }
    $detalhes[(string) $matchId] = [
        'modalidade' => $modalidade,
        'quando' => $quando,
        'foto' => $fotoPartida,
        'jogadores' => $jogadoresDetalhe,
    ];
    ?>
    <tr>
        <td>
            <button
                type="button"
                class="match-date"
                data-match-id="<?= $matchId ?>"
                aria-label="Ver partida de <?= e($quando) ?>"
            ><?= e($quando) ?></button>
        </td>
        <td class="match-event">
            <?php if (!empty($match['evento_id'])): ?>
                <a class="match-event-name" href="/eventos/<?= (int) $match['evento_id'] ?>" title="<?= e($nomeEvento) ?>"><?= e($nomeEvento) ?></a>
            <?php else: ?>
                <span class="match-event-name" title="<?= e($nomeEvento) ?>"><?= e($nomeEvento) ?></span>
            <?php endif; ?>
        </td>
        <td><?= e($modalidade) ?></td>
        <td><?= e(implode(' · ', $nomes)) ?></td>
        <td>
            <?php if ($pendente): ?>
                <span class="status is-pending">Pendente</span>
            <?php elseif (($match['validacao'] ?? '') === 'contestada'): ?>
                <span class="status is-off">Não aprovada</span>
            <?php else: ?>
                <span class="status is-on">Confirmada</span>
            <?php endif; ?>
        </td>
        <td class="actions-column">
            <button
                type="button"
                class="user-actions-trigger"
                aria-haspopup="menu"
                aria-expanded="false"
                aria-label="Ações da partida de <?= e($quando) ?>"
                data-match-id="<?= $matchId ?>"
                data-pending="<?= $pendente ? '1' : '0' ?>"
            >
                <span class="user-actions-dots" aria-hidden="true"></span>
            </button>
        </td>
    </tr>
    <?php
};
?>

<div class="matches-page">
<section class="page-head">
    <h1>Partidas</h1>
    <p class="lede">
        Partidas em que você foi incluído. As que ainda precisam da sua confirmação ficam separadas.
    </p>
</section>

<?php if ($matches === []): ?>
    <div class="empty">
        <p>Você ainda não está em nenhuma partida registrada.</p>
    </div>
<?php else: ?>
    <div id="matches-list">
        <?php if ($pendentes !== []): ?>
            <section class="event-pending-group matches-pending" aria-labelledby="matches-pending-title">
                <h2 id="matches-pending-title">Aguardando confirmação</h2>
                <div class="table-wrap">
                    <table class="data-table matches-table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Evento</th>
                                <th>Modalidade</th>
                                <th>Mesa</th>
                                <th>Situação</th>
                                <th class="actions-column"></th>
                            </tr>
                        </thead>
                        <tbody id="matches-pending-body">
                            <?php foreach ($pendentes as $match): ?>
                                <?php $renderPartida($match); ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($aguardandoOutros !== []): ?>
            <section class="event-pending-group matches-pending matches-waiting" aria-labelledby="matches-waiting-title">
                <h2 id="matches-waiting-title">Aguardando aprovação de outros jogadores</h2>
                <div class="table-wrap">
                    <table class="data-table matches-table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Evento</th>
                                <th>Modalidade</th>
                                <th>Mesa</th>
                                <th>Situação</th>
                                <th class="actions-column"></th>
                            </tr>
                        </thead>
                        <tbody id="matches-waiting-body">
                            <?php foreach ($aguardandoOutros as $match): ?>
                                <?php $renderPartida($match); ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($confirmadas !== []): ?>
            <div class="table-wrap">
                <table class="data-table matches-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Evento</th>
                            <th>Modalidade</th>
                            <th>Mesa</th>
                            <th>Situação</th>
                            <th class="actions-column"></th>
                        </tr>
                    </thead>
                    <tbody id="matches-table-body">
                        <?php foreach ($confirmadas as $match): ?>
                            <?php $renderPartida($match); ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($confirmadas !== []): ?>
    <div class="user-list-footer">
        <select id="matches-page-size" class="users-page-size" aria-label="Partidas por página">
            <option value="10" selected>Partidas por página 10</option>
            <option value="20">Partidas por página 20</option>
            <option value="50">Partidas por página 50</option>
        </select>
        <nav class="notice-pager" id="matches-pager" aria-label="Paginação de partidas" hidden></nav>
    </div>
    <?php endif; ?>

    <div
        id="match-actions-menu"
        class="user-actions-menu"
        role="menu"
        hidden
    >
        <button type="button" class="user-actions-item" role="menuitem" data-action="details">
            Ver partida
        </button>
        <form
            method="post"
            action="/partidas/0/validar"
            class="user-actions-form"
            id="match-validate-form"
        >
            <?= csrfField() ?>
            <input type="hidden" name="pagina" value="1">
            <input type="hidden" name="por_pagina" value="10">
            <button type="submit" class="user-actions-item" role="menuitem">
                Confirmar participação
            </button>
        </form>
        <button type="button" class="user-actions-item" role="menuitem" data-action="contest" hidden>
            Não aprovar participação
        </button>
    </div>

    <div
        id="match-contest-modal"
        class="series-choice-modal"
        hidden
        aria-hidden="true"
    >
        <div class="series-choice-backdrop" data-close-contest></div>
        <div
            class="series-choice-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="match-contest-title"
        >
            <button type="button" class="user-details-close" data-close-contest aria-label="Fechar">×</button>
            <h2 id="match-contest-title">Não aprovar participação</h2>
            <p>Explique o motivo. Ele será enviado a quem registrou a partida.</p>
            <form method="post" action="/partidas/0/contestar" id="match-contest-form" class="match-contest-form">
                <?= csrfField() ?>
                <input type="hidden" name="pagina" value="1">
                <input type="hidden" name="por_pagina" value="10">
                <label class="form-field" for="match-contest-reason">
                    Motivo
                    <textarea
                        id="match-contest-reason"
                        name="motivo"
                        maxlength="500"
                        required
                    ></textarea>
                </label>
                <div class="series-choice-actions">
                    <button type="button" class="button button-secondary" data-close-contest>Cancelar</button>
                    <button type="submit" class="button button-primary">Não aprovar participação</button>
                </div>
            </form>
        </div>
    </div>

    <div
        id="match-details-modal"
        class="user-details-modal"
        hidden
        aria-hidden="true"
    >
        <div class="user-details-backdrop" data-close-match></div>
        <div
            class="user-details-dialog profile-card match-details-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="match-details-title"
        >
            <button
                type="button"
                class="user-details-close"
                aria-label="Fechar detalhes"
                data-close-match
            >
                ×
            </button>
            <div class="user-details-heading">
                <h2 id="match-details-title">Partida</h2>
            </div>
            <div class="event-details">
                <div class="event-detail">
                    <span><strong>Data da partida:</strong> <span id="match-details-when"></span></span>
                </div>
                <div class="event-detail">
                    <span><strong>Modalidade:</strong> <span id="match-details-format"></span></span>
                </div>
            </div>
            <div class="table-wrap match-scoreboard">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Colocação</th>
                            <th>Jogador</th>
                            <th>Pontuação</th>
                        </tr>
                    </thead>
                    <tbody id="match-details-players"></tbody>
                </table>
            </div>
            <img id="match-details-photo" class="match-details-photo" alt="Foto da partida" hidden>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const list = document.getElementById('matches-list');
            const tableBody = document.getElementById('matches-table-body');
            const pageSizeSelect = document.getElementById('matches-page-size');
            const matchesPager = document.getElementById('matches-pager');
            const actionsMenu = document.getElementById('match-actions-menu');
            const validateForm = document.getElementById('match-validate-form');
            const contestButton = actionsMenu.querySelector('[data-action="contest"]');
            const contestModal = document.getElementById('match-contest-modal');
            const contestForm = document.getElementById('match-contest-form');
            const contestReason = document.getElementById('match-contest-reason');
            const detailsModal = document.getElementById('match-details-modal');
            const details = <?= json_encode($detalhes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
            if (!list || !actionsMenu || !validateForm || !contestButton || !contestModal || !contestForm || !contestReason || !detailsModal) {
                return;
            }

            const matchRows = tableBody ? Array.from(tableBody.querySelectorAll('tr')) : [];
            const listParams = new URLSearchParams(window.location.search);
            let activeTrigger = null;
            let currentPage = 1;

            const savedSize = listParams.get('por_pagina');
            if (pageSizeSelect && (savedSize === '10' || savedSize === '20' || savedSize === '50')) {
                pageSizeSelect.value = savedSize;
            }
            const savedPage = Number(listParams.get('pagina'));
            if (Number.isInteger(savedPage) && savedPage > 0) {
                currentPage = savedPage;
            }

            function pageSize() {
                if (!pageSizeSelect) {
                    return 10;
                }
                const value = Number(pageSizeSelect.value);
                return value === 20 || value === 50 ? value : 10;
            }

            function paintPager(page, pages) {
                matchesPager.hidden = pages < 2;
                matchesPager.replaceChildren();
                if (pages < 2) {
                    return;
                }

                function addStep(label, picked, disabled) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = label;
                    button.disabled = disabled;
                    if (!disabled) {
                        button.addEventListener('click', function () {
                            currentPage = picked;
                            closeActionsMenu();
                            showMatches(false);
                        });
                    }
                    matchesPager.appendChild(button);
                }

                addStep('Anterior', page - 1, page <= 1);

                const status = document.createElement('span');
                status.className = 'notice-pager-status';
                status.append('Página');

                const select = document.createElement('select');
                select.setAttribute('aria-label', 'Página');
                for (let number = 1; number <= pages; number += 1) {
                    const option = document.createElement('option');
                    option.value = String(number);
                    option.textContent = String(number);
                    option.selected = number === page;
                    select.appendChild(option);
                }
                select.addEventListener('change', function () {
                    currentPage = Number(select.value);
                    closeActionsMenu();
                    showMatches(false);
                });
                status.appendChild(select);
                status.append('de ' + pages);
                matchesPager.appendChild(status);

                addStep('Próxima', page + 1, page >= pages);
            }

            function showMatches(resetPage) {
                if (!pageSizeSelect || !matchesPager) {
                    return;
                }
                if (resetPage) {
                    currentPage = 1;
                }

                const size = pageSize();
                const pages = Math.max(1, Math.ceil(matchRows.length / size));
                if (currentPage > pages) {
                    currentPage = pages;
                }
                if (currentPage < 1) {
                    currentPage = 1;
                }
                const start = (currentPage - 1) * size;

                matchRows.forEach(function (row, index) {
                    row.hidden = index < start || index >= start + size;
                });

                paintPager(currentPage, pages);
            }

            function closeActionsMenu() {
                actionsMenu.hidden = true;
                if (activeTrigger) {
                    activeTrigger.setAttribute('aria-expanded', 'false');
                    activeTrigger = null;
                }
            }

            function openActionsMenu(trigger) {
                const matchId = trigger.dataset.matchId || '';
                const pending = trigger.dataset.pending === '1';

                validateForm.action = '/partidas/' + encodeURIComponent(matchId) + '/validar';
                validateForm.hidden = !pending;
                contestButton.hidden = !pending;

                const rect = trigger.getBoundingClientRect();
                actionsMenu.hidden = false;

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

                if (activeTrigger && activeTrigger !== trigger) {
                    activeTrigger.setAttribute('aria-expanded', 'false');
                }

                activeTrigger = trigger;
                trigger.setAttribute('aria-expanded', 'true');
            }

            function openDetails(trigger) {
                const match = details[trigger.dataset.matchId || ''];
                if (!match) {
                    return;
                }

                const format = document.getElementById('match-details-format');
                const when = document.getElementById('match-details-when');
                const players = document.getElementById('match-details-players');
                const photo = document.getElementById('match-details-photo');
                if (!format || !when || !players || !photo) {
                    return;
                }

                format.textContent = match.modalidade || '—';
                when.textContent = match.quando || '—';
                players.replaceChildren();
                (match.jogadores || []).forEach(function (jogador) {
                    const row = document.createElement('tr');
                    const nameCell = document.createElement('td');
                    const scoreCell = document.createElement('td');
                    const placeCell = document.createElement('td');
                    nameCell.textContent = jogador.nome || 'Participante';
                    scoreCell.textContent = jogador.pontuacao === '' || jogador.pontuacao == null ? '—' : String(jogador.pontuacao);
                    placeCell.textContent = jogador.colocacao || '—';
                    row.append(placeCell, nameCell, scoreCell);
                    players.appendChild(row);
                });
                if (match.foto) {
                    photo.src = match.foto;
                    photo.hidden = false;
                } else {
                    photo.removeAttribute('src');
                    photo.hidden = true;
                }

                closeActionsMenu();
                document.body.appendChild(detailsModal);
                detailsModal.hidden = false;
                detailsModal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('match-details-open');
            }

            function openContest(trigger) {
                const matchId = trigger.dataset.matchId || '';
                contestForm.action = '/partidas/' + encodeURIComponent(matchId) + '/contestar';
                contestForm.querySelector('[name="pagina"]').value = String(currentPage);
                contestForm.querySelector('[name="por_pagina"]').value = String(pageSize());
                contestReason.value = '';
                closeActionsMenu();
                document.body.appendChild(contestModal);
                contestModal.hidden = false;
                contestModal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('series-choice-open');
                contestReason.focus();
            }

            function closeContest() {
                contestModal.hidden = true;
                contestModal.setAttribute('aria-hidden', 'true');
                if (detailsModal.hidden) {
                    document.body.classList.remove('series-choice-open');
                }
            }

            function closeDetails() {
                detailsModal.hidden = true;
                detailsModal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('match-details-open');
            }

            list.addEventListener('click', function (event) {
                const dateButton = event.target.closest('.match-date');
                if (dateButton) {
                    openDetails(dateButton);
                    return;
                }

                const trigger = event.target.closest('.user-actions-trigger');
                if (!trigger) {
                    return;
                }

                event.stopPropagation();
                if (activeTrigger === trigger && !actionsMenu.hidden) {
                    closeActionsMenu();
                    return;
                }

                openActionsMenu(trigger);
            });

            actionsMenu.addEventListener('click', function (event) {
                const contest = event.target.closest('[data-action="contest"]');
                if (contest && activeTrigger) {
                    openContest(activeTrigger);
                    return;
                }
                const viewButton = event.target.closest('[data-action="details"]');
                if (!viewButton || !activeTrigger) {
                    return;
                }
                openDetails(activeTrigger);
            });

            detailsModal.addEventListener('click', function (event) {
                if (event.target.closest('[data-close-match]')) {
                    closeDetails();
                }
            });

            document.addEventListener('click', function (event) {
                if (
                    !actionsMenu.hidden &&
                    !event.target.closest('#match-actions-menu') &&
                    !event.target.closest('.user-actions-trigger')
                ) {
                    closeActionsMenu();
                }
            });

            contestModal.addEventListener('click', function (event) {
                if (event.target.closest('[data-close-contest]')) {
                    closeContest();
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key !== 'Escape') {
                    return;
                }
                if (!contestModal.hidden) {
                    closeContest();
                    return;
                }
                if (!detailsModal.hidden) {
                    closeDetails();
                    return;
                }
                closeActionsMenu();
            });

            window.addEventListener('resize', closeActionsMenu);
            window.addEventListener('scroll', closeActionsMenu, true);

            if (pageSizeSelect) {
                pageSizeSelect.addEventListener('change', function () {
                    closeActionsMenu();
                    showMatches(true);
                });
            }
            validateForm.addEventListener('submit', function () {
                validateForm.querySelector('[name="pagina"]').value = String(currentPage);
                validateForm.querySelector('[name="por_pagina"]').value = String(pageSize());
            });
            showMatches(false);
        });
    </script>
<?php endif; ?>
</div>
