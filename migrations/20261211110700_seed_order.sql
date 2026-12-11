PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;
INSERT INTO sales_order (
    id,
    order_number,
    customer_id,
    user_id,
    status,
    payment_status,
    payment_method,
    total_amount,
    created_at,
    updated_at
) VALUES
    (1, 'CMD-2026-0001', 1, 1, 'COMPLETED', 'PAID', 'MOBILE_MONEY', 145000, '2026-12-01 09:15:00', '2026-12-01 09:20:00'),
    (2, 'CMD-2026-0002', 2, 1, 'CONFIRMED', 'UNPAID', NULL, 80000, '2026-12-03 14:10:00', '2026-12-03 14:10:00'),
    (3, 'CMD-2026-0003', 1, 2, 'PENDING', 'UNPAID', NULL, 35000, '2026-12-05 11:00:00', '2026-12-05 11:00:00'),
    (4, 'CMD-2026-0004', 3, 2, 'COMPLETED', 'PAID', 'CASH', 50000, '2026-12-07 16:45:00', '2026-12-07 16:46:00'),
    (5, 'CMD-2026-0005', 2, 1, 'CANCELLED', 'UNPAID', NULL, 25000, '2026-12-09 10:30:00', '2026-12-09 12:00:00'),
    (6, 'CMD-2026-0006', 3, 1, 'CONFIRMED', 'PAID', 'BANK_TRANSFER', 120000, '2026-12-10 08:50:00', '2026-12-10 08:55:00');

INSERT INTO order_item (
    order_id,
    product_id,
    product_name,
    quantity,
    unit_price
) VALUES
    (1, 101, 'Clavier mécanique sans fil', 2, 50000),
    (1, 102, 'Souris optique ergonomique', 3, 15000),

    (2, 103, 'Écran 24 pouces Full HD', 1, 80000),

    (3, 104, 'Hub USB-C 6 ports', 1, 35000),

    (4, 102, 'Souris optique ergonomique', 2, 15000),
    (4, 105, 'Tapis de souris XXL', 1, 20000),

    (5, 106, 'Câble HDMI 2.1 (2m)', 1, 25000),

    (6, 103, 'Écran 24 pouces Full HD', 1, 80000),
    (6, 105, 'Tapis de souris XXL', 2, 20000);

COMMIT;