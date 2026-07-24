<?php
/**
 * Shared session guard + HTML head.
 * Include this at the very top of any protected page (e.g. dashboard.php)
 * before any HTML output.
 */

session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: /dashboard_project/index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
