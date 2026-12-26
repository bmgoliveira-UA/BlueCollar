// Guarda da área da aplicação (todas as páginas exceto login e registo).
// Confirma a sessão, mantém o cookie da página (é com ele que o servidor reconhece quem pede a página),
// trata do logout e recarrega uma vez, se for preciso, para o menu mostrar a Agenda ao profissional.
(function () {
    const session = BCApi.session();
    const RELOAD_FLAG = 'bc_reloaded_for_agenda';

    if (!session.token) {
        window.location.replace(window.BC.api + '/login');
        return;
    }

    document.querySelectorAll('[data-logout]').forEach((button) => {
        button.addEventListener('click', async () => {
            button.disabled = true;

            try {
                await BCApi.logout();
            } catch (error) {
                // Mesmo que a API falhe, sai-se do lado do browser
            }

            await fetch(window.BC.api + '/session/end', {
                method: 'POST',
                credentials: 'same-origin',
            }).catch(() => {});

            window.location.replace(window.BC.api + '/login');
        });
    });

    // Fotografia do próprio utilizador, junto ao botão Sair. Sem fotografia, o servidor devolve um desenho neutro.
    const logoutButton = document.querySelector('.site-nav [data-logout]');

    if (logoutButton && session.userId) {
        const avatar = document.createElement('img');
        avatar.className = 'site-nav__avatar';
        avatar.src = BCApi.avatarUrl(session.userId);
        avatar.alt = '';
        avatar.width = 32;
        avatar.height = 32;
        logoutButton.before(avatar);
    }

    // O menu vem do servidor, que só conhece o utilizador com o cookie da página.
    // Na primeira página depois de entrar, o cookie ainda não existia quando a página foi gerada.
    // Se o perfil for de profissional e a Agenda não aparecer, recarrega-se uma vez.
    async function syncAgendaLink() {
        if (document.querySelector('[data-professional-only]')) {
            sessionStorage.removeItem(RELOAD_FLAG);
            return;
        }

        // Já recarregou e a Agenda continua sem aparecer: não insistir, para não criar um ciclo
        if (!session.userId || sessionStorage.getItem(RELOAD_FLAG)) {
            return;
        }

        try {
            // 200 = tem perfil de profissional, em qualquer estado. 404 = cliente.
            await BCApi.get('/professional/' + session.userId);
        } catch (error) {
            return;
        }

        sessionStorage.setItem(RELOAD_FLAG, '1');
        window.location.reload();
    }

    // POST /session: o servidor guarda o token num cookie só para as páginas.
    // Só depois de o cookie existir é que se verifica o menu.
    fetch(window.BC.api + '/session', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ token: session.token }),
    })
        .then((response) => (response.ok ? syncAgendaLink() : null))
        .catch(() => {});
})();