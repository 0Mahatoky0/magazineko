<?php

namespace App\Middleware;

use Flight;

class AuthMiddleware
{

    public function before($params = [])
    {
        $session = Flight::session();

        if (!$session->get('user_id')) {
            Flight::redirect('/login');

            exit;
        }
    }
}
