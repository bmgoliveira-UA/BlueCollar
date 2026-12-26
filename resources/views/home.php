<?php
$title  = 'Início';
$active = 'inicio';

ob_start();
?>
<header class="page__header">
    <h1 class="page__title" id="home-greeting">A carregar…</h1>
    <p class="page__subtitle" id="home-role"></p>
</header>

<div class="form__actions">
    <a class="btn btn--primary" href="<?= htmlspecialchars(\App\Support\Url::to('/explore'), ENT_QUOTES, 'UTF-8') ?>">Explorar profissionais</a>
    <a class="btn btn--ghost" href="<?= htmlspecialchars(\App\Support\Url::to('/chat'), ENT_QUOTES, 'UTF-8') ?>">Falar com o assistente</a>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/layouts/app.php';