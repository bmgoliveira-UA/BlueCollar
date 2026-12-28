<?php
/** @var string $title */
/** @var string $content  HTML do cartão, preenchido pela vista */
/** @var array $scripts   Ficheiros JavaScript desta página, em public/js/ */
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> · Blue Collar</title>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(\App\Support\Url::to('/img/logo-icon.svg'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(\App\Support\Url::to('/css/app.css'), ENT_QUOTES, 'UTF-8') ?>">
    <script>
        // Endereço base da aplicação, usado pelo JavaScript para chamar a API
        window.BC = { api: <?= json_encode(rtrim(\App\Support\Url::to('/'), '/'), JSON_UNESCAPED_SLASHES) ?> };
    </script>
</head>
<body>
<div class="auth-split">
    <section class="auth-split__form">
        <div class="auth__card card">
            <?= $content ?>
        </div>
    </section>

    <aside class="auth-split__showcase" aria-label="Apresentação">
        <div class="auth-split__intro">
            <p class="auth-split__eyebrow">Blue Collar</p>
            <h2>Encontra e marca profissionais de ofício.</h2>
            <p class="text-muted">Canalizadores, eletricistas e outros profissionais, com horários reais e sem marcações sobrepostas.</p>
        </div>
    </aside>
</div>

<?php foreach (($scripts ?? []) as $src): ?>
    <script src="<?= htmlspecialchars(\App\Support\Url::to($src), ENT_QUOTES, 'UTF-8') ?>" defer></script>
<?php endforeach; ?>
</body>
</html>