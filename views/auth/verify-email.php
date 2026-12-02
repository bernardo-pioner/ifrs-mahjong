<?php
/** @var string $email */
/** @var string $error */
/** @var int $resendWait */
$email = $email ?? '';
$error = $error ?? '';
$resendWait = (int) ($resendWait ?? 0);
?>

<section class="auth-card auth-card--confirm">
    <p class="eyebrow">Cadastro</p>
    <h1>Confirme seu e-mail</h1>
    <p class="lede">
        Enviamos um link de confirmação para <?= e($email) ?>.
        Abra essa mensagem para ativar a conta.
        Se o e-mail não for confirmado em 24 horas, a conta é removida da plataforma.
    </p>

    <?php if ($error !== ''): ?>
        <div class="flash flash-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php require ROOT_PATH . '/views/partials/dev-mail.php'; ?>

    <form method="post" action="/cadastro/confirmacao" class="form">
        <?= csrfField() ?>
        <button
            id="resendEmailButton"
            type="submit"
            class="button button-resend"
            data-wait="<?= $resendWait ?>"
            <?= $resendWait > 0 ? 'disabled' : '' ?>
        >Reenviar o link<?= $resendWait > 0 ? ' (' . $resendWait . 's)' : '' ?></button>
    </form>

    <p class="auth-switch">Já confirmou? <a href="/login">Entrar</a></p>
</section>

<script type="module" src="/assets/js/confirm-email.js?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/js/confirm-email.js') ?>"></script>
