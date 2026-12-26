<?php
$title  = 'Explorar';
$active = 'explore';

ob_start();
?>
<header class="page__header">
    <h1 class="page__title">Explorar</h1>
    <p class="page__subtitle">Profissionais aprovados, por ofício e cidade.</p>
</header>

<form class="explorar__filtros" id="explorar-filtros" role="search">
    <div class="field">
        <label class="label" for="filtro-oficio">Ofício</label>
        <select class="input" id="filtro-oficio" name="oficio">
            <option value="">Todos os ofícios</option>
        </select>
    </div>

    <div class="field">
        <label class="label" for="filtro-texto">Pesquisar</label>
        <input class="input" type="search" id="filtro-texto" name="texto" placeholder="Nome ou cidade" autocomplete="off">
    </div>

    <button class="filter-toggle" type="button" id="filtro-favoritos" aria-pressed="false" hidden>Só favoritos <span class="filter-toggle__count" id="favoritos-total"></span></button>
</form>

<div class="notice notice--danger" role="alert" id="explorar-erro" hidden>
    <p id="explorar-erro-texto"></p>
</div>

<p class="text-muted" id="explorar-estado" aria-live="polite"></p>

<ul class="prof-list" id="prof-list"></ul>
<?php
$content = ob_get_clean();
require __DIR__ . '/layouts/app.php';