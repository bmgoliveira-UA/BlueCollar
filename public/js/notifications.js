// Avisos: o sino do cabeçalho, em todas as páginas da aplicação.
// Não há avisos enviados pelo servidor: são calculados com o que a API já devolve (GET /booking, GET /quote
// e GET /review) e voltam a ser calculados ao abrir cada página e de minuto a minuto.
// Há dois tipos de aviso:
//   - para fazer: coisas à espera do utilizador (pedidos por responder, orçamentos por responder, trabalhos por avaliar).
//     Ficam até a pessoa tratar delas.
//   - novidades: uma marcação mudou de estado desde a última vez que o utilizador abriu o sino.
//     Para isto guarda-se neste browser o estado que já viu (localStorage), por isso as novidades são por browser.
// Usa textContent, nunca innerHTML.
(function () {
    const root = document.querySelector('[data-notify]');
    const session = BCApi.session();

    // Sem token, app.js já redirecionou para o login
    if (!root || !session.token || !session.userId) {
        return;
    }

    const me = Number(session.userId);
    const button = root.querySelector('[data-notify-button]');
    const label = root.querySelector('[data-notify-label]');
    const badge = root.querySelector('[data-notify-badge]');
    const panel = root.querySelector('[data-notify-panel]');
    const list = root.querySelector('[data-notify-list]');

    const SEEN_KEY = 'bc_notify_seen_' + me;
    const POLL_MS = 60000;

    // O que a pessoa vê nas novidades de uma marcação que mudou, consoante o papel e o novo estado
    const CLIENT_EVENTS = {
        aceite: 'O profissional aceitou a marcação #',
        recusada: 'O profissional recusou a marcação #',
        concluida: 'A marcação #',
    };

    // Avisos de agora, tal como foram calculados na última leitura
    let items = [];
    // Última leitura da API, para guardar o que a pessoa já viu quando abre o sino
    let latest = null;
    let isOpen = false;
    // Uma leitura que chegou com o sino aberto fica à espera de ser mostrada quando fechar
    let refreshWhenClosed = false;

    function readSeen() {
        try {
            const value = JSON.parse(localStorage.getItem(SEEN_KEY));
            return value && typeof value === 'object' && value.bookings && value.quotes ? value : null;
        } catch (error) {
            return null;
        }
    }

    function writeSeen(state) {
        const seen = { bookings: {}, quotes: {} };

        state.bookings.forEach((booking) => {
            seen.bookings[booking.id] = booking.status;
        });
        (Array.isArray(state.quotes) ? state.quotes : []).forEach((quote) => {
            seen.quotes[quote.id] = quote.status;
        });

        try {
            localStorage.setItem(SEEN_KEY, JSON.stringify(seen));
        } catch (error) {
            // Sem armazenamento, as novidades não se guardam: só ficam os avisos "para fazer"
        }
    }

    function plural(count, one, many) {
        return count === 1 ? one : many.replace('{n}', String(count));
    }

    // Calcula os avisos a partir da leitura da API e do que a pessoa já viu
    function buildItems(state, seen) {
        const result = [];

        const pending = state.bookings.filter((booking) => (
            booking.professional_id === me && booking.status === 'pendente'
        )).length;

        if (pending > 0) {
            result.push({
                count: pending,
                href: '/bookings?estado=pendente',
                text: plural(pending, 'Tem 1 pedido de marcação à espera de resposta.',
                    'Tem {n} pedidos de marcação à espera de resposta.'),
            });
        }

        if (Array.isArray(state.quotes)) {
            const awaiting = state.quotes.filter((quote) => quote.client_id === me && quote.status === 'enviado').length;

            if (awaiting > 0) {
                result.push({
                    count: awaiting,
                    href: '/bookings?estado=aceite',
                    text: plural(awaiting, 'Tem 1 orçamento à espera de resposta.',
                        'Tem {n} orçamentos à espera de resposta.'),
                });
            }
        }

        // GET /review devolve uma lista ao cliente e { summary, reviews } ao profissional.
        // Só a lista diz quais as marcações que o cliente já avaliou.
        if (Array.isArray(state.reviews)) {
            const reviewed = new Set(state.reviews.map((review) => review.booking_id));
            const toReview = state.bookings.filter((booking) => (
                booking.client_id === me && booking.status === 'concluida' && !reviewed.has(booking.id)
            )).length;

            if (toReview > 0) {
                result.push({
                    count: toReview,
                    href: '/bookings?estado=concluida',
                    text: plural(toReview, 'Tem 1 trabalho concluído por avaliar.',
                        'Tem {n} trabalhos concluídos por avaliar.'),
                });
            }
        }

        // Novidades: só há com um estado já visto, para não avisar de tudo logo na primeira vez.
        // Uma marcação ou um orçamento que ainda não estava no que foi visto (criado e respondido entretanto,
        // ou criado noutro dispositivo) também conta, porque o estado visto é o de antes.
        if (seen) {
            state.bookings.forEach((booking) => {
                const before = seen.bookings[booking.id];

                if (before === booking.status) {
                    return;
                }

                let text = null;

                if (booking.client_id === me && CLIENT_EVENTS[booking.status]) {
                    text = CLIENT_EVENTS[booking.status] + booking.id
                        + (booking.status === 'concluida' ? ' foi concluída.' : '.');
                } else if (booking.professional_id === me && booking.status === 'cancelada') {
                    text = 'O cliente cancelou a marcação #' + booking.id + '.';
                }

                if (text) {
                    result.push({ count: 1, event: true, href: '/bookings?estado=' + booking.status, text });
                }
            });

            (Array.isArray(state.quotes) ? state.quotes : []).forEach((quote) => {
                const before = seen.quotes[quote.id];

                if (quote.professional_id !== me || (before !== 'enviado' && before !== undefined)) {
                    return;
                }
                if (quote.status === 'aceite' || quote.status === 'recusado') {
                    result.push({
                        count: 1,
                        event: true,
                        href: '/bookings?estado=aceite',
                        text: 'O cliente ' + (quote.status === 'aceite' ? 'aceitou' : 'recusou')
                            + ' o orçamento da marcação #' + quote.booking_id + '.',
                    });
                }
            });
        }

        return result;
    }

    function total(list) {
        return list.reduce((sum, item) => sum + item.count, 0);
    }

    function renderBadge(count) {
        badge.hidden = count === 0;
        badge.textContent = count > 99 ? '99+' : String(count);
        label.textContent = count === 0 ? 'Avisos' : 'Avisos, ' + count + ' por ver';
    }

    function renderList() {
        list.replaceChildren();

        if (items.length === 0) {
            const empty = document.createElement('li');
            empty.className = 'notify__empty';
            empty.textContent = 'Sem avisos novos.';
            list.appendChild(empty);
            return;
        }

        items.forEach((item) => {
            const row = document.createElement('li');
            row.className = 'notify__item' + (item.event ? ' notify__item--event' : '');

            const link = document.createElement('a');
            link.className = 'notify__link';
            link.href = window.BC.api + item.href;
            link.textContent = item.text;

            row.appendChild(link);
            list.appendChild(row);
        });
    }

    // Lê a API e recalcula os avisos. Se a leitura falhar, fica o que já estava
    async function refresh() {
        let state;

        try {
            const [bookings, quotes, reviews] = await Promise.all([
                BCApi.get('/booking'),
                BCApi.get('/quote').catch(() => null),
                BCApi.get('/review').catch(() => null),
            ]);
            state = { bookings: Array.isArray(bookings) ? bookings : [], quotes, reviews };
        } catch (error) {
            return;
        }

        latest = state;

        // Primeira vez neste browser: guarda o que existe e não avisa de nada
        const seen = readSeen();
        if (!seen) {
            writeSeen(state);
        }

        if (isOpen) {
            refreshWhenClosed = true;
            return;
        }

        items = buildItems(state, seen);
        renderBadge(total(items));
        renderList();
    }

    function openPanel() {
        isOpen = true;
        panel.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        renderList();

        // Abrir o sino é ler as novidades: guarda-se o estado atual e o número passa a contar só os avisos para fazer.
        // A lista fica como está até o sino fechar, para dar tempo de ler.
        if (latest) {
            writeSeen(latest);
            renderBadge(total(items.filter((item) => !item.event)));
        }
    }

    function closePanel(returnFocus) {
        if (!isOpen) {
            return;
        }

        isOpen = false;
        panel.hidden = true;
        button.setAttribute('aria-expanded', 'false');

        if (returnFocus) {
            button.focus();
        }

        // O que já foi lido sai da lista
        items = items.filter((item) => !item.event);
        renderBadge(total(items));

        if (refreshWhenClosed) {
            refreshWhenClosed = false;
            refresh();
        }
    }

    button.addEventListener('click', () => {
        if (isOpen) {
            closePanel(false);
        } else {
            openPanel();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closePanel(true);
        }
    });

    document.addEventListener('click', (event) => {
        if (isOpen && !root.contains(event.target)) {
            closePanel(false);
        }
    });

    // Quem ouve (por exemplo, a página Marcações depois de uma ação) pode pedir uma leitura nova
    window.BCNotify = { refresh };

    setInterval(() => {
        if (!document.hidden) {
            refresh();
        }
    }, POLL_MS);

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            refresh();
        }
    });

    root.hidden = false;
    refresh();
})();