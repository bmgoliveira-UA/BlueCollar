// Criar conta: envia o formulário para a API, entra com a conta nova e vai para o início.
(function () {
    const form = document.getElementById('register-form');
    const submit = document.getElementById('register-submit');
    const errorBox = document.getElementById('register-error');
    const errorText = document.getElementById('register-error-text');

    // Quem já tem token vai diretamente para o início
    if (BCApi.session().token) {
        window.location.replace(window.BC.api + '/home');
        return;
    }

    function showError(message) {
        errorText.textContent = message;
        errorBox.hidden = false;
    }

    function hideError() {
        errorBox.hidden = true;
        errorText.textContent = '';
    }

    // As mesmas regras da API: 8 caracteres, uma maiúscula e um número
    function passwordProblem(password) {
        if (password.length < 8 || !/[A-Z]/.test(password) || !/[0-9]/.test(password)) {
            return 'A palavra-passe tem de ter 8 caracteres, uma maiúscula e um número.';
        }

        return null;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideError();

        const name = form.elements.namedItem('name').value.trim();
        const email = form.elements.namedItem('email').value.trim();
        const password = form.elements.namedItem('password').value;

        if (name === '' || email === '' || password === '') {
            showError('Preenche o nome, o email e a palavra-passe.');
            return;
        }

        const problem = passwordProblem(password);
        if (problem !== null) {
            showError(problem);
            return;
        }

        submit.disabled = true;

        try {
            await BCApi.register(name, email, password);
        } catch (error) {
            showError(error.message);
            submit.disabled = false;
            return;
        }

        // A API não devolve token no registo: entra-se logo a seguir, com os mesmos dados
        try {
            await BCApi.login(email, password);
            window.location.replace(window.BC.api + '/home');
        } catch (error) {
            // A conta foi criada, mas a entrada falhou: a pessoa entra pela página de login
            window.location.replace(window.BC.api + '/login');
        }
    });
})();