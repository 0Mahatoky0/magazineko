<?php

namespace App\Service;

use Flight;
use flight\Session;

class Csrf
{
    private const SESSION_KEY = 'csrf_token';

    public static function token(?Session $session = null): string
    {
        $session = $session ?? Flight::session();
        $token = $session->get(self::SESSION_KEY);

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $session->set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    public static function verify(?string $token, ?Session $session = null): bool
    {
        $session = $session ?? Flight::session();
        $sessionToken = $session->get(self::SESSION_KEY);

        $isValid = is_string($token)
            && $token !== ''
            && is_string($sessionToken)
            && $sessionToken !== ''
            && hash_equals($sessionToken, $token);

        if ($isValid) {
            $session->delete(self::SESSION_KEY);
        }

        return $isValid;
    }
}
