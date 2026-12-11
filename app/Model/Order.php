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
        string $direction = 'DESC',
        ?int $limit = null,
        int $offset = 0,
        string $term = ''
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
        $conditions = [];
        $params = [];
        if ($userId !== null) {
            $conditions[] = 'sales_order.user_id = :user_id';
            $params['user_id'] = $userId;
        }
        if ($term !== '') {
            $conditions[] = '(
                sales_order.order_number LIKE :search_order
                OR customer.customer_code LIKE :search_code
                OR customer.first_name LIKE :search_first_name
                OR customer.last_name LIKE :search_last_name
                OR app_user.username LIKE :search_username
                OR sales_order.status LIKE :search_status
                OR sales_order.payment_status LIKE :search_payment_status
            )';
            $searchTerm = '%' . $term . '%';
            $params['search_order'] = $searchTerm;
            $params['search_code'] = $searchTerm;
            $params['search_first_name'] = $searchTerm;
            $params['search_last_name'] = $searchTerm;
            $params['search_username'] = $searchTerm;
            $params['search_status'] = $searchTerm;
            $params['search_payment_status'] = $searchTerm;
        }
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY ' . $columns[$orderBy] . ' ' . $direction
            . ', sales_order.id DESC';
        if ($limit !== null) {
            if ($limit < 1 || $offset < 0) {
                throw new \InvalidArgumentException('Pagination de commandes invalide.');
            }

            $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;
        }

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
