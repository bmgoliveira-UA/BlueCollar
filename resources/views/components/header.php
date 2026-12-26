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
    'chat'     => ['label' => 'Assistente',    'path' => '/chat'],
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
            <?php // Avisos: o sino fica escondido até public/js/notifications.js o ligar ?>
            <div class="notify" data-notify hidden>
                <button class="notify__button" type="button" aria-expanded="false" aria-controls="notify-panel" data-notify-button>
                    <svg class="notify__icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">
                        <path d="M12 3a6 6 0 0 0-6 6v3.6L4.4 15.3A1 1 0 0 0 5.3 17h13.4a1 1 0 0 0 .9-1.7L18 12.6V9a6 6 0 0 0-6-6Zm0 19a2.6 2.6 0 0 0 2.5-2h-5A2.6 2.6 0 0 0 12 22Z" fill="currentColor"/>
                    </svg>
                    <span class="visually-hidden" data-notify-label>Avisos</span>
                    <span class="notify__badge" data-notify-badge hidden></span>
                </button>
                <div class="notify__panel" id="notify-panel" data-notify-panel hidden>
                    <h2 class="notify__title">Avisos</h2>
                    <ul class="notify__list" data-notify-list></ul>
                </div>
            </div>
            <button class="site-nav__logout" type="button" data-logout>Sair</button>
        </nav>
    </div>
</header>