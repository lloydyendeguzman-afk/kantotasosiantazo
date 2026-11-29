<?php

// Include the database connection file

include "db.php";

// Create a new connection object

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Query to select active products

$result = $conn->query("SELECT * FROM products WHERE status = 'active'");

// Check if the query was successful

if ($result->num_rows > 0) {
    // Output data of each row
    while($row = $result->fetch_assoc()) {
        echo "Product ID: " . $row['id'] . "
";
        echo "Product Name: " . $row['name'] . "
";
        echo "Product Price: " . $row['price'] . "
";
        echo "<form action='place_order.php' method='post'>"
        echo "<input type='hidden' name='product_id' value='" . $row['id'] . "'>"
        echo "<input type='submit' value='Place Order'>"
        echo "</form>"
;
    }
}

// Close the connection

$conn->close();

?>