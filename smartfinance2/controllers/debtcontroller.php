<?php
require_once __DIR__ . '/../models/debt.php';
require_once __DIR__ . '/../models/transaction.php';

class DebtController {
    private $debtModel;
    private $transactionModel;

    public function __construct($pdo) {
        $this->debtModel = new Debt($pdo);
        $this->transactionModel = new Transaction($pdo);
    }

    public function processarPost($postData, $usuario_id) {
        if ($postData['action'] == 'cadastrar_divida') {
            $this->debtModel->criar($usuario_id, $postData['descricao'], $postData['valor_total'], $postData['qtd_parcelas'], $postData['data_inicio']);
            header("Location: dashboard.php");
        }
        
        if ($postData['action'] == 'pagar_parcela') {
            $this->debtModel->quitarParcela($postData['parcela_id'], $usuario_id, $this->transactionModel);
            header("Location: dashboard.php");
        }
    }
}