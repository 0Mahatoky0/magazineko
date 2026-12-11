<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int $id
 * @property int $order_id
 * @property string|null $old_status
 * @property string $new_status
 * @property int $user_id
 * @property string $changed_at
 * @property string $changed_by_username
 */
class OrderStatusHistory extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'order_status_history');
    }

    /**
     * @return array<int, self>
     */
    public function findForOrder(int $orderId): array
    {
        $rows = $this->query(
            'SELECT order_status_history.*,
                    app_user.username AS changed_by_username
             FROM order_status_history
             INNER JOIN `user` AS app_user
                ON app_user.id = order_status_history.user_id
             WHERE order_status_history.order_id = :order_id
             ORDER BY order_status_history.id ASC',
            ['order_id' => $orderId]
        );

        if (!is_array($rows)) {
            return [];
        }

        $history = [];
        foreach ($rows as $row) {
            if ($row instanceof self) {
                $history[] = $row;
            }
        }

        return $history;
    }
}
