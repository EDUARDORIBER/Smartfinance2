<?php
class Debt {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    public function criar($usuario_id, $descricao, $valor_total, $qtd_parcelas, $data_inicio) {
        $valor_parcela = $valor_total / $qtd_parcelas;
        
        // 1. Inserir na tabela dividas
        $stmt = $this->pdo->prepare("INSERT INTO dividas (usuario_id, descricao, valor_total, qtd_parcelas) VALUES (?, ?, ?, ?)");
        $stmt->execute([$usuario_id, $descricao, $valor_total, $qtd_parcelas]);
        $divida_id = $this->pdo->lastInsertId();

        // 2. Inserir as parcelas
        $data_vencimento = new DateTime($data_inicio);
        for ($i = 0; $i < $qtd_parcelas; $i++) {
            $stmt = $this->pdo->prepare("INSERT INTO parcelas (divida_id, valor_parcela, data_vencimento) VALUES (?, ?, ?)");
            $stmt->execute([$divida_id, $valor_parcela, $data_vencimento->format('Y-m-d')]);
            $data_vencimento->modify('+1 month');
        }
    }

    public function quitarParcela($parcela_id, $usuario_id, $transactionModel) {
        // Busca info da parcela e dívida
        $stmt = $this->pdo->prepare("SELECT p.*, d.descricao FROM parcelas p JOIN dividas d ON p.divida_id = d.id WHERE p.id = ?");
        $stmt->execute([$parcela_id]);
        $parcela = $stmt->fetch();

        if ($parcela && $parcela['status'] === 'pendente') {
            // 1. Marca como paga na tabela parcelas
            $this->pdo->prepare("UPDATE parcelas SET status = 'paga' WHERE id = ?")->execute([$parcela_id]);

            // 2. Registra como uma transação de SAÍDA para descontar do saldo do usuário
            $transactionModel->criar(
                $usuario_id, 1, 'saida', $parcela['valor_parcela'], 
                "Pagamento Dívida: " . $parcela['descricao'], 
                'Pix', $parcela['data_vencimento'], date('H:i:s'), 0, 'Baixa automática de parcela'
            );
            return true;
        }
        return false;
    }
    
    public function obterSaldoDevedor($usuario_id) {
        $stmt = $this->pdo->prepare("SELECT SUM(p.valor_parcela) as total FROM parcelas p JOIN dividas d ON p.divida_id = d.id WHERE d.usuario_id = ? AND p.status = 'pendente'");
        $stmt->execute([$usuario_id]);
        return $stmt->fetch()['total'] ?? 0;
    }
}