<?php

// Include the database connection file

include "db.php";

// Create a new connection object

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Query to select current stock levels

$result = $conn->query("SELECT * FROM products WHERE status = 'active'");

// Check if the query was successful

if ($result->num_rows > 0) {
    // Output data of each row
    echo "<table>
    <tr><th>Product ID</th><th>Product Name</th><th>Product Price</th><th>Stock Level</th><th>Actions</th></tr>"
;
    while($row = $result->fetch_assoc()) {
        echo "<tr><td>" . $row['id'] . "</td><td>" . $row['name'] . "</td><td>" . $row['price'] . "</td><td>" . "<form action='update_stock.php' method='post'>"
        echo "<input type='hidden' name='product_id' value='" . $row['id'] . "'>"
        echo "<input type='number' name='stock_level' value='" . $row['stock_level'] . "'>"
        echo "<input type='submit' value='Update Stock'>"
        echo "</form>"
        . "</td><td><a href='view_order_history.php?product_id= " . $row['id'] . " '>View Order History</a></td></tr>"
;
    }
    echo "</table>";
}

// Query to select total transactions

$result = $conn->query("SELECT COUNT(*) as total_transactions FROM transactions");

// Check if the query was successful

if ($result->num_rows > 0) {
    // Output data of each row
    while($row = $result->fetch_assoc()) {
        echo "<p>Total Transactions: " . $row['total_transactions'] . "</p>";
    }
}

// Query to filter order history

$result = $conn->query("SELECT * FROM transactions WHERE product_id = $_GET['product_id'] AND status = 'pending' AND date_deleted = NULL");

// Check if the query was successful

if ($result->num_rows > 0) {
    // Output data of each row
    echo "<table>
    <tr><th>Order ID</th><th>Product ID</th><th>Customer Name</th><th>Order Date</th></tr>"
;
    while($row = $result->fetch_assoc()) {
        echo "<tr><td>" . $row['order_id'] . "</td><td>" . $row['product_id'] . "</td><td>" . $row['customer_name'] . "</td><td>" . $row['order_date'] . "</td></tr>"
;
    }
    echo "</table>";
}

// Close the connection

$conn->close();

?>