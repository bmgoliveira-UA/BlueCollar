// Cliente da API para o browser.
// Guarda o token (o mesmo que a app usa), envia-o em cada pedido e traduz os erros.
(function () {
    const TOKEN_KEY = 'bc_token';
    const USER_KEY = 'bc_user_id';

    // Mensagens para os códigos de erro que a API devolve
    const MESSAGES = {
        INVALID_CREDENTIALS: 'Email ou palavra-passe incorretos.',
        TOO_MANY_ATTEMPTS: 'Demasiadas tentativas falhadas. Espera alguns minutos e tenta outra vez.',
        INVALID_TOKEN: 'A sessão terminou. Entra outra vez.',
        UNAUTHENTICATED: 'A sessão terminou. Entra outra vez.',
        FORBIDDEN: 'Não tens permissão para fazer isto.',
        NOT_FOUND: 'Não encontrámos o que procuravas.',
        INTERNAL_ERROR: 'Ocorreu um erro no servidor. Tenta mais tarde.',
        AI_UNAVAILABLE: 'O assistente não está disponível neste momento. Tenta mais tarde.',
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

    // Faz o pedido. Em caso de falha de rede devolve um ApiError com status 0.
    async function send(method, path, headers, body) {
        try {
            return await fetch(window.BC.api + path, { method, headers, body });
        } catch (error) {
            throw new ApiError(0, 'Sem ligação ao servidor. Verifica a internet.');
        }
    }

    function authHeaders(useToken) {
        const headers = { Accept: 'application/json' };
        const token = useToken ? getToken() : null;

        if (token) {
            headers.Authorization = 'Bearer ' + token;
        }
        return headers;
    }

    // Resposta de erro da API: apaga o token se já não serve e devolve o erro com a mensagem em português
    async function failure(response) {
        let data = {};
        try {
            data = await response.json();
        } catch (error) {
            data = {};
        }

        // Um token inválido ou expirado é apagado, para não voltar a ser enviado
        if (data.error === 'INVALID_TOKEN' || data.error === 'UNAUTHENTICATED') {
            clearSession();
        }
        return new ApiError(response.status, messageFrom(data, response.status));
    }

    async function request(method, path, body, useToken = true) {
        const headers = authHeaders(useToken);

        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
        }

        const response = await send(method, path, headers, body === undefined ? undefined : JSON.stringify(body));

        if (!response.ok) {
            throw await failure(response);
        }

        try {
            return await response.json();
        } catch (error) {
            return {};
        }
    }

    // Envio de ficheiros. O Content-Type fica por conta do browser, que acrescenta o limite do multipart.
    async function upload(path, formData) {
        const response = await send('POST', path, authHeaders(true), formData);

        if (!response.ok) {
            throw await failure(response);
        }

        try {
            return await response.json();
        } catch (error) {
            return {};
        }
    }

    // Descarrega um ficheiro que exige sessão (o certificado). Um <a href> não envia o token.
    async function download(path) {
        const response = await send('GET', path, authHeaders(true));

        if (!response.ok) {
            throw await failure(response);
        }
        return response.blob();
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

        // POST multipart: o campo do ficheiro chama-se sempre "file"
        upload(path, file) {
            const formData = new FormData();
            formData.append('file', file);
            return upload(path, formData);
        },

        download(path) {
            return download(path);
        },

        // Fotografias de telemóvel costumam passar o limite de 2 MB: são reduzidas no browser antes do envio.
        // Se o browser não conseguir, segue o ficheiro original e a API responde com o erro.
        async shrinkImage(file, maxSide = 1600) {
            const limit = 2 * 1024 * 1024;

            if (file.size <= limit || !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                return file;
            }

            try {
                const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
                const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * scale);
                canvas.height = Math.round(bitmap.height * scale);

                const context = canvas.getContext('2d');
                context.fillStyle = '#FFFFFF';
                context.fillRect(0, 0, canvas.width, canvas.height);
                context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);

                const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));
                return blob || file;
            } catch (error) {
                return file;
            }
        },

        // Endereço do banner de um profissional
        bannerUrl(userId, version) {
            return window.BC.api + '/banner/' + encodeURIComponent(String(userId))
                + (version ? '?v=' + encodeURIComponent(String(version)) : '');
        },

        // Endereço da fotografia de um utilizador. O "v" obriga o browser a ir buscar a nova depois de uma alteração.
        avatarUrl(userId, version) {
            return window.BC.api + '/avatar/' + encodeURIComponent(String(userId))
                + (version ? '?v=' + encodeURIComponent(String(version)) : '');
        },

        // Abre um ficheiro privado num separador novo. A janela abre já no clique (senão o browser bloqueia)
        // e só depois recebe o ficheiro. Se o browser não deixar abrir, o ficheiro é descarregado.
        async openFile(path, fileName) {
            const tab = window.open('', '_blank');

            if (tab) {
                tab.opener = null;
            }

            try {
                const blob = await download(path);
                const url = URL.createObjectURL(blob);

                if (tab) {
                    tab.location.href = url;
                } else {
                    const link = document.createElement('a');
                    link.href = url;
                    link.download = fileName || 'ficheiro';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                }

                // O separador já tem o ficheiro carregado ao fim de um minuto
                setTimeout(() => URL.revokeObjectURL(url), 60000);
            } catch (error) {
                if (tab) {
                    tab.close();
                }
                throw error;
            }
        },

        session() {
            return { token: getToken(), userId: localStorage.getItem(USER_KEY) };
        },
    };
})();