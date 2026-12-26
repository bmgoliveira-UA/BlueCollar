// Administração, profissões: criar, renomear e apagar.
// Lê com GET /trade. Age com POST /trade (criar) e POST /trade/{id} (update, delete).
// Apagar uma profissão com profissionais pede para onde os mudar: POST /trade/{id} {action: 'delete', migrate_to: id}.
// A profissão de destino pode ser uma que já existe ou a "Por atribuir", que se cria na hora.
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

    const tradeForm = document.getElementById('trade-form');
    const tradeName = document.getElementById('trade-name');
    const tradeStatusText = document.getElementById('trade-estado');
    const tradeList = document.getElementById('trade-list');

    // Mesmo limite que a API: até 60 caracteres
    const TRADE_MAX = 60;

    // Profissão "de reserva" para onde se mudam profissionais quando não há outra
    const HOLDER_NAME = 'Por atribuir';
    const HOLDER_VALUE = 'holder';

    // Profissões carregadas, na ordem em que a API as devolve
    let trades = [];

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

    function messageFor(error) {
        if (error.status === 403) {
            return 'Esta ação é só para administradores.';
        }
        return error.message;
    }

    function validTradeName(name) {
        if (name === '') {
            return 'Escreva o nome da profissão.';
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

    function holderExists() {
        return trades.some((trade) => trade.name.toLowerCase() === HOLDER_NAME.toLowerCase());
    }

    // ---------- Lista ----------

    // Uma linha por profissão: o nome pode ser alterado no próprio campo
    function createTradeItem(trade) {
        const item = document.createElement('li');
        item.className = 'admin-trade';
        item.dataset.tradeId = String(trade.id);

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
        input.setAttribute('aria-label', 'Nome da profissão ' + trade.name);

        const save = document.createElement('button');
        save.type = 'submit';
        save.className = 'btn btn--primary';
        save.textContent = 'Guardar';

        const remove = button('Apagar', 'btn btn--ghost', { tradeDelete: trade.id });

        form.append(input, save, remove);
        item.appendChild(form);
        return item;
    }

    async function loadTrades() {
        tradeStatusText.textContent = 'A carregar…';

        try {
            trades = await BCApi.get('/trade');

            tradeList.replaceChildren();
            tradeStatusText.textContent = trades.length === 0 ? 'Ainda não há profissões.' : '';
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

    // ---------- Migrar e apagar ----------

    // O painel por baixo da linha da profissão. Só existe um de cada vez.
    function closeMigratePanels() {
        tradeList.querySelectorAll('.admin-migrate').forEach((panel) => panel.remove());
    }

    function openMigratePanel(trade) {
        closeMigratePanels();

        const item = tradeList.querySelector('li[data-trade-id="' + trade.id + '"]');
        if (!item) {
            return;
        }

        const panel = document.createElement('div');
        panel.className = 'admin-migrate';
        panel.setAttribute('role', 'group');
        panel.setAttribute('aria-label', 'Apagar ' + trade.name + ' e mudar os profissionais');
        panel.dataset.tradeId = String(trade.id);

        const text = document.createElement('p');
        text.className = 'admin-migrate__text';
        text.textContent = '"' + trade.name + '" tem profissionais. Escolha a profissão para onde os mudar. '
            + 'Depois de mudados, "' + trade.name + '" é apagada.';

        const row = document.createElement('div');
        row.className = 'admin-inline';

        const select = document.createElement('select');
        select.className = 'input';
        select.setAttribute('aria-label', 'Profissão de destino');

        trades.filter((other) => other.id !== trade.id).forEach((other) => {
            const option = document.createElement('option');
            option.value = String(other.id);
            option.textContent = other.name;
            select.appendChild(option);
        });

        if (!holderExists()) {
            const option = document.createElement('option');
            option.value = HOLDER_VALUE;
            option.textContent = 'Nova profissão: ' + HOLDER_NAME;
            select.appendChild(option);
        }

        const dismiss = button('Cancelar', 'btn btn--ghost', { migrateCancel: trade.id });

        // Sem outra profissão (e sem poder criar a de reserva), não há para onde mudar os profissionais
        if (select.options.length === 0) {
            text.textContent = '"' + trade.name + '" tem profissionais e não há outra profissão para onde os mudar. '
                + 'Adicione primeiro uma profissão nova.';
            row.append(dismiss);
            panel.append(text, row);
            item.appendChild(panel);
            dismiss.focus();
            return;
        }

        const migrate = button('Mudar e apagar', 'btn btn--primary', { migrateConfirm: trade.id });

        row.append(select, migrate, dismiss);
        panel.append(text, row);
        item.appendChild(panel);
        select.focus();
    }

    function professionalsText(count) {
        return count === 1 ? '1 profissional' : count + ' profissionais';
    }

    // ---------- Pedidos ----------

    // Corre um pedido à API. Devolve o resultado, ou null se falhou (a mensagem já foi mostrada).
    async function run(task) {
        if (busy) {
            return null;
        }

        busy = true;
        hideMessages();

        try {
            return await task();
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return null;
            }
            showError(messageFor(error));
            return null;
        } finally {
            busy = false;
        }
    }

    async function deleteTrade(trade) {
        const result = await run(async () => {
            try {
                return await BCApi.post('/trade/' + trade.id, { action: 'delete' });
            } catch (error) {
                // 409: a profissão está em uso
                if (error.status === 409) {
                    return { inUse: true };
                }
                throw error;
            }
        });

        if (result === null) {
            return;
        }

        // Tem profissionais: em vez de falhar, o painel pergunta para onde os mudar
        if (result.inUse) {
            openMigratePanel(trade);
            return;
        }

        showSuccess('Profissão "' + trade.name + '" apagada.');
        await loadTrades();
    }

    async function migrateAndDelete(trade, destination) {
        const result = await run(async () => {
            let targetId = Number(destination);
            let targetName = (trades.find((item) => item.id === targetId) ?? {}).name;

            // A profissão de reserva cria-se na hora, se ainda não existir
            if (destination === HOLDER_VALUE) {
                const created = await BCApi.post('/trade', { name: HOLDER_NAME });
                targetId = created.id;
                targetName = created.name ?? HOLDER_NAME;
            }

            const response = await BCApi.post('/trade/' + trade.id, {
                action: 'delete',
                migrate_to: targetId,
            });

            return { moved: Number(response.migrated) || 0, targetName };
        });

        if (result === null) {
            // Se a de reserva chegou a ser criada, aparece na lista na mesma
            await loadTrades();
            return;
        }

        showSuccess(
            'Profissão "' + trade.name + '" apagada. '
            + (result.moved === 0
                ? 'Não havia profissionais para mudar.'
                : professionalsText(result.moved) + (result.moved === 1 ? ' passou' : ' passaram')
                    + ' para "' + result.targetName + '".'),
        );
        await loadTrades();
    }

    // ---------- Eventos ----------

    tradeForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        const name = tradeName.value.trim();
        const problem = validTradeName(name);

        if (problem) {
            showError(problem);
            return;
        }

        const created = await run(() => BCApi.post('/trade', { name }));

        if (created !== null) {
            tradeName.value = '';
            showSuccess('Profissão "' + name + '" adicionada.');
            await loadTrades();
        }
    });

    // Guardar o nome alterado
    tradeList.addEventListener('submit', async (event) => {
        event.preventDefault();

        const form = event.target;
        const name = form.elements.name.value.trim();
        const problem = validTradeName(name);

        if (problem) {
            hideMessages();
            showError(problem);
            return;
        }

        const updated = await run(() => BCApi.post('/trade/' + form.dataset.tradeId, { action: 'update', name }));

        if (updated !== null) {
            showSuccess('Profissão atualizada.');
            await loadTrades();
        }
    });

    tradeList.addEventListener('click', (event) => {
        const deleteButton = event.target.closest('button[data-trade-delete]');
        const migrateButton = event.target.closest('button[data-migrate-confirm]');
        const dismissButton = event.target.closest('button[data-migrate-cancel]');

        if (deleteButton) {
            const trade = trades.find((item) => item.id === Number(deleteButton.dataset.tradeDelete));

            // Pede confirmação, porque não se pode desfazer
            if (trade && window.confirm('Apagar a profissão "' + trade.name + '"?')) {
                deleteTrade(trade);
            }
            return;
        }

        if (migrateButton) {
            const trade = trades.find((item) => item.id === Number(migrateButton.dataset.migrateConfirm));
            const select = migrateButton.closest('.admin-migrate').querySelector('select');

            if (trade && select.value !== '') {
                migrateAndDelete(trade, select.value);
            }
            return;
        }

        if (dismissButton) {
            hideMessages();
            closeMigratePanels();
        }
    });

    loadTrades();
})();