<?php
/** @var \App\Models\User $user */
/** @var string $csrf */
?>
<h1>Início</h1>
<p>Olá, <?= htmlspecialchars($user->name, ENT_QUOTES, 'UTF-8') ?>.</p>
<p>Papel: <?= htmlspecialchars($user->role, ENT_QUOTES, 'UTF-8') ?></p>

<form method="post" action="<?= htmlspecialchars(\App\Support\Url::to('/logout')) ?>">
    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
    <button type="submit">Sair</button>
</form>