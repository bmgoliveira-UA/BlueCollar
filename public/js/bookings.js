// Marcações: lista as marcações do utilizador, como cliente e como profissional, as ações de cada uma,
// o orçamento, a avaliação e, nas concluídas, os detalhes do trabalho e da fatura.
// Os botões de estado separam as marcações (por exemplo, só as concluídas). O endereço /bookings?estado=pendente
// abre a lista já filtrada (é o que os avisos usam).
// Lê com GET /booking, GET /quote, GET /review, GET /completed-job e GET /user/{id}.
// Age com POST /booking/{id} (accept, refuse, cancel, complete), POST /quote (enviar), POST /quote/{id} (accept, reject),
// POST /review (avaliar uma marcação concluída) e POST /completed-job/{id} (set_invoice, referência da fatura).
// Fotografia do problema: GET /problem-photo/{id} (ver), POST /problem-photo?booking_id={id} (enviar)
// e POST /problem-photo/{id} (remove).
(function () {
    const userId = BCApi.session().userId;

    // Sem token, app.js já redirecionou para o login
    if (!userId) {
        return;
    }

    const me = Number(userId);

    const statusText = document.getElementById('bookings-estado');
    const errorBox = document.getElementById('bookings-erro');
    const errorText = document.getElementById('bookings-erro-texto');
    const successBox = document.getElementById('bookings-sucesso');
    const successText = document.getElementById('bookings-sucesso-texto');
    const list = document.getElementById('booking-list');
    const filterBar = document.getElementById('bookings-filtro');

    // Mensagem quando o filtro escolhido não tem marcações
    const EMPTY_MESSAGES = {
        pendente: 'Não tem marcações pendentes.',
        aceite: 'Não tem marcações aceites.',
        concluida: 'Ainda não tem trabalhos concluídos.',
        recusada: 'Não tem marcações recusadas.',
        cancelada: 'Não tem marcações canceladas.',
    };

    const STATUS_LABELS = {
        pendente: 'Pendente',
        aceite: 'Aceite',
        recusada: 'Recusada',
        cancelada: 'Cancelada',
        concluida: 'Concluída',
    };

    // O estado 'expirado' não é guardado: a API calcula-o quando passa a validade
    const QUOTE_LABELS = {
        enviado: 'À espera de resposta',
        aceite: 'Aceite',
        recusado: 'Recusado',
        expirado: 'Expirado',
    };

    // Mesmo formato que a API aceita: até 8 dígitos e 2 casas decimais
    const AMOUNT_PATTERN = /^\d{1,8}(\.\d{1,2})?$/;

    // Opções da avaliação, da melhor para a pior
    const RATING_OPTIONS = [
        [5, '5 — Excelente'],
        [4, '4 — Muito bom'],
        [3, '3 — Razoável'],
        [2, '2 — Fraco'],
        [1, '1 — Mau'],
    ];

    // Mesmo limite que a API
    const COMMENT_MAX = 1000;

    // A referência da fatura tem até 50 caracteres
    const INVOICE_MAX = 50;

    const dayFormat = new Intl.DateTimeFormat('pt-PT', { day: '2-digit', month: '2-digit', year: 'numeric' });
    const hourFormat = new Intl.DateTimeFormat('pt-PT', { hour: '2-digit', minute: '2-digit' });
    const moneyFormat = new Intl.NumberFormat('pt-PT', { style: 'currency', currency: 'EUR' });
    const rateFormat = new Intl.NumberFormat('pt-PT', { maximumFractionDigits: 2 });

    // Evita que dois cliques seguidos enviem o mesmo pedido
    let busy = false;

    // Últimos dados lidos da API: o botão volta a desenhar a lista sem novos pedidos
    let lastData = null;
    // Estado escolhido nos botões: 'todas' ou um estado da marcação.
    // Começa no que vem no endereço (?estado=pendente), se for um estado válido, senão em 'todas'
    const requestedFilter = new URLSearchParams(window.location.search).get('estado');
    let currentFilter = requestedFilter && Object.keys(STATUS_LABELS).includes(requestedFilter) ? requestedFilter : 'todas';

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

    // Numa marcação, a outra parte é a que não sou eu
    function otherPartyId(booking) {
        return booking.client_id === me ? booking.professional_id : booking.client_id;
    }

    // 15/12/2026 · 09:00 – 10:00, na hora deste dispositivo
    function formatWhen(startsAt, endsAt) {
        if (!startsAt) {
            return '';
        }

        const from = new Date(startsAt);
        if (!endsAt) {
            return dayFormat.format(from) + ' · ' + hourFormat.format(from);
        }

        return dayFormat.format(from) + ' · ' + hourFormat.format(from) + ' – ' + hourFormat.format(new Date(endsAt));
    }

    // 31/12/2026 às 18:00, na hora deste dispositivo
    function formatDateTime(iso) {
        const date = new Date(iso);
        return dayFormat.format(date) + ' às ' + hourFormat.format(date);
    }

    // Uma marcação pode ter vários orçamentos (por exemplo, um recusado e outro novo): mostra o mais recente
    function latestQuoteByBooking(quotes) {
        const byBooking = new Map();

        quotes.forEach((quote) => {
            if (quote.booking_id === null) {
                return;
            }

            const current = byBooking.get(quote.booking_id);
            if (!current || quote.id > current.id) {
                byBooking.set(quote.booking_id, quote);
            }
        });

        return byBooking;
    }

    // GET /review devolve uma lista ao cliente (as que escreveu) e { summary, reviews } ao profissional
    // (as que recebeu). Nos dois casos, indexa por marcação.
    function reviewsByBooking(response) {
        const reviews = Array.isArray(response) ? response : (response && response.reviews) || [];
        return new Map(reviews.map((review) => [review.booking_id, review]));
    }

    // GET /completed-job devolve os trabalhos concluídos de que faço parte, como cliente ou como profissional
    function jobsByBooking(jobs) {
        return new Map((Array.isArray(jobs) ? jobs : []).map((job) => [job.booking_id, job]));
    }

    // ★★★★☆, com o texto "4 de 5" para leitores de ecrã
    function createStars(rating) {
        const stars = document.createElement('span');
        stars.className = 'rating-stars';
        stars.setAttribute('role', 'img');
        stars.setAttribute('aria-label', rating + ' de 5');
        stars.textContent = '★'.repeat(rating) + '☆'.repeat(5 - rating);
        return stars;
    }

    // Regras do servidor: só o profissional, só numa marcação aceite e só sem orçamento ativo
    function canSendQuote(booking, quote, isProfessional) {
        if (!isProfessional || booking.status !== 'aceite') {
            return false;
        }

        return !quote || quote.status === 'recusado' || quote.status === 'expirado';
    }

    // Botão que age de imediato (aceitar e recusar). Usa textContent, nunca innerHTML
    function actionButton(label, action, bookingId, className) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.dataset.action = action;
        button.dataset.bookingId = String(bookingId);
        button.textContent = label;
        return button;
    }

    // Botão para responder a um orçamento. Usa data-quote-action, para não se confundir com as ações da marcação
    function quoteButton(label, action, quoteId, className) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.dataset.quoteAction = action;
        button.dataset.quoteId = String(quoteId);
        button.textContent = label;
        return button;
    }

    // Resumo que abre uma caixa (<details>) com um formulário lá dentro
    function disclosure(summaryText, form) {
        const details = document.createElement('details');
        details.className = 'booking-disclosure';

        const summary = document.createElement('summary');
        summary.className = 'btn btn--primary';
        summary.textContent = summaryText;

        details.append(summary, form);
        return details;
    }

    // Formulário com um campo opcional e um botão de envio
    function createActionForm(action, bookingId, options) {
        const form = document.createElement('form');
        form.className = 'booking-action';
        form.dataset.action = action;
        form.dataset.bookingId = String(bookingId);
        form.noValidate = true;

        const inputId = action + '-' + bookingId;

        const label = document.createElement('label');
        label.className = 'label';
        label.htmlFor = inputId;
        label.textContent = options.labelText;

        const input = document.createElement('input');
        input.className = 'input';
        input.type = 'text';
        input.id = inputId;
        input.name = options.name;
        input.placeholder = options.placeholder;
        input.maxLength = options.maxLength;
        input.autocomplete = 'off';
        if (options.inputMode) {
            input.inputMode = options.inputMode;
        }

        const submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = options.submitClass;
        submit.textContent = options.submitLabel;

        form.append(label, input, submit);
        return form;
    }

    // Etiqueta e campo, ligados pelo id
    function field(labelText, control) {
        const label = document.createElement('label');
        label.className = 'label';
        label.htmlFor = control.id;
        label.textContent = labelText;
        return [label, control];
    }

    // Formulário do profissional para enviar um orçamento: descrição, valor e validade opcional
    function createQuoteForm(booking) {
        const form = document.createElement('form');
        form.className = 'booking-action booking-action--quote';
        form.dataset.action = 'quote';
        form.dataset.bookingId = String(booking.id);
        form.dataset.clientId = String(booking.client_id);
        form.noValidate = true;

        const description = document.createElement('textarea');
        description.className = 'input';
        description.id = 'quote-description-' + booking.id;
        description.name = 'description';
        description.rows = 3;
        description.maxLength = 1000;
        description.placeholder = 'Ex.: substituição da torneira, material incluído';

        const amount = document.createElement('input');
        amount.className = 'input';
        amount.type = 'text';
        amount.id = 'quote-amount-' + booking.id;
        amount.name = 'amount';
        amount.inputMode = 'decimal';
        amount.maxLength = 12;
        amount.placeholder = 'Ex.: 150.00';
        amount.autocomplete = 'off';

        const validUntil = document.createElement('input');
        validUntil.className = 'input';
        validUntil.type = 'datetime-local';
        validUntil.id = 'quote-valid-' + booking.id;
        validUntil.name = 'validUntil';

        const submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'btn btn--primary';
        submit.textContent = 'Enviar orçamento';

        form.append(
            ...field('Descrição do trabalho', description),
            ...field('Valor sem IVA, em €', amount),
            ...field('Válido até (opcional)', validUntil),
            submit,
        );
        return form;
    }

    // Orçamento da marcação: o último enviado e, se for o caso, o formulário para enviar um novo
    function createQuoteSection(booking, quote, isProfessional) {
        const canSend = canSendQuote(booking, quote, isProfessional);

        if (!quote && !canSend) {
            return null;
        }

        const section = document.createElement('div');
        section.className = 'booking-quote';

        if (quote) {
            const head = document.createElement('div');
            head.className = 'booking-quote__head';

            const title = document.createElement('h3');
            title.className = 'booking-quote__title';
            title.textContent = 'Orçamento';

            const status = document.createElement('span');
            status.className = 'quote-status quote-status--' + quote.status;
            status.textContent = QUOTE_LABELS[quote.status] ?? quote.status;

            head.append(title, status);

            const amount = document.createElement('p');
            amount.className = 'booking-quote__amount';
            amount.textContent = moneyFormat.format(Number(quote.amount)) + ' sem IVA';

            const description = document.createElement('p');
            description.className = 'booking-quote__description';
            description.textContent = quote.description;

            section.append(head, amount, description);

            if (quote.status === 'enviado' && quote.valid_until) {
                const valid = document.createElement('p');
                valid.className = 'booking-quote__valid text-muted';
                valid.textContent = 'Válido até ' + formatDateTime(quote.valid_until);
                section.appendChild(valid);
            }

            // Só o cliente responde, e só enquanto o orçamento está à espera de resposta
            if (quote.status === 'enviado' && !isProfessional) {
                const actions = document.createElement('div');
                actions.className = 'booking-card__actions';
                actions.append(
                    quoteButton('Aceitar orçamento', 'accept', quote.id, 'btn btn--primary'),
                    quoteButton('Recusar orçamento', 'reject', quote.id, 'btn btn--ghost'),
                );
                section.appendChild(actions);
            }
        }

        if (canSend) {
            section.appendChild(disclosure(quote ? 'Enviar novo orçamento' : 'Enviar orçamento', createQuoteForm(booking)));
        }

        return section;
    }

    // Formulário do cliente para avaliar: classificação de 1 a 5 e comentário opcional
    function createReviewForm(booking) {
        const form = document.createElement('form');
        form.className = 'booking-action booking-action--review';
        form.dataset.action = 'review';
        form.dataset.bookingId = String(booking.id);
        form.noValidate = true;

        const rating = document.createElement('select');
        rating.className = 'input';
        rating.id = 'review-rating-' + booking.id;
        rating.name = 'rating';
        RATING_OPTIONS.forEach(([value, text]) => {
            const option = document.createElement('option');
            option.value = String(value);
            option.textContent = text;
            rating.appendChild(option);
        });

        const comment = document.createElement('textarea');
        comment.className = 'input';
        comment.id = 'review-comment-' + booking.id;
        comment.name = 'comment';
        comment.rows = 3;
        comment.maxLength = COMMENT_MAX;
        comment.placeholder = 'Ex.: pontual e trabalho bem feito';

        const submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'btn btn--primary';
        submit.textContent = 'Enviar avaliação';

        form.append(
            ...field('Classificação', rating),
            ...field('Comentário (opcional)', comment),
            submit,
        );
        return form;
    }

    // Avaliação de uma marcação concluída: a que já existe, ou o formulário para o cliente avaliar
    function createReviewSection(booking, review, isProfessional) {
        if (booking.status !== 'concluida') {
            return null;
        }

        // O profissional só vê a avaliação depois de o cliente a escrever
        if (!review && isProfessional) {
            return null;
        }

        const section = document.createElement('div');
        section.className = 'booking-review';

        if (!review) {
            section.appendChild(disclosure('Avaliar profissional', createReviewForm(booking)));
            return section;
        }

        const title = document.createElement('h3');
        title.className = 'booking-review__title';
        title.textContent = isProfessional ? 'Avaliação do cliente' : 'A sua avaliação';

        section.append(title, createStars(review.rating));

        if (review.comment) {
            const comment = document.createElement('p');
            comment.className = 'booking-review__comment';
            comment.textContent = review.comment;
            section.appendChild(comment);
        }

        return section;
    }

    // Uma linha dos detalhes: nome e valor
    function detailRow(label, value) {
        const row = document.createElement('div');
        row.className = 'job-details__row';

        const term = document.createElement('dt');
        term.textContent = label;

        const description = document.createElement('dd');
        description.textContent = value;

        row.append(term, description);
        return row;
    }

    // "Nome · NIF 123456789 · Morada", só com o que existe
    function describeParty(name, nif, address) {
        return [name, nif ? 'NIF ' + nif : 'Sem NIF', address].filter(Boolean).join(' · ');
    }

    // Formulário do profissional para registar a referência da fatura (só uma vez, a API não deixa alterar)
    function createInvoiceForm(job) {
        const form = document.createElement('form');
        form.className = 'booking-action booking-action--invoice';
        form.dataset.action = 'invoice';
        form.dataset.jobId = String(job.id);
        form.noValidate = true;

        const input = document.createElement('input');
        input.className = 'input';
        input.type = 'text';
        input.id = 'invoice-' + job.id;
        input.name = 'invoice';
        input.maxLength = INVOICE_MAX;
        input.placeholder = 'Ex.: FT 2026/15';
        input.autocomplete = 'off';

        const submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'btn btn--primary';
        submit.textContent = 'Guardar referência';

        form.append(...field('Referência da fatura', input), submit);
        return form;
    }

    // Detalhes do trabalho concluído: serviço, valores, datas, dados fiscais das duas partes e fatura.
    // As duas partes veem o mesmo registo. Só o profissional regista a referência da fatura.
    function createJobSection(booking, job, isProfessional) {
        if (booking.status !== 'concluida' || !job) {
            return null;
        }

        const details = document.createElement('details');
        details.className = 'booking-disclosure booking-job';

        const summary = document.createElement('summary');
        summary.className = 'btn btn--ghost';
        summary.textContent = 'Ver detalhes do trabalho';
        details.appendChild(summary);

        const rows = document.createElement('dl');
        rows.className = 'job-details';

        const vat = Number(job.vat_amount) === 0 && Number(job.vat_rate) === 0
            ? 'Sem IVA'
            : moneyFormat.format(Number(job.vat_amount)) + ' (' + rateFormat.format(Number(job.vat_rate)) + ' %)';

        rows.append(
            detailRow('Serviço', job.trade + ' · ' + job.description),
            detailRow('Valor sem IVA', moneyFormat.format(Number(job.net_amount))),
            detailRow('IVA', vat),
            detailRow('Total', moneyFormat.format(Number(job.total_amount))),
        );

        if (job.started_at) {
            rows.appendChild(detailRow('Início', formatDateTime(job.started_at)));
        }
        rows.append(
            detailRow('Concluído', formatDateTime(job.completed_at)),
            detailRow('Profissional', describeParty(job.professional_name, job.professional_nif, job.professional_address)),
            detailRow('Cliente', describeParty(job.client_name, job.client_nif, job.client_address)),
            detailRow('Fatura', job.invoice_reference ? job.invoice_reference : 'Ainda não registada'),
        );
        details.appendChild(rows);

        if (isProfessional && !job.invoice_reference) {
            details.appendChild(createInvoiceForm(job));
        }

        return details;
    }

    function photoButton(label, action, bookingId) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn--ghost';
        button.dataset.photo = action;
        button.dataset.bookingId = String(bookingId);
        button.textContent = label;
        return button;
    }

    // Fotografia do problema: as duas partes veem-na. Só o cliente a junta, troca ou apaga,
    // e apenas enquanto a marcação está pendente ou aceite.
    function createPhotoSection(booking, isProfessional) {
        const canChange = !isProfessional && (booking.status === 'pendente' || booking.status === 'aceite');

        if (!booking.has_photo && !canChange) {
            return null;
        }

        const section = document.createElement('div');
        section.className = 'booking-card__actions booking-photo';

        if (booking.has_photo) {
            section.appendChild(photoButton('Ver fotografia do problema', 'view', booking.id));
        }

        if (canChange) {
            const input = document.createElement('input');
            input.type = 'file';
            input.accept = 'image/jpeg,image/png,image/webp';
            input.hidden = true;
            input.dataset.bookingId = String(booking.id);

            section.append(
                photoButton(booking.has_photo ? 'Trocar fotografia' : 'Juntar fotografia', 'choose', booking.id),
                input,
            );

            if (booking.has_photo) {
                section.appendChild(photoButton('Apagar fotografia', 'remove', booking.id));
            }
        }

        return section;
    }

    // As ações seguem as regras do servidor: o profissional aceita, recusa e conclui; o cliente cancela
    function createActions(booking, isProfessional) {
        const wrap = document.createElement('div');
        wrap.className = 'booking-card__actions';

        if (booking.status === 'pendente' && isProfessional) {
            wrap.append(
                actionButton('Aceitar', 'accept', booking.id, 'btn btn--primary'),
                actionButton('Recusar', 'refuse', booking.id, 'btn btn--ghost'),
            );
            return wrap;
        }

        if (booking.status === 'aceite' && isProfessional) {
            // Só se conclui depois de o serviço começar (o servidor recusa antes disso)
            if (booking.starts_at && new Date(booking.starts_at) > new Date()) {
                const wait = document.createElement('p');
                wait.className = 'booking-card__wait text-muted';
                wait.textContent = 'Pode concluir o serviço a partir de ' + formatDateTime(booking.starts_at) + '.';
                wrap.appendChild(wait);
                return wrap;
            }

            wrap.appendChild(disclosure('Concluir', createActionForm('complete', booking.id, {
                name: 'amount',
                labelText: 'Valor sem IVA, em € (pode deixar vazio se houver orçamento aceite)',
                placeholder: 'Ex.: 45.50',
                inputMode: 'decimal',
                maxLength: 12,
                submitLabel: 'Concluir serviço',
                submitClass: 'btn btn--primary',
            })));
            return wrap;
        }

        if ((booking.status === 'pendente' || booking.status === 'aceite') && !isProfessional) {
            wrap.appendChild(disclosure('Cancelar', createActionForm('cancel', booking.id, {
                name: 'reason',
                labelText: 'Motivo do cancelamento (opcional)',
                placeholder: 'Ex.: já não preciso',
                maxLength: 255,
                submitLabel: 'Confirmar cancelamento',
                submitClass: 'btn btn--ghost',
            })));
            return wrap;
        }

        return null;
    }

    // Um cartão por marcação. Usa textContent, nunca innerHTML
    function createCard(booking, names, quotes, reviews, jobs) {
        const isProfessional = booking.professional_id === me;

        const item = document.createElement('li');
        item.className = 'booking-card card booking-card--' + booking.status;

        const head = document.createElement('div');
        head.className = 'booking-card__head';

        const title = document.createElement('h2');
        title.className = 'booking-card__title';
        title.textContent = 'Marcação #' + booking.id;

        const status = document.createElement('span');
        status.className = 'booking-status booking-status--' + booking.status;
        status.textContent = STATUS_LABELS[booking.status] ?? booking.status;

        head.append(title, status);

        const who = document.createElement('p');
        who.className = 'booking-card__who';
        who.textContent = (isProfessional ? 'Cliente: ' : 'Profissional: ')
            + (names.get(otherPartyId(booking)) ?? 'Nome indisponível');

        const when = document.createElement('p');
        when.className = 'booking-card__when text-muted';
        when.textContent = formatWhen(booking.starts_at, booking.ends_at);

        item.append(head, who, when);

        if (booking.description) {
            const description = document.createElement('p');
            description.className = 'booking-card__description';
            description.textContent = booking.description;
            item.appendChild(description);
        }

        if (booking.cancel_reason) {
            const reason = document.createElement('p');
            reason.className = 'booking-card__reason';
            reason.textContent = 'Motivo do cancelamento: ' + booking.cancel_reason;
            item.appendChild(reason);
        }

        const photoSection = createPhotoSection(booking, isProfessional);
        if (photoSection) {
            item.appendChild(photoSection);
        }

        const quoteSection = createQuoteSection(booking, quotes.get(booking.id) ?? null, isProfessional);
        if (quoteSection) {
            item.appendChild(quoteSection);
        }

        const jobSection = createJobSection(booking, jobs.get(booking.id) ?? null, isProfessional);
        if (jobSection) {
            item.appendChild(jobSection);
        }

        const reviewSection = createReviewSection(booking, reviews.get(booking.id) ?? null, isProfessional);
        if (reviewSection) {
            item.appendChild(reviewSection);
        }

        const actions = createActions(booking, isProfessional);
        if (actions) {
            item.appendChild(actions);
        }

        return item;
    }

    // Só um botão fica ligado de cada vez: aria-pressed diz o estado aos leitores de ecrã e dá a cor (CSS).
    // Cada botão mostra quantas marcações tem; "Todas" conta todas.
    function updateFilterBar(bookings) {
        filterBar.querySelectorAll('button[data-status]').forEach((button) => {
            const status = button.dataset.status;
            const total = status === 'todas'
                ? bookings.length
                : bookings.filter((booking) => booking.status === status).length;

            button.setAttribute('aria-pressed', String(status === currentFilter));
            button.querySelector('.filter-toggle__count').textContent = '(' + total + ')';
        });
    }

    // Desenha a lista das marcações que correspondem ao filtro escolhido
    function renderBookings(bookings, names, quotes, reviews, jobs) {
        lastData = { bookings, names, quotes, reviews, jobs };
        list.replaceChildren();

        // Sem marcações não há nada para filtrar
        filterBar.hidden = bookings.length === 0;

        if (bookings.length === 0) {
            statusText.textContent = 'Ainda não tem marcações.';
            return;
        }

        updateFilterBar(bookings);

        const shown = currentFilter === 'todas'
            ? bookings
            : bookings.filter((booking) => booking.status === currentFilter);

        if (shown.length === 0) {
            statusText.textContent = EMPTY_MESSAGES[currentFilter] ?? 'Não há marcações neste estado.';
            return;
        }

        statusText.textContent = '';
        shown.forEach((booking) => list.appendChild(createCard(booking, names, quotes, reviews, jobs)));
    }

    // Escolher um estado volta a desenhar a lista com os dados já lidos, sem novos pedidos
    filterBar.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-status]');
        if (!button || button.dataset.status === currentFilter) {
            return;
        }

        currentFilter = button.dataset.status;
        hideMessages();

        if (lastData) {
            renderBookings(lastData.bookings, lastData.names, lastData.quotes, lastData.reviews, lastData.jobs);
        }
    });

    // Pedido opcional: se falhar, devolve null e a página continua (exceto sessão terminada)
    function optional(promise) {
        return promise.catch((error) => {
            if (error.status === 401) {
                throw error;
            }
            return null;
        });
    }

    // Lê as marcações, os orçamentos, as avaliações, os trabalhos concluídos e os nomes das outras partes
    async function load() {
        statusText.textContent = 'A carregar…';

        try {
            // Se os orçamentos, as avaliações ou os trabalhos falharem, as marcações aparecem na mesma
            const [bookings, quotes, reviews, jobs] = await Promise.all([
                BCApi.get('/booking'),
                optional(BCApi.get('/quote')),
                optional(BCApi.get('/review')),
                optional(BCApi.get('/completed-job')),
            ]);

            // Um pedido por pessoa, mesmo que apareça em várias marcações
            const ids = [...new Set(bookings.map((booking) => otherPartyId(booking)))];
            const results = await Promise.allSettled(ids.map((id) => BCApi.get('/user/' + id)));

            const names = new Map(ids.map((id, index) => [
                id,
                results[index].status === 'fulfilled' ? results[index].value.name : 'Nome indisponível',
            ]));

            renderBookings(bookings, names, latestQuoteByBooking(quotes ?? []), reviewsByBooking(reviews), jobsByBooking(jobs));

            if (quotes === null || reviews === null || jobs === null) {
                showError('Não foi possível carregar os orçamentos, as avaliações ou os detalhes dos trabalhos. As marcações estão atualizadas.');
            }
        } catch (error) {
            list.replaceChildren();
            statusText.textContent = '';

            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(error.message);
        }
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
            await load();

            // O sino do cabeçalho conta com o que acabou de mudar
            if (window.BCNotify) {
                window.BCNotify.refresh();
            }
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(error.message);
        } finally {
            busy = false;
        }
    }

    function runAction(bookingId, body, doneMessage) {
        return runRequest('/booking/' + bookingId, body, doneMessage);
    }

    // Envia a fotografia escolhida e volta a carregar a lista
    async function sendPhoto(bookingId, file) {
        if (busy) {
            return;
        }

        busy = true;
        hideMessages();

        try {
            await BCApi.upload('/problem-photo?booking_id=' + bookingId, await BCApi.shrinkImage(file));
            showSuccess('Fotografia guardada.');
            await load();
        } catch (error) {
            if (error.status === 401) {
                redirectToLogin();
                return;
            }
            showError(error.message);
        } finally {
            busy = false;
        }
    }

    // Botões da fotografia: ver, escolher o ficheiro e apagar
    async function handlePhoto(button) {
        const bookingId = Number(button.dataset.bookingId);

        if (button.dataset.photo === 'choose') {
            button.parentElement.querySelector('input[type="file"]').click();
        } else if (button.dataset.photo === 'remove') {
            if (window.confirm('Apagar a fotografia do problema?')) {
                runRequest('/problem-photo/' + bookingId, { action: 'remove' }, 'Fotografia apagada.');
            }
        } else {
            hideMessages();
            try {
                await BCApi.openFile('/problem-photo/' + bookingId, 'problema-' + bookingId + '.jpg');
            } catch (error) {
                if (error.status === 401) {
                    redirectToLogin();
                    return;
                }
                showError(error.message);
            }
        }
    }

    list.addEventListener('change', (event) => {
        const input = event.target;

        if (input.type === 'file' && input.files[0]) {
            sendPhoto(Number(input.dataset.bookingId), input.files[0]);
        }
    });

    // Valida o formulário do orçamento e envia-o. Devolve a mensagem de erro, ou null se foi enviado
    function submitQuote(form) {
        const description = form.elements.description.value.trim();
        const amount = form.elements.amount.value.trim().replace(',', '.');
        const validUntil = form.elements.validUntil.value;

        if (description === '') {
            return 'Escreva a descrição do trabalho.';
        }

        if (!AMOUNT_PATTERN.test(amount) || Number(amount) <= 0) {
            return 'O valor tem de ser um número positivo, com até 2 casas decimais.';
        }

        const body = {
            client_id: Number(form.dataset.clientId),
            booking_id: Number(form.dataset.bookingId),
            description,
            amount,
        };

        if (validUntil !== '') {
            // O campo dá a hora local; a API recebe UTC, sem milissegundos (2026-12-31T18:00:00Z)
            const date = new Date(validUntil);

            if (Number.isNaN(date.getTime())) {
                return 'A data de validade não é válida.';
            }
            if (date <= new Date()) {
                return 'A validade do orçamento tem de estar no futuro.';
            }
            body.valid_until = date.toISOString().slice(0, 19) + 'Z';
        }

        runRequest('/quote', body, 'Orçamento enviado ao cliente.');
        return null;
    }

    // Valida a avaliação e envia-a. Devolve a mensagem de erro, ou null se foi enviada
    function submitReview(form) {
        const rating = Number(form.elements.rating.value);
        const comment = form.elements.comment.value.trim();

        // A API exige um número inteiro de 1 a 5 (não aceita texto)
        if (!Number.isInteger(rating) || rating < 1 || rating > 5) {
            return 'Escolha uma classificação de 1 a 5.';
        }
        if (comment.length > COMMENT_MAX) {
            return 'O comentário tem de ter no máximo ' + COMMENT_MAX + ' caracteres.';
        }

        const body = { booking_id: Number(form.dataset.bookingId), rating };

        if (comment !== '') {
            body.comment = comment;
        }

        runRequest('/review', body, 'Avaliação enviada. Obrigado!');
        return null;
    }

    // Valida a referência da fatura e envia-a. Devolve a mensagem de erro, ou null se foi enviada
    function submitInvoice(form) {
        const reference = form.elements.invoice.value.trim();

        if (reference === '') {
            return 'Escreva a referência da fatura.';
        }
        if (reference.length > INVOICE_MAX) {
            return 'A referência pode ter até ' + INVOICE_MAX + ' caracteres.';
        }

        runRequest('/completed-job/' + Number(form.dataset.jobId),
            { action: 'set_invoice', invoice_reference: reference },
            'Referência da fatura guardada.');
        return null;
    }

    // Botões diretos: aceitar e recusar a marcação, aceitar e recusar o orçamento
    list.addEventListener('click', (event) => {
        const photo = event.target.closest('button[data-photo]');
        if (photo) {
            handlePhoto(photo);
            return;
        }

        const quoteAction = event.target.closest('button[data-quote-action]');
        if (quoteAction) {
            const quoteId = Number(quoteAction.dataset.quoteId);

            if (quoteAction.dataset.quoteAction === 'accept') {
                runRequest('/quote/' + quoteId, { action: 'accept' }, 'Orçamento aceite.');
            } else if (quoteAction.dataset.quoteAction === 'reject') {
                runRequest('/quote/' + quoteId, { action: 'reject' }, 'Orçamento recusado.');
            }
            return;
        }

        const button = event.target.closest('button[data-action]');
        if (!button) {
            return;
        }

        const bookingId = Number(button.dataset.bookingId);

        if (button.dataset.action === 'accept') {
            runAction(bookingId, { action: 'accept' }, 'Marcação aceite.');
        } else if (button.dataset.action === 'refuse') {
            runAction(bookingId, { action: 'refuse' }, 'Marcação recusada.');
        }
    });

    // Formulários: concluir, cancelar, enviar orçamento e avaliar
    list.addEventListener('submit', (event) => {
        event.preventDefault();

        const form = event.target;
        const bookingId = Number(form.dataset.bookingId);

        if (form.dataset.action === 'invoice') {
            const problem = submitInvoice(form);
            if (problem) {
                showError(problem);
            }
            return;
        }

        if (form.dataset.action === 'review') {
            const problem = submitReview(form);
            if (problem) {
                showError(problem);
            }
            return;
        }

        if (form.dataset.action === 'quote') {
            const problem = submitQuote(form);
            if (problem) {
                showError(problem);
            }
            return;
        }

        if (form.dataset.action === 'complete') {
            const amount = form.elements.amount.value.trim().replace(',', '.');
            const body = { action: 'complete' };

            // Sem valor, a API usa o do orçamento aceite. Se não houver orçamento, responde com erro
            if (amount !== '') {
                if (!AMOUNT_PATTERN.test(amount) || Number(amount) <= 0) {
                    showError('O valor tem de ser um número positivo, com até 2 casas decimais.');
                    return;
                }
                body.net_amount = amount;
            }

            runAction(bookingId, body, 'Marcação concluída.');
            return;
        }

        if (form.dataset.action === 'cancel') {
            const reason = form.elements.reason.value.trim();
            const body = { action: 'cancel' };

            if (reason !== '') {
                body.reason = reason;
            }

            runAction(bookingId, body, 'Marcação cancelada.');
        }
    });

    load();
})();