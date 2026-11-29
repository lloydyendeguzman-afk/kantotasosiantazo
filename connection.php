<?php
$host = "localhost";
$username = "joshua";       // Default XAMPP username
$password = "test_1234";           // Default XAMPP password is blank
$database = "kalakayakorder_db"; // Replace with your actual database name

try {
    // Create a PDO connection
    $conn = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $username, $password);
    
    // Set the PDO error mode to exception
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Optional: Uncomment the line below to test if connection is successful
    // echo "Connected successfully!";

} catch(PDOException $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>