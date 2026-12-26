// Explorar: lista os profissionais aprovados, com filtro por ofício e por texto (nome ou cidade),
// a média das avaliações de cada um e os favoritos do utilizador.
// Lê GET /professional, GET /trade, GET /user/{id} (para o nome), GET /review?professional_id={id} (para a média)
// e GET /favorite. Age com POST /favorite (adicionar) e POST /favorite/{id} com a ação remove.
// Usa textContent, nunca innerHTML.
(function () {
    const statusBox = document.getElementById('explorar-estado');
    const errorBox = document.getElementById('explorar-erro');
    const errorText = document.getElementById('explorar-erro-texto');
    const filters = document.getElementById('explorar-filtros');
    const tradeSelect = document.getElementById('filtro-oficio');
    const textInput = document.getElementById('filtro-texto');
    const list = document.getElementById('prof-list');
    const favoritesToggle = document.getElementById('filtro-favoritos');
    const favoritesCount = document.getElementById('favoritos-total');

    // Sem token, app.js já redirecionou para o login
    const me = Number(BCApi.session().userId);

    // Média com uma casa decimal: 4,5
    const averageFormat = new Intl.NumberFormat('pt-PT', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

    // Carregado uma vez; os filtros só voltam a desenhar a lista
    let professionals = [];
    const tradeNames = new Map();
    const userNames = new Map();
    const ratings = new Map(); // user_id → { total, average }

    // Favoritos do utilizador (ids dos profissionais). Se não carregarem, o coração e o filtro não aparecem.
    const favorites = new Set();
    let favoritesReady = false;
    let onlyFavorites = false;
    // Profissionais com um pedido de favorito a meio: evita dois cliques seguidos
    const savingFavorites = new Set();

    function showError(message) {
        errorText.textContent = message;
        errorBox.hidden = false;
    }

    function matches(professional) {
        if (onlyFavorites && !favorites.has(professional.user_id)) {
            return false;
        }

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

    // Coração para guardar o profissional. O nome acessível é sempre o mesmo e aria-pressed diz o estado.
    function updateFavoriteButton(button) {
        const id = Number(button.dataset.professionalId);
        const active = favorites.has(id);

        button.setAttribute('aria-pressed', String(active));
        button.title = active ? 'Remover dos favoritos' : 'Adicionar aos favoritos';
        button.textContent = active ? '♥' : '♡';
        button.disabled = savingFavorites.has(id);
    }

    function createFavoriteButton(professional) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'fav-btn';
        button.dataset.professionalId = String(professional.user_id);
        button.setAttribute('aria-label', 'Favorito: ' + (userNames.get(professional.user_id) ?? 'profissional'));
        updateFavoriteButton(button);
        return button;
    }

    function updateFavoritesBar() {
        favoritesToggle.hidden = !favoritesReady;
        favoritesToggle.setAttribute('aria-pressed', String(onlyFavorites));
        favoritesCount.textContent = '(' + favorites.size + ')';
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

        // Capa do cartão: a fotografia do profissional em destaque, por cima do banner.
        // Sem banner fica uma faixa lisa; sem fotografia, o servidor devolve um desenho neutro.
        const cover = document.createElement('div');
        cover.className = 'pro-cover';

        const strip = document.createElement('div');
        strip.className = 'pro-cover__banner';

        if (professional.has_banner === true) {
            const banner = document.createElement('img');
            banner.className = 'banner prof-card__banner';
            banner.src = BCApi.bannerUrl(professional.user_id);
            banner.alt = '';
            banner.loading = 'lazy';
            strip.appendChild(banner);
        }

        const avatar = document.createElement('img');
        avatar.className = 'avatar pro-cover__avatar';
        avatar.src = BCApi.avatarUrl(professional.user_id);
        avatar.alt = '';
        avatar.loading = 'lazy';

        cover.append(strip, avatar);

        const head = document.createElement('div');
        head.className = 'prof-card__head';
        head.appendChild(name);

        // O próprio profissional não se guarda a si mesmo (a API não deixa)
        if (favoritesReady && professional.user_id !== me) {
            head.appendChild(createFavoriteButton(professional));
        }

        card.append(cover, head, trade, city);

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

    function emptyMessage() {
        if (professionals.length === 0) {
            return 'Ainda não há profissionais aprovados.';
        }
        if (onlyFavorites && favorites.size === 0) {
            return 'Ainda não tem favoritos. Use o ♡ de um cartão para guardar um profissional.';
        }
        return 'Nenhum profissional corresponde à pesquisa.';
    }

    function render() {
        list.replaceChildren();
        updateFavoritesBar();

        const shown = professionals.filter(matches);

        if (shown.length === 0) {
            statusBox.textContent = emptyMessage();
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

    // Adiciona ou remove um favorito e atualiza o ecrã. Se a API disser que o estado já é o pedido
    // (já estava guardado, ou já não estava), o ecrã passa a mostrar esse estado, sem erro.
    async function toggleFavorite(id) {
        if (savingFavorites.has(id)) {
            return;
        }

        const wasFavorite = favorites.has(id);

        savingFavorites.add(id);
        errorBox.hidden = true;
        refreshFavoriteButtons();

        try {
            if (wasFavorite) {
                await BCApi.post('/favorite/' + id, { action: 'remove' });
                favorites.delete(id);
            } else {
                await BCApi.post('/favorite', { professional_id: id });
                favorites.add(id);
            }
        } catch (error) {
            if (error.status === 401) {
                window.location.replace(window.BC.api + '/login');
                return;
            }

            if (wasFavorite && error.status === 404) {
                favorites.delete(id);
            } else if (!wasFavorite && error.status === 422 && error.message.includes('já está')) {
                favorites.add(id);
            } else {
                showError(error.message);
            }
        } finally {
            savingFavorites.delete(id);
        }

        // Com "Só favoritos" ligado, tirar um favorito faz o cartão sair da lista
        if (onlyFavorites) {
            render();
        } else {
            updateFavoritesBar();
            refreshFavoriteButtons();
        }
    }

    function refreshFavoriteButtons() {
        list.querySelectorAll('.fav-btn').forEach(updateFavoriteButton);
    }

    list.addEventListener('click', (event) => {
        const button = event.target.closest('.fav-btn');

        if (button) {
            toggleFavorite(Number(button.dataset.professionalId));
        }
    });

    favoritesToggle.addEventListener('click', () => {
        onlyFavorites = !onlyFavorites;
        render();
    });

    async function load() {
        try {
            // Os favoritos são opcionais: se falharem, a lista aparece sem coração e sem o filtro
            const [approved, trades, savedFavorites] = await Promise.all([
                BCApi.get('/professional'),
                BCApi.get('/trade'),
                BCApi.get('/favorite').catch(() => null),
            ]);

            if (Array.isArray(savedFavorites)) {
                savedFavorites.forEach((favorite) => favorites.add(Number(favorite.professional_id)));
                favoritesReady = true;
            }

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

    // Enter no campo de pesquisa não recarrega a página: os filtros já atuam enquanto se escreve
    filters.addEventListener('submit', (event) => event.preventDefault());

    tradeSelect.addEventListener('change', render);
    textInput.addEventListener('input', render);

    load();
})();