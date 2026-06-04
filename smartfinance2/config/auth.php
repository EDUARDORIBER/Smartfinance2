<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function verificarAutenticacao() {
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: login.php");
        exit();
    }
}

function redirecionarSeLogado() {
    if (isset($_SESSION['usuario_id'])) {
        header("Location: dashboard.php");
        exit();
    }
}

// Função auxiliar para sanitizar dados de entrada contra XSS
function sanitize($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}
?>