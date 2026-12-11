<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int $id
 * @property int $order_id
 * @property int $product_id
 * @property string $product_name
 * @property int $quantity
 * @property int $unit_price
 * @property int $subtotal
 */
class OrderItem extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'order_item');
    }

    /**
     * @return array<int, self>
     */
    public function findForOrder(int $orderId): array
    {
        $rows = $this->query(
            'SELECT order_item.*
             FROM order_item
             WHERE order_item.order_id = :order_id
             ORDER BY order_item.id ASC',
            ['order_id' => $orderId]
        );

        if (!is_array($rows)) {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            if ($row instanceof self) {
                $items[] = $row;
            }
        }

        return $items;
    }
}
