<?php
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: kalakayak.html");
    exit();
}

include 'connection.php';

if (!isset($conn) || !$conn) {
    header("Location: kalakayak.html?status=error");
    exit();
}

function clean_input($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

// 1. Sanitize Form Input
$firstname = clean_input($_POST['first_name'] ?? '');
$lastname  = clean_input($_POST['last_name'] ?? '');
$phone     = clean_input($_POST['phone'] ?? '');
$email     = clean_input($_POST['email'] ?? '');
$pickup    = clean_input($_POST['pickup_time'] ?? '');
$payment   = clean_input($_POST['payment_method'] ?? 'cash');
$discount  = clean_input($_POST['discount_type'] ?? 'none');

// Capture account number based on selected payment method
$account_number = 'N/A';
if ($payment === 'gcash') {
    $account_number = clean_input($_POST['gcash_number'] ?? '');
} elseif ($payment === 'card') {
    $account_number = clean_input($_POST['card_number'] ?? '');
}

$cart_json = $_POST['cart_data'] ?? '[]';
$cart      = json_decode($cart_json, true);

if (empty($firstname) || empty($lastname) || empty($phone) || empty($email) || empty($cart)) {
    header("Location: kalakayak.html?status=missing_fields");
    exit();
}

$formatted_pickup = date("H:i:s", strtotime($pickup));

try {
    // 2. Insert into customerinfo_tbl
    $stmtCustomer = $conn->prepare("INSERT INTO customerinfo_tbl (firstName, lastname, contactNumber, email) VALUES (:firstName, :lastName, :contactNumber, :email)");
    $stmtCustomer->execute([
        ':firstName'     => $firstname,
        ':lastName'      => $lastname,
        ':contactNumber' => $phone,
        ':email'         => $email
    ]);

    // 3. Calculate total amount for all items in cart
    $calculated_grand_total = 0;
    foreach ($cart as $item) {
        if (is_array($item) && isset($item['price'], $item['qty'])) {
            $calculated_grand_total += (int)$item['price'] * (int)$item['qty'];
        }
    }

    if ($discount === 'pwd' || $discount === 'senior') {
        $calculated_grand_total -= round($calculated_grand_total * 0.20);
    }
    $calculated_grand_total = max(0, $calculated_grand_total);

    // 4. Insert into orderdetails_tbl including account_number and grandtotal
    $stmtOrder = $conn->prepare("INSERT INTO orderdetails_tbl (itemName, itemPrice, quantity, pickup_time, MOP, account_number, amountpaid, grandtotal, orderDate) VALUES (:itemName, :itemPrice, :quantity, :pickup_time, :MOP, :account_number, :amountpaid, :grandtotal, NOW())");

    foreach ($cart as $item) {
        if (!is_array($item) || !isset($item['name'], $item['price'], $item['qty'])) continue;

        $item_price = (int)$item['price'];
        $quantity   = (int)$item['qty'];
        $item_total = $item_price * $quantity;

        if ($discount === 'pwd' || $discount === 'senior') {
            $item_total -= round($item_total * 0.20);
        }

        $stmtOrder->execute([
            ':itemName'       => clean_input($item['name']),
            ':itemPrice'      => $item_price,
            ':quantity'       => $quantity,
            ':pickup_time'    => $formatted_pickup,
            ':MOP'            => $payment,
            ':account_number' => $account_number,
            ':amountpaid'     => max(0, $item_total),
            ':grandtotal'     => $calculated_grand_total
        ]);
    }

    // 5. Silent Redirect back to home
    header("Location: kalakayak.html?status=success");
    exit();

} catch (PDOException $e) {
    header("Location: kalakayak.html?status=db_error");
    exit();
}