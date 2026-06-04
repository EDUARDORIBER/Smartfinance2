<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Resto do seu código...
require_once 'config/auth.php';
if (isset($_SESSION['usuario_id'])) {
    header("Location: views/dashboard.php");
} else {
    header("Location: views/login.php");
}
exit();
?>