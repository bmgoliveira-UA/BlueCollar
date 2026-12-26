<?php
$title  = 'Assistente';
$active = 'chat';

$bookings = htmlspecialchars(\App\Support\Url::to('/bookings'), ENT_QUOTES, 'UTF-8');

ob_start();
?>
<header class="page__header">
    <h1 class="page__title">Assistente</h1>
    <p class="page__subtitle">Descreva o problema e o assistente procura um profissional e um horário livre. A marcação só é pedida quando a confirmar.</p>
</header>

<div class="notice notice--danger" role="alert" id="chat-erro" hidden>
    <p id="chat-erro-texto"></p>
</div>

<div class="notice notice--success" role="status" id="chat-sucesso" hidden>
    <p id="chat-sucesso-texto"></p>
    <a class="btn btn--ghost" href="<?= $bookings ?>">Ver marcações</a>
</div>

<div class="chat" id="chat-log" role="log" aria-live="polite" aria-label="Conversa com o assistente" aria-busy="true"></div>

<div class="chips chat-suggestions" id="chat-sugestoes" role="group" aria-label="Exemplos de pedidos" hidden></div>

<form class="chat-form" id="chat-form" novalidate>
    <div class="field chat-form__field">
        <label class="visually-hidden" for="chat-input">A sua mensagem</label>
        <textarea class="textarea" id="chat-input" name="message" rows="1" maxlength="1000"
                  placeholder="Descreva o problema"></textarea>
    </div>
    <button class="btn btn--primary" type="submit" id="chat-send">Enviar</button>
</form>
<p class="help">Enter envia a mensagem e Shift+Enter muda de linha. Até 1000 caracteres.</p>
<?php
$content = ob_get_clean();
require __DIR__ . '/layouts/app.php';