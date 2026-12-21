// Explorar: lista os profissionais aprovados, com filtro por ofício e por texto (nome ou cidade),
// e a média das avaliações de cada um.
// Lê GET /professional, GET /trade, GET /user/{id} (para o nome) e GET /review?professional_id={id} (para a média).
// Usa textContent, nunca innerHTML.
(function () {
    const statusBox = document.getElementById('explorar-estado');
    const errorBox = document.getElementById('explorar-erro');
    const errorText = document.getElementById('explorar-erro-texto');
    const filters = document.getElementById('explorar-filtros');
    const tradeSelect = document.getElementById('filtro-oficio');
    const textInput = document.getElementById('filtro-texto');
    const list = document.getElementById('prof-list');

    // Média com uma casa decimal: 4,5
    const averageFormat = new Intl.NumberFormat('pt-PT', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

    // Carregado uma vez; os filtros só voltam a desenhar a lista
    let professionals = [];
    const tradeNames = new Map();
    const userNames = new Map();
    const ratings = new Map(); // user_id → { total, average }

    function showError(message) {
        errorText.textContent = message;
        errorBox.hidden = false;
    }

    function matches(professional) {
        const trade = tradeSelect.value;

        if (trade !== '' && String(professional.trade_id) !== trade) {
            return false;
        }

        const query = textInput.value.trim().toLowerCase();

        if (query === '') {
            return true;
        }

        const name = (userNames.get(professional.user_id) ?? '').toLowerCase();

        return name.includes(query) || professional.city.toLowerCase().includes(query);
    }

    // "★ 4,5 · 12 avaliações", "★ 5,0 · 1 avaliação" ou "Sem avaliações".
    // Se a média não carregou, não mostra nada, para não dizer "Sem avaliações" por engano.
    function createRating(professional) {
        const summary = ratings.get(professional.user_id);

        if (!summary) {
            return null;
        }

        const rating = document.createElement('p');
        rating.className = 'prof-card__rating';

        if (summary.total === 0 || summary.average === null) {
            rating.classList.add('text-muted');
            rating.textContent = 'Sem avaliações';
            return rating;
        }

        const average = averageFormat.format(summary.average);

        const star = document.createElement('span');
        star.className = 'rating-stars';
        star.setAttribute('aria-hidden', 'true');
        star.textContent = '★';

        const text = document.createElement('span');
        text.textContent = ' ' + average + ' · ' + summary.total + (summary.total === 1 ? ' avaliação' : ' avaliações');

        rating.setAttribute('aria-label', 'Média ' + average + ' em 5, ' + summary.total
            + (summary.total === 1 ? ' avaliação' : ' avaliações'));
        rating.append(star, text);
        return rating;
    }

    function createCard(professional) {
        const card = document.createElement('article');
        card.className = 'prof-card card';

        const name = document.createElement('h2');
        name.className = 'prof-card__name';
        name.textContent = userNames.get(professional.user_id) ?? 'Nome indisponível';

        const trade = document.createElement('p');
        trade.className = 'prof-card__trade';
        trade.textContent = tradeNames.get(professional.trade_id) ?? 'Sem ofício';

        const city = document.createElement('p');
        city.className = 'prof-card__city';
        city.textContent = professional.city;

        card.append(name, trade, city);

        const rating = createRating(professional);
        if (rating) {
            card.appendChild(rating);
        }

        if (professional.emergency_available === true) {
            const badges = document.createElement('div');
            badges.className = 'prof-card__badges';

            const badge = document.createElement('span');
            badge.className = 'badge badge--urgencia';
            badge.textContent = 'Urgências';

            badges.appendChild(badge);
            card.appendChild(badges);
        }

        const link = document.createElement('a');
        link.className = 'btn btn--ghost prof-card__action';
        link.href = window.BC.api + '/book?professional=' + professional.user_id;
        link.textContent = 'Marcar';
        card.appendChild(link);

        return card;
    }

    function render() {
        list.replaceChildren();

        const shown = professionals.filter(matches);

        if (shown.length === 0) {
            statusBox.textContent = professionals.length === 0
                ? 'Ainda não há profissionais aprovados.'
                : 'Nenhum profissional corresponde à pesquisa.';
            return;
        }

        statusBox.textContent = '';

        shown.forEach((professional) => {
            const card = createCard(professional);

            if (list.tagName === 'UL') {
                const item = document.createElement('li');
                item.appendChild(card);
                list.appendChild(item);
            } else {
                list.appendChild(card);
            }
        });
    }

    async function load() {
        try {
            const [approved, trades] = await Promise.all([
                BCApi.get('/professional'),
                BCApi.get('/trade'),
            ]);

            professionals = approved;
            trades.forEach((trade) => tradeNames.set(trade.id, trade.name));

            // Ofícios no filtro
            tradeSelect.replaceChildren();

            const all = document.createElement('option');
            all.value = '';
            all.textContent = 'Todos os ofícios';
            tradeSelect.appendChild(all);

            trades.forEach((trade) => {
                const option = document.createElement('option');
                option.value = String(trade.id);
                option.textContent = trade.name;
                tradeSelect.appendChild(option);
            });

            // Um pedido de nome e um de avaliações por profissional, todos em paralelo.
            // Se um falhar, fica o texto de reserva (nome) ou nada (avaliações).
            const [nameResults, ratingResults] = await Promise.all([
                Promise.allSettled(approved.map((professional) => BCApi.get('/user/' + professional.user_id))),
                Promise.allSettled(approved.map((professional) => (
                    BCApi.get('/review?professional_id=' + professional.user_id)
                ))),
            ]);

            nameResults.forEach((result, index) => {
                if (result.status === 'fulfilled' && result.value && result.value.name) {
                    userNames.set(approved[index].user_id, result.value.name);
                }
            });

            ratingResults.forEach((result, index) => {
                if (result.status === 'fulfilled' && result.value && result.value.summary) {
                    const summary = result.value.summary;
                    ratings.set(approved[index].user_id, {
                        total: Number(summary.total) || 0,
                        average: summary.average === null ? null : Number(summary.average),
                    });
                }
            });

            filters.hidden = false;
            render();
        } catch (error) {
            statusBox.textContent = '';
            showError(error.message);
        }
    }

    tradeSelect.addEventListener('change', render);
    textInput.addEventListener('input', render);

    load();
})();