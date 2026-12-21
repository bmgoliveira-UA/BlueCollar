<?php
/** @var string $active */
/** @var bool $isProfessional */
/** @var bool $isAdmin */
$isProfessional = $isProfessional ?? false;
$isAdmin = $isAdmin ?? false;
$e = fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$navItems = [
    'inicio'   => ['label' => 'Início',        'path' => '/home'],
    'explore'  => ['label' => 'Explorar',      'path' => '/explore'],
    'bookings' => ['label' => 'Marcações',     'path' => '/bookings'],
    'schedule' => ['label' => 'Agenda',        'path' => '/schedule', 'professional' => true],
    'admin'    => ['label' => 'Administração', 'path' => '/admin',    'admin' => true],
    'profile'  => ['label' => 'Perfil',        'path' => '/profile'],
];
?>
<header class="site-header">
    <div class="site-header__inner">
        <a href="<?= $e(\App\Support\Url::to('/home')) ?>">
            <img class="site-header__logo" src="<?= $e(\App\Support\Url::to('/img/logo.svg')) ?>" alt="Blue Collar">
        </a>
        <nav class="site-nav" aria-label="Principal">
            <?php foreach ($navItems as $key => $item): ?>
                <?php if (!empty($item['professional']) && !$isProfessional) { continue; } ?>
                <?php if (!empty($item['admin']) && !$isAdmin) { continue; } ?>
                <a href="<?= $e(\App\Support\Url::to($item['path'])) ?>"
                   <?= ($active ?? '') === $key ? 'aria-current="page"' : '' ?>
                   <?= !empty($item['professional']) ? 'data-professional-only' : '' ?>
                   <?= !empty($item['admin']) ? 'data-admin-only' : '' ?>><?= $e($item['label']) ?></a>
            <?php endforeach; ?>
            <button class="site-nav__logout" type="button" data-logout>Sair</button>
        </nav>
    </div>
</header>