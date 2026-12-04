<?php

declare(strict_types=1);

namespace App\Controllers;

/**
 * The site address itself: the catalogue for members, the dashboard for staff – shown right there, not redirected.
 */
class Home extends BaseController
{
    public function index()
    {
        $controller = $this->auth->homePage() === 'books' ? new Books() : new Dashboard();
        $controller->initController($this->request, $this->response, $this->logger);

        return $controller->index();
    }
}
