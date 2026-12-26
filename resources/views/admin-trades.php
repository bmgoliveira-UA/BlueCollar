<?php
$title  = 'Profissões';
$active = 'admin';

ob_start();
?>
<header class="page__header">
    <h1 class="page__title">Administração</h1>
    <p class="page__subtitle">Gestão das profissões que os profissionais podem escolher.</p>
</header>

<?php
$adminTab = 'trades';
require __DIR__ . '/components/admin-nav.php';
?>

<div class="notice notice--danger" role="alert" id="admin-erro" hidden>
    <p id="admin-erro-texto"></p>
</div>

<div class="notice notice--success" role="status" id="admin-sucesso" hidden>
    <p id="admin-sucesso-texto"></p>
</div>

<section class="admin-section card" aria-labelledby="admin-trade-titulo">
    <h2 class="admin-section__title" id="admin-trade-titulo">Profissões</h2>

    <p class="text-muted admin-section__intro">
        Para corrigir um nome, altere-o e carregue em Guardar: os profissionais ficam como estão.
        Se uma profissão já não deve existir, use Apagar. Se tiver profissionais, escolhe para onde os mudar.
    </p>

    <form class="admin-trade-form" id="trade-form" novalidate>
        <label class="label" for="trade-name">Nova profissão</label>
        <div class="admin-inline">
            <input class="input" type="text" id="trade-name" name="name" maxlength="60"
                   autocomplete="off" placeholder="Ex.: Canalizador">
            <button class="btn btn--primary" type="submit">Adicionar</button>
        </div>
    </form>

    <p class="text-muted" id="trade-estado" aria-live="polite">A carregar…</p>
    <ul class="admin-list" id="trade-list"></ul>
</section>
<?php
$content = ob_get_clean();
require __DIR__ . '/layouts/app.php';