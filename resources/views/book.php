<?php
$title  = 'Pedir marcação';
$active = 'explore';

$explore = htmlspecialchars(\App\Support\Url::to('/explore'), ENT_QUOTES, 'UTF-8');

ob_start();
?>
<header class="page__header">
    <h1 class="page__title">Pedir marcação</h1>
</header>

<section class="book-pro" id="book-pro" aria-label="Profissional escolhido" hidden>
    <div class="pro-cover pro-cover--lg">
        <div class="pro-cover__banner">
            <img class="banner" id="book-banner" alt="" hidden>
        </div>
        <img class="avatar pro-cover__avatar" id="book-avatar" alt="">
    </div>
    <h2 class="book-pro__name" id="book-name"></h2>
    <p class="book-pro__details text-muted" id="book-professional"></p>
</section>

<div class="notice notice--danger" role="alert" id="book-erro" hidden>
    <p id="book-erro-texto"></p>
</div>

<div class="notice notice--success" role="status" id="book-sucesso" hidden>
    <p id="book-sucesso-texto"></p>
    <a class="btn btn--ghost" href="<?= $explore ?>">Voltar a Explorar</a>
</div>

<p class="text-muted" id="book-estado" aria-live="polite">A carregar…</p>

<form class="form" id="book-form" novalidate hidden>
    <fieldset class="slot-fieldset">
        <legend class="label">Horário</legend>
        <div class="slot-list" id="slot-list"></div>
    </fieldset>

    <div class="field">
        <label class="label" for="book-description">Descreva o serviço de que precisa</label>
        <textarea class="input" id="book-description" name="description" rows="4" maxlength="1000"></textarea>
        <p class="help">Até 1000 caracteres.</p>
    </div>

    <div class="field">
        <label class="label" for="book-photo">Fotografia do problema (opcional)</label>
        <input class="input" type="file" id="book-photo" accept="image/jpeg,image/png,image/webp">
        <p class="help">JPEG, PNG ou WebP. Só você e o profissional a veem.</p>
    </div>

    <div class="form__actions">
        <button class="btn btn--primary" type="submit" id="book-submit">Pedir marcação</button>
        <a class="btn btn--ghost" href="<?= $explore ?>">Voltar</a>
    </div>
</form>
<?php
$content = ob_get_clean();
require __DIR__ . '/layouts/app.php';