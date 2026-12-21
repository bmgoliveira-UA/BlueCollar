// Administração: valida perfis de profissional e gere as especialidades.
// Lê com GET /professional?status=..., GET /trade e GET /user/{id}.
// Age com POST /professional/{id} (approve, reject), POST /trade (criar) e POST /trade/{id} (update, delete).
// O servidor só entrega esta página a administradores, e a API volta a verificar cada pedido.
(function () {
    const userId = BCApi.session().userId;

    // Sem token, app.js já redirecionou para o login
    if (!userId) {
        return;
    }

    const errorBox = document.getElementById('admin-erro');
    const errorText = document.getElementById('admin-erro-texto');
    const successBox = document.getElementById('admin-sucesso');
    const successText = document.getElementById('admin-sucesso-texto');

    const statusSelect = document.getElementById('pro-status');
    const proStatusText = document.getElementById('pro-estado');
    const proList = document.getElementById('pro-list');

    const tradeForm = document.getElementById('trade-form');
    const tradeName = document.getElementById('trade-name');
    const tradeStatusText = document.getElementById('trade-estado');
    const tradeList = document.getElementById('trade-list');

    const VERIFICATION_LABELS = {
        pendente: 'Pendente',
        aprovado: 'Aprovado',
        rejeitado: 'Rejeitado',
    };

    const EMPTY_TEXT = {
        pendente: 'Não há profissionais à espera de validação.',
        aprovado: 'Ainda não há profissionais aprovados.',
        rejeitado: 'Não há profissionais rejeitados.',
    };

    // Mesmo limite que a API: até 60 caracteres
    const TRADE_MAX = 60;

    // Especialidades por id, para mostrar o nome em cada profissional
    let tradeNames = new Map();

    // Evita que dois cliques seguidos enviem o mesmo pedido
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

    // Mensagem para mostrar: a API devolve 'IN_USE' quando a especialidade tem profissionais
    function messageFor(error) {
        if (error.status === 409) {
            return 'Esta especialidade tem profissionais associados e não pode ser apagada.';
        }
        if (error.status === 403) {
            return 'Esta ação é só para administradores.';
        }
        return error.message;
    }

    function validTradeName(name) {
        if (name === '') {
            return 'Escreva o nome da especialidade.';
        }
        if (name.length > TRADE_MAX) {
            return 'O nome tem de ter no máximo ' + TRADE_MAX + ' caracteres.';
        }
        return null;
    }

    function button(label, className, data) {
        const element = document.createElement('button');
        element.type = 'button';
        element.className = className;
        element.textContent = label;
        Object.entries(data).forEach(([key, value]) => {
            element.dataset[key] = String(value);
        });
        return element;
    }

    // ---------- Profissionais ----------

    // Um cartão por profissional. Usa textContent, nunca innerHTML
    function createProfessionalCard(professional, user) {
        const item = document.createElement('li');
        item.className = 'admin-item card';

        const head = document.createElement('div');
        head.className = 'admin-item__head';

        const name = document.createElement('h3');
        name.className = 'admin-item__title';
        name.textContent = user ? user.name : 'Utilizador #' + professional.user_id;

        const status = document.createElement('span');
        status.className = 'verification-status verification-status--' + professional.verification_status;
        status.textContent = VERIFICATION_LABELS[professional.verification_status] ?? professional.verification_status;

        head.append(name, status);
        item.appendChild(head);

        const details = [
            user && user.email ? 'Email: ' + user.email : null,
            'Especialidade: ' + (tradeNames.get(professional.trade_id) ?? 'Desconhecida'),
            'Cidade: ' + professional.city,
            professional.vat_exempt ? 'Isento de IVA' : null,
        ].filter(Boolean);

        details.forEach((text) => {
            const line = document.createElement('p');
            line.className = 'admin-item__detail';
            line.textContent = text;
            item.appendChild(line);
        });

        // Só um perfil pendente pode ser aprovado ou rejeitado
        if (professional.verification_status === 'pendente') {
            const actions = document.createElement('div');
            actions.className = 'admin-item__actions';
            actions.append(
                button('Aprovar', 'btn btn--primary', { proAction: 'approve', userId: professional.user_id }),
                button('Rejeitar', 'btn btn--ghost', { proAction: 'reject', userId: professional.user_id }),
            );
            item.appendChild(actions);
        }

        return item;
    }

    async function loadProfessionals() {
        const status = statusSelect.value;

        proList.replaceChildren();
        proStatusText.textContent = 'A carregar…';

        try {
            const professionals = await BCApi.get('/professional?status=' + encodeURIComponent(status));

            if (professionals.length === 0) {
                proStatusText.textContent = EMPTY_TEXT[status] ?? 'Sem resultados.';
                return;
            }

            // Nome e email de cada profissional
            const results = await Promise.allSettled(
                professionals.map((professional) => BCApi.get('/user/' + professional.user_id)),
            );

            proStatusText.textContent = '';
            professionals.forEach((professional, index) => {
                const user = results[index].status === 'fulfilled' ? results[index].value : null;
                proList.appendChild(createProfessionalCard(professional, user));
            });
        } catch (error) {
            proStatusText.textContent = '';

            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(messageFor(error));
        }
    }

    // ---------- Especialidades ----------

    // Uma linha por especialidade: o nome pode ser alterado no próprio campo
    function createTradeItem(trade) {
        const item = document.createElement('li');
        item.className = 'admin-trade';

        const form = document.createElement('form');
        form.className = 'admin-inline';
        form.dataset.tradeId = String(trade.id);
        form.noValidate = true;

        const input = document.createElement('input');
        input.className = 'input';
        input.type = 'text';
        input.name = 'name';
        input.value = trade.name;
        input.maxLength = TRADE_MAX;
        input.autocomplete = 'off';
        input.setAttribute('aria-label', 'Nome da especialidade ' + trade.name);

        const save = document.createElement('button');
        save.type = 'submit';
        save.className = 'btn btn--primary';
        save.textContent = 'Guardar';

        const remove = button('Apagar', 'btn btn--ghost', { tradeDelete: trade.id, tradeName: trade.name });

        form.append(input, save, remove);
        item.appendChild(form);
        return item;
    }

    async function loadTrades() {
        tradeStatusText.textContent = 'A carregar…';

        try {
            const trades = await BCApi.get('/trade');
            tradeNames = new Map(trades.map((trade) => [trade.id, trade.name]));

            tradeList.replaceChildren();
            tradeStatusText.textContent = trades.length === 0 ? 'Ainda não há especialidades.' : '';
            trades.forEach((trade) => tradeList.appendChild(createTradeItem(trade)));
        } catch (error) {
            tradeStatusText.textContent = '';

            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(messageFor(error));
        }
    }

    // As especialidades primeiro, para os cartões dos profissionais mostrarem o nome
    async function loadAll() {
        await loadTrades();
        await loadProfessionals();
    }

    // Envia um pedido à API, mostra o resultado e volta a carregar a página
    async function runRequest(path, body, doneMessage) {
        if (busy) {
            return false;
        }

        busy = true;
        hideMessages();

        try {
            await BCApi.post(path, body);
            showSuccess(doneMessage);
            await loadAll();
            return true;
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return false;
            }
            showError(messageFor(error));
            return false;
        } finally {
            busy = false;
        }
    }

    // ---------- Eventos ----------

    statusSelect.addEventListener('change', () => {
        hideMessages();
        loadProfessionals();
    });

    proList.addEventListener('click', (event) => {
        const target = event.target.closest('button[data-pro-action]');
        if (!target) {
            return;
        }

        const id = Number(target.dataset.userId);

        if (target.dataset.proAction === 'approve') {
            runRequest('/professional/' + id, { action: 'approve' }, 'Profissional aprovado.');
        } else if (target.dataset.proAction === 'reject') {
            runRequest('/professional/' + id, { action: 'reject' }, 'Profissional rejeitado.');
        }
    });

    tradeForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        const name = tradeName.value.trim();
        const problem = validTradeName(name);

        if (problem) {
            showError(problem);
            return;
        }

        if (await runRequest('/trade', { name }, 'Especialidade adicionada.')) {
            tradeName.value = '';
        }
    });

    // Guardar o nome alterado
    tradeList.addEventListener('submit', (event) => {
        event.preventDefault();

        const form = event.target;
        const name = form.elements.name.value.trim();
        const problem = validTradeName(name);

        if (problem) {
            showError(problem);
            return;
        }

        runRequest('/trade/' + form.dataset.tradeId, { action: 'update', name }, 'Especialidade atualizada.');
    });

    // Apagar: pede confirmação, porque não se pode desfazer
    tradeList.addEventListener('click', (event) => {
        const target = event.target.closest('button[data-trade-delete]');
        if (!target) {
            return;
        }

        if (!window.confirm('Apagar a especialidade "' + target.dataset.tradeName + '"?')) {
            return;
        }

        runRequest('/trade/' + target.dataset.tradeDelete, { action: 'delete' }, 'Especialidade apagada.');
    });

    loadAll();
})();