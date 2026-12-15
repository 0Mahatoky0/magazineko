<?php

namespace App\Model;

use PDO;

class AuditLog
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function save(array $data): int
    {
        $query = $this->db->prepare(
            'INSERT INTO AuditLog (user_id, action, table_name, record_id, timestamp)
             VALUES (:user_id, :action, :table_name, :record_id, COALESCE(:timestamp, CURRENT_TIMESTAMP))'
        );

        $query->execute([
            'user_id' => (int) $data['user_id'],
            'action' => $data['action'],
            'table_name' => $data['table_name'],
            'record_id' => (int) $data['record_id'],
            'timestamp' => $data['timestamp'] ?? null,
        ]);

        return (int) $this->db->lastInsertId();
    }
}