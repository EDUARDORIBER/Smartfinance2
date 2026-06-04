<?php
// Configurações para o ambiente do InfinityFree ou Localhost
define('DB_HOST', 'sql311.infinityfree.com'); // No InfinityFree, substitua pelo host fornecido no painel (ex: sqlX.epizy.com)
define('DB_USER', 'if0_42074012');      // Seu usuário do banco de dados
define('DB_PASS', 'Eduriber2711');          // Sua senha do banco de dados
define('DB_NAME', 'if0_42074012_controle_financeiro');

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    die("Erro na conexão com o banco de dados: " . $e->getMessage());
}
// Define o fuso horário para o Brasil
date_default_timezone_set('America/Recife');

// Opcional: Garante que o MySQL também use o horário correto
$pdo->exec("SET time_zone = '-03:00'");
?>