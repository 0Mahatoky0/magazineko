INSERT INTO user (
    role_id,
    username,
    email,
    password_hash,
    first_name,
    last_name,
    is_active
) VALUES (
    1,
    'admin',
    'admin@gmail.com',
    '$2y$10$TNNlc5NakoSZQL/tbC5W2uMswVEXojLRuW/jMCfdAElcQa6YD2WLO',
    'Admin',
    'User',
    1
);


SELECT * FROM customer WHERE id = 'CUST-0000098';