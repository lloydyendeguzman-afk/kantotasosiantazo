<?php

// Create a new connection object

$conn = new mysqli($servername, $admin_username, $admin_password, $dbname);

// Check connection

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Query to select all stock levels

$result = $conn->query("SELECT * FROM products");

// Check if the query was successful

if ($result->num_rows > 0) {
    // Output data of each row
    while($row = $result->fetch_assoc()) {
        echo "Stock Level: " . $row['stock_level'] . "\n";
    }
}

// Query to select all transactions

$result = $conn->query("SELECT * FROM transactions");

// Check if the query was successful

if ($result->num_rows > 0) {
    // Output data of each row
    while($row = $result->fetch_assoc()) {
        echo "Transaction ID: " . $row['transaction_id'] . "\n";
        echo "Product ID: " . $row['product_id'] . "\n";
        echo "Customer Name: " . $row['customer_name'] . "\n";
        echo "Order Date: " . $row['order_date'] . "\n";
    }
}

// Close the connection

$conn->close();

?>