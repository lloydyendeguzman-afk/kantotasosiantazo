<?php
require 'connection.php';
require 'admin_auth.php';

header('Content-Type: application/json');

$session = requireManagerOrAdmin($conn);
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// Helper functions
function respond($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function validateProductData($data, $isUpdate = false) {
    $errors = [];
    if (!$isUpdate || isset($data['name'])) {
        if (empty($data['name'])) $errors[] = 'Product name is required';
        elseif (strlen($data['name']) > 100) $errors[] = 'Product name too long';
    }
    if (!$isUpdate || isset($data['price'])) {
        if (!isset($data['price']) || $data['price'] < 0) $errors[] = 'Valid price required';
    }
    if (!$isUpdate || isset($data['category'])) {
        $validCategories = ['coffee', 'tea', 'cold', 'other'];
        if (isset($data['category']) && !in_array($data['category'], $validCategories)) {
            $errors[] = 'Invalid category';
        }
    }
    if (isset($data['stock_quantity']) && $data['stock_quantity'] < 0) {
        $errors[] = 'Stock quantity cannot be negative';
    }
    if (isset($data['low_stock_threshold']) && $data['low_stock_threshold'] < 0) {
        $errors[] = 'Low stock threshold cannot be negative';
    }
    return $errors;
}

function logInventoryChange($conn, $productId, $adminId, $changeType, $quantityChange, $previousStock, $newStock, $reason = null) {
    $stmt = $conn->prepare("INSERT INTO inventory_logs (product_id, admin_id, change_type, quantity_change, previous_stock, new_stock, reason) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$productId, $adminId, $changeType, $quantityChange, $previousStock, $newStock, $reason]);
}

// PRODUCTS API
if ($action === 'products') {
    switch ($method) {
        case 'GET':
            $page = max(1, (int)($_GET['page'] ?? 1));
            $limit = min(100, max(1, (int)($_GET['limit'] ?? 50)));
            $offset = ($page - 1) * $limit;
            $search = $_GET['search'] ?? '';
            $category = $_GET['category'] ?? '';
            $availability = $_GET['availability'] ?? '';
            $lowStock = isset($_GET['low_stock']) && $_GET['low_stock'] === 'true';

            $where = ['1=1'];
            $params = [];

            if ($search) {
                $where[] = '(name LIKE ? OR description LIKE ?)';
                $params[] = "%$search%";
                $params[] = "%$search%";
            }
            if ($category) {
                $where[] = 'category = ?';
                $params[] = $category;
            }
            if ($availability === 'available') {
                $where[] = 'is_available = TRUE';
            } elseif ($availability === 'unavailable') {
                $where[] = 'is_available = FALSE';
            }
            if ($lowStock) {
                $where[] = 'stock_quantity <= low_stock_threshold';
            }

            $whereClause = implode(' AND ', $where);

            // Get total count
            $stmt = $conn->prepare("SELECT COUNT(*) FROM products WHERE $whereClause");
            $stmt->execute($params);
            $total = $stmt->fetchColumn();

            // Get products
            $params[] = $limit;
            $params[] = $offset;
            $stmt = $conn->prepare("SELECT * FROM products WHERE $whereClause ORDER BY created_at DESC LIMIT ? OFFSET ?");
            $stmt->execute($params);
            $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

            respond([
                'success' => true,
                'products' => $products,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'total_pages' => ceil($total / $limit)
                ]
            ]);
            break;

        case 'POST':
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input) $input = $_POST;

            $errors = validateProductData($input);
            if ($errors) {
                respond(['success' => false, 'errors' => $errors], 400);
            }

            $stmt = $conn->prepare("INSERT INTO products (name, description, price, category, image_url, is_available, stock_quantity, low_stock_threshold, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $input['name'],
                $input['description'] ?? '',
                $input['price'],
                $input['category'] ?? 'coffee',
                $input['image_url'] ?? null,
                $input['is_available'] ?? true,
                $input['stock_quantity'] ?? 0,
                $input['low_stock_threshold'] ?? 10,
                $session['admin_id']
            ]);

            $productId = $conn->lastInsertId();
            logInventoryChange($conn, $productId, $session['admin_id'], 'restock', $input['stock_quantity'] ?? 0, 0, $input['stock_quantity'] ?? 0, 'Initial stock');

            respond(['success' => true, 'product_id' => $productId], 201);
            break;

        default:
            respond(['success' => false, 'error' => 'Method not allowed'], 405);
    }
}

// SINGLE PRODUCT
if (preg_match('/^products\/(\d+)$/', $action, $matches)) {
    $productId = (int)$matches[1];

    switch ($method) {
        case 'GET':
            $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
            $stmt->execute([$productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                respond(['success' => false, 'error' => 'Product not found'], 404);
            }

            // Get inventory logs
            $stmt = $conn->prepare("SELECT il.*, a.username as admin_name FROM inventory_logs il LEFT JOIN admins a ON il.admin_id = a.id WHERE il.product_id = ? ORDER BY il.created_at DESC LIMIT 50");
            $stmt->execute([$productId]);
            $product['inventory_logs'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

            respond(['success' => true, 'product' => $product]);
            break;

        case 'PUT':
        case 'PATCH':
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input) $input = $_POST;

            $errors = validateProductData($input, true);
            if ($errors) {
                respond(['success' => false, 'errors' => $errors], 400);
            }

            // Get current stock for logging
            $stmt = $conn->prepare("SELECT stock_quantity FROM products WHERE id = ?");
            $stmt->execute([$productId]);
            $current = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                respond(['success' => false, 'error' => 'Product not found'], 404);
            }

            $previousStock = (int)$current['stock_quantity'];
            $newStock = isset($input['stock_quantity']) ? (int)$input['stock_quantity'] : $previousStock;

            $updateFields = [];
            $params = [];

            foreach (['name', 'description', 'price', 'category', 'image_url', 'is_available', 'stock_quantity', 'low_stock_threshold'] as $field) {
                if (isset($input[$field])) {
                    $updateFields[] = "$field = ?";
                    $params[] = $input[$field];
                }
            }

            if ($updateFields) {
                $params[] = $productId;
                $stmt = $conn->prepare("UPDATE products SET " . implode(', ', $updateFields) . " WHERE id = ?");
                $stmt->execute($params);
            }

            // Log inventory change if stock changed
            if ($newStock !== $previousStock) {
                $changeType = $newStock > $previousStock ? 'restock' : 'adjustment';
                logInventoryChange($conn, $productId, $session['admin_id'], $changeType, $newStock - $previousStock, $previousStock, $newStock, $input['reason'] ?? 'Manual adjustment');
            }

            respond(['success' => true, 'message' => 'Product updated']);
            break;

        case 'DELETE':
            $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$productId]);
            respond(['success' => true, 'message' => 'Product deleted']);
            break;

        default:
            respond(['success' => false, 'error' => 'Method not allowed'], 405);
    }
}

// ORDERS API
if ($action === 'orders') {
    switch ($method) {
        case 'GET':
            $page = max(1, (int)($_GET['page'] ?? 1));
            $limit = min(100, max(1, (int)($_GET['limit'] ?? 50)));
            $offset = ($page - 1) * $limit;
            $search = $_GET['search'] ?? '';
            $status = $_GET['status'] ?? '';
            $paymentStatus = $_GET['payment_status'] ?? '';
            $dateFrom = $_GET['date_from'] ?? '';
            $dateTo = $_GET['date_to'] ?? '';

            $where = ['1=1'];
            $params = [];

            if ($search) {
                $where[] = '(order_number LIKE ? OR customer_name LIKE ? OR customer_email LIKE ? OR customer_phone LIKE ?)';
                $params[] = "%$search%";
                $params[] = "%$search%";
                $params[] = "%$search%";
                $params[] = "%$search%";
            }
            if ($status) {
                $where[] = 'order_status = ?';
                $params[] = $status;
            }
            if ($paymentStatus) {
                $where[] = 'payment_status = ?';
                $params[] = $paymentStatus;
            }
            if ($dateFrom) {
                $where[] = 'DATE(created_at) >= ?';
                $params[] = $dateFrom;
            }
            if ($dateTo) {
                $where[] = 'DATE(created_at) <= ?';
                $params[] = $dateTo;
            }

            $whereClause = implode(' AND ', $where);

            // Get total count
            $stmt = $conn->prepare("SELECT COUNT(*) FROM orders WHERE $whereClause");
            $stmt->execute($params);
            $total = $stmt->fetchColumn();

            // Get orders with items
            $params[] = $limit;
            $params[] = $offset;
            $stmt = $conn->prepare("SELECT * FROM orders WHERE $whereClause ORDER BY created_at DESC LIMIT ? OFFSET ?");
            $stmt->execute($params);
            $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Get order items for each order
            if ($orders) {
                $orderIds = array_column($orders, 'id');
                $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
                $stmt = $conn->prepare("SELECT * FROM order_items WHERE order_id IN ($placeholders)");
                $stmt->execute($orderIds);
                $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $itemsByOrder = [];
                foreach ($items as $item) {
                    $itemsByOrder[$item['order_id']][] = $item;
                }

                foreach ($orders as &$order) {
                    $order['items'] = $itemsByOrder[$order['id']] ?? [];
                }
            }

            respond([
                'success' => true,
                'orders' => $orders,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'total_pages' => ceil($total / $limit)
                ]
            ]);
            break;

        default:
            respond(['success' => false, 'error' => 'Method not allowed'], 405);
    }
}

// SINGLE ORDER
if (preg_match('/^orders\/(\d+)$/', $action, $matches)) {
    $orderId = (int)$matches[1];

    switch ($method) {
        case 'GET':
            $stmt = $conn->prepare("SELECT * FROM orders WHERE id = ?");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                respond(['success' => false, 'error' => 'Order not found'], 404);
            }

            $stmt = $conn->prepare("SELECT * FROM order_items WHERE order_id = ?");
            $stmt->execute([$orderId]);
            $order['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

            respond(['success' => true, 'order' => $order]);
            break;

        case 'PUT':
        case 'PATCH':
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input) $input = $_POST;

            $validStatuses = ['received', 'preparing', 'ready_for_pickup', 'fulfilled', 'cancelled', 'expired'];
            $validPaymentStatuses = ['pending', 'paid', 'failed', 'refunded'];

            $updateFields = [];
            $params = [];

            if (isset($input['order_status']) && in_array($input['order_status'], $validStatuses)) {
                $updateFields[] = 'order_status = ?';
                $params[] = $input['order_status'];

                if ($input['order_status'] === 'fulfilled') {
                    $updateFields[] = 'fulfilled_at = NOW()';
                    $updateFields[] = 'fulfilled_by = ?';
                    $params[] = $session['admin_id'];
                }
            }

            if (isset($input['payment_status']) && in_array($input['payment_status'], $validPaymentStatuses)) {
                $updateFields[] = 'payment_status = ?';
                $params[] = $input['payment_status'];
            }

            if (isset($input['notes'])) {
                $updateFields[] = 'notes = ?';
                $params[] = $input['notes'];
            }

            if ($updateFields) {
                $params[] = $orderId;
                $stmt = $conn->prepare("UPDATE orders SET " . implode(', ', $updateFields) . " WHERE id = ?");
                $stmt->execute($params);
            }

            respond(['success' => true, 'message' => 'Order updated']);
            break;

        default:
            respond(['success' => false, 'error' => 'Method not allowed'], 405);
    }
}

// STATISTICS API
if ($action === 'stats') {
    if ($method !== 'GET') {
        respond(['success' => false, 'error' => 'Method not allowed'], 405);
    }

    $period = $_GET['period'] ?? 'today'; // today, week, month, year, all

    $dateCondition = '';
    switch ($period) {
        case 'today':
            $dateCondition = "DATE(created_at) = CURDATE()";
            break;
        case 'week':
            $dateCondition = "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            break;
        case 'month':
            $dateCondition = "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            break;
        case 'year':
            $dateCondition = "created_at >= DATE_SUB(NOW(), INTERVAL 365 DAY)";
            break;
        default:
            $dateCondition = '1=1';
    }

    // Total orders
    $stmt = $conn->prepare("SELECT COUNT(*) FROM orders WHERE $dateCondition");
    $stmt->execute();
    $totalOrders = $stmt->fetchColumn();

    // Total revenue
    $stmt = $conn->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM orders WHERE $dateCondition AND order_status != 'cancelled'");
    $stmt->execute();
    $totalRevenue = $stmt->fetchColumn();

    // Orders by status
    $stmt = $conn->prepare("SELECT order_status, COUNT(*) as count FROM orders WHERE $dateCondition GROUP BY order_status");
    $stmt->execute();
    $ordersByStatus = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Orders by payment method
    $stmt = $conn->prepare("SELECT payment_method, COUNT(*) as count FROM orders WHERE $dateCondition GROUP BY payment_method");
    $stmt->execute();
    $ordersByPayment = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Payment status
    $stmt = $conn->prepare("SELECT payment_status, COUNT(*) as count FROM orders WHERE $dateCondition GROUP BY payment_status");
    $stmt->execute();
    $ordersByPaymentStatus = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Top selling products
    $stmt = $conn->prepare("
        SELECT oi.product_name, SUM(oi.quantity) as total_sold, SUM(oi.line_total) as total_revenue
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        WHERE $dateCondition AND o.order_status != 'cancelled'
        GROUP BY oi.product_name
        ORDER BY total_sold DESC
        LIMIT 10
    ");
    $stmt->execute();
    $topProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Low stock products
    $stmt = $conn->prepare("SELECT id, name, stock_quantity, low_stock_threshold FROM products WHERE is_available = TRUE AND stock_quantity <= low_stock_threshold ORDER BY stock_quantity ASC LIMIT 10");
    $stmt->execute();
    $lowStockProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Recent orders
    $stmt = $conn->prepare("SELECT id, order_number, customer_name, grand_total, order_status, payment_status, created_at FROM orders WHERE $dateCondition ORDER BY created_at DESC LIMIT 10");
    $stmt->execute();
    $recentOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Category breakdown
    $stmt = $conn->prepare("
        SELECT p.category, COUNT(DISTINCT o.id) as order_count, SUM(oi.quantity) as items_sold, SUM(oi.line_total) as revenue
        FROM products p
        LEFT JOIN order_items oi ON p.id = oi.product_id
        LEFT JOIN orders o ON oi.order_id = o.id AND o.order_status != 'cancelled' AND $dateCondition
        GROUP BY p.category
        ORDER BY revenue DESC
    ");
    $stmt->execute();
    $categoryStats = $stmt->fetchAll(PDO::FETCH_ASSOC);

    respond([
        'success' => true,
        'stats' => [
            'period' => $period,
            'total_orders' => (int)$totalOrders,
            'total_revenue' => (float)$totalRevenue,
            'orders_by_status' => $ordersByStatus,
            'orders_by_payment_method' => $ordersByPayment,
            'orders_by_payment_status' => $ordersByPaymentStatus,
            'top_products' => $topProducts,
            'low_stock_products' => $lowStockProducts,
            'recent_orders' => $recentOrders,
            'category_stats' => $categoryStats
        ]
    ]);
}

// INVENTORY LOGS API
if ($action === 'inventory_logs') {
    if ($method !== 'GET') {
        respond(['success' => false, 'error' => 'Method not allowed'], 405);
    }

    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = min(100, max(1, (int)($_GET['limit'] ?? 50)));
    $offset = ($page - 1) * $limit;
    $productId = $_GET['product_id'] ?? '';

    $where = ['1=1'];
    $params = [];

    if ($productId) {
        $where[] = 'product_id = ?';
        $params[] = $productId;
    }

    $whereClause = implode(' AND ', $where);

    $stmt = $conn->prepare("SELECT COUNT(*) FROM inventory_logs WHERE $whereClause");
    $stmt->execute($params);
    $total = $stmt->fetchColumn();

    $params[] = $limit;
    $params[] = $offset;
    $stmt = $conn->prepare("
        SELECT il.*, p.name as product_name, a.username as admin_name
        FROM inventory_logs il
        JOIN products p ON il.product_id = p.id
        LEFT JOIN admins a ON il.admin_id = a.id
        WHERE $whereClause
        ORDER BY il.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute($params);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    respond([
        'success' => true,
        'logs' => $logs,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => ceil($total / $limit)
        ]
    ]);
}

// ADMINS API (only for admin role)
if ($action === 'admins') {
    if ($session['role'] !== 'admin') {
        respond(['success' => false, 'error' => 'Admin access required'], 403);
    }

    switch ($method) {
        case 'GET':
            $stmt = $conn->prepare("SELECT id, username, email, full_name, role, is_active, last_login, created_at FROM admins ORDER BY created_at DESC");
            $stmt->execute();
            $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);
            respond(['success' => true, 'admins' => $admins]);
            break;

        case 'POST':
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input) $input = $_POST;

            $username = trim($input['username'] ?? '');
            $email = trim($input['email'] ?? '');
            $password = $input['password'] ?? '';
            $fullName = trim($input['full_name'] ?? '');
            $role = $input['role'] ?? 'manager';

            if (!$username || !$email || !$password || !$fullName) {
                respond(['success' => false, 'error' => 'All fields required'], 400);
            }

            if (!in_array($role, ['admin', 'manager'])) {
                respond(['success' => false, 'error' => 'Invalid role'], 400);
            }

            $stmt = $conn->prepare("SELECT id FROM admins WHERE username = ? OR email = ?");
            $stmt->execute([$username, $email]);
            if ($stmt->fetch()) {
                respond(['success' => false, 'error' => 'Username or email already exists'], 400);
            }

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO admins (username, email, password_hash, full_name, role) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$username, $email, $passwordHash, $fullName, $role]);

            respond(['success' => true, 'admin_id' => $conn->lastInsertId()], 201);
            break;

        default:
            respond(['success' => false, 'error' => 'Method not allowed'], 405);
    }
}

// DEFAULT
respond(['success' => false, 'error' => 'Invalid endpoint'], 404);