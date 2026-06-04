<?php
class Business {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    public function criarFonteRenda($usuario_id, $nome, $categoria_id) {
        // Se categoria_id for vazio, salvamos como NULL (Outros)
        $categoria_id = !empty($categoria_id) ? $categoria_id : null;
        $sql = "INSERT INTO fontes_renda (usuario_id, nome, categoria_id) VALUES (?, ?, ?)";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$usuario_id, $nome, $categoria_id]);
    }

    public function listarFontes($usuario_id) {
        $sql = "SELECT f.*, c.nome as categoria_nome,
                COALESCE((SELECT SUM(valor) FROM transacoes WHERE fonte_renda_id = f.id AND tipo = 'entrada'), 0) as faturamento,
                COALESCE((SELECT SUM(valor) FROM transacoes WHERE fonte_renda_id = f.id AND tipo = 'saida'), 0) as saidas,
                COALESCE((SELECT SUM(valor) FROM transacoes WHERE fonte_renda_id = f.id AND tipo = 'investimento'), 0) as reinvestido
                FROM fontes_renda f
                LEFT JOIN categorias c ON f.categoria_id = c.id
                WHERE f.usuario_id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$usuario_id]);
        return $stmt->fetchAll();
    }

    public function adicionarItemCatalogo($fonte_renda_id, $nome_item, $preco) {
        $sql = "INSERT INTO servicos_produtos (fonte_renda_id, nome_item, preco_unitario) VALUES (?, ?, ?)";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$fonte_renda_id, $nome_item, $preco]);
    }

    public function listarItensCatalogo($fonte_renda_id) {
        $sql = "SELECT * FROM servicos_produtos WHERE fonte_renda_id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$fonte_renda_id]);
        return $stmt->fetchAll();
    }

    public function obterReinvestimentos($fonte_renda_id) {
        $sql = "SELECT * FROM transacoes WHERE fonte_renda_id = ? AND tipo = 'investimento' ORDER BY data_movimentacao DESC, hora_movimentacao DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$fonte_renda_id]);
        return $stmt->fetchAll();
    }

    public function obterDespesas($fonte_renda_id) {
        $sql = "SELECT * FROM transacoes WHERE fonte_renda_id = ? AND tipo = 'saida' ORDER BY data_movimentacao DESC, hora_movimentacao DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$fonte_renda_id]);
        return $stmt->fetchAll();
    }

    // Adicione estas duas funções no final do seu arquivo models/Business.php

    public function deletarItemCatalogo($id) {
        $sql = "DELETE FROM servicos_produtos WHERE id = ?";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$id]);
    }

    public function deletarTransacao($id) {
        $sql = "DELETE FROM transacoes WHERE id = ?";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$id]);
    }
}