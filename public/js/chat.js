// Assistente: conversa com a IA que procura um profissional e propõe um horário.
// Lê o histórico com GET /agent, envia cada mensagem com POST /agent e, quando o cliente confirma
// uma proposta, pede a marcação com POST /booking (o assistente nunca cria marcações sozinho).
// Usa textContent, nunca innerHTML.
(function () {
    const userId = BCApi.session().userId;

    // Sem token, app.js já redirecionou para o login
    if (!userId) {
        return;
    }

    const log = document.getElementById('chat-log');
    const suggestions = document.getElementById('chat-sugestoes');
    const form = document.getElementById('chat-form');
    const input = document.getElementById('chat-input');
    const sendButton = document.getElementById('chat-send');
    const errorBox = document.getElementById('chat-erro');
    const errorText = document.getElementById('chat-erro-texto');
    const successBox = document.getElementById('chat-sucesso');
    const successText = document.getElementById('chat-sucesso-texto');

    const MAX_MESSAGE = 1000;

    // Pedidos de exemplo, para quem ainda não escreveu nada
    const EXAMPLES = [
        'Preciso de um canalizador, a torneira da cozinha não para de pingar',
        'O quadro elétrico dispara sempre que ligo o forno, preciso de um eletricista',
        'Tenho uma fuga de água em casa, é urgente',
    ];

    // Horários que o cliente já confirmou neste browser. A API não guarda se uma proposta foi aceite,
    // por isso é daqui que se sabe que a proposta já não pede confirmação.
    const CONFIRMED_KEY = 'bc_chat_confirmed_' + userId;

    const dayFormat = new Intl.DateTimeFormat('pt-PT', { day: '2-digit', month: '2-digit', year: 'numeric' });
    const hourFormat = new Intl.DateTimeFormat('pt-PT', { hour: '2-digit', minute: '2-digit' });

    // Evita dois envios ao mesmo tempo (mensagem ou confirmação)
    let busy = false;
    // Há mensagens trocadas? Sem elas, mostram-se os pedidos de exemplo
    let hasMessages = false;

    function readConfirmed() {
        try {
            const list = JSON.parse(localStorage.getItem(CONFIRMED_KEY));
            return Array.isArray(list) ? list : [];
        } catch (error) {
            return [];
        }
    }

    function rememberConfirmed(timeslotId) {
        try {
            const list = readConfirmed().filter((id) => id !== timeslotId);
            list.push(timeslotId);
            // Guarda só os últimos, para a lista não crescer sem fim
            localStorage.setItem(CONFIRMED_KEY, JSON.stringify(list.slice(-50)));
        } catch (error) {
            // Sem armazenamento, a proposta continua a poder ser confirmada (a API recusa um horário já ocupado)
        }
    }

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

    function scrollToEnd() {
        log.scrollTop = log.scrollHeight;
    }

    // 15/12/2026 · 09:00 – 10:00, na hora deste dispositivo
    function formatWhen(startsAt, endsAt) {
        const from = new Date(startsAt);
        const to = new Date(endsAt);
        return dayFormat.format(from) + ' · ' + hourFormat.format(from) + ' – ' + hourFormat.format(to);
    }

    // 15/12/2026 às 09:00
    function formatStamp(iso) {
        const date = new Date(iso);

        if (Number.isNaN(date.getTime())) {
            return '';
        }
        return dayFormat.format(date) + ' às ' + hourFormat.format(date);
    }

    // Bolha de uma mensagem. role: 'user' ou 'assistant'
    function createBubble(role, text, createdAt) {
        const bubble = document.createElement('div');
        bubble.className = 'msg msg--' + role;

        const body = document.createElement('p');
        body.className = 'msg__text';
        body.textContent = text;
        bubble.appendChild(body);

        const stamp = createdAt ? formatStamp(createdAt) : '';
        if (stamp) {
            const time = document.createElement('time');
            time.className = 'msg__time';
            time.dateTime = createdAt;
            time.textContent = stamp;
            bubble.appendChild(time);
        }

        return bubble;
    }

    // Cartão do horário proposto. Só a proposta da última resposta pede confirmação;
    // as anteriores ficam como registo, para não marcar um horário de uma conversa antiga.
    function createProposal(proposal, actionable) {
        const card = document.createElement('div');
        card.className = 'proposal';

        const title = document.createElement('p');
        title.className = 'proposal__title';
        title.textContent = 'Proposta de marcação';

        const meta = document.createElement('p');
        meta.className = 'proposal__meta';
        meta.textContent = proposal.professional_name + ' · ' + formatWhen(proposal.starts_at, proposal.ends_at);

        const description = document.createElement('p');
        description.className = 'proposal__description';
        description.textContent = proposal.description;

        card.append(title, meta, description);

        if (readConfirmed().includes(proposal.timeslot_id)) {
            card.appendChild(createDoneNote('Marcação pedida. Fica pendente até o profissional aceitar.'));
            return card;
        }

        if (!actionable) {
            const old = document.createElement('p');
            old.className = 'proposal__meta';
            old.textContent = 'Proposta anterior.';
            card.appendChild(old);
            return card;
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn--primary';
        button.dataset.confirm = '1';
        button.dataset.timeslotId = String(proposal.timeslot_id);
        button.dataset.description = proposal.description;
        button.textContent = 'Confirmar marcação';
        card.appendChild(button);

        return card;
    }

    function createDoneNote(text) {
        const note = document.createElement('p');
        note.className = 'proposal__done';
        note.textContent = text;
        return note;
    }

    // Uma bolha da IA, com o cartão de proposta logo abaixo do texto, se houver
    function createAssistantMessage(message, actionable) {
        const bubble = createBubble('assistant', message.content, message.created_at);

        if (message.proposal && message.proposal.timeslot_id) {
            bubble.insertBefore(createProposal(message.proposal, actionable), bubble.querySelector('.msg__time'));
        }

        return bubble;
    }

    function renderHistory(history) {
        log.replaceChildren();
        hasMessages = history.length > 0;

        if (history.length === 0) {
            log.appendChild(createBubble(
                'assistant',
                'Olá! Diga-me o que precisa: o ofício, a cidade e o que se passa. Procuro um profissional e um horário livre, e só marco depois de confirmar.',
                null,
            ));
            renderSuggestions();
            return;
        }

        suggestions.hidden = true;

        const lastIndex = history.length - 1;

        history.forEach((message, index) => {
            if (message.role === 'user') {
                log.appendChild(createBubble('user', message.content, message.created_at));
            } else {
                log.appendChild(createAssistantMessage(message, index === lastIndex));
            }
        });
    }

    function renderSuggestions() {
        suggestions.replaceChildren();

        EXAMPLES.forEach((text) => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'chip';
            chip.textContent = text;
            chip.addEventListener('click', () => {
                input.value = text;
                resizeInput();
                input.focus();
            });
            suggestions.appendChild(chip);
        });

        suggestions.hidden = false;
    }

    // O campo cresce com o texto, até ao máximo definido no CSS
    function resizeInput() {
        input.style.height = 'auto';
        input.style.height = input.scrollHeight + 'px';
    }

    function setBusy(value) {
        busy = value;
        input.disabled = value;
        sendButton.disabled = value;
        log.setAttribute('aria-busy', String(value));
    }

    // Enquanto a IA responde (pode demorar, porque cada passo é um pedido ao serviço de IA)
    function createTyping() {
        const bubble = document.createElement('div');
        bubble.className = 'msg msg--assistant msg--typing';
        bubble.setAttribute('role', 'status');
        bubble.textContent = 'O assistente está a procurar…';
        return bubble;
    }

    async function loadHistory() {
        try {
            const history = await BCApi.get('/agent');
            renderHistory(Array.isArray(history) ? history : []);
            scrollToEnd();
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            log.replaceChildren();
            showError(error.message);
        } finally {
            log.setAttribute('aria-busy', 'false');
        }
    }

    async function sendMessage(text) {
        if (busy) {
            return;
        }

        hideMessages();
        suggestions.hidden = true;

        // As propostas das respostas anteriores deixam de pedir confirmação
        log.querySelectorAll('[data-confirm]').forEach((button) => {
            const note = document.createElement('p');
            note.className = 'proposal__meta';
            note.textContent = 'Proposta anterior.';
            button.replaceWith(note);
        });

        const mine = createBubble('user', text, new Date().toISOString());
        const typing = createTyping();
        log.append(mine, typing);
        scrollToEnd();
        setBusy(true);

        try {
            const answer = await BCApi.post('/agent', { message: text });

            typing.remove();
            input.value = '';
            resizeInput();

            const reply = {
                content: answer.reply,
                proposal: answer.proposal,
                created_at: new Date().toISOString(),
            };
            log.appendChild(createAssistantMessage(reply, true));
            hasMessages = true;
        } catch (error) {
            // A API só guarda a conversa quando a resposta chega: em caso de erro, a mensagem não foi enviada.
            // Fica no campo, para o cliente tentar outra vez.
            typing.remove();
            mine.remove();

            if (error.status === 401) {
                redirectToLogin();
                return;
            }

            if (!hasMessages) {
                suggestions.hidden = false;
            }
            showError(error.message);
        } finally {
            setBusy(false);
            scrollToEnd();
            input.focus();
        }
    }

    // Confirmar a proposta: é aqui, e só aqui, que a marcação é pedida
    async function confirmProposal(button) {
        if (busy) {
            return;
        }

        hideMessages();
        busy = true;
        button.disabled = true;

        const timeslotId = Number(button.dataset.timeslotId);

        try {
            // O cliente é sempre o utilizador com sessão iniciada: a API não o recebe do pedido
            await BCApi.post('/booking', { timeslot_id: timeslotId, description: button.dataset.description });

            rememberConfirmed(timeslotId);
            button.replaceWith(createDoneNote('Marcação pedida. Fica pendente até o profissional aceitar.'));
            showSuccess('Marcação pedida. Fica pendente até o profissional aceitar.');
        } catch (error) {
            button.disabled = false;

            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(error.message);
        } finally {
            busy = false;
        }
    }

    log.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-confirm]');

        if (button) {
            confirmProposal(button);
        }
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        const text = input.value.trim();

        if (text === '') {
            showError('Escreva uma mensagem.');
            return;
        }
        if (text.length > MAX_MESSAGE) {
            showError('A mensagem pode ter até ' + MAX_MESSAGE + ' caracteres.');
            return;
        }

        sendMessage(text);
    });

    // Enter envia; Shift+Enter muda de linha
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    input.addEventListener('input', resizeInput);

    loadHistory();
})();