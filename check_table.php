<?php
require 'connection.php';
try {
    $rows = $conn->query("DESCRIBE users")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        echo $row['Field'] . '  ' . $row['Type'] . PHP_EOL;
    }
} catch (PDOException $e) {
    echo "TABLE MISSING: " . $e->getMessage();
}
