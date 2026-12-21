// Perfil: conta, dados de faturação (ver e editar) e pedido para ser profissional.
// Lê com GET /user/{id}, GET /trade e GET /professional/{id}.
// Guarda com POST /user/{id} (action "update") e com POST /professional.
(function () {
    const userId = BCApi.session().userId;

    // Sem token, app.js já redirecionou para o login
    if (!userId) {
        return;
    }

    const statusText = document.getElementById('profile-estado');
    const errorBox = document.getElementById('profile-erro');
    const errorText = document.getElementById('profile-erro-texto');

    const nameText = document.getElementById('profile-name');
    const emailText = document.getElementById('profile-email');

    const billingView = document.getElementById('billing-view');
    const editButton = document.getElementById('billing-edit-button');
    const billingForm = document.getElementById('billing-form');
    const cancelButton = document.getElementById('billing-cancel-button');
    const saveButton = document.getElementById('billing-save-button');

    const professionalStatus = document.getElementById('professional-status');
    const professionalForm = document.getElementById('professional-form');
    const tradeSelect = document.getElementById('trade-select');
    const professionalCity = document.getElementById('professional-city');
    const professionalSubmit = document.getElementById('professional-submit');

    // Campos da faturação, com os nomes que a API usa
    const billingFields = ['legal_name', 'nif', 'address', 'postal_code', 'city'];

    const inputs = {
        legal_name: document.getElementById('legal-name'),
        nif: document.getElementById('nif'),
        address: document.getElementById('address'),
        postal_code: document.getElementById('postal-code'),
        city: document.getElementById('city'),
    };

    const viewFields = {
        legal_name: document.getElementById('view-legal_name'),
        nif: document.getElementById('view-nif'),
        address: document.getElementById('view-address'),
        postal_code: document.getElementById('view-postal_code'),
        city: document.getElementById('view-city'),
    };

    const PROFESSIONAL_STATUS = {
        pendente: 'à espera de validação',
        aprovado: 'aprovado',
        rejeitado: 'rejeitado',
    };

    // Dados guardados no servidor e lista de ofícios
    let savedUser = null;
    let trades = [];

    function showError(message) {
        errorText.textContent = message;
        errorBox.hidden = false;
    }

    function hideError() {
        errorBox.hidden = true;
        errorText.textContent = '';
    }

    function redirectToLogin() {
        window.location.replace(window.BC.api + '/login');
    }

    // Um valor vazio aparece como "—"
    function shown(value) {
        return value ? value : '—';
    }

    // ---------- Conta e faturação ----------

    // Mostra a conta e a faturação em modo de leitura
    function renderUser(user) {
        savedUser = user;
        nameText.textContent = user.name;
        emailText.textContent = user.email;

        billingFields.forEach((key) => {
            viewFields[key].textContent = shown(user[key]);
        });

        billingForm.hidden = true;
        billingView.hidden = false;
        editButton.hidden = false;
    }

    // Abre o formulário com os valores guardados
    function startEditing() {
        billingFields.forEach((key) => {
            inputs[key].value = savedUser[key] ?? '';
        });

        billingView.hidden = true;
        editButton.hidden = true;
        billingForm.hidden = false;
        inputs.legal_name.focus();
    }

    function stopEditing() {
        hideError();
        renderUser(savedUser);
    }

    // Valida o NIF e o código postal antes de enviar, como a app faz
    function validateBilling(values) {
        if (values.nif !== '' && !/^\d{9}$/.test(values.nif)) {
            return 'O NIF tem de ter 9 dígitos.';
        }
        if (values.postal_code !== '' && !/^\d{4}-\d{3}$/.test(values.postal_code)) {
            return 'O código postal tem o formato 0000-000.';
        }
        return null;
    }

    // ---------- Profissional ----------

    function fillTrades() {
        tradeSelect.length = 1; // mantém só "Escolha uma especialidade"
        trades.forEach((trade) => {
            const option = document.createElement('option');
            option.value = String(trade.id);
            option.textContent = trade.name;
            tradeSelect.appendChild(option);
        });
    }

    function tradeName(tradeId) {
        const trade = trades.find((item) => item.id === tradeId);
        return trade ? trade.name : 'especialidade ' + tradeId;
    }

    // Estado do perfil de profissional, em modo de leitura
    function renderProfessional(profile) {
        const status = PROFESSIONAL_STATUS[profile.verification_status] ?? profile.verification_status;
        professionalStatus.textContent = 'Perfil de profissional: ' + status + '. '
            + tradeName(profile.trade_id) + ' · ' + profile.city;
        professionalForm.hidden = true;
    }

    // Ainda não é profissional: mostra o formulário para pedir
    function renderNoProfessional() {
        professionalStatus.textContent = 'Ainda não é profissional. Escolha a especialidade e a cidade e peça a validação.';
        professionalForm.hidden = false;
    }

    // ---------- Carregamento ----------

    async function loadUser() {
        try {
            const user = await BCApi.get('/user/' + userId);
            renderUser(user);

            // A cidade do profissional começa com a cidade da conta, como na app
            if (professionalCity.value === '') {
                professionalCity.value = user.city ?? '';
            }
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(error.message);
        } finally {
            statusText.textContent = '';
        }
    }

    async function loadTrades() {
        try {
            trades = await BCApi.get('/trade');
            fillTrades();
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError('Não foi possível carregar as especialidades.');
        }
    }

    async function loadProfessional() {
        try {
            renderProfessional(await BCApi.get('/professional/' + userId));
        } catch (error) {
            if (error.status === 404) {
                renderNoProfessional();
                return;
            }
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            professionalStatus.textContent = error.message;
        }
    }

    // ---------- Eventos ----------

    editButton.addEventListener('click', startEditing);
    cancelButton.addEventListener('click', stopEditing);

    billingForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideError();

        // Campos vazios seguem como texto vazio: a API apaga o valor guardado
        const values = {};
        billingFields.forEach((key) => {
            values[key] = inputs[key].value.trim();
        });

        const problem = validateBilling(values);
        if (problem) {
            showError(problem);
            return;
        }

        saveButton.disabled = true;
        try {
            const updated = await BCApi.post('/user/' + userId, { action: 'update', ...values });
            renderUser(updated);
            statusText.textContent = 'Dados guardados.';
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(error.message);
        } finally {
            saveButton.disabled = false;
        }
    });

    professionalForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideError();

        const tradeId = tradeSelect.value;
        const city = professionalCity.value.trim();

        if (tradeId === '' || city === '') {
            showError('Escolha a especialidade e indique a cidade.');
            return;
        }
        if (city.length > 100) {
            showError('A cidade pode ter até 100 caracteres.');
            return;
        }

        professionalSubmit.disabled = true;
        try {
            // Não se envia user_id: a API usa o utilizador com sessão iniciada
            const created = await BCApi.post('/professional', { trade_id: Number(tradeId), city });
            renderProfessional(created);
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(error.message);
        } finally {
            professionalSubmit.disabled = false;
        }
    });

    // A conta e os ofícios carregam em paralelo; o perfil de profissional só depois,
    // para conseguir mostrar o nome do ofício
    Promise.all([loadUser(), loadTrades()]).then(loadProfessional);
})();