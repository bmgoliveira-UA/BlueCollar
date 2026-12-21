// Cliente da API para o browser.
// Guarda o token (o mesmo que a app usa), envia-o em cada pedido e traduz os erros.
(function () {
    const TOKEN_KEY = 'bc_token';
    const USER_KEY = 'bc_user_id';

    // Mensagens para os códigos de erro que a API devolve
    const MESSAGES = {
        INVALID_CREDENTIALS: 'Email ou palavra-passe incorretos.',
        INVALID_TOKEN: 'A sessão terminou. Entra outra vez.',
        UNAUTHENTICATED: 'A sessão terminou. Entra outra vez.',
        FORBIDDEN: 'Não tens permissão para fazer isto.',
        NOT_FOUND: 'Não encontrámos o que procuravas.',
        INTERNAL_ERROR: 'Ocorreu um erro no servidor. Tenta mais tarde.',
    };

    class ApiError extends Error {
        constructor(status, message) {
            super(message);
            this.name = 'ApiError';
            this.status = status;
        }
    }

    function getToken() {
        return localStorage.getItem(TOKEN_KEY);
    }

    function saveSession(token, userId) {
        localStorage.setItem(TOKEN_KEY, token);
        localStorage.setItem(USER_KEY, String(userId));
    }

    function clearSession() {
        localStorage.removeItem(TOKEN_KEY);
        localStorage.removeItem(USER_KEY);
    }

    function messageFrom(data, status) {
        if (typeof data.error === 'string' && MESSAGES[data.error]) {
            return MESSAGES[data.error];
        }
        // As regras de negócio chegam como texto em português, por exemplo "Já existe uma conta com este email."
        if (typeof data.error === 'string' && data.error !== '') {
            return data.error;
        }
        if (Array.isArray(data.errors) && data.errors.length > 0) {
            return 'Confirma os dados do formulário.';
        }
        return status >= 500 ? MESSAGES.INTERNAL_ERROR : 'Não foi possível concluir o pedido.';
    }

    async function request(method, path, body, useToken = true) {
        const headers = { Accept: 'application/json' };
        const token = useToken ? getToken() : null;

        if (token) {
            headers.Authorization = 'Bearer ' + token;
        }
        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
        }

        let response;
        try {
            response = await fetch(window.BC.api + path, {
                method,
                headers,
                body: body === undefined ? undefined : JSON.stringify(body),
            });
        } catch (error) {
            throw new ApiError(0, 'Sem ligação ao servidor. Verifica a internet.');
        }

        let data = {};
        try {
            data = await response.json();
        } catch (error) {
            data = {};
        }

        if (!response.ok) {
            // Um token inválido ou expirado é apagado, para não voltar a ser enviado
            if (data.error === 'INVALID_TOKEN' || data.error === 'UNAUTHENTICATED') {
                clearSession();
            }
            throw new ApiError(response.status, messageFrom(data, response.status));
        }

        return data;
    }

    window.BCApi = {
        ApiError,

        // Não envia token antigo: um token expirado faria o pedido falhar antes de chegar ao login
        async login(email, password) {
            const data = await request('POST', '/token', { email, password }, false);
            saveSession(data.token, data.user_id);
            return data;
        },

        // A API não devolve token no registo, por isso o login é feito a seguir
        register(name, email, password) {
            return request('POST', '/user', { name, email, password }, false);
        },

        // Revoga o token no servidor e apaga-o no browser, mesmo que o pedido falhe
        async logout() {
            try {
                await request('POST', '/token', { action: 'revoke' });
            } catch (error) {
                // Ignora: o token é apagado no browser de qualquer forma
            } finally {
                clearSession();
            }
        },

        get(path) {
            return request('GET', path);
        },

        post(path, body) {
            return request('POST', path, body);
        },

        session() {
            return { token: getToken(), userId: localStorage.getItem(USER_KEY) };
        },
    };
})();