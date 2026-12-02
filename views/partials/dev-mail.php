<?php
/** @var list<array{to: string, subject: string, text: string}> $devMails */
$devMails = $devMails ?? [];
if ($devMails === []) {
    return;
}
?>
<div class="mail-preview">
    <p>MAIL_BYPASS está ligado. O e-mail não foi enviado. A mensagem ficou só nesta tela:</p>
    <?php foreach ($devMails as $mail): ?>
        <p><strong><?= e($mail['subject']) ?></strong> para <?= e($mail['to']) ?></p>
        <pre><?= preg_replace(
            '~(https?://[^\s<]+)~',
            '<a href="$1">$1</a>',
            e($mail['text'])
        ) ?></pre>
    <?php endforeach; ?>
</div>
