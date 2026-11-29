<?php
require 'connection.php';

// 1. Insert a test registration
$conn->prepare("INSERT INTO users (first_name, last_name, phone, email, pickup_time, notes, items, grand_total, payment_method)
                VALUES (?,?,?,?,?,?,?,?,?)")
    ->execute(['Maria', 'Santos', '09171234567', 'maria@test.com', '10:30 AM', 'None',
               '[{"name":"Coconut Shell Cup","price":150,"qty":2}]', 300, 'cash']);
echo "Test row inserted.\n";

// 2. Fetch everything back
foreach ($conn->query("SELECT id, first_name, last_name, grand_total FROM users") as $r) {
    echo "KAL-{$r['id']} | {$r['first_name']} {$r['last_name']} | Total: {$r['grand_total']}\n";
}
