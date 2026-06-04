<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/transaction.php';

class TransactionController {
    private $transactionModel;

    public function __construct($pdo) {
        $this->transactionModel = new Transaction($pdo);
    }

    public function salvarTransacao($postData, $usuario_id) {
        // Validações básicas de segurança e preenchimento
        if (empty($postData['valor']) || empty($postData['categoria_id']) || empty($postData['tipo']) || empty($postData['motivo_descricao']) || empty($postData['forma_pagamento']) || empty($postData['data_movimentacao'])) {
            return "Preencha todos os campos obrigatórios.";
        }

        // Tratamento do valor (converte formato brasileiro ou decimal padrão para float)
        $valor = str_replace(['.', ','], ['', '.'], $postData['valor']);
        $valor = floatval($valor);

        if ($valor <= 0) {
            return "O valor da transação deve ser maior que zero.";
        }

        $categoria_id   = intval($postData['categoria_id']);
        $tipo           = sanitize($postData['tipo']);
        $descricao      = sanitize($postData['motivo_descricao']);
        $forma_pagamento = sanitize($postData['forma_pagamento']);
        $data           = sanitize($postData['data_movimentacao']);
        $hora           = !empty($postData['hora_movimentacao']) ? sanitize($postData['hora_movimentacao']) : date('H:i:s');
        $emergencial    = (isset($postData['emergencial']) && $postData['emergencial'] == '1') ? 1 : 0;
        $observacoes    = !empty($postData['observacoes']) ? sanitize($postData['observacoes']) : null;

        $sucesso = $this->transactionModel->criar($usuario_id, $categoria_id, $tipo, $valor, $descricao, $forma_pagamento, $data, $hora, $emergencial, $observacoes);

        if ($sucesso) {
            header("Location: dashboard.php?sucesso=transacao_salva");
            exit();
        }

        return "Erro interno ao salvar movimentação.";
    }

    public function deletarTransacao($id, $usuario_id) {
        $id = intval($id);
        if ($this->transactionModel->excluir($id, $usuario_id)) {
            header("Location: dashboard.php?sucesso=transacao_deletada");
            exit();
        }
        return "Erro ao tentar excluir o registro.";
    }

    public function editarTransacao($postData, $usuario_id) {
        if (empty($postData['id']) || empty($postData['valor']) || empty($postData['categoria_id']) || empty($postData['tipo']) || empty($postData['motivo_descricao']) || empty($postData['forma_pagamento']) || empty($postData['data_movimentacao'])) {
            return "Preencha todos os campos obrigatórios.";
        }

        $id = intval($postData['id']);
        $valor = str_replace(['.', ','], ['', '.'], $postData['valor']);
        $valor = floatval($valor);

        if ($valor <= 0) {
            return "O valor deve ser maior que zero.";
        }

        $categoria_id   = intval($postData['categoria_id']);
        $tipo           = sanitize($postData['tipo']);
        $descricao      = sanitize($postData['motivo_descricao']);
        $forma_pagamento = sanitize($postData['forma_pagamento']);
        $data           = sanitize($postData['data_movimentacao']);
        $hora           = !empty($postData['hora_movimentacao']) ? sanitize($postData['hora_movimentacao']) : date('H:i:s');
        $emergencial    = (isset($postData['emergencial']) && $postData['emergencial'] == '1') ? 1 : 0;
        $observacoes    = !empty($postData['observacoes']) ? sanitize($postData['observacoes']) : null;

        $sucesso = $this->transactionModel->atualizar($id, $usuario_id, $categoria_id, $tipo, $valor, $descricao, $forma_pagamento, $data, $hora, $emergencial, $observacoes);

        if ($sucesso) {
            header("Location: historico.php?sucesso=transacao_atualizada");
            exit();
        }

        return "Erro interno ao atualizar a movimentação.";
    }
}
?>