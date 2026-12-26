// Administração, pedidos de profissional: valida perfis de profissional.
// Lê com GET /professional?status=..., GET /trade, GET /user/{id} e GET /certificate/{id}?info=1.
// Age com POST /professional/{id} (approve, reject). O certificado abre-se com GET /certificate/{id}.
// As profissões têm a sua página (/admin/trades, admin-trades.js).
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

    // Profissões por id, para mostrar o nome em cada profissional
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

    function messageFor(error) {
        if (error.status === 403) {
            return 'Esta ação é só para administradores.';
        }
        return error.message;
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

    // Cada pedido ao certificado diz se existe (true), se não existe (false) ou se não foi possível saber (null)
    async function certificateExists(professionalId) {
        try {
            await BCApi.get('/certificate/' + professionalId + '?info=1');
            return true;
        } catch (error) {
            return error.status === 404 ? false : null;
        }
    }

    // Um cartão por profissional. Usa textContent, nunca innerHTML
    function createProfessionalCard(professional, user, hasCertificate) {
        const item = document.createElement('li');
        item.className = 'admin-item card';

        const head = document.createElement('div');
        head.className = 'admin-item__head';

        const person = document.createElement('div');
        person.className = 'admin-item__person';

        const avatar = document.createElement('img');
        avatar.className = 'avatar avatar--sm';
        avatar.src = BCApi.avatarUrl(professional.user_id);
        avatar.alt = '';
        avatar.width = 40;
        avatar.height = 40;
        avatar.loading = 'lazy';

        const name = document.createElement('h3');
        name.className = 'admin-item__title';
        name.textContent = user ? user.name : 'Utilizador #' + professional.user_id;

        person.append(avatar, name);

        const status = document.createElement('span');
        status.className = 'verification-status verification-status--' + professional.verification_status;
        status.textContent = VERIFICATION_LABELS[professional.verification_status] ?? professional.verification_status;

        head.append(person, status);
        item.appendChild(head);

        const details = [
            user && user.email ? 'Email: ' + user.email : null,
            'Profissão: ' + (tradeNames.get(professional.trade_id) ?? 'Desconhecida'),
            'Cidade: ' + professional.city,
            professional.vat_exempt ? 'Isento de IVA' : null,
            hasCertificate === false ? 'Certificado: ainda não enviado' : null,
        ].filter(Boolean);

        details.forEach((text) => {
            const line = document.createElement('p');
            line.className = 'admin-item__detail';
            line.textContent = text;
            item.appendChild(line);
        });

        const actions = document.createElement('div');
        actions.className = 'admin-item__actions';

        if (hasCertificate === true) {
            actions.appendChild(
                button('Ver certificado', 'btn btn--ghost', { proAction: 'certificate', userId: professional.user_id }),
            );
        }

        // Só um perfil pendente pode ser aprovado ou rejeitado
        if (professional.verification_status === 'pendente') {
            actions.append(
                button('Aprovar', 'btn btn--primary', { proAction: 'approve', userId: professional.user_id }),
                button('Rejeitar', 'btn btn--ghost', { proAction: 'reject', userId: professional.user_id }),
            );
        }

        if (actions.children.length > 0) {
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

            // Nome, email e certificado de cada profissional, em paralelo
            const [users, certificates] = await Promise.all([
                Promise.allSettled(professionals.map((professional) => BCApi.get('/user/' + professional.user_id))),
                Promise.all(professionals.map((professional) => certificateExists(professional.user_id))),
            ]);

            // O filtro mudou enquanto isto carregava: esta lista já não é a que se quer ver
            if (statusSelect.value !== status) {
                return;
            }

            proStatusText.textContent = '';
            professionals.forEach((professional, index) => {
                const user = users[index].status === 'fulfilled' ? users[index].value : null;
                proList.appendChild(createProfessionalCard(professional, user, certificates[index]));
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

    // As profissões primeiro, para os cartões mostrarem o nome
    async function loadAll() {
        try {
            const trades = await BCApi.get('/trade');
            tradeNames = new Map(trades.map((trade) => [trade.id, trade.name]));
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(messageFor(error));
        }

        await loadProfessionals();
    }

    // Envia um pedido à API, mostra o resultado e volta a carregar a lista
    async function runRequest(path, body, doneMessage) {
        if (busy) {
            return;
        }

        busy = true;
        hideMessages();

        try {
            await BCApi.post(path, body);
            showSuccess(doneMessage);
            await loadProfessionals();
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(messageFor(error));
        } finally {
            busy = false;
        }
    }

    // ---------- Eventos ----------

    statusSelect.addEventListener('change', () => {
        hideMessages();
        loadProfessionals();
    });

    proList.addEventListener('click', async (event) => {
        const target = event.target.closest('button[data-pro-action]');
        if (!target) {
            return;
        }

        const id = Number(target.dataset.userId);
        const action = target.dataset.proAction;

        if (action === 'approve') {
            runRequest('/professional/' + id, { action: 'approve' }, 'Profissional aprovado.');
        } else if (action === 'reject') {
            runRequest('/professional/' + id, { action: 'reject' }, 'Profissional rejeitado.');
        } else if (action === 'certificate') {
            hideMessages();
            target.disabled = true;
            try {
                await BCApi.openFile('/certificate/' + id, 'certificado');
            } catch (error) {
                if (error.status === 401) {
                    redirectToLogin();
                    return;
                }
                showError(error.status === 404 ? 'Este profissional ainda não enviou o certificado.' : messageFor(error));
            } finally {
                target.disabled = false;
            }
        }
    });

    loadAll();
})();