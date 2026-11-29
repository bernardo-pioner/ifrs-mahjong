<?php
/** @var array<string, mixed> $evento */
/** @var bool $podeEnviar */
/** @var list<string> $errors */
/** @var string $descricao */

$eventoId = (int) $evento['id'];
$podeEnviar = $podeEnviar ?? false;
$errors = $errors ?? [];
$descricao = $descricao ?? '';
?>

<section class="event-form-page event-form-page--composer">
    <header class="event-form-header">
        <div class="page-title-row">
            <a class="page-back" href="/eventos/<?= $eventoId ?>?aba=fotos">← Voltar para o evento</a>
            <h1>Nova foto</h1>
        </div>
        <p><?= e((string) $evento['titulo']) ?></p>
    </header>

    <?php if (!$podeEnviar): ?>
        <div class="flash flash-error" role="alert">
            Apenas participantes do evento podem adicionar fotos.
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

        <form class="event-form-card" method="post" action="/eventos/<?= $eventoId ?>/fotos" enctype="multipart/form-data">
            <?= csrfField() ?>

            <div class="form-field">
                <span class="file-field-label">Foto</span>
                <label class="file-picker" for="foto-evento">
                    <input
                        id="foto-evento"
                        name="foto"
                        type="file"
                        accept="image/jpeg,image/png,image/webp,image/gif"
                        data-file-picker
                        required
                    >
                    <span class="file-picker-button">Escolher foto</span>
                    <span class="file-picker-name" data-file-name>Nenhum arquivo selecionado</span>
                </label>
                <p class="file-picker-error" data-file-error hidden>Escolha uma foto do evento.</p>
                <p class="hint">JPG, PNG, WEBP ou GIF, até 5 MB. Depois de escolher, você ajusta o recorte.</p>
                <figure class="event-photo-upload-preview" id="event-photo-upload-preview" hidden>
                    <span class="event-photo-upload-frame">
                        <img alt="Prévia da foto no evento">
                    </span>
                    <figcaption>Como vai ficar no evento</figcaption>
                </figure>
            </div>

            <div class="form-field">
                <label for="descricao">Legenda</label>
                <input
                    id="descricao"
                    name="descricao"
                    type="text"
                    maxlength="30"
                    value="<?= e($descricao) ?>"
                    placeholder="Opcional"
                >
                <p class="hint">Opcional, até 30 caracteres.</p>
            </div>

            <div class="event-form-actions">
                <a class="button button-secondary" href="/eventos/<?= $eventoId ?>?aba=fotos">Cancelar</a>
                <button class="button button-primary" type="submit">Adicionar foto</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<?php if ($podeEnviar): ?>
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
                            <canvas class="is-feed" data-crop-preview-square width="160" height="200" aria-label="Prévia da foto no evento"></canvas>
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
<?php endif; ?>

<script src="/assets/js/image-crop.js?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/js/image-crop.js') ?>"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const input = document.getElementById('foto-evento');
        if (!input) {
            return;
        }

        const form = input.closest('form');
        const errorEl = form ? form.querySelector('[data-file-error]') : null;
        const preview = document.getElementById('event-photo-upload-preview');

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
                    if (errorEl) {
                        errorEl.hidden = true;
                    }
                },
                onCancel: function () {
                    if (!preview) {
                        return;
                    }
                    preview.hidden = true;
                    const image = preview.querySelector('img');
                    if (image) {
                        image.removeAttribute('src');
                    }
                },
            });
        }

        if (!form || !errorEl) {
            return;
        }

        form.addEventListener('submit', function (event) {
            const file = input.files && input.files[0];
            if (file) {
                return;
            }
            event.preventDefault();
            errorEl.hidden = false;
        });
    });
</script>
