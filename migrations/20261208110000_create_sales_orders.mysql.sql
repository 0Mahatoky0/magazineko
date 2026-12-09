CREATE TABLE IF NOT EXISTS `sales_order` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `order_number` VARCHAR(64) NOT NULL,
    `customer_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `status` VARCHAR(16) NOT NULL DEFAULT 'PENDING',
    `payment_status` VARCHAR(8) NOT NULL DEFAULT 'UNPAID',
    `payment_method` VARCHAR(20) NULL,
    `total_amount` BIGINT NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sales_order_number` (`order_number`),
    KEY `idx_sales_order_customer` (`customer_id`),
    KEY `idx_sales_order_created` (`created_at`),
    CONSTRAINT `fk_sales_order_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customer` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_sales_order_user`
        FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `chk_sales_order_status`
        CHECK (`status` IN ('PENDING', 'CONFIRMED', 'COMPLETED', 'CANCELLED')),
    CONSTRAINT `chk_sales_order_payment_status`
        CHECK (`payment_status` IN ('UNPAID', 'PAID')),
    CONSTRAINT `chk_sales_order_payment_method`
        CHECK (
            `payment_method` IS NULL
            OR `payment_method` IN ('CASH', 'MOBILE_MONEY', 'BANK_TRANSFER', 'BANK_CARD')
        ),
    CONSTRAINT `chk_sales_order_payment_consistency`
        CHECK (
            (`payment_status` = 'UNPAID' AND `payment_method` IS NULL)
            OR (`payment_status` = 'PAID' AND `payment_method` IS NOT NULL)
        )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `order_item` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `order_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `product_name` VARCHAR(255) NOT NULL,
    `quantity` INT NOT NULL,
    `unit_price` BIGINT NOT NULL,
    `subtotal` BIGINT GENERATED ALWAYS AS (`quantity` * `unit_price`) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_order_item_order_product` (`order_id`, `product_id`),
    KEY `idx_order_item_order` (`order_id`),
    CONSTRAINT `chk_order_item_quantity` CHECK (`quantity` > 0),
    CONSTRAINT `chk_order_item_unit_price` CHECK (`unit_price` >= 0),
    CONSTRAINT `fk_order_item_order`
        FOREIGN KEY (`order_id`) REFERENCES `sales_order` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_order_item_product`
        FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
