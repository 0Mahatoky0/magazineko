<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int $id
 * @property string $order_number
 * @property int $customer_id
 * @property int $user_id
 * @property string $status
 * @property string $payment_status
 * @property string|null $payment_method
 * @property int $total_amount
 * @property string $created_at
 * @property string $updated_at
 * @property string $customer_code
 * @property string $customer_first_name
 * @property string $customer_last_name
 * @property string $username
 */
class Order extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'sales_order');
    }

    /**
     * @return array<int, self>
     */
    public function findAllWithDetails(
        ?int $userId = null,
        string $orderBy = 'created_at',
        string $direction = 'DESC'
    ): array
    {
        $columns = [
            'order_number' => 'sales_order.order_number',
            'customer' => 'customer.last_name',
            'status' => 'sales_order.status',
            'payment_status' => 'sales_order.payment_status',
            'total_amount' => 'sales_order.total_amount',
            'created_at' => 'sales_order.created_at',
        ];
        $direction = strtoupper($direction);
        if (!isset($columns[$orderBy]) || !in_array($direction, ['ASC', 'DESC'], true)) {
            throw new \InvalidArgumentException('Tri des commandes invalide.');
        }

        $sql = 'SELECT sales_order.*,
                       customer.customer_code,
                       customer.first_name AS customer_first_name,
                       customer.last_name AS customer_last_name,
                       app_user.username
                FROM sales_order
                INNER JOIN customer ON customer.id = sales_order.customer_id
                INNER JOIN `user` AS app_user ON app_user.id = sales_order.user_id';
        $params = [];
        if ($userId !== null) {
            $sql .= ' WHERE sales_order.user_id = :user_id';
            $params['user_id'] = $userId;
        }
        $sql .= ' ORDER BY ' . $columns[$orderBy] . ' ' . $direction
            . ', sales_order.id DESC';

        $rows = $this->query($sql, $params);

        if (!is_array($rows)) {
            return [];
        }

        $orders = [];
        foreach ($rows as $row) {
            if ($row instanceof self) {
                $orders[] = $row;
            }
        }

        return $orders;
    }

    public function findWithDetails(int $id, ?int $userId = null): ?self
    {
        $sql = 'SELECT sales_order.*,
                       customer.customer_code,
                       customer.first_name AS customer_first_name,
                       customer.last_name AS customer_last_name,
                       app_user.username
                FROM sales_order
                INNER JOIN customer ON customer.id = sales_order.customer_id
                INNER JOIN `user` AS app_user ON app_user.id = sales_order.user_id
                WHERE sales_order.id = :id';
        $params = ['id' => $id];
        if ($userId !== null) {
            $sql .= ' AND sales_order.user_id = :user_id';
            $params['user_id'] = $userId;
        }
        $sql .= ' LIMIT 1';

        $order = $this->query(
            $sql,
            $params,
            null,
            true
        );

        return $order instanceof self && $order->isHydrated()
            ? $order
            : null;
    }
}
