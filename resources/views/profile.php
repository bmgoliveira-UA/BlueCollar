<?php
$title  = 'Perfil';
$active = 'profile';

ob_start();
?>
<header class="page__header">
    <h1 class="page__title">Perfil</h1>
    <p class="page__subtitle">Conta, faturação e pedido para ser profissional.</p>
</header>

<div class="notice notice--danger" role="alert" id="profile-erro" hidden>
    <p id="profile-erro-texto"></p>
</div>

<p class="text-muted" id="profile-estado" aria-live="polite">A carregar…</p>

<section class="card profile-section" aria-labelledby="conta-titulo">
    <h2 class="profile-section__title" id="conta-titulo">Conta</h2>

    <!-- Para um profissional, o JavaScript junta as classes da capa: fotografia sobre o banner -->
    <div class="account-cover" id="account-cover">
        <div class="pro-cover__banner" id="banner-strip" hidden>
            <img class="banner" id="banner-img" alt="O seu banner" hidden>
        </div>
        <img class="avatar avatar--lg" id="avatar-img" alt="A sua fotografia de perfil" width="96" height="96">
    </div>

    <div class="avatar-edit">
        <div class="avatar-edit__actions">
            <button class="btn btn--ghost" type="button" id="avatar-choose">Alterar fotografia</button>
            <button class="btn btn--ghost" type="button" id="avatar-remove" hidden>Remover fotografia</button>
        </div>
        <input type="file" id="avatar-file" accept="image/jpeg,image/png,image/webp" hidden>
        <p class="help" id="avatar-help">JPEG, PNG ou WebP, até 2 MB. Fica quadrada.</p>
    </div>

    <div class="banner-edit" id="banner-box" hidden>
        <div class="banner-edit__actions">
            <button class="btn btn--ghost" type="button" id="banner-choose">Enviar banner</button>
            <button class="btn btn--ghost" type="button" id="banner-remove" hidden>Remover banner</button>
        </div>
        <input type="file" id="banner-file" accept="image/jpeg,image/png,image/webp" hidden>
        <p class="help">O banner aparece no Explorar e na página de marcação.</p>
    </div>

    <dl class="profile-data">
        <dt>Nome</dt>
        <dd id="profile-name">—</dd>
        <dt>Email</dt>
        <dd id="profile-email">—</dd>
    </dl>
</section>

<section class="card profile-section" aria-labelledby="faturacao-titulo">
    <div class="profile-section__header">
        <h2 class="profile-section__title" id="faturacao-titulo">Dados de faturação</h2>
        <button class="btn btn--ghost" type="button" id="billing-edit-button" hidden>Editar</button>
    </div>

    <dl class="profile-data" id="billing-view" hidden>
        <dt>Nome para a fatura</dt>
        <dd id="view-legal_name">—</dd>
        <dt>NIF</dt>
        <dd id="view-nif">—</dd>
        <dt>Morada</dt>
        <dd id="view-address">—</dd>
        <dt>Código postal</dt>
        <dd id="view-postal_code">—</dd>
        <dt>Cidade</dt>
        <dd id="view-city">—</dd>
    </dl>

    <form class="form" id="billing-form" novalidate hidden>
        <div class="field">
            <label class="label" for="legal-name">Nome para a fatura</label>
            <input class="input" type="text" id="legal-name" name="legal_name" autocomplete="organization">
        </div>

        <div class="field">
            <label class="label" for="nif">NIF</label>
            <input class="input" type="text" id="nif" name="nif" inputmode="numeric" maxlength="9" autocomplete="off">
            <p class="help">9 dígitos. Confirma-se o dígito de controlo.</p>
        </div>

        <div class="field">
            <label class="label" for="address">Morada</label>
            <input class="input" type="text" id="address" name="address" autocomplete="street-address">
        </div>

        <div class="field">
            <label class="label" for="postal-code">Código postal</label>
            <input class="input" type="text" id="postal-code" name="postal_code" placeholder="0000-000"
                   inputmode="numeric" maxlength="8" autocomplete="postal-code">
            <p class="help" id="postal-help" aria-live="polite">Formato 0000-000. A cidade preenche-se sozinha.</p>
        </div>

        <div class="field">
            <label class="label" for="city">Cidade</label>
            <input class="input" type="text" id="city" name="city" autocomplete="address-level2">
        </div>

        <div class="form__actions">
            <button class="btn btn--primary" type="submit" id="billing-save-button">Guardar</button>
            <button class="btn btn--ghost" type="button" id="billing-cancel-button">Cancelar</button>
        </div>
    </form>
</section>

<section class="card profile-section" aria-labelledby="profissional-titulo">
    <h2 class="profile-section__title" id="profissional-titulo">Profissional</h2>

    <p id="professional-status">A carregar…</p>

    <div class="form__actions" id="professional-actions" hidden>
        <button class="btn btn--ghost" type="button" id="professional-cancel">Cancelar pedido</button>
    </div>

    <div class="certificate" id="certificate-box" hidden>
        <h3 class="certificate__title">Certificado profissional</h3>
        <p class="text-muted" id="certificate-status" aria-live="polite">A verificar…</p>
        <div class="form__actions">
            <button class="btn btn--ghost" type="button" id="certificate-choose">Enviar certificado</button>
            <button class="btn btn--ghost" type="button" id="certificate-view" hidden>Ver certificado</button>
        </div>
        <input type="file" id="certificate-file" accept="application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png" hidden>
        <p class="help">PDF, JPEG ou PNG, até 2 MB. Só você e os administradores o veem.</p>
    </div>

    <form class="form" id="professional-form" novalidate hidden>
        <div class="field">
            <label class="label" for="trade-select">Especialidade</label>
            <select class="input" id="trade-select" name="trade_id">
                <option value="">Escolha uma especialidade</option>
            </select>
        </div>

        <div class="field">
            <label class="label" for="professional-city">Cidade</label>
            <input class="input" type="text" id="professional-city" name="city" maxlength="100" autocomplete="address-level2">
        </div>

        <div class="field">
            <label class="label" for="professional-certificate">Certificado profissional (opcional)</label>
            <input class="input" type="file" id="professional-certificate"
                   accept="application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png">
            <p class="help">PDF, JPEG ou PNG, até 2 MB. Também o pode enviar depois do pedido.</p>
        </div>

        <div class="form__actions">
            <button class="btn btn--primary" type="submit" id="professional-submit">Pedir validação</button>
        </div>
    </form>
</section>
<?php
$content = ob_get_clean();
require __DIR__ . '/layouts/app.php';