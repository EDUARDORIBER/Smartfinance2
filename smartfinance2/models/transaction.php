<?php
class Transaction {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    // Cria uma transação (Entrada ou Saída) - Conta Pessoal
    public function criar($usuario_id, $categoria_id, $tipo, $valor, $descricao, $forma_pagamento, $data, $hora, $emergencial, $observacoes) {
        $sql = "INSERT INTO transacoes (usuario_id, categoria_id, tipo, valor, motivo_descricao, forma_pagamento, data_movimentacao, hora_movimentacao, emergencial, observacoes) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            $usuario_id, $categoria_id, $tipo, $valor, $descricao, 
            $forma_pagamento, $data, $hora, $emergencial, $observacoes
        ]);
    }

    // Lista as últimas transações filtrando apenas as Pessoais (Suporta filtro por mês atual se ativo)
    public function listarRecentes($usuario_id, $limite = 5, $apenas_mes_atual = false) {
        $sql = "SELECT t.*, c.nome as categoria_nome, c.icone as categoria_icone 
                FROM transacoes t
                JOIN categorias c ON t.categoria_id = c.id
                WHERE t.usuario_id = ? AND t.fonte_renda_id IS NULL";
                
        if ($apenas_mes_atual) {
            $sql .= " AND MONTH(t.data_movimentacao) = MONTH(CURDATE()) AND YEAR(t.data_movimentacao) = YEAR(CURDATE())";
        }
        
        $sql .= " ORDER BY t.data_movimentacao DESC, t.hora_movimentacao DESC LIMIT ?";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $usuario_id, PDO::PARAM_INT);
        $stmt->bindValue(2, $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Exclui uma transação com dupla validação de segurança (ID da transação + ID do dono)
    public function excluir($id, $usuario_id) {
        $sql = "DELETE FROM transacoes WHERE id = ? AND usuario_id = ?";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$id, $usuario_id]);
    }

    // Busca todas as categorias disponíveis no sistema para preencher os formulários
    public function listarCategorias() {
        $stmt = $this->pdo->query("SELECT * FROM categorias ORDER BY nome ASC");
        return $stmt->fetchAll();
    }

    // Calcula os totais financeiros do usuário isolando completamente o dinheiro dos Negócios (Suporta filtro por mês atual)
    public function obterTotaisDashboard($usuario_id, $apenas_mes_atual = false) {
        $sql = "SELECT 
                    SUM(CASE WHEN tipo = 'entrada' THEN valor ELSE 0 END) as total_entradas,
                    SUM(CASE WHEN tipo = 'saida' THEN valor ELSE 0 END) as total_saidas,
                    SUM(CASE WHEN tipo = 'investimento' THEN valor ELSE 0 END) as total_investimentos,
                    SUM(CASE WHEN tipo = 'saida' AND emergencial = 1 THEN valor ELSE 0 END) as total_emergenciais
                FROM transacoes 
                WHERE usuario_id = ? AND fonte_renda_id IS NULL";
                
        if ($apenas_mes_atual) {
            $sql .= " AND MONTH(data_movimentacao) = MONTH(CURDATE()) AND YEAR(data_movimentacao) = YEAR(CURDATE())";
        }
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$usuario_id]);
        return $stmt->fetch();
    }

    // Busca uma transação específica por ID (Garante que pertença ao usuário logado)
    public function buscarPorId($id, $usuario_id) {
        $sql = "SELECT * FROM transacoes WHERE id = ? AND usuario_id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id, $usuario_id]);
        return $stmt->fetch();
    }

    // Atualiza os dados de uma transação existente
    public function atualizar($id, $usuario_id, $categoria_id, $tipo, $valor, $descricao, $forma_pagamento, $data, $hora, $emergencial, $observacoes) {
        $sql = "UPDATE transacoes 
                SET categoria_id = ?, tipo = ?, valor = ?, motivo_descricao = ?, forma_pagamento = ?, data_movimentacao = ?, hora_movimentacao = ?, emergencial = ?, observacoes = ? 
                WHERE id = ? AND usuario_id = ?";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            $categoria_id, $tipo, $valor, $descricao, $forma_pagamento, 
            $data, $hora, $emergencial, $observacoes, $id, $usuario_id
        ]);
    }

    // Motor de busca avançado com múltiplos filtros (Filtrando para exibir apenas a conta pessoal)
    public function listarComFiltros($usuario_id, $filtros = []) {
        $sql = "SELECT t.*, c.nome as categoria_nome, c.icone as categoria_icone 
                FROM transacoes t
                JOIN categorias c ON t.categoria_id = c.id
                WHERE t.usuario_id = ? AND t.fonte_renda_id IS NULL";
        
        $params = [$usuario_id];

        if (!empty($filtros['tipo'])) {
            $sql .= " AND t.tipo = ?";
            $params[] = $filtros['tipo'];
        }
        if (!empty($filtros['categoria_id'])) { 
            $sql .= " AND t.categoria_id = ?"; 
            $params[] = intval($filtros['categoria_id']); 
        }
        if (!empty($filtros['forma_pagamento'])) { 
            $sql .= " AND t.forma_pagamento = ?"; 
            $params[] = $filtros['forma_pagamento']; 
        }
        if (!empty($filtros['data_inicio'])) { 
            $sql .= " AND t.data_movimentacao >= ?"; 
            $params[] = $filtros['data_inicio']; 
        }
        if (!empty($filtros['data_fim'])) { 
            $sql .= " AND t.data_movimentacao <= ?"; 
            $params[] = $filtros['data_fim']; 
        }
        if (!empty($filtros['valor'])) { 
            $valor = str_replace(['.', ','], ['', '.'], $filtros['valor']); 
            $sql .= " AND t.valor = ?"; 
            $params[] = floatval($valor); 
        }
        if (!empty($filtros['busca'])) { 
            $sql .= " AND (t.motivo_descricao LIKE ? OR t.observacoes LIKE ?)"; 
            $termo = "%" . $filtros['busca'] . "%"; 
            $params[] = $termo; 
            $params[] = $termo; 
        }

        $sql .= " ORDER BY t.data_movimentacao DESC, t.hora_movimentacao DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Procura o total de gastos agrupado por cada categoria (Apenas Conta Pessoal - Gráfico Rosca)
    public function obterGastosPorCategoria($usuario_id, $apenas_mes_atual = false) {
        $sql = "SELECT c.nome as categoria, SUM(t.valor) as total 
                FROM transacoes t
                JOIN categorias c ON t.categoria_id = c.id
                WHERE t.usuario_id = ? AND t.tipo = 'saida' AND t.fonte_renda_id IS NULL";
                
        if ($apenas_mes_atual) {
            $sql .= " AND MONTH(t.data_movimentacao) = MONTH(CURDATE()) AND YEAR(t.data_movimentacao) = YEAR(CURDATE())";
        }
        
        $sql .= " GROUP BY t.categoria_id ORDER BY total DESC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$usuario_id]);
        return $stmt->fetchAll();
    }

    // Procura o histórico comparativo de entradas e saídas (Apenas Conta Pessoal - Gráfico Barras)
    public function obterFluxoCaixa($usuario_id, $apenas_mes_atual = false) {
        $sql = "SELECT 
                    tipo, 
                    SUM(valor) as total 
                FROM transacoes 
                WHERE usuario_id = ? AND fonte_renda_id IS NULL";
                
        if ($apenas_mes_atual) {
            $sql .= " AND MONTH(data_movimentacao) = MONTH(CURDATE()) AND YEAR(data_movimentacao) = YEAR(CURDATE())";
        }
        
        $sql .= " GROUP BY tipo";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$usuario_id]);
        return $stmt->fetchAll();
    }

    // --- NOVOS MÉTODOS PARA OS GRÁFICOS ATUALIZADOS ---

    // Obtém o dinheiro que entrou na conta pessoal filtrado por forma de pagamento
    public function obterEntradasPorFormaPagamento($usuario_id, $apenas_mes_atual = false) {
        $sql = "SELECT forma_pagamento, SUM(valor) as total 
                FROM transacoes 
                WHERE usuario_id = ? AND tipo = 'entrada' AND fonte_renda_id IS NULL";
        
        if ($apenas_mes_atual) {
            $sql .= " AND MONTH(data_movimentacao) = MONTH(CURDATE()) AND YEAR(data_movimentacao) = YEAR(CURDATE())";
        }
        
        $sql .= " GROUP BY forma_pagamento";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$usuario_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Obtém as entradas vindas dos estabelecimentos/negócios separando PIX e Espécie
    public function obterEntradasEstabelecimentosPorForma($usuario_id, $apenas_mes_atual = false) {
        $sql = "SELECT f.nome as estabelecimento, t.forma_pagamento, SUM(t.valor) as total 
                FROM transacoes t
                JOIN fontes_renda f ON t.fonte_renda_id = f.id
                WHERE t.usuario_id = ? AND t.tipo = 'entrada'";
        
        if ($apenas_mes_atual) {
            $sql .= " AND MONTH(t.data_movimentacao) = MONTH(CURDATE()) AND YEAR(t.data_movimentacao) = YEAR(CURDATE())";
        }
        
        $sql .= " GROUP BY f.id, t.forma_pagamento";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$usuario_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>