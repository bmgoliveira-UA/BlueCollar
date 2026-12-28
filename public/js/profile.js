// Perfil: conta e fotografia, dados de faturação (ver e editar) e pedido para ser profissional.
// Lê com GET /user/{id}, GET /trade, GET /professional/{id}, GET /avatar/{id}?info=1 e GET /certificate/{id}?info=1.
// Guarda com POST /user/{id} (action "update"), POST /professional (pedir) e POST /professional/{id} (action "cancel").
// Envia ficheiros com POST /avatar, POST /banner e POST /certificate. O certificado abre-se com GET /certificate/{id}.
// O código postal é procurado no geoapi.pt, a partir do browser, só para preencher a cidade.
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

    const avatarImage = document.getElementById('avatar-img');
    const avatarChoose = document.getElementById('avatar-choose');
    const avatarRemove = document.getElementById('avatar-remove');
    const avatarFile = document.getElementById('avatar-file');

    const billingView = document.getElementById('billing-view');
    const editButton = document.getElementById('billing-edit-button');
    const billingForm = document.getElementById('billing-form');
    const cancelButton = document.getElementById('billing-cancel-button');
    const saveButton = document.getElementById('billing-save-button');
    const nifHelp = document.getElementById('nif').closest('.field').querySelector('p');
    const postalHelp = document.getElementById('postal-help');

    const professionalStatus = document.getElementById('professional-status');
    const professionalActions = document.getElementById('professional-actions');
    const professionalCancel = document.getElementById('professional-cancel');
    const professionalForm = document.getElementById('professional-form');
    const tradeSelect = document.getElementById('trade-select');
    const professionalCity = document.getElementById('professional-city');
    const professionalCertificate = document.getElementById('professional-certificate');
    const professionalSubmit = document.getElementById('professional-submit');

    const accountCover = document.getElementById('account-cover');
    const bannerStrip = document.getElementById('banner-strip');
    const bannerBox = document.getElementById('banner-box');
    const bannerImage = document.getElementById('banner-img');
    const bannerChoose = document.getElementById('banner-choose');
    const bannerRemove = document.getElementById('banner-remove');
    const bannerFile = document.getElementById('banner-file');

    const certificateBox = document.getElementById('certificate-box');
    const certificateStatus = document.getElementById('certificate-status');
    const certificateChoose = document.getElementById('certificate-choose');
    const certificateView = document.getElementById('certificate-view');
    const certificateFile = document.getElementById('certificate-file');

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

    // Mesmo limite e mesmos tipos que a API
    const MAX_FILE_BYTES = 2 * 1024 * 1024;
    const AVATAR_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    const CERTIFICATE_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    const NIF_HELP = '9 dígitos. Confirma-se o dígito de controlo.';
    const POSTAL_HELP = 'Formato 0000-000. A cidade preenche-se sozinha.';
    const POSTAL_SERVICE = 'https://json.geoapi.pt/cp/';

    // Começos de NIF atribuídos pela Autoridade Tributária (a API usa a mesma lista)
    const NIF_PREFIXES = ['1', '2', '3', '45', '5', '6', '70', '71', '72', '74', '75', '77', '78', '79', '8', '90', '91', '98', '99'];

    // Dados guardados no servidor e lista de ofícios
    let savedUser = null;
    let trades = [];

    // Última procura de código postal: { code, status, promise }
    let postalCheck = { code: '', status: null, promise: null };

    // Se a cidade foi escrita à mão depois de o código postal mudar, a procura não a substitui
    let cityTyped = false;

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

    // Erros comuns a todos os pedidos: sessão terminada vai para o login, o resto aparece na caixa de erro
    function handleError(error) {
        if (error.status === 401) {
            redirectToLogin();
            return;
        }
        showError(error.message);
    }

    // Um valor vazio aparece como "—"
    function shown(value) {
        return value ? value : '—';
    }

    // ---------- Validações ----------

    // NIF português: 9 dígitos, começo válido e dígito de controlo certo.
    // Soma dos 8 primeiros dígitos vezes 9, 8 … 2; o último é 11 menos o resto por 11 (0 se der 10 ou 11).
    function nifIsValid(nif) {
        if (!/^\d{9}$/.test(nif) || !NIF_PREFIXES.some((prefix) => nif.startsWith(prefix))) {
            return false;
        }

        let sum = 0;
        for (let i = 0; i < 8; i += 1) {
            sum += Number(nif[i]) * (9 - i);
        }

        let check = 11 - (sum % 11);
        if (check >= 10) {
            check = 0;
        }

        return check === Number(nif[8]);
    }

    // Só dígitos, com o hífen a aparecer sozinho depois do quarto
    function formatPostalCode(value) {
        const digits = value.replace(/\D/g, '').slice(0, 7);
        return digits.length > 4 ? digits.slice(0, 4) + '-' + digits.slice(4) : digits;
    }

    // Um ficheiro escolhido, antes de ser enviado. A API volta a verificar tudo.
    function fileProblem(file, types, typeMessage) {
        if (file.type && !types.includes(file.type)) {
            return typeMessage;
        }
        if (file.size === 0) {
            return 'O ficheiro está vazio.';
        }
        if (file.size > MAX_FILE_BYTES) {
            return 'O ficheiro tem mais de 2 MB.';
        }
        return null;
    }

    // ---------- Código postal e cidade ----------

    // Nomes de concelho em maiúsculas passam a "Vila Nova de Gaia"
    function tidyCityName(name) {
        if (name !== name.toUpperCase() || name.length < 4) {
            return name;
        }

        const small = ['de', 'da', 'do', 'das', 'dos', 'e'];
        return name.toLowerCase().split(' ').map((word, index) => (
            index > 0 && small.includes(word) ? word : word.charAt(0).toUpperCase() + word.slice(1)
        )).join(' ');
    }

    function textOf(object, key) {
        const found = Object.keys(object).find((name) => name.toLowerCase() === key);
        const value = found === undefined ? null : object[found];
        return typeof value === 'string' ? value.trim() : '';
    }

    // A resposta do serviço pode trazer o concelho no próprio objeto ou na lista "partes".
    // Prefere o concelho (a cidade que se usa na pesquisa) e só depois a localidade.
    function pickCity(data) {
        const sources = [];

        (Array.isArray(data) ? data : [data]).forEach((root) => {
            if (!root || typeof root !== 'object') {
                return;
            }
            sources.push(root);
            if (Array.isArray(root.partes)) {
                root.partes.forEach((part) => {
                    if (part && typeof part === 'object') {
                        sources.push(part);
                    }
                });
            }
        });

        for (const key of ['concelho', 'municipio', 'município', 'localidade', 'cidade', 'city']) {
            for (const source of sources) {
                const value = textOf(source, key);
                if (value !== '') {
                    return tidyCityName(value);
                }
            }
        }
        return null;
    }

    // found: tem cidade. notfound: o código não existe. unavailable: o serviço não respondeu bem
    // (rede, bloqueio ou formato que não se reconhece), e nesse caso nada é bloqueado.
    async function lookupPostalCode(code) {
        let response;
        try {
            response = await fetch(POSTAL_SERVICE + code, { headers: { Accept: 'application/json' } });
        } catch (error) {
            return { status: 'unavailable' };
        }

        if (response.status === 404) {
            return { status: 'notfound' };
        }
        if (!response.ok) {
            return { status: 'unavailable' };
        }

        let data;
        try {
            data = await response.json();
        } catch (error) {
            return { status: 'unavailable' };
        }

        const city = pickCity(data);
        if (city !== null) {
            return { status: 'found', city };
        }

        const reported = data && typeof data === 'object' ? (data.erro ?? data.error) : null;
        return { status: reported ? 'notfound' : 'unavailable' };
    }

    function setPostalHelp(message, isError) {
        postalHelp.textContent = message;
        postalHelp.className = isError ? 'field-error' : 'help';

        if (isError) {
            inputs.postal_code.setAttribute('aria-invalid', 'true');
        } else {
            inputs.postal_code.removeAttribute('aria-invalid');
        }
    }

    // Procura o código que está no campo, se estiver completo. Devolve sempre uma promessa com o resultado.
    function checkPostalCode() {
        const code = inputs.postal_code.value;

        if (!/^\d{4}-\d{3}$/.test(code)) {
            postalCheck = { code: '', status: null, promise: null };
            setPostalHelp(POSTAL_HELP, false);
            return Promise.resolve({ status: 'incomplete' });
        }

        // O mesmo código não se procura duas vezes
        if (postalCheck.code === code && postalCheck.promise) {
            return postalCheck.promise;
        }

        const check = { code, status: 'pending', promise: null };
        postalCheck = check;
        setPostalHelp('A procurar a cidade…', false);

        check.promise = lookupPostalCode(code).then((result) => {
            // O campo mudou entretanto: este resultado já não interessa
            if (postalCheck !== check) {
                return result;
            }

            check.status = result.status;

            if (result.status === 'found') {
                if (!cityTyped || inputs.city.value.trim() === '') {
                    inputs.city.value = result.city;
                }
                setPostalHelp('Código postal encontrado: ' + result.city + '.', false);
            } else if (result.status === 'notfound') {
                setPostalHelp('Código postal não encontrado.', true);
            } else {
                setPostalHelp('Não foi possível confirmar o código postal agora. Escreva a cidade.', false);
            }

            return result;
        });

        return check.promise;
    }

    // ---------- Fotografia ----------

    function refreshAvatar() {
        const version = Date.now();
        avatarImage.src = BCApi.avatarUrl(userId, version);

        // A do menu é criada por app.js
        const menuAvatar = document.querySelector('.site-nav__avatar');
        if (menuAvatar) {
            menuAvatar.src = BCApi.avatarUrl(userId, version);
        }
    }

    async function loadAvatar() {
        avatarImage.src = BCApi.avatarUrl(userId);

        try {
            const info = await BCApi.get('/avatar/' + userId + '?info=1');
            avatarRemove.hidden = info.has_avatar !== true;
        } catch (error) {
            // Sem a informação, o botão "Remover" fica escondido
        }
    }

    // ---------- Banner (só quem tem perfil de profissional) ----------

    // Com perfil de profissional, a fotografia fica sobreposta ao banner, como no Explorar
    function setCover(professional) {
        accountCover.classList.toggle('pro-cover', professional);
        accountCover.classList.toggle('pro-cover--lg', professional);
        avatarImage.classList.toggle('pro-cover__avatar', professional);
        bannerStrip.hidden = !professional;
        bannerBox.hidden = !professional;
    }

    function setBanner(exists) {
        if (exists) {
            bannerImage.src = BCApi.bannerUrl(userId, Date.now());
        }
        bannerImage.hidden = !exists;
        bannerRemove.hidden = !exists;
        bannerChoose.textContent = exists ? 'Trocar banner' : 'Enviar banner';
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

    function resetBillingHelp() {
        nifHelp.textContent = NIF_HELP;
        nifHelp.className = 'help';
        inputs.nif.removeAttribute('aria-invalid');

        postalCheck = { code: '', status: null, promise: null };
        setPostalHelp(POSTAL_HELP, false);
        cityTyped = false;
    }

    // Abre o formulário com os valores guardados
    function startEditing() {
        billingFields.forEach((key) => {
            inputs[key].value = savedUser[key] ?? '';
        });

        resetBillingHelp();
        billingView.hidden = true;
        editButton.hidden = true;
        billingForm.hidden = false;
        inputs.legal_name.focus();
    }

    function stopEditing() {
        hideError();
        renderUser(savedUser);
    }

    // Valida o NIF e o código postal antes de enviar. Devolve a mensagem e o campo com o problema.
    function validateBilling(values) {
        if (values.nif !== '' && !/^\d{9}$/.test(values.nif)) {
            return { message: 'O NIF tem de ter 9 dígitos.', field: inputs.nif };
        }
        if (values.nif !== '' && !nifIsValid(values.nif)) {
            return { message: 'O NIF não é válido. Confirme os dígitos.', field: inputs.nif };
        }
        if (values.postal_code !== '' && !/^\d{4}-\d{3}$/.test(values.postal_code)) {
            return { message: 'O código postal tem o formato 0000-000.', field: inputs.postal_code };
        }
        return null;
    }

    // ---------- Certificado ----------

    function setCertificate(exists) {
        certificateStatus.textContent = exists ? 'Certificado enviado.' : 'Ainda não enviou o certificado.';
        certificateChoose.textContent = exists ? 'Substituir certificado' : 'Enviar certificado';
        certificateView.hidden = !exists;
    }

    async function loadCertificate() {
        certificateStatus.textContent = 'A verificar…';

        try {
            await BCApi.get('/certificate/' + userId + '?info=1');
            setCertificate(true);
        } catch (error) {
            if (error.status === 404) {
                setCertificate(false);
                return;
            }
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            certificateStatus.textContent = 'Não foi possível verificar o certificado.';
        }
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

    // Estado do perfil de profissional, em modo de leitura.
    // Só um pedido pendente se cancela; depois de decidido, já não.
    function renderProfessional(profile) {
        const status = PROFESSIONAL_STATUS[profile.verification_status] ?? profile.verification_status;
        professionalStatus.textContent = 'Perfil de profissional: ' + status + '. '
            + tradeName(profile.trade_id) + ' · ' + profile.city;
        professionalForm.hidden = true;
        professionalActions.hidden = profile.verification_status !== 'pendente';
        setCover(true);
        setBanner(profile.has_banner === true);
        certificateBox.hidden = false;
        loadCertificate();
    }

    // Ainda não é profissional (ou cancelou o pedido): mostra o formulário para pedir
    function renderNoProfessional() {
        professionalStatus.textContent = 'Ainda não é profissional. Escolha a especialidade e a cidade e peça a validação.';
        professionalForm.hidden = false;
        professionalActions.hidden = true;
        setCover(false);
        certificateBox.hidden = true;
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
            handleError(error);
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

    // ---------- Eventos: faturação ----------

    editButton.addEventListener('click', startEditing);
    cancelButton.addEventListener('click', stopEditing);

    // O NIF aceita só dígitos e diz logo se o dígito de controlo está certo
    inputs.nif.addEventListener('input', () => {
        const digits = inputs.nif.value.replace(/\D/g, '').slice(0, 9);
        if (inputs.nif.value !== digits) {
            inputs.nif.value = digits;
        }

        if (digits.length === 9 && !nifIsValid(digits)) {
            nifHelp.textContent = 'NIF inválido. Confirme os dígitos.';
            nifHelp.className = 'field-error';
            inputs.nif.setAttribute('aria-invalid', 'true');
            return;
        }

        nifHelp.textContent = digits.length === 9 ? 'NIF válido.' : NIF_HELP;
        nifHelp.className = 'help';
        inputs.nif.removeAttribute('aria-invalid');
    });

    // O código postal ganha o hífen sozinho e, completo, procura a cidade
    inputs.postal_code.addEventListener('input', () => {
        const formatted = formatPostalCode(inputs.postal_code.value);
        if (inputs.postal_code.value !== formatted) {
            inputs.postal_code.value = formatted;
        }

        cityTyped = false;
        checkPostalCode();
    });

    inputs.city.addEventListener('input', () => {
        cityTyped = true;
    });

    billingForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideError();

        const read = () => {
            // Campos vazios seguem como texto vazio: a API apaga o valor guardado
            const values = {};
            billingFields.forEach((key) => {
                values[key] = inputs[key].value.trim();
            });
            return values;
        };

        let values = read();
        const problem = validateBilling(values);
        if (problem) {
            showError(problem.message);
            problem.field.focus();
            return;
        }

        saveButton.disabled = true;
        try {
            // Um código postal novo é confirmado antes de guardar. Se o serviço não responder, guarda-se na mesma.
            if (values.postal_code !== '' && values.postal_code !== (savedUser.postal_code ?? '')) {
                const result = await checkPostalCode();

                if (result.status === 'notfound') {
                    showError('Código postal não encontrado.');
                    inputs.postal_code.focus();
                    return;
                }
                values = read(); // a procura pode ter preenchido a cidade
            }

            const updated = await BCApi.post('/user/' + userId, { action: 'update', ...values });
            renderUser(updated);
            statusText.textContent = 'Dados guardados.';

            // Quem ainda não pediu para ser profissional fica com a cidade da conta no formulário
            if (!professionalForm.hidden && professionalCity.value === '') {
                professionalCity.value = updated.city ?? '';
            }
        } catch (error) {
            handleError(error);
        } finally {
            saveButton.disabled = false;
        }
    });

    // ---------- Eventos: fotografia ----------

    avatarChoose.addEventListener('click', () => avatarFile.click());

    avatarFile.addEventListener('change', async () => {
        const file = avatarFile.files[0];
        avatarFile.value = '';

        if (!file) {
            return;
        }

        hideError();

        const problem = fileProblem(file, AVATAR_TYPES, 'Escolha uma imagem JPEG, PNG ou WebP.');
        if (problem) {
            showError(problem);
            return;
        }

        avatarChoose.disabled = true;
        try {
            await BCApi.upload('/avatar', file);
            refreshAvatar();
            avatarRemove.hidden = false;
            statusText.textContent = 'Fotografia atualizada.';
        } catch (error) {
            handleError(error);
        } finally {
            avatarChoose.disabled = false;
        }
    });

    avatarRemove.addEventListener('click', async () => {
        if (!window.confirm('Remover a fotografia de perfil?')) {
            return;
        }

        hideError();
        avatarRemove.disabled = true;
        try {
            await BCApi.post('/avatar/' + userId, { action: 'remove' });
            refreshAvatar();
            avatarRemove.hidden = true;
            statusText.textContent = 'Fotografia removida.';
        } catch (error) {
            handleError(error);
        } finally {
            avatarRemove.disabled = false;
        }
    });

    // ---------- Eventos: banner ----------

    bannerChoose.addEventListener('click', () => bannerFile.click());

    bannerFile.addEventListener('change', async () => {
        const file = bannerFile.files[0];
        bannerFile.value = '';

        if (!file) {
            return;
        }

        hideError();

        if (file.type && !AVATAR_TYPES.includes(file.type)) {
            showError('Escolha uma imagem JPEG, PNG ou WebP.');
            return;
        }

        bannerChoose.disabled = true;
        try {
            await BCApi.upload('/banner', await BCApi.shrinkImage(file));
            setBanner(true);
            statusText.textContent = 'Banner atualizado.';
        } catch (error) {
            handleError(error);
        } finally {
            bannerChoose.disabled = false;
        }
    });

    bannerRemove.addEventListener('click', async () => {
        if (!window.confirm('Remover o banner?')) {
            return;
        }

        hideError();
        bannerRemove.disabled = true;
        try {
            await BCApi.post('/banner/' + userId, { action: 'remove' });
            setBanner(false);
            statusText.textContent = 'Banner removido.';
        } catch (error) {
            handleError(error);
        } finally {
            bannerRemove.disabled = false;
        }
    });

    // ---------- Eventos: profissional e certificado ----------

    certificateChoose.addEventListener('click', () => certificateFile.click());

    certificateFile.addEventListener('change', async () => {
        const file = certificateFile.files[0];
        certificateFile.value = '';

        if (!file) {
            return;
        }

        hideError();

        const problem = fileProblem(file, CERTIFICATE_TYPES, 'O certificado tem de ser um PDF, JPEG ou PNG.');
        if (problem) {
            showError(problem);
            return;
        }

        certificateChoose.disabled = true;
        try {
            await BCApi.upload('/certificate', file);
            setCertificate(true);
            statusText.textContent = 'Certificado enviado.';
        } catch (error) {
            handleError(error);
        } finally {
            certificateChoose.disabled = false;
        }
    });

    certificateView.addEventListener('click', async () => {
        hideError();
        certificateView.disabled = true;
        try {
            await BCApi.openFile('/certificate/' + userId, 'certificado');
        } catch (error) {
            handleError(error);
        } finally {
            certificateView.disabled = false;
        }
    });

    professionalCancel.addEventListener('click', async () => {
        const message = 'Cancelar o pedido para ser profissional? O certificado enviado também é apagado. '
            + 'Pode voltar a pedir mais tarde.';

        if (!window.confirm(message)) {
            return;
        }

        hideError();
        professionalCancel.disabled = true;
        try {
            await BCApi.post('/professional/' + userId, { action: 'cancel' });

            // Sem perfil de profissional, deixa de haver Agenda no menu
            document.querySelectorAll('[data-professional-only]').forEach((link) => link.remove());

            renderNoProfessional();
            statusText.textContent = 'Pedido cancelado.';
        } catch (error) {
            handleError(error);

            // O pedido pode ter sido decidido entretanto: mostra o estado real
            if (error.status === 404 || error.status === 422) {
                loadProfessional();
            }
        } finally {
            professionalCancel.disabled = false;
        }
    });

    professionalForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideError();

        const tradeId = tradeSelect.value;
        const city = professionalCity.value.trim();
        const file = professionalCertificate.files[0] ?? null;

        if (tradeId === '' || city === '') {
            showError('Escolha a especialidade e indique a cidade.');
            return;
        }
        if (city.length > 100) {
            showError('A cidade pode ter até 100 caracteres.');
            return;
        }

        // O certificado é verificado antes de criar o pedido, para não ficar um pedido sem o ficheiro que se queria
        if (file) {
            const problem = fileProblem(file, CERTIFICATE_TYPES, 'O certificado tem de ser um PDF, JPEG ou PNG.');
            if (problem) {
                showError(problem);
                return;
            }
        }

        professionalSubmit.disabled = true;
        try {
            // Não se envia user_id: a API usa o utilizador com sessão iniciada
            const created = await BCApi.post('/professional', { trade_id: Number(tradeId), city });

            // O certificado só pode seguir depois de o pedido existir
            if (file) {
                try {
                    await BCApi.upload('/certificate', file);
                } catch (uploadError) {
                    showError('O pedido foi enviado, mas o certificado não. ' + uploadError.message
                        + ' Pode enviá-lo outra vez abaixo.');
                }
            }

            professionalCertificate.value = '';
            renderProfessional(created);
        } catch (error) {
            handleError(error);
        } finally {
            professionalSubmit.disabled = false;
        }
    });

    // A conta e os ofícios carregam em paralelo; o perfil de profissional só depois,
    // para conseguir mostrar o nome do ofício
    loadAvatar();
    Promise.all([loadUser(), loadTrades()]).then(loadProfessional);
})();