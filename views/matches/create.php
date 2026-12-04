<?php
/** @var array<string, mixed> $evento */
/** @var list<array{id: int, username: string, name: string}> $choices */
/** @var list<string> $errors */
/** @var array{modalidade: string, pontuacao_inicial?: string, palitos_riichi?: string, seats: list<array{jogador: string, convidado: string, pontuacao: string}>} $old */
/** @var bool $selfListed */

$formats = matchFormatOptions();
$modalidade = (string) ($old['modalidade'] ?? '');
$seatCount = isset($formats[$modalidade]) ? matchFormatSeatCount($modalidade) : 0;
$pontuacaoInicial = (string) ($old['pontuacao_inicial'] ?? '');
$palitosRiichi = (string) ($old['palitos_riichi'] ?? '0');
$seats = $old['seats'] ?? [];
$eventoId = (int) $evento['id'];
$partidaId = (int) ($partidaId ?? 0);
$editando = $partidaId > 0;
$userId = (int) ($user['id'] ?? 0);
$selfName = trim((string) ($user['username'] ?? ''));
$selfRealName = trim((string) ($user['name'] ?? ''));
$choiceById = [];
foreach ($choices as $choice) {
    if ($choice['id'] === $userId) {
        continue;
    }
    $choiceById[$choice['id']] = $choice;
}
?>

<section class="event-form-page event-form-page--composer">
    <header class="event-form-header">
        <div class="page-title-row">
            <a class="page-back" href="/eventos/<?= $eventoId ?>">← Voltar para o evento</a>
            <h1><?= $editando ? 'Editar partida' : 'Registrar partida' ?></h1>
        </div>
        <p><?= e((string) $evento['titulo']) ?></p>
    </header>

    <?php if (!$selfListed): ?>
        <div class="flash flash-error" role="alert" data-static>
            Sua conta não está habilitada como participante.
        </div>
    <?php else: ?>
        <?php if ($errors !== []): ?>
            <div class="flash flash-error" role="alert">
                <strong>Confira os dados informados:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form class="event-form-card" method="post" action="/eventos/<?= $eventoId ?>/partidas/<?= $editando ? $partidaId . '/editar' : 'nova' ?>" id="match-form">
            <?= csrfField() ?>

            <div class="form-field">
                <label for="modalidade">Tipo de partida</label>
                <select id="modalidade" name="modalidade" required>
                    <option value="" <?= $modalidade === '' ? 'selected' : '' ?>>Selecione</option>
                    <?php foreach ($formats as $valor => $rotulo): ?>
                        <option value="<?= e($valor) ?>" <?= $modalidade === $valor ? 'selected' : '' ?>>
                            <?= e($rotulo) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="match-seats" <?= $seatCount > 0 ? '' : 'hidden' ?>>
                <div class="form-field">
                    <label for="pontuacao_inicial">Pontuação inicial</label>
                    <input
                        id="pontuacao_inicial"
                        name="pontuacao_inicial"
                        type="text"
                        inputmode="numeric"
                        pattern="\d+"
                        autocomplete="off"
                        placeholder="Ex.: 25000"
                        value="<?= e($pontuacaoInicial) ?>"
                        <?= $seatCount > 0 ? 'required' : '' ?>
                    >
                </div>

                <div class="match-seats">
                    <?php for ($i = 0; $i < 4; $i++): ?>
                        <?php
                        $seat = $seats[$i] ?? ['jogador' => '', 'convidado' => '', 'pontuacao' => ''];
                        $jogador = $i === 0 ? (string) $userId : (string) ($seat['jogador'] ?? '');
                        $convidado = (string) ($seat['convidado'] ?? '');
                        $pontuacao = (string) ($seat['pontuacao'] ?? '');
                        $ativo = $i < $seatCount;
                        $isGuest = $i > 0 && $jogador === 'convidado';
                        $picked = null;
                        if ($i > 0 && ctype_digit($jogador) && isset($choiceById[(int) $jogador])) {
                            $picked = $choiceById[(int) $jogador];
                        }
                        $pickedLabel = $picked === null
                            ? ''
                            : $picked['username'] . ($picked['name'] !== '' ? ' (' . $picked['name'] . ')' : '');
                        ?>
                        <fieldset class="match-seat" data-seat <?= $ativo ? '' : 'hidden' ?>>
                            <legend><?= $i === 0 ? 'Você' : 'Jogador ' . ($i + 1) ?></legend>
                            <div class="match-seat-identity" <?= $i > 0 ? 'data-search' : '' ?>>
                                <?php if ($i === 0): ?>
                                    <div class="match-seat-self">
                                        <?= e($selfName) ?><?php if ($selfRealName !== ''): ?> (<?= e($selfRealName) ?>)<?php endif; ?>
                                        <input type="hidden" name="jogadores[0][jogador]" value="<?= $userId ?>" data-player>
                                    </div>
                                <?php else: ?>
                                    <div class="match-player-search">
                                        <label data-query-wrap <?= $picked !== null || $isGuest ? 'hidden' : '' ?>>
                                            Apelido ou nome
                                            <input
                                                type="text"
                                                data-query
                                                autocomplete="off"
                                                placeholder="Buscar por apelido ou nome"
                                                aria-autocomplete="list"
                                            >
                                        </label>
                                        <div class="match-player-picked" data-picked <?= $picked !== null || $isGuest ? '' : 'hidden' ?>>
                                            <span data-picked-label><?= e($isGuest ? 'Convidado' : $pickedLabel) ?></span>
                                            <button type="button" class="match-player-clear" data-clear>Trocar</button>
                                        </div>
                                        <input type="hidden" name="jogadores[<?= $i ?>][jogador]" value="<?= e($jogador) ?>" data-player>
                                        <ul class="match-player-results" data-results hidden></ul>
                                    </div>
                                    <label class="match-guest" data-guest <?= $isGuest ? '' : 'hidden' ?>>
                                        Nome do convidado
                                        <input
                                            type="text"
                                            name="jogadores[<?= $i ?>][convidado]"
                                            maxlength="40"
                                            value="<?= e($convidado) ?>"
                                            data-guest-name
                                            <?= $ativo && $isGuest ? 'required' : '' ?>
                                        >
                                    </label>
                                <?php endif; ?>
                            </div>
                            <label class="match-score">
                                <span>Pontuação</span>
                                <input
                                    type="text"
                                    name="jogadores[<?= $i ?>][pontuacao]"
                                    inputmode="numeric"
                                    pattern="[+-]?\d+"
                                    autocomplete="off"
                                    value="<?= e($pontuacao) ?>"
                                    data-score
                                    <?= $ativo ? 'required' : '' ?>
                                >
                            </label>
                            <?php if ($i > 0): ?>
                                <button type="button" class="match-guest-toggle" data-use-guest <?= $picked !== null || $isGuest ? 'hidden' : '' ?>>
                                    Convidado
                                </button>
                            <?php endif; ?>
                        </fieldset>
                    <?php endfor; ?>
                </div>

                <div class="form-field">
                    <label for="palitos_riichi">Palitos de riichi restantes?</label>
                    <select
                        id="palitos_riichi"
                        name="palitos_riichi"
                        <?= $seatCount > 0 ? 'required' : '' ?>
                    >
                        <?php $maxPalitos = $seatCount > 0 ? $seatCount : 4; ?>
                        <?php for ($p = 0; $p <= $maxPalitos; $p++): ?>
                            <option value="<?= $p ?>" <?= (string) $p === $palitosRiichi ? 'selected' : '' ?>>
                                <?= $p ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                    <p class="hint">Cada palito restante corresponde a 1.000 pontos.</p>
                </div>
            </div>

            <div class="flash flash-error" id="match-score-error" role="alert" data-static hidden></div>

            <div class="event-form-actions">
                <a class="button button-secondary" href="/eventos/<?= $eventoId ?>">Cancelar</a>
                <button class="button button-primary" type="submit">Revisar partida</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('match-form');
        const modalidade = document.getElementById('modalidade');
        const seatsWrap = document.getElementById('match-seats');
        const pontuacaoInicial = document.getElementById('pontuacao_inicial');
        const palitosRiichi = document.getElementById('palitos_riichi');
        const scoreError = document.getElementById('match-score-error');
        const players = <?= json_encode(array_values($choiceById), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        if (!form || !modalidade || !seatsWrap) {
            return;
        }

        const seats = Array.prototype.slice.call(form.querySelectorAll('[data-seat]'));
        let submitAttempted = false;

        function fold(value) {
            return (value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        }

        function seatCount(value) {
            return value.indexOf('3_') === 0 ? 3 : 4;
        }

        function takenIds(except) {
            const ids = {};
            seats.forEach(function (seat) {
                if (seat === except || seat.hidden) {
                    return;
                }
                const player = seat.querySelector('[data-player]');
                if (player && player.value && player.value !== 'convidado') {
                    ids[player.value] = true;
                }
            });
            return ids;
        }

        function labelOf(player) {
            return player.name ? player.username + ' (' + player.name + ')' : player.username;
        }

        function closeResults(except) {
            form.querySelectorAll('[data-results]').forEach(function (list) {
                if (list !== except) {
                    list.hidden = true;
                    list.innerHTML = '';
                }
            });
        }

        function matchesFor(search) {
            const query = search.querySelector('[data-query]');
            const term = fold(query.value.trim());
            if (term === '') {
                return [];
            }
            const taken = takenIds(search.closest('[data-seat]'));
            return players.filter(function (player) {
                if (taken[String(player.id)]) {
                    return false;
                }
                return fold(player.username).indexOf(term) !== -1 || fold(player.name).indexOf(term) !== -1;
            }).sort(function (a, b) {
                return rank(a, term) - rank(b, term);
            });
        }

        function rank(player, term) {
            const username = fold(player.username);
            const name = fold(player.name);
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

        function paint(search) {
            const query = search.querySelector('[data-query]');
            const list = search.querySelector('[data-results]');
            const term = fold(query.value.trim());
            list.innerHTML = '';
            if (term === '') {
                list.hidden = true;
                return;
            }
            const matches = matchesFor(search);
            if (matches.length === 0) {
                const empty = document.createElement('li');
                empty.className = 'match-player-empty';
                empty.textContent = 'Nenhum jogador encontrado.';
                list.appendChild(empty);
            } else {
                matches.forEach(function (player, index) {
                    const item = document.createElement('li');
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = labelOf(player);
                    button.dataset.playerId = String(player.id);
                    if (index === 0) {
                        button.className = 'is-active';
                    }
                    button.addEventListener('click', function () {
                        choose(search, String(player.id), labelOf(player), false);
                    });
                    item.appendChild(button);
                    list.appendChild(item);
                });
            }
            list.hidden = false;
        }

        function moveActive(search, direction) {
            const list = search.querySelector('[data-results]');
            const buttons = Array.prototype.slice.call(list.querySelectorAll('button'));
            if (buttons.length === 0) {
                return;
            }
            const current = list.querySelector('button.is-active');
            let index = buttons.indexOf(current);
            index = index + direction;
            if (index < 0) {
                index = buttons.length - 1;
            }
            if (index >= buttons.length) {
                index = 0;
            }
            buttons.forEach(function (button) {
                button.classList.remove('is-active');
            });
            buttons[index].classList.add('is-active');
            buttons[index].scrollIntoView({ block: 'nearest' });
        }

        function choose(search, value, label, guest) {
            const player = search.querySelector('[data-player]');
            const query = search.querySelector('[data-query]');
            const picked = search.querySelector('[data-picked]');
            const pickedLabel = search.querySelector('[data-picked-label]');
            const seat = search.closest('[data-seat]');
            const guestBox = seat.querySelector('[data-guest]');
            const guestName = seat.querySelector('[data-guest-name]');
            const guestToggle = seat.querySelector('[data-use-guest]');
            player.value = value;
            pickedLabel.textContent = label;
            picked.hidden = false;
            query.closest('[data-query-wrap]').hidden = true;
            query.value = '';
            guestToggle.hidden = true;
            guestBox.hidden = !guest;
            guestName.required = guest && !seat.hidden;
            if (!guest) {
                guestName.value = '';
                seat.querySelector('[data-score]').focus();
            }
            closeResults(null);
            sync();
        }

        function clearChoice(search) {
            const player = search.querySelector('[data-player]');
            const query = search.querySelector('[data-query]');
            const picked = search.querySelector('[data-picked]');
            const seat = search.closest('[data-seat]');
            const guestToggle = seat.querySelector('[data-use-guest]');
            const guestBox = seat.querySelector('[data-guest]');
            const guestName = seat.querySelector('[data-guest-name]');
            player.value = '';
            picked.hidden = true;
            query.hidden = false;
            query.closest('[data-query-wrap]').hidden = false;
            guestToggle.hidden = false;
            guestBox.hidden = true;
            guestName.required = false;
            guestName.value = '';
            query.focus();
            sync();
        }

        function syncPalitos(count) {
            if (!palitosRiichi) {
                return;
            }
            const current = palitosRiichi.value;
            palitosRiichi.innerHTML = '';
            const max = count > 0 ? count : 4;
            for (let i = 0; i <= max; i++) {
                const option = document.createElement('option');
                option.value = String(i);
                option.textContent = String(i);
                palitosRiichi.appendChild(option);
            }
            const parsed = parseInt(current, 10);
            if (!isNaN(parsed) && parsed >= 0 && parsed <= max) {
                palitosRiichi.value = String(parsed);
            } else {
                palitosRiichi.value = '0';
            }
            palitosRiichi.required = count > 0;
        }

        function formatPoints(value) {
            return Number(value).toLocaleString('pt-BR');
        }

        function parseInteger(value) {
            const text = String(value || '').trim();
            if (!/^[+-]?\d+$/.test(text)) {
                return null;
            }
            const num = parseInt(text, 10);
            return Number.isSafeInteger(num) ? num : null;
        }

        function validatePoints(force) {
            if (!scoreError) {
                return true;
            }
            if (!force || modalidade.value === '') {
                scoreError.hidden = true;
                scoreError.textContent = '';
                return true;
            }

            const count = seatCount(modalidade.value);
            const inicial = pontuacaoInicial ? parseInteger(pontuacaoInicial.value) : null;
            const palitos = palitosRiichi ? parseInteger(palitosRiichi.value) : 0;

            let somaJogadores = 0;
            let todosPreenchidos = true;
            for (let i = 0; i < count; i++) {
                const scoreInput = seats[i] ? seats[i].querySelector('[data-score]') : null;
                const valor = scoreInput ? parseInteger(scoreInput.value) : null;
                if (valor === null) {
                    todosPreenchidos = false;
                } else {
                    somaJogadores += valor;
                }
            }

            if (inicial === null || inicial < 0 || palitos === null || palitos < 0 || palitos > count || !todosPreenchidos) {
                scoreError.textContent = 'Preencha a pontuação inicial, todas as pontuações dos jogadores e os palitos de riichi restantes.';
                scoreError.hidden = false;
                return false;
            }

            const esperada = inicial * count;
            const total = somaJogadores + (palitos * 1000);
            if (total !== esperada) {
                scoreError.textContent = 'Pontuação inválida! A somatória total é '
                    + formatPoints(total)
                    + ' pontos, mas a somatória esperada é '
                    + formatPoints(esperada)
                    + ' pontos.';
                scoreError.hidden = false;
                return false;
            }

            scoreError.hidden = true;
            scoreError.textContent = '';
            return true;
        }

        function sync() {
            const chosen = modalidade.value !== '';
            seatsWrap.hidden = !chosen;
            const count = chosen ? seatCount(modalidade.value) : 0;
            if (pontuacaoInicial) {
                pontuacaoInicial.required = chosen;
            }
            syncPalitos(count);
            seats.forEach(function (seat, index) {
                const active = index < count;
                seat.hidden = !active;
                const score = seat.querySelector('[data-score]');
                const guestName = seat.querySelector('[data-guest-name]');
                const player = seat.querySelector('[data-player]');
                if (score) {
                    score.required = active;
                }
                if (guestName) {
                    guestName.required = active && player && player.value === 'convidado';
                }
            });
            validatePoints(submitAttempted);
        }

        function canonicalScore(value) {
            const text = value.trim();
            if (!/^[+-]?\d+$/.test(text)) {
                return value;
            }
            return String(parseInt(text, 10));
        }

        function normalizeScores() {
            if (pontuacaoInicial) {
                pontuacaoInicial.value = canonicalScore(pontuacaoInicial.value);
            }
            form.querySelectorAll('[data-score]').forEach(function (score) {
                score.value = canonicalScore(score.value);
            });
        }

        if (pontuacaoInicial) {
            pontuacaoInicial.addEventListener('input', function () {
                validatePoints(submitAttempted);
            });
            pontuacaoInicial.addEventListener('change', function () {
                pontuacaoInicial.value = canonicalScore(pontuacaoInicial.value);
                validatePoints(submitAttempted);
            });
        }

        if (palitosRiichi) {
            palitosRiichi.addEventListener('change', function () {
                validatePoints(submitAttempted);
            });
        }

        form.querySelectorAll('[data-score]').forEach(function (score) {
            score.addEventListener('input', function () {
                validatePoints(submitAttempted);
            });
            score.addEventListener('change', function () {
                score.value = canonicalScore(score.value);
                validatePoints(submitAttempted);
            });
        });

        const submitButton = form.querySelector('button[type="submit"]');
        if (submitButton) {
            submitButton.addEventListener('click', normalizeScores);
        }

        form.addEventListener('submit', function (event) {
            submitAttempted = true;
            normalizeScores();
            if (!validatePoints(true)) {
                event.preventDefault();
                if (scoreError && !scoreError.hidden) {
                    scoreError.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }
        });

        modalidade.addEventListener('change', function () {
            closeResults(null);
            sync();
        });

        form.querySelectorAll('[data-search]').forEach(function (search) {
            const query = search.querySelector('[data-query]');
            query.addEventListener('input', function () {
                paint(search);
            });
            query.addEventListener('focus', function () {
                closeResults(search.querySelector('[data-results]'));
                paint(search);
            });
            search.querySelector('[data-clear]').addEventListener('click', function () {
                clearChoice(search);
            });
            search.closest('[data-seat]').querySelector('[data-use-guest]').addEventListener('click', function () {
                choose(search, 'convidado', 'Convidado', true);
                search.closest('[data-seat]').querySelector('[data-guest-name]').focus();
            });
            query.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    moveActive(search, 1);
                    return;
                }
                if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    moveActive(search, -1);
                    return;
                }
                if (event.key === 'Escape') {
                    closeResults(null);
                    return;
                }
                if (event.key !== 'Enter') {
                    return;
                }
                if (fold(query.value.trim()) === '') {
                    return;
                }
                event.preventDefault();
                const active = search.querySelector('[data-results] button.is-active');
                if (!active) {
                    return;
                }
                const player = players.filter(function (item) {
                    return String(item.id) === active.dataset.playerId;
                })[0];
                if (player) {
                    choose(search, String(player.id), labelOf(player), false);
                }
            });
        });

        document.addEventListener('click', function (event) {
            if (!event.target.closest('[data-search]')) {
                closeResults(null);
            }
        });

        sync();
    });
</script>
