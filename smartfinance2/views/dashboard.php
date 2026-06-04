
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/transaction.php';
require_once __DIR__ . '/../controllers/transactioncontroller.php';

verificarAutenticacao();

$usuario_id = $_SESSION['usuario_id'];
$transactionModel = new Transaction($pdo);
$controller = new TransactionController($pdo);

$modo_visao = $_GET['visao'] ?? 'acumulado';
$apenas_mes_atual = ($modo_visao === 'mes_atual');
$erro = null;

// --- LÓGICA DE PROCESSAMENTO ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'cadastrar_divida') {
    try {
        $qtd_parcelas = (int)$_POST['qtd_parcelas'];
        
        // --- DEFINIÇÃO DO VALOR DA PARCELA ---
        if (isset($_POST['usar_manual']) && $_POST['usar_manual'] === '1') {
            // Se for manual, pega o valor digitado diretamente
            $valor_parcela = (float)str_replace(',', '.', $_POST['valor_parcela_manual']);
            // Recalcula o total baseado no manual (opcional, mas recomendado para consistência)
            $valor_total = $valor_parcela * $qtd_parcelas;
        } else {
            // Se não, calcula automático
            $valor_total = (float)str_replace(',', '.', $_POST['valor_total']);
            $valor_parcela = $valor_total / $qtd_parcelas;
        }
        
        $pdo->beginTransaction();
        
        // ... (resto da sua lógica de INSERT INTO dividas continua igual)
        $stmt = $pdo->prepare("INSERT INTO dividas (usuario_id, descricao, valor_total, qtd_parcelas, data_inicio) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$usuario_id, $_POST['descricao'], $valor_total, $qtd_parcelas, $_POST['data_inicio']]);
        $divida_id = $pdo->lastInsertId();
        
        // ... (criação das parcelas mantém o uso da variável $valor_parcela)
        for ($i = 0; $i < $qtd_parcelas; $i++) {
            $data_venc = date('Y-m-d', strtotime($_POST['data_inicio'] . " +$i month"));
            $stmtP = $pdo->prepare("INSERT INTO parcelas_divida (divida_id, valor, data_vencimento) VALUES (?, ?, ?)");
            $stmtP->execute([$divida_id, $valor_parcela, $data_venc]);
        }
        
        $pdo->commit();
        header("Location: dashboard.php?visao=$modo_visao");
        exit;
    } catch (Exception $e) { $pdo->rollBack(); $erro = "Erro: " . $e->getMessage(); }
}

    // --- Ação de Pagar Parcela ---
if (isset($_POST['action']) && $_POST['action'] === 'pagar_parcela') {
    $id_parcela = $_POST['parcela_id'];
    
    // Busca dados da parcela
    $stmt = $pdo->prepare("SELECT p.*, d.descricao FROM parcelas_divida p JOIN dividas d ON p.divida_id = d.id WHERE p.id = ?");
    $stmt->execute([$id_parcela]);
    $p = $stmt->fetch();
    
    if ($p) {
        try {
            $pdo->beginTransaction(); // Inicia transação de segurança

            // 1. Marca a parcela como paga
            $upd = $pdo->prepare("UPDATE parcelas_divida SET status = 'paga' WHERE id = ?");
            $upd->execute([$id_parcela]);

            // 2. Registra como saída na tabela de transações
            // ATENÇÃO: Verifique qual é o ID da sua categoria 'Dívidas' no banco e coloque abaixo
            $id_cat_divida = 15; 

            $ins = $pdo->prepare("INSERT INTO transacoes 
                (usuario_id, tipo, valor, motivo_descricao, data_movimentacao, hora_movimentacao, categoria_id, forma_pagamento, observacoes) 
                VALUES (?, 'saida', ?, ?, CURDATE(), CURTIME(), ?, 'Dinheiro', ?)");
            
            $ins->execute([
                $usuario_id, 
                $p['valor'], 
                "Pagamento Dívida: " . $p['descricao'], 
                $id_cat_divida,
                "Pagamento de parcela de dívida"
            ]);

            $pdo->commit(); // Confirma as duas operações
        } catch (Exception $e) {
            $pdo->rollBack(); // Se der erro, desfaz tudo
            $erro = "Erro ao processar pagamento: " . $e->getMessage();
        }
    }
    header("Location: dashboard.php?visao=$modo_visao");
    exit;
}
    // ... (Mantenha sua lógica existente de deletar/cadastrar transações normais aqui)
}

// --- BUSCA DE DADOS ---

// Usamos IFNULL para garantir que, se não houver dívidas, ele retorne 0, e OR status IS NULL para garantir que pegue caso algum dado tenha ficado sem status
$queryDebt = "SELECT SUM(p.valor) as total_dividas 
              FROM parcelas_divida p 
              JOIN dividas d ON p.divida_id = d.id 
              WHERE d.usuario_id = ? 
              AND (p.status = 'pendente' OR p.status IS NULL OR p.status = '')";

$stmtDebt = $pdo->prepare($queryDebt);
$stmtDebt->execute([$usuario_id]);
$resultadoDebt = $stmtDebt->fetch(PDO::FETCH_ASSOC);

// Se o resultado for NULL, forçamos o valor 0
$saldoDevedor = $resultadoDebt['total_dividas'] ?? 0;

$totais = $transactionModel->obterTotaisDashboard($usuario_id, $apenas_mes_atual);

$totais = $transactionModel->obterTotaisDashboard($usuario_id, $apenas_mes_atual);
$entradas = $totais['total_entradas'] ?? 0;
$saidas = $totais['total_saidas'] ?? 0;
$investimentos = $totais['total_investimentos'] ?? 0;
$emergenciais = $totais['total_emergenciais'] ?? 0;
$saldo_atual = $entradas - $saidas - $investimentos;

$recentes = $transactionModel->listarRecentes($usuario_id, 5, $apenas_mes_atual);
$categorias = $transactionModel->listarCategorias();

$dadosFormas = $transactionModel->obterEntradasPorFormaPagamento($usuario_id, $apenas_mes_atual);
$totalPix = 0; $totalEspecie = 0; $totalOutros = 0;

foreach ($dadosFormas as $f) {
    $forma = strtolower($f['forma_pagamento']);
    if (strpos($forma, 'pix') !== false) { $totalPix += (float)$f['total']; }
    elseif (strpos($forma, 'dinheiro') !== false || strpos($forma, 'especie') !== false || strpos($forma, 'espécie') !== false) { $totalEspecie += (float)$f['total']; }
    else { $totalOutros += (float)$f['total']; }
}

$dadosEstabFormas = $transactionModel->obterEntradasEstabelecimentosPorForma($usuario_id, $apenas_mes_atual);
$estabDadosPintar = [];

foreach ($dadosEstabFormas as $e) {
    $nome = $e['estabelecimento'];
    if (!isset($estabDadosPintar[$nome])) { $estabDadosPintar[$nome] = ['pix' => 0, 'especie' => 0]; }
    $forma = strtolower($e['forma_pagamento']);
    if (strpos($forma, 'pix') !== false) { $estabDadosPintar[$nome]['pix'] += (float)$e['total']; }
    elseif (strpos($forma, 'dinheiro') !== false || strpos($forma, 'especie') !== false || strpos($forma, 'espécie') !== false) { $estabDadosPintar[$nome]['especie'] += (float)$e['total']; }
}

$labelsNegocios = array_keys($estabDadosPintar);
$valoresPixNegocios = []; $valoresDinheiroNegocios = [];
foreach ($estabDadosPintar as $dados) {
    $valoresPixNegocios[] = $dados['pix'];
    $valoresDinheiroNegocios[] = $dados['especie'];
}
?>
<!DOCTYPE html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel Financeiro - SmartFinance</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css">
    <style>
        body { background-color: #121212 !important; }
        .card-kpi { border: none; border-radius: 12px; transition: transform 0.2s; }
        .card-kpi:hover { transform: translateY(-3px); }
        .chart-container { position: relative; height: 230px; width: 100%; }
        @media (min-width: 768px) { .chart-container { height: 300px; } }
        @media (max-width: 576px) {
            .kpi-title-custom { font-size: 11px !important; }
            .kpi-value-custom { font-size: 16px !important; }
            .page-title-custom { font-size: 22px !important; }
            .table-mobile-font { font-size: 12px !important; }
        }
        .privacy-hidden { filter: blur(6px) !important; user-select: none; pointer-events: none; }
        body.config-mode-active .privacy-candidate { cursor: pointer; border: 2px dashed #6c757d !important; padding: 2px 5px; border-radius: 6px; position: relative; transition: all 0.2s; }
        body.config-mode-active .privacy-candidate:hover { background-color: rgba(255,255,255, 0.05); border-color: #0d6efd !important; }
        body.config-mode-active .privacy-candidate.is-sensitive { border: 2px solid #0d6efd !important; background-color: rgba(13, 110, 253, 0.1) !important; }
        body.config-mode-active .privacy-candidate.is-sensitive::after { content: " 🔒 Esconder"; font-size: 10px; color: #0d6efd; vertical-align: middle; font-weight: bold; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-black shadow-sm">
  <div class="container px-3">
    <a class="navbar-brand fw-bold text-primary" href="#"><i class="bi bi-wallet2"></i> SmartFinance</a>
    <div class="navbar-nav ms-auto d-flex flex-row gap-3 align-items-center">
        <a class="nav-link active fw-bold text-white p-0" href="dashboard.php?visao=<?= $modo_visao ?>">Painel</a>
        <a class="nav-link text-white-50 p-0" href="negocios.php?visao=<?= $modo_visao ?>">Negócios</a>
        <a class="nav-link text-danger fw-bold p-0 border-start border-secondary ps-3" href="../logout.php">
            <i class="bi bi-box-arrow-right"></i> Sair
        </a>
    </div>
  </div>
</nav>

<div class="container my-3 my-sm-4 px-2 px-sm-3">
    <?php if ($erro): ?><div class="alert alert-danger p-2 small" role="alert"><?= $erro; ?></div><?php endif; ?>

    <div class="d-flex flex-column gap-3 mb-4">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2">
            <h2 class="fw-bold text-light mb-0 page-title-custom">Visão Geral</h2>
            <div class="bg-body-tertiary p-2 rounded shadow-sm border border-secondary w-100 w-sm-auto">
                <form method="GET" class="d-flex align-items-center justify-content-between justify-content-sm-start gap-2 m-0">
                    <label class="fw-bold text-secondary small text-nowrap mb-0"><i class="bi bi-calendar3"></i> Modo do Caixa:</label>
                    <select name="visao" class="form-select form-select-sm border-secondary fw-bold" onchange="this.form.submit()" style="max-width: 160px;">
                        <option value="acumulado" <?= ($modo_visao === 'acumulado') ? 'selected' : ''; ?>>Acumulado</option>
                        <option value="mes_atual" <?= ($modo_visao === 'mes_atual') ? 'selected' : ''; ?>>Mês Atual</option>
                    </select>
                </form>
            </div>
        </div>

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-2">
            <div class="btn-group shadow-sm">
                <button id="btnTogglePrivacy" type="button" class="btn btn-outline-secondary fw-bold py-2" title="Esconder/Mostrar Informações"><i id="iconEye" class="bi bi-eye"></i> Privacidade</button>
                <button id="btnConfigPrivacy" type="button" class="btn btn-outline-secondary small fw-bold py-2" title="Configurar informações sensíveis"><i class="bi bi-gear"></i> Configurar Visibilidade</button>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-1">
                <button class="btn btn-success fw-bold rounded-3 py-2" data-bs-toggle="modal" data-bs-target="#modalTransacao" onclick="configurarModal('entrada')"><i class="bi bi-plus-circle"></i> Nova Entrada</button>
                <button class="btn btn-danger fw-bold rounded-3 py-2" data-bs-toggle="modal" data-bs-target="#modalTransacao" onclick="configurarModal('saida')"><i class="bi bi-dash-circle"></i> Nova Saída</button>
                <button class="btn btn-primary fw-bold rounded-3 py-2" data-bs-toggle="modal" data-bs-target="#modalTransacao" onclick="configurarModal('investimento')"><i class="bi bi-piggy-bank"></i> Investimento</button>
                <button class="btn btn-warning fw-bold rounded-3 py-2" data-bs-toggle="modal" data-bs-target="#modalDivida">
    <i class="bi bi-receipt"></i> Nova Dívida
</button>
<button class="btn btn-outline-warning fw-bold rounded-3 py-2" data-bs-toggle="modal" data-bs-target="#modalPagamentos">
    <i class="bi bi-wallet-fill"></i> Pagar Dívidas
</button>

<div class="modal fade" id="modalPagamentos" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content bg-dark text-light border border-secondary">
      <div class="modal-header"><h5 class="modal-title">Parcelas em Aberto</h5></div>
      <div class="modal-body">
        <?php 
        $stmtP = $pdo->prepare("SELECT p.*, d.descricao FROM parcelas_divida p JOIN dividas d ON p.divida_id = d.id WHERE d.usuario_id = ? AND p.status = 'pendente' ORDER BY p.data_vencimento ASC");
        $stmtP->execute([$usuario_id]);
        $parcelas = $stmtP->fetchAll();
        if(empty($parcelas)) echo "<p class='text-center text-muted'>Nenhuma dívida pendente!</p>";
        foreach($parcelas as $p): ?>
            <div class="d-flex justify-content-between align-items-center mb-2 border-bottom border-secondary pb-2">
                <div>
                    <strong><?= htmlspecialchars($p['descricao']) ?></strong><br>
                    <small class="text-secondary">Venc: <?= date('d/m/y', strtotime($p['data_vencimento'])) ?> - R$ <?= number_format($p['valor'], 2, ',', '.') ?></small>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="pagar_parcela">
                    <input type="hidden" name="parcela_id" value="<?= $p['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-success">Pagar</button>
                </form>
            </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
            </div>
        </div>
    </div>

    <div class="row g-2 g-sm-3 mb-4 mx-0">
        <div class="col-12 col-md-4 col-lg p-1">
            <div class="card card-kpi shadow-sm p-3 bg-body-tertiary text-light border-start border-secondary border-4 h-100">
                <p class="text-secondary mb-1 text-uppercase small fw-bold kpi-title-custom">Saldo</p>
                <h4 class="fw-bold privacy-candidate kpi-value-custom mb-0 <?= $saldo_atual >= 0 ? 'text-success' : 'text-danger'; ?>" data-privacy-id="kpi-saldo">R$ <?= number_format($saldo_atual, 2, ',', '.'); ?></h4>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg p-1">
            <div class="card card-kpi shadow-sm p-3 bg-body-tertiary text-light border-start border-success border-4 h-100">
                <p class="text-secondary mb-1 text-uppercase small fw-bold kpi-title-custom">Entradas</p>
                <h4 class="fw-bold text-success privacy-candidate kpi-value-custom mb-0" data-privacy-id="kpi-entradas">R$ <?= number_format($entradas, 2, ',', '.'); ?></h4>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg p-1">
            <div class="card card-kpi shadow-sm p-3 bg-body-tertiary text-light border-start border-danger border-4 h-100">
                <p class="text-secondary mb-1 text-uppercase small fw-bold kpi-title-custom">Saídas</p>
                <h4 class="fw-bold text-danger privacy-candidate kpi-value-custom mb-0" data-privacy-id="kpi-saidas">R$ <?= number_format($saidas, 2, ',', '.'); ?></h4>
            </div>
        </div>
        <div class="col-6 col-md-6 col-lg p-1">
            <div class="card card-kpi shadow-sm p-3 bg-body-tertiary text-light border-start border-primary border-4 h-100">
                <p class="text-secondary mb-1 text-uppercase small fw-bold kpi-title-custom">Investido</p>
                <h4 class="fw-bold text-primary privacy-candidate kpi-value-custom mb-0" data-privacy-id="kpi-investidos">R$ <?= number_format($investimentos, 2, ',', '.'); ?></h4>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg p-1">
    <div class="card card-kpi shadow-sm p-3 bg-body-tertiary text-light border-start border-warning border-4 h-100">
        <p class="text-secondary mb-1 text-uppercase small fw-bold kpi-title-custom">Saldo Devedor</p>
        <h4 class="fw-bold text-warning privacy-candidate kpi-value-custom mb-0" data-privacy-id="kpi-devedor">R$ <?= number_format($saldoDevedor, 2, ',', '.'); ?></h4>
    </div>
</div>
        <div class="col-6 col-md-6 col-lg p-1">
            <div class="card card-kpi shadow-sm p-3 bg-body-tertiary text-light border-start border-warning border-4 h-100">
                <p class="text-secondary mb-1 text-uppercase small fw-bold kpi-title-custom">Urgências</p>
                <h4 class="fw-bold text-warning privacy-candidate kpi-value-custom mb-0" data-privacy-id="kpi-urgencias">R$ <?= number_format($emergenciais, 2, ',', '.'); ?></h4>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm border-0 rounded-3 bg-body-tertiary">
                <div class="card-body p-3 p-sm-4"><h5 class="fw-bold text-secondary mb-3 fs-6">Origem do Dinheiro</h5><div class="chart-container"><canvas id="chartBalanco"></canvas></div></div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm border-0 rounded-3 bg-body-tertiary">
                <div class="card-body p-3 p-sm-4"><h5 class="fw-bold text-secondary mb-3 fs-6">Faturamento por Estabelecimento</h5><div class="chart-container"><canvas id="chartCategorias"></canvas></div></div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 rounded-3 bg-body-tertiary">
        <div class="card-body p-3 p-sm-4">
            <h4 class="fw-bold text-light mb-3 fs-5">Últimas Movimentações</h4>
            <div class="table-responsive">
                <div class="d-flex justify-content-end mb-3">
    <a href="historico.php" class="btn btn-primary btn-sm">
        <i class="bi bi-list-task"></i> Ver Histórico Completo
    </a>
</div>
                <table class="table table-hover align-middle table-mobile-font mb-0 table-dark">
                    <thead class="table-dark">
                        <tr><th>Tipo</th><th>Descrição</th><th class="d-none d-md-table-cell">Categoria</th><th class="d-none d-sm-table-cell">Pagamento</th><th>Data</th><th>Valor</th><th class="text-center">Ações</th></tr>
                    </thead>
                    
                    <tbody>
                        <?php if (empty($recentes)): ?><tr><td colspan="7" class="text-center text-muted py-4">Nenhum registro encontrado.</td></tr>
                        <?php else: foreach ($recentes as $t): ?>
                            <tr>
                                <td>
                                    <?php $badgeColor = 'danger'; if($t['tipo'] === 'entrada') $badgeColor = 'success'; if($t['tipo'] === 'investimento') $badgeColor = 'primary'; ?>
                                    <span class="badge bg-<?= $badgeColor; ?> text-capitalize" style="font-size:10px;"><?= $t['tipo'] === 'investimento' ? 'Invest.' : $t['tipo']; ?></span>
                                </td>
                                <td><div class="text-truncate fw-bold text-light" style="max-width: 140px;"><?= htmlspecialchars($t['motivo_descricao']); ?></div>
                                    <?php if ($t['emergencial']): ?><span class="badge bg-warning text-dark" style="font-size:9px;"><i class="bi bi-exclamation-triangle"></i> Emergência</span><?php endif; ?>
                                </td>
                                <td class="d-none d-md-table-cell text-secondary"><i class="bi <?= $t['categoria_icone']; ?> me-1"></i> <?= htmlspecialchars($t['categoria_nome']); ?></td>
                                <td class="d-none d-sm-table-cell text-secondary small"><?= htmlspecialchars($t['forma_pagamento']); ?></td>
                                <td class="text-nowrap" style="font-size: 11px;"><?= date('d/m/y', strtotime($t['data_movimentacao'])); ?></td>
                                <td class="fw-bold privacy-candidate text-nowrap <?= $t['tipo'] === 'entrada' ? 'text-success' : ($t['tipo'] === 'saida' ? 'text-danger' : 'text-primary') ?>" data-privacy-id="table-valores"><?= $t['tipo'] === 'entrada' ? '+' : '-'; ?> R$<?= number_format($t['valor'], 0, ',', '.'); ?></td>
                                <td class="text-center"><form action="dashboard.php?visao=<?= $modo_visao ?>" method="POST" onsubmit="return confirm('Excluir?');"><input type="hidden" name="action" value="deletar"><input type="hidden" name="id" value="<?= $t['id']; ?>"><button type="submit" class="btn btn-link text-danger p-0 border-0"><i class="bi bi-trash"></i></button></form></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        <div class="modal fade" id="modalDivida" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content bg-dark border border-secondary">
      <div class="modal-header"><h5 class="modal-title">Cadastrar Dívida</h5></div>
      <form action="dashboard.php" method="POST">
    <div class="modal-body">
        <input type="hidden" name="action" value="cadastrar_divida">
        
        <div class="mb-2">
            <label class="fw-bold">Descrição da Dívida</label>
            <input type="text" name="descricao" class="form-control" required>
        </div>

        <div class="mb-2">
            <label class="fw-bold">Número de Parcelas</label>
            <input type="number" name="qtd_parcelas" class="form-control" required>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="usar_manual" value="1" id="checkManual" onchange="toggleParcelaInput()">
            <label class="form-check-label text-warning fw-bold" for="checkManual">
                Definir valor da parcela manualmente
            </label>
        </div>

        <div id="containerTotal" class="mb-2">
            <label class="fw-bold">Valor Total da Dívida (R$)</label>
            <input type="number" step="0.01" name="valor_total" id="inputTotal" class="form-control" required>
            <small class="text-muted">O sistema dividirá este valor pelo nº de parcelas.</small>
        </div>

        <div id="containerParcelaManual" class="mb-2 d-none">
            <label class="fw-bold text-primary">Valor de cada Parcela (R$)</label>
            <input type="number" step="0.01" name="valor_parcela_manual" id="inputManual" class="form-control border-primary">
        </div>
        
        <div class="mb-2">
            <label class="fw-bold">Data da 1ª Parcela</label>
            <input type="date" name="data_inicio" class="form-control" value="<?= date('Y-m-d'); ?>" required>
        </div>
    </div>
    <div class="modal-footer"><button type="submit" class="btn btn-warning w-100">Salvar Dívida</button></div>
</form>
                        
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalTransacao" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered px-3">
    <div class="modal-content rounded-3 bg-dark border border-secondary">
      <div class="modal-header py-2 px-3" id="modalHeaderBg"><h5 class="modal-title text-white fw-bold fs-6" id="modalTransacaoLabel">Nova Movimentação</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
      <form action="dashboard.php?visao=<?= $modo_visao ?>" method="POST">
          <div class="modal-body small p-3">
              <input type="hidden" name="action" value="cadastrar"><input type="hidden" name="tipo" id="formTipo">
              <div class="mb-2"><label class="form-label fw-bold mb-1">Valor (R$)</label><input type="text" class="form-control" id="valor" name="valor" placeholder="0,00" required></div>
              <div class="mb-2"><label class="form-label fw-bold mb-1">Descrição</label><input type="text" class="form-control" id="motivo_descricao" name="motivo_descricao" required></div>
              
              <div class="mb-2">
                <label class="form-label fw-bold mb-1">Categoria</label>
                <select class="form-select" id="categoria_id" name="categoria_id" onchange="verificarNovaCategoria(this)" required>
                    <option value="">Selecione...</option>
                    <?php foreach($categorias as $cat): ?>
                        <option value="<?= $cat['id']; ?>" data-tipo="<?= $cat['tipo']; ?>"><?= htmlspecialchars($cat['nome']); ?></option>
                    <?php endforeach; ?>
                    <option value="novo" class="text-primary fw-bold">+ Criar nova categoria...</option>
                </select>
              </div>

              <div class="mb-2 d-none" id="containerNovaCategoria">
                  <label class="form-label fw-bold mb-1 text-primary">Nome da Nova Categoria</label>
                  <input type="text" class="form-control border-primary" id="nova_categoria_nome" name="nova_categoria_nome" placeholder="Ex: Roupas, Lazer...">
              </div>

              <div class="mb-2"><label class="form-label fw-bold mb-1">Forma</label><select class="form-select" id="forma_pagamento" name="forma_pagamento" required><option value="PIX">PIX</option><option value="Dinheiro">Dinheiro</option><option value="Cartão">Cartão</option></select></div>
              <div class="row g-2"><div class="col-6 mb-2"><label class="form-label fw-bold mb-1">Data</label><input type="date" class="form-control" name="data_movimentacao" value="<?= date('Y-m-d'); ?>" required></div><div class="col-6 mb-2"><label class="form-label fw-bold mb-1">Hora</label><input type="time" class="form-control" name="hora_movimentacao" value="<?= date('H:i'); ?>"></div></div>
              <div class="mb-2 form-check d-none" id="containerEmergencial"><input type="checkbox" class="form-check-input" id="emergencial" name="emergencial" value="1"><label class="form-check-label fw-bold text-danger" for="emergencial">Emergência?</label></div>
          </div>
          <div class="modal-footer p-2"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-sm fw-bold text-white" id="modalBtnSubmit">Salvar</button></div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Lógica da Categoria Manual
function verificarNovaCategoria(select) {
    const container = document.getElementById('containerNovaCategoria');
    const input = document.getElementById('nova_categoria_nome');
    if (select.value === 'novo') {
        container.classList.remove('d-none');
        input.setAttribute('required', 'required');
    } else {
        container.classList.add('d-none');
        input.removeAttribute('required');
    }
}

// --- PRIVACIDADE ---
let sensitiveFields = ['kpi-saldo'];
try { const saved = localStorage.getItem('smartfinance_sensitive_fields'); if (saved) sensitiveFields = JSON.parse(saved); } catch (e) {}
let privacyActive = localStorage.getItem('smartfinance_privacy_active') === 'true';
let isConfigMode = false;

function aplicarPrivacidade() {
    document.querySelectorAll('.privacy-candidate').forEach(elem => {
        const id = elem.getAttribute('data-privacy-id');
        if (id && sensitiveFields.includes(id)) {
            elem.classList.add('is-sensitive');
            elem.classList.toggle('privacy-hidden', privacyActive && !isConfigMode);
        } else { elem.classList.remove('is-sensitive', 'privacy-hidden'); }
    });
    document.getElementById('iconEye').className = privacyActive ? "bi bi-eye-slash-fill text-danger" : "bi bi-eye text-secondary";
}

document.getElementById('btnTogglePrivacy').addEventListener('click', () => { if(isConfigMode) return; privacyActive = !privacyActive; localStorage.setItem('smartfinance_privacy_active', privacyActive); aplicarPrivacidade(); });
document.getElementById('btnConfigPrivacy').addEventListener('click', (e) => {
    isConfigMode = !isConfigMode;
    document.body.classList.toggle('config-mode-active', isConfigMode);
    e.target.innerHTML = isConfigMode ? '<i class="bi bi-check-circle-fill"></i> Salvar Visibilidade' : '<i class="bi bi-gear"></i> Configurar Visibilidade';
    if (!isConfigMode) { localStorage.setItem('smartfinance_sensitive_fields', JSON.stringify(sensitiveFields)); aplicarPrivacidade(); }
});

document.querySelectorAll('.privacy-candidate').forEach(elem => {
    elem.addEventListener('click', () => {
        if (!isConfigMode) return;
        const id = elem.getAttribute('data-privacy-id');
        if (sensitiveFields.includes(id)) sensitiveFields = sensitiveFields.filter(i => i !== id); else sensitiveFields.push(id);
        aplicarPrivacidade();
    });
});
aplicarPrivacidade();

function configurarModal(tipo) {
    document.getElementById('formTipo').value = tipo;
    const label = document.getElementById('modalTransacaoLabel'), header = document.getElementById('modalHeaderBg'), btnSubmit = document.getElementById('modalBtnSubmit');
    if (tipo === 'entrada') { label.innerText = 'Adicionar Entrada'; header.className = 'modal-header bg-success text-white py-2 px-3'; btnSubmit.className = 'btn btn-success fw-bold btn-sm'; }
    else if (tipo === 'saida') { label.innerText = 'Adicionar Saída'; header.className = 'modal-header bg-danger text-white py-2 px-3'; btnSubmit.className = 'btn btn-danger fw-bold btn-sm'; }
    else { label.innerText = 'Investimento'; header.className = 'modal-header bg-primary text-white py-2 px-3'; btnSubmit.className = 'btn btn-primary fw-bold btn-sm'; }
}

// GRÁFICOS
new Chart(document.getElementById('chartBalanco').getContext('2d'), {
    type: 'doughnut',
    data: { labels: ['PIX', 'Espécie', 'Outros'], datasets: [{ data: [<?= $totalPix; ?>, <?= $totalEspecie; ?>, <?= $totalOutros; ?>], backgroundColor: ['#00ad96', '#198754', '#6c757d'], borderWidth: 2 }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: '#ccc' } } } }
});

new Chart(document.getElementById('chartCategorias').getContext('2d'), {
    type: 'bar',
    data: { labels: <?= json_encode($labelsNegocios); ?>, datasets: [{ label: 'PIX', data: <?= json_encode($valoresPixNegocios); ?>, backgroundColor: '#00ad96' }, { label: 'Espécie', data: <?= json_encode($valoresDinheiroNegocios); ?>, backgroundColor: '#198754' }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: '#ccc' } } }, scales: { y: { ticks: { color: '#ccc' } }, x: { ticks: { color: '#ccc' } } } }
});
    
   function toggleParcelaInput() {
    const isManual = document.getElementById('checkManual').checked;
    const containerTotal = document.getElementById('containerTotal');
    const containerManual = document.getElementById('containerParcelaManual');
    
    const inputTotal = document.getElementById('inputTotal');
    const inputManual = document.getElementById('inputManual');

    if (isManual) {
        // Modo Manual: esconde Total, mostra Parcela
        containerTotal.classList.add('d-none');
        containerManual.classList.remove('d-none');
        inputTotal.removeAttribute('required'); 
        inputManual.setAttribute('required', 'required');
    } else {
        // Modo Automático: mostra Total, esconde Parcela
        containerTotal.classList.remove('d-none');
        containerManual.classList.add('d-none');
        inputTotal.setAttribute('required', 'required');
        inputManual.removeAttribute('required');
    }
}
</script>
</body>
</html>
