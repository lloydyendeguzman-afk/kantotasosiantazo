<?php
require 'connection.php';

try {
    $sql = "SELECT c.customerID, c.firstName, c.lastname, c.contactNumber, c.email,
                   o.orderID, o.itemName, o.itemPrice, o.quantity, o.pickup_time, o.MOP, o.amountpaid, o.orderDate
            FROM customerinfo_tbl c
            INNER JOIN orderdetails_tbl o ON c.customerID = o.customerID
            ORDER BY o.orderID DESC";
            
    $stmt = $conn->query($sql);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Fetch error: " . htmlspecialchars($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Kalakayak - Database Orders</title>
    <style>
        body { font-family: sans-serif; margin: 20px; background: #f4f6f8; }
        table { border-collapse: collapse; width: 100%; background: #fff; }
        th, td { border: 1px solid #ccc; padding: 8px 12px; text-align: left; }
        th { background: #2c3e50; color: #fff; }
    </style>
</head>
<body>
    <h1>Registered Orders</h1>
    <table>
        <thead>
            <tr>
                <th>Order ID</th>
                <th>Customer Name</th>
                <th>Contact</th>
                <th>Email</th>
                <th>Item Ordered</th>
                <th>Price</th>
                <th>Qty</th>
                <th>Pickup Time</th>
                <th>MOP</th>
                <th>Total Paid</th>
                <th>Order Date</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($orders as $row): ?>
            <tr>
                <td>KAL-<?php echo (int)$row['orderID']; ?></td>
                <td><?php echo htmlspecialchars($row['firstName'] . ' ' . $row['lastname']); ?></td>
                <td><?php echo htmlspecialchars($row['contactNumber']); ?></td>
                <td><?php echo htmlspecialchars($row['email']); ?></td>
                <td><?php echo htmlspecialchars($row['itemName']); ?></td>
                <td>₱<?php echo number_format((int)$row['itemPrice']); ?></td>
                <td><?php echo (int)$row['quantity']; ?></td>
                <td><?php echo htmlspecialchars($row['pickup_time']); ?></td>
                <td><?php echo htmlspecialchars(strtoupper($row['MOP'])); ?></td>
                <td>₱<?php echo number_format((int)$row['amountpaid'], 2); ?></td>
                <td><?php echo htmlspecialchars($row['orderDate']); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <br>
    <a href="kalakayak.html">Back to Home</a>
</body>
</html>