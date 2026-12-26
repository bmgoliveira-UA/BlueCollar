<?php
$title  = 'Pedidos de profissional';
$active = 'admin';

ob_start();
?>
<header class="page__header">
    <h1 class="page__title">Administração</h1>
    <p class="page__subtitle">Validação dos pedidos para ser profissional.</p>
</header>

<?php
$adminTab = 'requests';
require __DIR__ . '/components/admin-nav.php';
?>

<div class="notice notice--danger" role="alert" id="admin-erro" hidden>
    <p id="admin-erro-texto"></p>
</div>

<div class="notice notice--success" role="status" id="admin-sucesso" hidden>
    <p id="admin-sucesso-texto"></p>
</div>

<section class="admin-section card" aria-labelledby="admin-pro-titulo">
    <div class="admin-section__head">
        <h2 class="admin-section__title" id="admin-pro-titulo">Pedidos de profissional</h2>
        <div class="admin-filter">
            <label class="label" for="pro-status">Estado</label>
            <select class="input" id="pro-status">
                <option value="pendente" selected>Pendentes</option>
                <option value="aprovado">Aprovados</option>
                <option value="rejeitado">Rejeitados</option>
            </select>
        </div>
    </div>

    <p class="text-muted" id="pro-estado" aria-live="polite">A carregar…</p>
    <ul class="admin-list" id="pro-list"></ul>
</section>
<?php
$content = ob_get_clean();
require __DIR__ . '/layouts/app.php';