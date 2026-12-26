// Pedir marcação: mostra o profissional e os horários livres, e envia o pedido com POST /booking.
// Lê com GET /professional/{id}, GET /user/{id}, GET /trade e GET /timeslot?professional_id={id}.
// Se houver fotografia do problema, envia-a a seguir com POST /problem-photo?booking_id={id}.
(function () {
    const userId = BCApi.session().userId;

    // Sem token, app.js já redirecionou para o login
    if (!userId) {
        return;
    }

    const professionalText = document.getElementById('book-professional');
    const statusText = document.getElementById('book-estado');
    const errorBox = document.getElementById('book-erro');
    const errorText = document.getElementById('book-erro-texto');
    const successBox = document.getElementById('book-sucesso');
    const successText = document.getElementById('book-sucesso-texto');
    const form = document.getElementById('book-form');
    const slotList = document.getElementById('slot-list');
    const descriptionInput = document.getElementById('book-description');
    const submitButton = document.getElementById('book-submit');
    const photoInput = document.getElementById('book-photo');
    const bannerImage = document.getElementById('book-banner');
    const professionalBox = document.getElementById('book-pro');
    const avatarImage = document.getElementById('book-avatar');
    const nameText = document.getElementById('book-name');

    // O profissional vem do endereço: /book?professional=ID
    const professionalId = Number(new URLSearchParams(window.location.search).get('professional'));

    const MAX_DESCRIPTION = 1000;

    const dateFormat = new Intl.DateTimeFormat('pt-PT', { day: '2-digit', month: '2-digit', year: 'numeric' });
    const timeFormat = new Intl.DateTimeFormat('pt-PT', { hour: '2-digit', minute: '2-digit' });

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

    // 15/12/2026 · 09:00 – 10:00, na hora deste dispositivo
    function slotLabel(slot) {
        const from = new Date(slot.starts_at);
        const to = new Date(slot.ends_at);
        return dateFormat.format(from) + ' · ' + timeFormat.format(from) + ' – ' + timeFormat.format(to);
    }

    // Só se pode marcar horários do tipo "disponivel" e ainda não passados, como a app faz
    function freeSlots(slots) {
        const now = Date.now();

        return slots
            .filter((slot) => slot.type === 'disponivel' && new Date(slot.starts_at).getTime() > now)
            .sort((a, b) => new Date(a.starts_at) - new Date(b.starts_at));
    }

    // Uma opção por horário, com o primeiro já selecionado. Usa textContent, nunca innerHTML
    function renderSlots(slots) {
        slotList.replaceChildren();

        slots.forEach((slot, index) => {
            const label = document.createElement('label');
            label.className = 'slot-option';

            const radio = document.createElement('input');
            radio.type = 'radio';
            radio.name = 'timeslot';
            radio.value = String(slot.id);
            radio.checked = index === 0;

            const text = document.createElement('span');
            text.textContent = slotLabel(slot);

            label.append(radio, text);
            slotList.appendChild(label);
        });
    }

    // Lê o profissional, o ofício, a cidade e os horários
    async function load() {
        if (!Number.isInteger(professionalId) || professionalId < 1) {
            statusText.textContent = '';
            showError('Escolha um profissional na página Explorar.');
            return;
        }

        statusText.textContent = 'A carregar…';

        try {
            const [profile, user, trades, slots] = await Promise.all([
                BCApi.get('/professional/' + professionalId),
                BCApi.get('/user/' + professionalId),
                BCApi.get('/trade'),
                BCApi.get('/timeslot?professional_id=' + professionalId),
            ]);

            const trade = trades.find((item) => item.id === profile.trade_id);
            nameText.textContent = user.name;
            professionalText.textContent = (trade ? trade.name : 'Sem ofício') + ' · ' + profile.city;
            avatarImage.src = BCApi.avatarUrl(professionalId);
            avatarImage.alt = 'Fotografia de ' + user.name;
            professionalBox.hidden = false;

            if (profile.has_banner === true) {
                bannerImage.src = BCApi.bannerUrl(professionalId);
                bannerImage.hidden = false;
            }

            const available = freeSlots(slots);
            statusText.textContent = '';

            if (available.length === 0) {
                statusText.textContent = 'Este profissional não tem horários disponíveis.';
                return;
            }

            renderSlots(available);
            form.hidden = false;
        } catch (error) {
            statusText.textContent = '';

            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            if (error.status === 404) {
                showError('Este profissional não existe ou ainda não está aprovado.');
                return;
            }
            showError(error.message);
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideError();

        const selected = form.querySelector('input[name="timeslot"]:checked');
        const description = descriptionInput.value.trim();

        if (!selected) {
            showError('Escolha um horário.');
            return;
        }
        if (description === '') {
            showError('Descreva o serviço de que precisa.');
            return;
        }
        if (description.length > MAX_DESCRIPTION) {
            showError('A descrição pode ter até 1000 caracteres.');
            return;
        }

        submitButton.disabled = true;
        try {
            // O cliente é sempre o utilizador com sessão iniciada: a API não o recebe do formulário
            const booking = await BCApi.post('/booking', { timeslot_id: Number(selected.value), description });
            let message = 'Marcação pedida. Fica pendente até o profissional aceitar.';

            // A marcação já está feita: se a fotografia falhar, avisa e não repete o pedido
            const photo = photoInput.files[0];
            if (photo) {
                try {
                    await BCApi.upload('/problem-photo?booking_id=' + booking.id, await BCApi.shrinkImage(photo));
                } catch (error) {
                    message += ' A fotografia não foi enviada (' + error.message
                        + ') Pode juntá-la na página Marcações.';
                }
            }

            form.hidden = true;
            successText.textContent = message;
            successBox.hidden = false;
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(error.message);

            // O horário pode já ter sido ocupado: volta a carregar a lista. A descrição mantém-se
            await load();
        } finally {
            submitButton.disabled = false;
        }
    });

    load();
})();