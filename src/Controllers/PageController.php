<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Support\PageAccess;
use App\Support\Url;
use App\Support\View;
use PDO;

// Páginas da aplicação. Só entregam o HTML: os dados vêm da API, por JavaScript.
// O servidor decide que itens o menu mostra (Agenda só a profissionais, Administração só a
// administradores) e se essas páginas são entregues. Os outros utilizadores vão para o início.
final class PageController
{
    private PageAccess $access;

    public function __construct(PDO $pdo)
    {
        $this->access = new PageAccess($pdo);
    }

    // GET /home
    public function showHome(): void { $this->renderPage('home'); }
    // GET /explore
    public function showExplore(): void { $this->renderPage('explore'); }
    // GET /book?professional=ID
    public function showBook(): void { $this->renderPage('book'); }
    // GET /bookings
    public function showBookings(): void { $this->renderPage('bookings'); }
    // GET /chat
    public function showChat(): void { $this->renderPage('chat'); }
    // GET /profile
    public function showProfile(): void { $this->renderPage('profile'); }

    // GET /schedule: só para profissionais
    public function showSchedule(): void
    {
        $userId = $this->access->userId();

        if ($userId === null || !$this->access->isProfessional($userId)) {
            $this->redirect('/home');
            return;
        }

        $this->renderPage('schedule');
    }

    // GET /admin: pedidos de profissional, só para administradores
    public function showAdmin(): void
    {
        $this->renderAdminPage('admin');
    }

    // GET /admin/trades: gestão das profissões, só para administradores
    public function showAdminTrades(): void
    {
        $this->renderAdminPage('admin-trades');
    }

    private function renderAdminPage(string $view): void
    {
        $userId = $this->access->userId();

        if ($userId === null || !$this->access->isAdmin($userId)) {
            $this->redirect('/home');
            return;
        }

        $this->renderPage($view);
    }

    private function redirect(string $path): void
    {
        header('Location: ' . Url::to($path), true, 302);
    }

    // Os scripts comuns (api, guarda da sessão e avisos), mais public/js/{vista}.js se esse ficheiro existir.
    // $isProfessional e $isAdmin decidem os itens Agenda e Administração do menu.
    // Para quem não tem esse perfil, o item não chega ao HTML.
    private function renderPage(string $view): void
    {
        $scripts    = ['/js/api.js', '/js/app.js', '/js/notifications.js'];
        $pageScript = '/js/' . $view . '.js';

        if (is_file(dirname(__DIR__, 2) . '/public' . $pageScript)) {
            $scripts[] = $pageScript;
        }

        $userId         = $this->access->userId();
        $isProfessional = $userId !== null && $this->access->isProfessional($userId);
        $isAdmin        = $userId !== null && $this->access->isAdmin($userId);

        View::render($view, [
            'scripts'        => $scripts,
            'isProfessional' => $isProfessional,
            'isAdmin'        => $isAdmin,
        ]);
    }
}