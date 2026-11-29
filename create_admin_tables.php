<?php
require 'connection.php';

try {
    // Create admins table
    $conn->exec("CREATE TABLE IF NOT EXISTS admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        email VARCHAR(150) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        full_name VARCHAR(100) NOT NULL,
        role ENUM('admin', 'manager') NOT NULL DEFAULT 'manager',
        is_active BOOLEAN DEFAULT TRUE,
        last_login TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    echo "Table 'admins' created successfully.\n";

    // Create products table
    $conn->exec("CREATE TABLE IF NOT EXISTS products (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        description TEXT,
        price DECIMAL(10,2) NOT NULL,
        category VARCHAR(50) DEFAULT 'coffee',
        image_url VARCHAR(255),
        is_available BOOLEAN DEFAULT TRUE,
        stock_quantity INT DEFAULT 0,
        low_stock_threshold INT DEFAULT 10,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        created_by INT,
        FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    echo "Table 'products' created successfully.\n";

    // Create orders table (consolidated from customerinfo_tbl and orderdetails_tbl)
    $conn->exec("CREATE TABLE IF NOT EXISTS orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_number VARCHAR(20) NOT NULL UNIQUE,
        customer_id INT,
        customer_name VARCHAR(200) NOT NULL,
        customer_email VARCHAR(150),
        customer_phone VARCHAR(30),
        subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
        discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        discount_type ENUM('none', 'pwd', 'senior') DEFAULT 'none',
        grand_total DECIMAL(10,2) NOT NULL DEFAULT 0,
        payment_method ENUM('cash', 'gcash', 'card') DEFAULT 'cash',
        payment_account_number VARCHAR(100),
        payment_status ENUM('pending', 'paid', 'failed', 'refunded') DEFAULT 'pending',
        order_status ENUM('received', 'preparing', 'ready_for_pickup', 'fulfilled', 'cancelled', 'expired') DEFAULT 'received',
        pickup_time TIMESTAMP NULL,
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        fulfilled_at TIMESTAMP NULL,
        fulfilled_by INT,
        FOREIGN KEY (fulfilled_by) REFERENCES admins(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    echo "Table 'orders' created successfully.\n";

    // Create order_items table
    $conn->exec("CREATE TABLE IF NOT EXISTS order_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        product_id INT,
        product_name VARCHAR(100) NOT NULL,
        product_price DECIMAL(10,2) NOT NULL,
        quantity INT NOT NULL DEFAULT 1,
        line_total DECIMAL(10,2) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    echo "Table 'order_items' created successfully.\n";

    // Create inventory_logs table for stock tracking
    $conn->exec("CREATE TABLE IF NOT EXISTS inventory_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        admin_id INT,
        change_type ENUM('restock', 'sale', 'adjustment', 'waste', 'return') NOT NULL,
        quantity_change INT NOT NULL,
        previous_stock INT NOT NULL,
        new_stock INT NOT NULL,
        reason VARCHAR(255),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    echo "Table 'inventory_logs' created successfully.\n";

    // Create admin_sessions table for token-based auth
    $conn->exec("CREATE TABLE IF NOT EXISTS admin_sessions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        token VARCHAR(255) NOT NULL UNIQUE,
        ip_address VARCHAR(45),
        user_agent TEXT,
        expires_at TIMESTAMP NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    echo "Table 'admin_sessions' created successfully.\n";

    // Insert default admin user (password: admin123)
    $defaultPassword = password_hash('admin123', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT IGNORE INTO admins (username, email, password_hash, full_name, role) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute(['admin', 'admin@kalakayak.com', $defaultPassword, 'System Administrator', 'admin']);

    // Insert default manager user (password: manager123)
    $managerPassword = password_hash('manager123', PASSWORD_DEFAULT);
    $stmt->execute(['manager', 'manager@kalakayak.com', $managerPassword, 'Store Manager', 'manager']);

    echo "Default admin and manager accounts created.\n";

    // Insert sample products
    $sampleProducts = [
        ['Americano', 'Bold espresso with water.', 130.00, 'coffee', null, true, 100, 10],
        ['Cafe Latte', 'Espresso blended with steamed milk.', 130.00, 'coffee', null, true, 100, 10],
        ['Bombon', 'Espresso with sweet condensed milk.', 130.00, 'coffee', null, true, 100, 10],
        ['Cafe Mocha', 'Chocolate, espresso, and milk.', 130.00, 'coffee', null, true, 100, 10],
        ['Spanish Latte', 'Espresso with creamy sweet milk.', 140.00, 'coffee', null, true, 100, 10],
        ['French Vanilla', 'Vanilla-flavored coffee.', 140.00, 'coffee', null, true, 100, 10],
        ['Salted Caramel', 'Coffee with salted caramel.', 140.00, 'coffee', null, true, 100, 10],
        ['Thai Coffee', 'Rich Thai-style coffee.', 160.00, 'coffee', null, true, 100, 10],
        ['Viet Coffee', 'Strong Vietnamese-style coffee.', 140.00, 'coffee', null, true, 100, 10],
        ['Earl Grey Latte', 'Earl Grey tea with milk.', 140.00, 'tea', null, true, 100, 10],
        ['Thai Red Tea', 'Sweet Thai red tea.', 140.00, 'tea', null, true, 100, 10],
        ['Iced Cappuccino', 'Chilled espresso and milk foam.', 155.00, 'cold', null, true, 100, 10],
        ['Greek Frappe', 'Blended iced coffee.', 155.00, 'cold', null, true, 100, 10],
        ['Dalgona', 'Whipped coffee over milk.', 155.00, 'cold', null, true, 100, 10],
        ['Milk Tea', 'Tea with milk.', 155.00, 'tea', null, true, 100, 10],
        ['Strawberry Green Tea', 'Green tea with strawberry.', 155.00, 'tea', null, true, 100, 10],
        ['Thai Iced Tea', 'Thai tea served over ice.', 155.00, 'tea', null, true, 100, 10],
        ['Passionfruit Green Tea', 'Green tea with passionfruit.', 155.00, 'tea', null, true, 100, 10],
        ['Fruit Soda', 'Refreshing fruit soda.', 70.00, 'cold', null, true, 100, 10],
        ['Fruit Milk', 'Fruit-flavored milk.', 100.00, 'cold', null, true, 100, 10],
        ['Earl Grey', 'Classic Earl Grey tea.', 120.00, 'tea', null, true, 100, 10],
        ['Thai Pink', 'Sweet Thai pink milk.', 100.00, 'cold', null, true, 100, 10],
        ['Cream Soda Milk', 'Cream soda-inspired milk drink.', 100.00, 'cold', null, true, 100, 10],
        ['Chocolate Milk', 'Chocolate milk.', 120.00, 'cold', null, true, 100, 10],
    ];

    $stmt = $conn->prepare("INSERT IGNORE INTO products (name, description, price, category, image_url, is_available, stock_quantity, low_stock_threshold, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
    foreach ($sampleProducts as $product) {
        $stmt->execute($product);
    }

    echo "Sample products inserted.\n";
    echo "\nAll tables created and seeded successfully!\n";
    echo "Default admin login: admin / admin123\n";
    echo "Default manager login: manager / manager123\n";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}