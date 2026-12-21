// Início: vai buscar o nome e o papel do utilizador à API e mostra-os.
(function () {
    const greeting = document.getElementById('home-greeting');
    const role = document.getElementById('home-role');

    // Sem token, app.js já redirecionou para o login
    if (!BCApi.session().token) {
        return;
    }

    // Nomes legíveis para os papéis que a API usa
    const ROLE_NAMES = { cliente: 'Cliente', administrador: 'Administrador' };

    async function load() {
        try {
            // GET /token diz quem é o dono do token; GET /user/{id} devolve os dados dele
            const who = await BCApi.get('/token');
            const user = await BCApi.get('/user/' + who.user_id);

            greeting.textContent = 'Olá, ' + user.name + '.';
            role.textContent = ROLE_NAMES[user.role] ?? user.role;
        } catch (error) {
            if (error.status === 401) {
                window.location.replace(window.BC.api + '/login');
                return;
            }
            greeting.textContent = 'Não foi possível carregar os teus dados.';
            role.textContent = error.message;
        }
    }

    load();
})();