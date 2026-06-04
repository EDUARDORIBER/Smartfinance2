<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../controllers/authcontroller.php';

redirecionarSeLogado();

$erro = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $authController = new AuthController($pdo);
    $erro = $authController->processarCadastro(sanitize($_POST['nome']), sanitize($_POST['email']), sanitize($_POST['senha']));
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastro - SmartFinance</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css">
    <style>
        body { background-color: #f4f7f6; height: 100vh; display: flex; align-items: center; justify-content: center; }
        .card-register { width: 100%; max-width: 450px; border: none; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
    </style>
</head>
<body>

<div class="card card-register p-4 bg-white">
    <div class="text-center mb-4">
        <h2 class="fw-bold text-primary"><i class="bi bi-person-plus"></i> Criar Conta</h2>
        <p class="text-muted">Comece a controlar sua vida financeira hoje mesmo</p>
    </div>

    <?php if ($erro): ?>
        <div class="alert alert-danger" role="alert"><?= $erro; ?></div>
    <?php endif; ?>

    <form action="cadastro.php" method="POST">
        <div class="mb-3">
            <label for="nome" class="form-label">Nome Completo / Nome da Empresa</label>
            <input type="text" class="form-control" id="nome" name="nome" required autocomplete="name">
        </div>
        <div class="mb-3">
            <label for="email" class="form-label">E-mail Corporativo ou Pessoal</label>
            <input type="email" class="form-control" id="email" name="email" required autocomplete="email">
        </div>
        <div class="mb-3">
            <label for="senha" class="form-label">Senha (Mínimo 6 caracteres)</label>
            <input type="password" class="form-control" id="senha" name="senha" required>
        </div>
        <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 fw-bold">Criar Minha Conta inteligente</button>
    </form>

    <div class="text-center mt-4">
        <p class="mb-0 text-muted">Já possui conta? <a href="login.php" class="text-decoration-none fw-bold">Fazer Login</a></p>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>