<?php
$title  = 'Agenda';
$active = 'schedule';

ob_start();
?>
<header class="page__header">
    <h1 class="page__title">Agenda</h1>
    <p class="page__subtitle">Urgências, horário semanal e horários pontuais. Os clientes só marcam horários disponíveis.</p>
</header>

<div class="notice notice--danger" role="alert" id="schedule-erro" hidden>
    <p id="schedule-erro-texto"></p>
</div>

<div class="notice notice--success" role="status" id="schedule-sucesso" hidden>
    <p id="schedule-sucesso-texto"></p>
</div>

<p class="text-muted" id="schedule-estado" aria-live="polite">A carregar…</p>

<div id="schedule-content" hidden>

    <section class="card profile-section" aria-labelledby="urgencias-titulo">
        <h2 class="profile-section__title" id="urgencias-titulo">Urgências</h2>
        <p class="text-muted">Se estiver disponível para urgências, os clientes veem essa indicação na lista de profissionais. Não altera as marcações.</p>

        <form class="form" id="emergency-form" novalidate>
            <label class="check" for="emergency-toggle">
                <input type="checkbox" id="emergency-toggle" name="emergency_available">
                <span>Estou disponível para urgências</span>
            </label>

            <div class="form__actions">
                <button class="btn btn--primary" type="submit" id="emergency-submit">Guardar</button>
            </div>
        </form>
    </section>

    <section class="card profile-section" aria-labelledby="semanal-titulo">
        <h2 class="profile-section__title" id="semanal-titulo">Horário semanal</h2>
        <p class="text-muted">Por exemplo, todas as segundas das 09:00 às 13:00. Os horários ficam criados para as próximas 8 semanas.</p>

        <ul class="schedule-list" id="rules-list"></ul>

        <form class="form" id="rule-form" novalidate>
            <div class="field">
                <label class="label" for="rule-weekday">Dia da semana</label>
                <select class="input" id="rule-weekday" name="weekday">
                    <option value="1">Segunda-feira</option>
                    <option value="2">Terça-feira</option>
                    <option value="3">Quarta-feira</option>
                    <option value="4">Quinta-feira</option>
                    <option value="5">Sexta-feira</option>
                    <option value="6">Sábado</option>
                    <option value="7">Domingo</option>
                </select>
            </div>

            <div class="field">
                <label class="label" for="rule-start">Início</label>
                <input class="input" type="time" id="rule-start" name="start_time">
            </div>

            <div class="field">
                <label class="label" for="rule-end">Fim</label>
                <input class="input" type="time" id="rule-end" name="end_time">
            </div>

            <div class="form__actions">
                <button class="btn btn--primary" type="submit" id="rule-submit">Adicionar ao horário semanal</button>
            </div>
        </form>
    </section>

    <section class="card profile-section" aria-labelledby="novo-horario-titulo">
        <h2 class="profile-section__title" id="novo-horario-titulo">Horário pontual</h2>

        <form class="form" id="schedule-form" novalidate>
            <div class="field">
                <label class="label" for="schedule-start">Início</label>
                <input class="input" type="datetime-local" id="schedule-start" name="starts_at">
            </div>

            <div class="field">
                <label class="label" for="schedule-end">Fim</label>
                <input class="input" type="datetime-local" id="schedule-end" name="ends_at">
            </div>

            <div class="field">
                <label class="label" for="schedule-type">Tipo</label>
                <select class="input" id="schedule-type" name="type">
                    <option value="disponivel">Disponível</option>
                    <option value="bloqueado">Bloqueado</option>
                </select>
            </div>

            <div class="form__actions">
                <button class="btn btn--primary" type="submit" id="schedule-submit">Adicionar horário</button>
            </div>
        </form>
    </section>

    <section class="card profile-section" aria-labelledby="horarios-titulo">
        <h2 class="profile-section__title" id="horarios-titulo">Próximos horários</h2>
        <ul class="schedule-list" id="schedule-list"></ul>
    </section>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/layouts/app.php';