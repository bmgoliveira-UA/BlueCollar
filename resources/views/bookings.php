<?php
$title  = 'Marcações';
$active = 'bookings';
 
ob_start();
?>
<header class="page__header">
    <h1 class="page__title">Marcações</h1>
    <p class="page__subtitle">As suas marcações, como cliente e como profissional.</p>
</header>
 
<div class="notice notice--danger" role="alert" id="bookings-erro" hidden>
    <p id="bookings-erro-texto"></p>
</div>
 
<div class="notice notice--success" role="status" id="bookings-sucesso" hidden>
    <p id="bookings-sucesso-texto"></p>
</div>
 
<div class="bookings-filter" id="bookings-filtro" role="group" aria-label="Filtrar por estado" hidden>
    <button class="filter-toggle" type="button" data-status="todas" aria-pressed="true">Todas <span class="filter-toggle__count"></span></button>
    <button class="filter-toggle" type="button" data-status="pendente" aria-pressed="false">Pendentes <span class="filter-toggle__count"></span></button>
    <button class="filter-toggle" type="button" data-status="aceite" aria-pressed="false">Aceites <span class="filter-toggle__count"></span></button>
    <button class="filter-toggle" type="button" data-status="concluida" aria-pressed="false">Concluídas <span class="filter-toggle__count"></span></button>
    <button class="filter-toggle" type="button" data-status="recusada" aria-pressed="false">Recusadas <span class="filter-toggle__count"></span></button>
    <button class="filter-toggle" type="button" data-status="cancelada" aria-pressed="false">Canceladas <span class="filter-toggle__count"></span></button>
</div>
 
<p class="text-muted" id="bookings-estado" aria-live="polite">A carregar…</p>
 
<ul class="booking-list" id="booking-list"></ul>
<?php
$content = ob_get_clean();
require __DIR__ . '/layouts/app.php';
 