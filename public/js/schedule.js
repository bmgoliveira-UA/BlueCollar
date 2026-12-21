// Agenda do profissional: urgências, horário semanal, horários pontuais e lista de horários.
// O servidor (PageController) só entrega esta página a quem tem perfil de profissional.
// Aqui confirma-se que o perfil está aprovado antes de mostrar o conteúdo.
// A API verifica outra vez, em cada pedido, que quem pede é o dono da agenda.
(function () {
    const userId = BCApi.session().userId;

    // Sem sessão, o app.js já redirecionou para o login
    if (!userId) {
        return;
    }

    const me = Number(userId);

    const statusText = document.getElementById('schedule-estado');
    const errorBox = document.getElementById('schedule-erro');
    const errorText = document.getElementById('schedule-erro-texto');
    const successBox = document.getElementById('schedule-sucesso');
    const successText = document.getElementById('schedule-sucesso-texto');
    const content = document.getElementById('schedule-content');

    const emergencyForm = document.getElementById('emergency-form');
    const emergencyToggle = document.getElementById('emergency-toggle');
    const emergencySubmit = document.getElementById('emergency-submit');

    const rulesList = document.getElementById('rules-list');
    const ruleForm = document.getElementById('rule-form');
    const ruleWeekday = document.getElementById('rule-weekday');
    const ruleStart = document.getElementById('rule-start');
    const ruleEnd = document.getElementById('rule-end');
    const ruleSubmit = document.getElementById('rule-submit');

    const form = document.getElementById('schedule-form');
    const startInput = document.getElementById('schedule-start');
    const endInput = document.getElementById('schedule-end');
    const typeSelect = document.getElementById('schedule-type');
    const submitButton = document.getElementById('schedule-submit');
    const list = document.getElementById('schedule-list');

    const WEEKDAY_NAMES = {
        1: 'Segunda', 2: 'Terça', 3: 'Quarta', 4: 'Quinta', 5: 'Sexta', 6: 'Sábado', 7: 'Domingo',
    };
    const TYPE_LABELS = { disponivel: 'Disponível', bloqueado: 'Bloqueado' };
    const PROFESSIONAL_STATUS = {
        pendente: 'está à espera de validação',
        rejeitado: 'foi rejeitado',
    };

    const dayFormat = new Intl.DateTimeFormat('pt-PT', { day: '2-digit', month: '2-digit', year: 'numeric' });
    const hourFormat = new Intl.DateTimeFormat('pt-PT', { hour: '2-digit', minute: '2-digit' });

    // Evita pedidos repetidos com cliques seguidos
    let busy = false;

    function showError(message) {
        successBox.hidden = true;
        errorText.textContent = message;
        errorBox.hidden = false;
    }

    function showSuccess(message) {
        errorBox.hidden = true;
        successText.textContent = message;
        successBox.hidden = false;
    }

    function hideMessages() {
        errorBox.hidden = true;
        errorText.textContent = '';
        successBox.hidden = true;
        successText.textContent = '';
    }

    function redirectToLogin() {
        window.location.replace(window.BC.api + '/login');
    }

    // Sessão expirada volta ao login; os outros erros mostram-se à frente do utilizador
    function handleError(error) {
        if (error.status === 401) {
            redirectToLogin();
            return;
        }
        showError(error.message);
    }

    function emptyItem(text) {
        const item = document.createElement('li');
        item.className = 'text-muted';
        item.textContent = text;
        return item;
    }

    // 15/12/2026 · 09:00 – 10:00, na hora deste dispositivo
    function formatWhen(startsAt, endsAt) {
        const from = new Date(startsAt);
        return dayFormat.format(from) + ' · ' + hourFormat.format(from)
            + ' – ' + hourFormat.format(new Date(endsAt));
    }

    function byStart(a, b) {
        return new Date(a.starts_at) - new Date(b.starts_at);
    }

    function actionButton(label, action, dataset) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn--ghost';
        button.dataset.action = action;
        Object.entries(dataset).forEach(([key, value]) => {
            button.dataset[key] = String(value);
        });
        button.textContent = label;
        return button;
    }

    // Uma linha por horário. Os horários de uma regra semanal não se apagam: bloqueiam-se.
    function createSlotItem(slot) {
        const item = document.createElement('li');
        item.className = 'schedule-item card schedule-item--' + slot.type;

        const info = document.createElement('div');

        const when = document.createElement('p');
        when.className = 'schedule-item__when';
        when.textContent = formatWhen(slot.starts_at, slot.ends_at);

        const type = document.createElement('span');
        type.className = 'schedule-type schedule-type--' + slot.type;
        type.textContent = TYPE_LABELS[slot.type] ?? slot.type;

        const source = document.createElement('span');
        source.className = 'schedule-source';
        source.textContent = slot.rule_id === null ? 'Pontual' : 'Semanal';

        info.append(when, type, source);

        const actions = document.createElement('div');
        actions.className = 'schedule-item__actions';

        if (slot.type === 'disponivel') {
            actions.appendChild(actionButton('Bloquear', 'block', { slotId: slot.id }));
        } else {
            actions.appendChild(actionButton('Desbloquear', 'unblock', { slotId: slot.id }));
        }

        if (slot.rule_id === null) {
            actions.appendChild(actionButton('Apagar', 'delete-slot', { slotId: slot.id }));
        }

        item.append(info, actions);
        return item;
    }

    // Uma linha por regra semanal, com o botão para a apagar
    function createRuleItem(rule) {
        const item = document.createElement('li');
        item.className = 'schedule-item card';

        const info = document.createElement('div');

        const when = document.createElement('p');
        when.className = 'schedule-item__when';
        when.textContent = WEEKDAY_NAMES[rule.weekday] + ' · ' + rule.start_time + ' – ' + rule.end_time;

        info.appendChild(when);

        const actions = document.createElement('div');
        actions.className = 'schedule-item__actions';
        actions.appendChild(actionButton('Apagar regra', 'delete-rule', { ruleId: rule.id }));

        item.append(info, actions);
        return item;
    }

    function renderRules(rules) {
        rulesList.replaceChildren();

        if (rules.length === 0) {
            rulesList.appendChild(emptyItem('Ainda não tem horário semanal.'));
            return;
        }

        rules.forEach((rule) => rulesList.appendChild(createRuleItem(rule)));
    }

    function renderSlots(slots) {
        list.replaceChildren();

        if (slots.length === 0) {
            list.appendChild(emptyItem('Não tem horários para os próximos dias.'));
            return;
        }

        slots.forEach((slot) => list.appendChild(createSlotItem(slot)));
    }

    // GET /availability: também repõe as semanas que faltam das regras
    async function loadRules() {
        try {
            renderRules(await BCApi.get('/availability?professional_id=' + me));
        } catch (error) {
            handleError(error);
        }
    }

    // GET /timeslot: só os horários que ainda não acabaram
    async function loadSlots() {
        try {
            const now = Date.now();
            const slots = await BCApi.get('/timeslot?professional_id=' + me);

            renderSlots(
                slots
                    .filter((slot) => new Date(slot.ends_at).getTime() >= now)
                    .sort(byStart)
            );
        } catch (error) {
            handleError(error);
        }
    }

    // Confirma o perfil antes de mostrar qualquer conteúdo da agenda
    async function load() {
        statusText.textContent = 'A carregar…';
        hideMessages();

        let profile;

        try {
            profile = await BCApi.get('/professional/' + me);
        } catch (error) {
            statusText.textContent = '';

            if (error.status === 404) {
                // Sem perfil de profissional não há agenda
                window.location.replace(window.BC.api + '/home');
                return;
            }

            handleError(error);
            return;
        }

        if (profile.verification_status !== 'aprovado') {
            statusText.textContent = 'O seu perfil de profissional '
                + (PROFESSIONAL_STATUS[profile.verification_status] ?? 'ainda não está aprovado') + '.';
            return;
        }

        statusText.textContent = '';
        emergencyToggle.checked = profile.emergency_available === true;
        content.hidden = false;

        await loadRules();
        await loadSlots();
    }

    // Envia uma ação à API e volta a carregar as listas. Devolve true se correu bem.
    async function runAction(path, body, doneMessage) {
        if (busy) {
            return false;
        }

        busy = true;
        hideMessages();

        try {
            await BCApi.post(path, body);
            showSuccess(doneMessage);
            await loadRules();
            await loadSlots();
            return true;
        } catch (error) {
            handleError(error);
            return false;
        } finally {
            busy = false;
        }
    }

    // Urgências: POST /professional/{id} com action "emergency"
    emergencyForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideMessages();

        const available = emergencyToggle.checked;
        emergencySubmit.disabled = true;

        try {
            await BCApi.post('/professional/' + me, {
                action: 'emergency',
                emergency_available: available,
            });
            showSuccess(available
                ? 'Indicado como disponível para urgências.'
                : 'Indicado como não disponível para urgências.');
        } catch (error) {
            handleError(error);
        } finally {
            emergencySubmit.disabled = false;
        }
    });

    // Horário semanal: POST /availability
    ruleForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideMessages();

        const start = ruleStart.value;
        const end = ruleEnd.value;

        if (start === '' || end === '') {
            showError('Indique a hora de início e a hora de fim.');
            return;
        }
        if (end <= start) {
            showError('A hora de fim tem de ser depois da hora de início.');
            return;
        }

        ruleSubmit.disabled = true;
        const ok = await runAction('/availability', {
            professional_id: me,
            weekday: Number(ruleWeekday.value),
            start_time: start,
            end_time: end,
        }, 'Horário semanal adicionado. Os horários das próximas 8 semanas foram criados.');
        ruleSubmit.disabled = false;

        if (ok) {
            ruleStart.value = '';
            ruleEnd.value = '';
        }
    });

    // Horário pontual: POST /timeslot
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideMessages();

        const startsAt = startInput.value;
        const endsAt = endInput.value;

        if (startsAt === '' || endsAt === '') {
            showError('Indique o início e o fim do horário.');
            return;
        }
        if (new Date(startsAt) <= new Date()) {
            showError('Não pode criar horários no passado.');
            return;
        }
        if (new Date(endsAt) <= new Date(startsAt)) {
            showError('O fim tem de ser depois do início.');
            return;
        }

        submitButton.disabled = true;
        const ok = await runAction('/timeslot', {
            professional_id: me,
            starts_at: startsAt,
            ends_at: endsAt,
            type: typeSelect.value,
        }, 'Horário adicionado.');
        submitButton.disabled = false;

        if (ok) {
            startInput.value = '';
            endInput.value = '';
        }
    });

    // Bloquear, desbloquear e apagar horários
    list.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');

        if (!button) {
            return;
        }

        const slotId = Number(button.dataset.slotId);

        switch (button.dataset.action) {
            case 'block':
                runAction('/timeslot/' + slotId, { action: 'update', type: 'bloqueado' }, 'Horário bloqueado.');
                break;
            case 'unblock':
                runAction('/timeslot/' + slotId, { action: 'update', type: 'disponivel' }, 'Horário desbloqueado.');
                break;
            case 'delete-slot':
                if (window.confirm('Apagar este horário?')) {
                    runAction('/timeslot/' + slotId, { action: 'delete' }, 'Horário apagado.');
                }
                break;
        }
    });

    // Apagar uma regra semanal: POST /availability/{id} com action "delete"
    rulesList.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action="delete-rule"]');

        if (!button) {
            return;
        }

        const ruleId = Number(button.dataset.ruleId);

        if (window.confirm('Apagar esta regra? Os horários livres que ela criou também são apagados. Os horários já marcados mantêm-se.')) {
            runAction('/availability/' + ruleId, { action: 'delete' }, 'Horário semanal apagado.');
        }
    });

    load();
})();