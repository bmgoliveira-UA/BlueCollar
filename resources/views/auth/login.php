<?php
/** @var string|null $error */
/** @var string $csrf */
?>
<h1>Entrar</h1>

<?php if ($error !== null): ?>
    <p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
<?php endif; ?>

<form method="post" action="<?= htmlspecialchars(\App\Support\Url::to('/login')) ?>">
    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
    <label>Email <input type="email" name="email" required></label>
    <label>Palavra-passe <input type="password" name="password" required></label>
    <button type="submit">Entrar</button>
</form>