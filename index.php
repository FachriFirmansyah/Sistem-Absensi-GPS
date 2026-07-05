<?php
session_start();

if (isset($_SESSION['user'])) {
    if ($_SESSION['user']['role'] === 'admin') {
        header("Location: admin/dashboard.php");
        exit;
    } else {
        header("Location: guru/dashboard.php");
        exit;
    }
} else {
    header("Location: login.php");
    exit;
}
?>
