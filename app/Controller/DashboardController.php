<?php

namespace App\Controller;

use Flight;

class DashboardController
{
    public function index()
    {
        $session = Flight::session();

        Flight::render('dashboard.twig', [
            'username' => $session->get('username'),
            'csrf_token' => $session->get('csrf_token')
        ]);
    }
}
