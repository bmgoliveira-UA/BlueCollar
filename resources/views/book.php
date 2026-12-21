<?php
$title  = 'Pedir marcação';
$active = 'explore';

$explore = htmlspecialchars(\App\Support\Url::to('/explore'), ENT_QUOTES, 'UTF-8');

ob_start();
?>
<header class="page__header">
    <h1 class="page__title">Pedir marcação</h1>
    <p class="page__subtitle" id="book-professional"></p>
</header>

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

    <div class="form__actions">
        <button class="btn btn--primary" type="submit" id="book-submit">Pedir marcação</button>
        <a class="btn btn--ghost" href="<?= $explore ?>">Voltar</a>
    </div>
</form>
<?php
$content = ob_get_clean();
require __DIR__ . '/layouts/app.php';