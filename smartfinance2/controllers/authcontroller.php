<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/user.php';

class AuthController {
    private $userModel;

    public function __construct($pdo) {
        $this->userModel = new User($pdo);
    }

    public function processarCadastro($nome, $email, $senha) {
        if (empty($nome) || empty($email) || empty($senha)) {
            return "Todos os campos são obrigatórios.";
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return "E-mail inválido.";
        }

        if (strlen($senha) < 6) {
            return "A senha deve ter no mínimo 6 caracteres.";
        }

        if ($this->userModel->emailExiste($email)) {
            return "Este e-mail já está cadastrado.";
        }

        if ($this->userModel->cadastrar($nome, $email, $senha)) {
            header("Location: login.php?sucesso=cadastrado");
            exit();
        }

        return "Erro ao realizar o cadastro. Tente novamente.";
    }

    public function processarLogin($email, $senha) {
        if (empty($email) || empty($senha)) {
            return "Preencha todos os campos.";
        }

        $usuario = $this->userModel->buscarPorEmail($email);

        if ($usuario && password_verify($senha, $usuario['senha'])) {
            $_SESSION['usuario_id'] = $usuario['id'];
            $_SESSION['usuario_nome'] = $usuario['nome'];
            header("Location: dashboard.php");
            exit();
        }

        return "E-mail ou senha incorretos.";
    }
}
?>