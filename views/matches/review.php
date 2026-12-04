<?php
/** @var array<string, mixed> $evento */
/** @var array{errors: list<string>, formato: string, jogadores: list<array<string, mixed>>} $preview */

$eventoId = (int) $evento['id'];
$partidaId = (int) ($partidaId ?? 0);
$editarUrl = $partidaId > 0
    ? '/eventos/' . $eventoId . '/partidas/' . $partidaId . '/editar?editar=1'
    : '/eventos/' . $eventoId . '/partidas/nova?editar=1';
$formato = (string) ($preview['formato'] ?? '');
$modalidade = isset(matchFormatOptions()[$formato])
    ? eventModalidadeLabel($formato)
    : 'Não informada';
$errors = $preview['errors'] ?? [];
$jogadores = $preview['jogadores'] ?? [];
?>

<a class="page-back" href="/eventos/<?= $eventoId ?>">← Voltar para o evento</a>

<section class="event-form-page">
    <header class="event-form-header">
        <h1>Partida</h1>
        <p><?= e((string) ($evento['titulo'] ?? '')) ?></p>
    </header>

    <?php if ($errors !== []): ?>
        <div class="flash flash-error" role="alert" data-static>
            <strong>Confira os dados informados:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <article class="event-form-card">
        <div class="event-details">
            <div class="event-detail">
                <span><strong>Tipo de partida:</strong> <?= e($modalidade) ?></span>
            </div>
            <?php if (isset($preview['pontuacao_inicial']) && $preview['pontuacao_inicial'] !== null): ?>
                <div class="event-detail">
                    <span><strong>Pontuação inicial:</strong> <?= e(formatarPontuacao($preview['pontuacao_inicial'])) ?></span>
                </div>
            <?php endif; ?>
            <?php if (isset($preview['palitos_riichi']) && $preview['palitos_riichi'] !== null): ?>
                <div class="event-detail">
                    <span><strong>Palitos de riichi restantes:</strong> <?= (int) $preview['palitos_riichi'] ?></span>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($jogadores !== []): ?>
            <div class="table-wrap match-scoreboard">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Colocação</th>
                            <th>Jogador</th>
                            <th>Pontuação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($jogadores as $jogador): ?>
                            <tr>
                                <td><?= $jogador['colocacao'] === null ? '—' : e((string) $jogador['colocacao']) . 'º' ?></td>
                                <td>
                                    <span class="match-player">
                                        <span class="user-table-avatar" aria-hidden="true">
                                            <?php if (!empty($jogador['photo_url'])): ?>
                                                <img src="<?= e((string) $jogador['photo_url']) ?>" alt="">
                                            <?php else: ?>
                                                <span class="icon icon-user"></span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="match-player-label"><?= e((string) $jogador['nome']) ?></span>
                                        <?php if (!empty($jogador['convidado'])): ?>
                                            <span class="event-participant-status is-suplente">Convidado</span>
                                        <?php endif; ?>
                                    </span>
                                </td>
                                <td><?= e(formatarPontuacao($jogador['pontuacao'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($errors === []): ?>
            <div class="event-form-divider"></div>

            <div class="form-field">
                <span class="file-field-label">Foto da partida (opcional)</span>
                <label class="file-picker" for="foto-evento">
                    <input
                        id="foto-evento"
                        name="foto"
                        type="file"
                        accept="image/jpeg,image/png,image/webp,image/gif"
                        form="match-save-form"
                        data-file-picker
                    >
                    <span class="file-picker-button">Adicionar foto</span>
                    <span class="file-picker-name" data-file-name>Nenhum arquivo selecionado</span>
                </label>
                <p class="hint">JPG, PNG, WEBP ou GIF, até 5 MB. A foto também aparecerá na aba Fotos do evento.</p>
                <figure class="event-photo-upload-preview" id="event-photo-upload-preview" hidden>
                    <span class="event-photo-upload-frame">
                        <img alt="Prévia da foto da partida">
                    </span>
                    <figcaption>Como vai ficar no evento</figcaption>
                </figure>
                <div id="match-photo-caption-wrap" class="form-field" hidden>
                    <label for="foto_descricao">Legenda da foto (opcional)</label>
                    <input
                        id="foto_descricao"
                        name="foto_descricao"
                        type="text"
                        maxlength="30"
                        form="match-save-form"
                        placeholder="Até 30 caracteres"
                    >
                    <button type="button" class="link-button" id="match-photo-remove">Remover foto</button>
                </div>
            </div>
        <?php endif; ?>

        <div class="event-form-actions match-scoreboard-actions">
            <form method="post" action="/eventos/<?= $eventoId ?>/partidas/cancelar">
                <?= csrfField() ?>
                <button class="button button-secondary" type="submit">Cancelar</button>
            </form>
            <a class="button button-secondary" href="<?= e($editarUrl) ?>">Editar</a>
            <?php if ($errors === []): ?>
                <form
                    id="match-save-form"
                    method="post"
                    action="/eventos/<?= $eventoId ?>/partidas/salvar"
                    enctype="multipart/form-data"
                >
                    <?= csrfField() ?>
                    <button class="button button-primary" type="submit">Salvar</button>
                </form>
            <?php endif; ?>
        </div>
    </article>
</section>

<?php if ($errors === []): ?>
    <div
        id="event-image-crop-modal"
        class="image-crop-modal"
        hidden
        aria-hidden="true"
    >
        <div class="image-crop-backdrop" data-close-crop></div>
        <div
            class="image-crop-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="event-image-crop-title"
        >
            <button type="button" class="user-details-close" data-close-crop aria-label="Fechar">×</button>
            <h2 id="event-image-crop-title">Ajustar foto</h2>
            <p class="image-crop-help">Arraste para posicionar. Use o zoom e a rotação se precisar.</p>

            <div class="image-crop-layout">
                <div class="image-crop-stage is-feed" data-crop-stage data-shape="square">
                    <img data-crop-image alt="">
                    <div class="image-crop-mask" data-crop-mask data-shape="square" aria-hidden="true"></div>
                </div>

                <div class="image-crop-side">
                    <span class="image-crop-side-label">Prévia</span>
                    <div class="image-crop-previews">
                        <div class="image-crop-preview-card">
                            <canvas class="is-feed" data-crop-preview-square width="160" height="200" aria-label="Prévia da foto da partida"></canvas>
                            <span>Como vai ficar</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="image-crop-toolbar">
                <button type="button" class="image-crop-tool" data-crop-rotate="-90" aria-label="Girar para a esquerda" title="Girar para a esquerda">↺</button>
                <button type="button" class="image-crop-tool" data-crop-rotate="90" aria-label="Girar para a direita" title="Girar para a direita">↻</button>
                <span class="image-crop-toolbar-sep" aria-hidden="true"></span>
                <button type="button" class="image-crop-tool" data-crop-zoom="-0.15" aria-label="Diminuir zoom" title="Diminuir zoom">−</button>
                <button type="button" class="image-crop-tool" data-crop-zoom="0.15" aria-label="Aumentar zoom" title="Aumentar zoom">+</button>
            </div>

            <div class="image-crop-actions">
                <button type="button" class="button button-secondary" data-close-crop>Cancelar</button>
                <button type="button" class="button button-primary" data-crop-apply>Aplicar</button>
            </div>
        </div>
    </div>

    <script src="/assets/js/image-crop.js?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/js/image-crop.js') ?>"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const input = document.getElementById('foto-evento');
            if (!input) {
                return;
            }

            const preview = document.getElementById('event-photo-upload-preview');
            const captionWrap = document.getElementById('match-photo-caption-wrap');
            const captionInput = document.getElementById('foto_descricao');
            const removeButton = document.getElementById('match-photo-remove');
            const nameEl = document.querySelector('[data-file-name]');

            function clearPhoto() {
                input.value = '';
                if (nameEl) {
                    nameEl.textContent = 'Nenhum arquivo selecionado';
                }
                if (preview) {
                    preview.hidden = true;
                    const image = preview.querySelector('img');
                    if (image) {
                        image.removeAttribute('src');
                    }
                }
                if (captionWrap) {
                    captionWrap.hidden = true;
                }
                if (captionInput) {
                    captionInput.value = '';
                }
            }

            if (removeButton) {
                removeButton.addEventListener('click', clearPhoto);
            }

            if (window.ImageCrop) {
                window.ImageCrop.create({
                    modalId: 'event-image-crop-modal',
                    inputId: 'foto-evento',
                    previewSelector: '#event-photo-upload-preview',
                    shape: 'square',
                    suffix: '-evento',
                    outputSize: 1350,
                    feed: true,
                    onApplied: function () {
                        if (preview) {
                            preview.hidden = false;
                        }
                        if (captionWrap) {
                            captionWrap.hidden = false;
                        }
                    },
                    onCancel: clearPhoto,
                });
            }
        });
    </script>
<?php endif; ?>
