<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/transaction.php';
require_once __DIR__ . '/../models/business.php';

verificarAutenticacao();

$usuario_id = $_SESSION['usuario_id'];
$businessModel = new Business($pdo);
$transactionModel = new Transaction($pdo);

$modo_visao = $_GET['visao'] ?? 'acumulado';
$msg_sucesso = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. NOVA FONTE DE RENDA
    if (isset($_POST['action']) && $_POST['action'] === 'nova_fonte') {
        $cat_id = !empty($_POST['categoria_id']) ? $_POST['categoria_id'] : null;
        $businessModel->criarFonteRenda($usuario_id, $_POST['nome'], $cat_id);
        $msg_sucesso = "Nova fonte de renda cadastrada!";
    }
    
    // 2. ADICIONAR ITEM AO CATÁLOGO
    if (isset($_POST['action']) && $_POST['action'] === 'novo_item') {
        $businessModel->adicionarItemCatalogo($_POST['fonte_renda_id'], $_POST['nome_item'], $_POST['preco_unitario']);
        $msg_sucesso = "Item adicionado!";
    }

    // 3. REGISTRAR VENDA (ENTRADA)
    if (isset($_POST['action']) && $_POST['action'] === 'registrar_venda') {
        $fonte_id = $_POST['fonte_renda_id'];
        $valor_total = (float)$_POST['valor_total_venda'];
        $descricao = "Venda: " . $_POST['detalhes_venda'];
        $forma_pagamento = $_POST['forma_pagamento'] ?? 'Outros';

        $stmt_b = $pdo->prepare("SELECT category_id FROM fontes_renda WHERE id = ?");
        $stmt_b->execute([$fonte_id]);
        $fonte = $stmt_b->fetch();
        $cat_id = $fonte['category_id'] ?? null;

        $sql = "INSERT INTO transacoes (usuario_id, tipo, valor, motivo_descricao, categoria_id, forma_pagamento, data_movimentacao, hora_movimentacao, fonte_renda_id) VALUES (?, 'entrada', ?, ?, ?, ?, CURDATE(), CURTIME(), ?)";
        $pdo->prepare($sql)->execute([$usuario_id, $valor_total, $descricao, $cat_id, $forma_pagamento, $fonte_id]);
        $msg_sucesso = "Venda registrada!";
    }

    // 4. REGISTRAR DESPESA (SAÍDA)
    if (isset($_POST['action']) && $_POST['action'] === 'registrar_despesa') {
        $sql = "INSERT INTO transacoes (usuario_id, tipo, valor, motivo_descricao, forma_pagamento, data_movimentacao, hora_movimentacao, fonte_renda_id) VALUES (?, 'saida', ?, ?, ?, CURDATE(), CURTIME(), ?)";
        $pdo->prepare($sql)->execute([$usuario_id, (float)$_POST['valor'], "Despesa: " . $_POST['descricao'], $_POST['forma_pagamento'], $_POST['fonte_renda_id']]);
        $msg_sucesso = "Despesa registrada!";
    }

    // 5. REGISTRAR REINVESTIMENTO (INVESTIMENTO)
    if (isset($_POST['action']) && $_POST['action'] === 'registrar_reinvestimento') {
        $sql = "INSERT INTO transacoes (usuario_id, tipo, valor, motivo_descricao, forma_pagamento, data_movimentacao, hora_movimentacao, fonte_renda_id) VALUES (?, 'investimento', ?, ?, ?, CURDATE(), CURTIME(), ?)";
        $pdo->prepare($sql)->execute([$usuario_id, (float)$_POST['valor'], "Reinvestimento: " . $_POST['descricao'], $_POST['forma_pagamento'], $_POST['fonte_renda_id']]);
        $msg_sucesso = "Reinvestimento registrado!";
    }

    // 6. DELEÇÕES
    if (isset($_POST['action']) && $_POST['action'] === 'deletar_item') {
        $businessModel->deletarItemCatalogo($_POST['item_id']);
        $msg_sucesso = "Item removido.";
    }
    if (isset($_POST['action']) && $_POST['action'] === 'deletar_transacao') {
        $businessModel->deletarTransacao($_POST['transacao_id']);
        $msg_sucesso = "Registro excluído.";
    }
}

$fontes = $businessModel->listarFontes($usuario_id);
$categorias = $transactionModel->listarCategorias();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meus Negócios</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css">
    <style>
        .nav-tabs-responsive { display: flex !important; flex-wrap: nowrap !important; overflow-x: auto !important; -webkit-overflow-scrolling: touch; border-bottom: 1px solid #dee2e6; margin-bottom: 15px; }
        .nav-tabs-responsive .nav-item { flex: 0 0 auto !important; }
        .nav-tabs-responsive::-webkit-scrollbar { height: 4px; }
        .nav-tabs-responsive::-webkit-scrollbar-thumb { background-color: #ced4da; border-radius: 4px; }
        .chk-row-box { padding: 10px 8px !important; transition: background 0.2s; }
        .chk-row-box:hover { background-color: rgba(0,0,0,0.02); }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
  <div class="container">
    <a class="navbar-brand fw-bold text-primary" href="dashboard.php"><i class="bi bi-wallet2"></i> SmartFinance</a>
  </div>
</nav>

<div class="container my-4">
    <?php if ($msg_sucesso): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= $msg_sucesso; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <div class="row g-3">
        <?php foreach ($fontes as $f): 
            $fonte_id = $f['id'];
            $itens = $businessModel->listarItensCatalogo($fonte_id);
            $cond = ($modo_visao === 'mes_atual') ? " AND MONTH(data_movimentacao) = MONTH(CURDATE()) AND YEAR(data_movimentacao) = YEAR(CURDATE())" : "";

            $stmt_fat = $pdo->prepare("SELECT SUM(valor) as total FROM transacoes WHERE fonte_renda_id = ? AND tipo = 'entrada'" . $cond); $stmt_fat->execute([$fonte_id]);
            $faturamento = (float)($stmt_fat->fetch()['total'] ?? 0);

            $stmt_sai = $pdo->prepare("SELECT SUM(valor) as total FROM transacoes WHERE fonte_renda_id = ? AND tipo = 'saida'" . $cond); $stmt_sai->execute([$fonte_id]);
            $saidas = (float)($stmt_sai->fetch()['total'] ?? 0);

            $stmt_rei = $pdo->prepare("SELECT SUM(valor) as total FROM transacoes WHERE fonte_renda_id = ? AND tipo = 'investimento'" . $cond); $stmt_rei->execute([$fonte_id]);
            $reinvestido = (float)($stmt_rei->fetch()['total'] ?? 0);

            $saldo = $faturamento - $saidas - $reinvestido;
            $hist = $pdo->prepare("SELECT * FROM transacoes WHERE fonte_renda_id = ? ORDER BY data_movimentacao DESC, id DESC LIMIT 20");
            $hist->execute([$fonte_id]); $historico = $hist->fetchAll();
        ?>
        <div class="col-12 col-xl-6">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold"><?= htmlspecialchars($f['nome']); ?></h5>
                    <span class="badge bg-secondary"><?= $f['categoria_nome'] ?? 'Outros'; ?></span>
                </div>
                <div class="card-body">
                    <div class="row text-center mb-3 bg-light rounded py-2">
                        <div class="col-3"> <small class="text-muted d-block">Saldo</small><span class="fw-bold <?= $saldo >= 0 ? 'text-success' : 'text-danger'; ?>">R$<?= number_format($saldo, 0, ',', '.'); ?></span></div>
                        <div class="col-3 border-start"> <small class="text-muted d-block">Ent.</small><span class="text-success fw-bold">R$<?= number_format($faturamento, 0, ',', '.'); ?></span></div>
                        <div class="col-3 border-start"> <small class="text-muted d-block">Sai.</small><span class="text-danger fw-bold">R$<?= number_format($saidas, 0, ',', '.'); ?></span></div>
                        <div class="col-3 border-start"> <small class="text-muted d-block">Inv.</small><span class="text-primary fw-bold">R$<?= number_format($reinvestido, 0, ',', '.'); ?></span></div>
                    </div>

                    <ul class="nav nav-tabs nav-tabs-responsive" role="tablist">
                        <li class="nav-item"><button class="nav-link active small" data-bs-toggle="tab" data-bs-target="#vendas<?= $f['id']; ?>">Balcão</button></li>
                        <li class="nav-item"><button class="nav-link small text-danger" data-bs-toggle="tab" data-bs-target="#despesas<?= $f['id']; ?>">Saída</button></li>
                        <li class="nav-item"><button class="nav-link small text-primary" data-bs-toggle="tab" data-bs-target="#reinvestir<?= $f['id']; ?>">Reinv.</button></li>
                        <li class="nav-item"><button class="nav-link small" data-bs-toggle="tab" data-bs-target="#historico<?= $f['id']; ?>">Histórico</button></li>
                    </ul>

                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="vendas<?= $f['id']; ?>">
                            <form action="negocios.php" method="POST">
                                <input type="hidden" name="action" value="registrar_venda">
                                <input type="hidden" name="fonte_renda_id" value="<?= $f['id']; ?>">
                                <div class="overflow-auto mb-2" style="max-height: 150px;">
                                    <?php foreach($itens as $item): ?>
                                        <div class="d-flex align-items-center justify-content-between border-bottom chk-row-box">
                                            <div class="form-check">
                                                <input class="form-check-input chk-item" type="checkbox" data-preco="<?= $item['preco_unitario']; ?>" data-nome="<?= $item['nome_item']; ?>">
                                                <label class="form-check-label small"><?= htmlspecialchars($item['nome_item']); ?> (R$<?= number_format($item['preco_unitario'], 2, ',', '.'); ?>)</label>
                                            </div>
                                            <input type="number" class="form-control form-control-sm txt-qtd text-center" value="1" style="width: 50px;" disabled>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="row g-2 mb-2">
                                    <div class="col-7"><input type="text" class="form-control form-control-sm txt-manual-desc" placeholder="Outro item"></div>
                                    <div class="col-5"><input type="number" step="0.01" class="form-control form-control-sm txt-manual-valor" placeholder="R$ valor"></div>
                                </div>
                                <input type="hidden" class="text-resumo" name="detalhes_venda">
                                <input type="hidden" class="input-total" name="valor_total_venda" value="0">
                                <div class="d-flex justify-content-between align-items-center bg-light p-2 rounded">
                                    <h6 class="mb-0">Total: R$ <span class="lbl-total">0,00</span></h6>
                                    <button type="submit" class="btn btn-success btn-sm btn-confirmar-venda" disabled>Confirmar</button>
                                </div>
                            </form>
                        </div>
                        <div class="tab-pane fade" id="despesas<?= $f['id']; ?>">
                            <form action="negocios.php" method="POST" class="p-2 border rounded">
                                <input type="hidden" name="action" value="registrar_despesa"><input type="hidden" name="fonte_renda_id" value="<?= $f['id']; ?>">
                                <input type="text" name="descricao" class="form-control form-control-sm mb-1" placeholder="Descrição" required>
                                <input type="number" step="0.01" name="valor" class="form-control form-control-sm mb-1" placeholder="Valor" required>
                                <select name="forma_pagamento" class="form-select form-select-sm mb-1"><option>PIX</option><option>Dinheiro</option></select>
                                <button type="submit" class="btn btn-danger btn-sm w-100">Registrar Saída</button>
                            </form>
                        </div>
                        <div class="tab-pane fade" id="reinvestir<?= $f['id']; ?>">
                            <form action="negocios.php" method="POST" class="p-2 border rounded">
                                <input type="hidden" name="action" value="registrar_reinvestimento"><input type="hidden" name="fonte_renda_id" value="<?= $f['id']; ?>">
                                <input type="text" name="descricao" class="form-control form-control-sm mb-1" placeholder="O que comprou?" required>
                                <input type="number" step="0.01" name="valor" class="form-control form-control-sm mb-1" placeholder="Valor" required>
                                <button type="submit" class="btn btn-primary btn-sm w-100">Registrar Investimento</button>
                            </form>
                        </div>
                        <div class="tab-pane fade" id="historico<?= $f['id']; ?>">
                            <table class="table table-sm small">
                                <?php foreach($historico as $h): ?>
                                <tr><td><?= date('d/m', strtotime($h['data_movimentacao'])); ?></td><td><?= substr($h['motivo_descricao'],0,15); ?></td><td class="text-end">R$ <?= number_format($h['valor'], 2, ',', '.'); ?></td></tr>
                                <?php endforeach; ?>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.card-body').forEach(card => {
    const checkboxes = card.querySelectorAll('.chk-item');
    const txtManualDesc = card.querySelector('.txt-manual-desc');
    const txtManualValor = card.querySelector('.txt-manual-valor');
    const lblTotal = card.querySelector('.lbl-total');
    const inputTotal = card.querySelector('.input-total');
    const btnConfirmar = card.querySelector('.btn-confirmar-venda');
    const textResumo = card.querySelector('.text-resumo');

    function calcular() {
        let total = 0;
        let resumo = [];
        
        checkboxes.forEach(chk => {
            const txtQtd = chk.closest('.d-flex').querySelector('.txt-qtd');
            if (chk.checked) {
                txtQtd.disabled = false;
                let qtd = parseInt(txtQtd.value) || 1;
                let preco = parseFloat(chk.getAttribute('data-preco'));
                total += (preco * qtd);
                resumo.push(qtd + "x " + chk.getAttribute('data-nome'));
            } else {
                txtQtd.disabled = true;
            }
        });

        if (txtManualValor && txtManualValor.value) {
            let val = parseFloat(txtManualValor.value) || 0;
            if (val > 0) {
                total += val;
                resumo.push(txtManualDesc.value || "Item Avulso");
            }
        }

        lblTotal.textContent = total.toLocaleString('pt-BR', {minimumFractionDigits: 2});
        inputTotal.value = total.toFixed(2);
        textResumo.value = resumo.join(', ');
        btnConfirmar.disabled = (total <= 0);
    }

    card.querySelectorAll('input').forEach(el => el.addEventListener('input', calcular));
});
</script>
</body>
</html>