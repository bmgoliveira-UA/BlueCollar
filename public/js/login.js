// Ecrã de entrada: envia o formulário para a API e guarda o token.
(function () {
    const form = document.getElementById('login-form');
    const submit = document.getElementById('login-submit');
    const errorBox = document.getElementById('login-error');
    const errorText = document.getElementById('login-error-text');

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

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideError();

        const email = form.elements.email.value.trim();
        const password = form.elements.password.value;

        if (email === '' || password === '') {
            showError('Preenche o email e a palavra-passe.');
            return;
        }

        submit.disabled = true;
        try {
            await BCApi.login(email, password);
            window.location.replace(window.BC.api + '/home');
        } catch (error) {
            showError(error.message);
            submit.disabled = false;
        }
    });
})();