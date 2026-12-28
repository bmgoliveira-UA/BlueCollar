<?php
/** @var string $title */
/** @var string $content  HTML da página, preenchido pela vista */
/** @var string $active   Chave do item ativo no menu, por exemplo 'inicio' ou 'profile' */
/** @var array  $scripts  Ficheiros JavaScript desta página, em public/js/ */

$e = fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> · Blue Collar</title>
    <link rel="icon" type="image/svg+xml" href="<?= $e(\App\Support\Url::to('/img/logo-icon.svg')) ?>">
    <link rel="stylesheet" href="<?= $e(\App\Support\Url::to('/css/app.css')) ?>">
    <script>
        // Endereço base da aplicação, usado pelo JavaScript para chamar a API
        window.BC = { api: <?= json_encode(rtrim(\App\Support\Url::to('/'), '/'), JSON_UNESCAPED_SLASHES) ?> };
    </script>
</head>
<body>
<?php require __DIR__ . '/../components/header.php'; ?>

<main class="page">
    <?= $content ?>
</main>

<?php foreach (($scripts ?? []) as $src): ?>
    <script src="<?= $e(\App\Support\Url::to($src)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>