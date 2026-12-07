<?php

namespace App\Middleware;

use Flight;
use PDO;

class RoleMiddleware
{
    private array $allowedRoles;

    public function __construct(array $allowedRoles)
    {
        $this->allowedRoles = $allowedRoles;
    }

    public function before($params = [])
    {
        $session = Flight::session();
        $roleId = $session->get('role_id');

        if (!$roleId) {
            Flight::redirect('/login');
            exit;
        }

        $db = Flight::db();

        $query = $db->prepare(
            'SELECT name FROM role WHERE id = :id LIMIT 1'
        );

        $query->execute(['id' => $roleId]);

        $roleName = $query->fetchColumn();

        if (
            $roleName === false ||
            !in_array($roleName, $this->allowedRoles, true)
        ) {
            Flight::halt(403, 'Accès interdit : permissions insuffisantes.');
        }
    }
}
