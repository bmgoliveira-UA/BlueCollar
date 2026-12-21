<?php
$title = 'Entrar';

ob_start();
?>
<div class="auth__logo">
    <img class="auth__logo-img" src="<?= htmlspecialchars(\App\Support\Url::to('/img/logo.svg'), ENT_QUOTES, 'UTF-8') ?>" alt="Blue Collar">
</div>

<nav class="tabs" aria-label="Entrar ou criar conta">
    <a href="<?= htmlspecialchars(\App\Support\Url::to('/login'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page">Entrar</a>
    <a href="<?= htmlspecialchars(\App\Support\Url::to('/register'), ENT_QUOTES, 'UTF-8') ?>">Criar conta</a>
</nav>

<h1 class="auth__title">Entrar</h1>
<p class="auth__subtitle">Entra para gerir as tuas marcações.</p>

<div class="notice notice--danger" role="alert" id="login-error" hidden>
    <p id="login-error-text"></p>
</div>

<form class="form" id="login-form" novalidate>
    <div class="field">
        <label class="label" for="email">Email</label>
        <input class="input" type="email" id="email" name="email" autocomplete="email" required>
    </div>

    <div class="field">
        <label class="label" for="password">Palavra-passe</label>
        <input class="input" type="password" id="password" name="password" autocomplete="current-password" required>
    </div>

    <button class="btn btn--primary btn--block" type="submit" id="login-submit">Entrar</button>
</form>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/auth.php';