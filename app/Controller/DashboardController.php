<?php

namespace App\Controller;

use Flight;
use App\Service\Flash;

class DashboardController
{
    private Flash $flash;

    public function __construct(Flash $flash)
    {
        $this->flash = $flash;
    }

    public function index()
    {
        $session = Flight::session();

        Flight::render('dashboard.twig', [
            'username' => $session->get('username'),
            'csrf_token' => $session->get('csrf_token')
        ]);
    }

    public function test()
    {
        $this->flash->success('Test Flash réussi !');

        Flight::redirect('/dashboard');
    }
}
