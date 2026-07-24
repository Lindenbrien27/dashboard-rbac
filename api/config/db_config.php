<?php
/**
 * Database connection (PDO) - XAMPP local defaults.
 * Returns a shared $pdo instance used by all API scripts.
 */

$db_host = 'localhost';
$db_name = 'dashboard_rbac';
$db_user = 'root';
$db_pass = ''; // XAMPP default: empty root password
$db_charset = 'utf8mb4';

$dsn = "mysql:host={$db_host};dbname={$db_name};charset={$db_charset}";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false, // use real prepared statements
];

try {
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);
} catch (PDOException $e) {
    // Never leak DB credentials or driver details to the client.
    http_response_code(500);
    error_log('Database connection failed: ' . $e->getMessage());
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed. Please try again later.'
    ]);
    exit;
}
