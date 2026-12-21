<?php
$title = 'Criar conta';

ob_start();
?>
<div class="auth__logo">
    <img class="auth__logo-img" src="<?= htmlspecialchars(\App\Support\Url::to('/img/logo.svg'), ENT_QUOTES, 'UTF-8') ?>" alt="Blue Collar">
</div>

<nav class="tabs" aria-label="Entrar ou criar conta">
    <a href="<?= htmlspecialchars(\App\Support\Url::to('/login'), ENT_QUOTES, 'UTF-8') ?>">Entrar</a>
    <a href="<?= htmlspecialchars(\App\Support\Url::to('/register'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page">Criar conta</a>
</nav>

<h1 class="auth__title">Criar conta</h1>
<p class="auth__subtitle">Cria a tua conta de cliente.</p>

<div class="notice notice--danger" role="alert" id="register-error" hidden>
    <p id="register-error-text"></p>
</div>

<form class="form" id="register-form" novalidate>
    <div class="field">
        <label class="label" for="name">Nome</label>
        <input class="input" type="text" id="name" name="name" autocomplete="name" required>
    </div>

    <div class="field">
        <label class="label" for="email">Email</label>
        <input class="input" type="email" id="email" name="email" autocomplete="email" required>
    </div>

    <div class="field">
        <label class="label" for="password">Palavra-passe</label>
        <input class="input" type="password" id="password" name="password" autocomplete="new-password" minlength="8" required aria-describedby="password-help">
        <p class="help" id="password-help">Mínimo de 8 caracteres, com uma maiúscula e um número.</p>
    </div>

    <button class="btn btn--primary btn--block" type="submit" id="register-submit">Criar conta</button>
</form>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/auth.php';