<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/transaction.php';
require_once __DIR__ . '/../controllers/transactioncontroller.php';

verificarAutenticacao();

$usuario_id = $_SESSION['usuario_id'];
$transactionModel = new Transaction($pdo);
$controller = new TransactionController($pdo);

$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'editar') {
        $erro = $controller->editarTransacao($_POST, $usuario_id);
    }
    if (isset($_POST['action']) && $_POST['action'] === 'deletar') {
        $erro = $controller->deletarTransacao($_POST['id'], $usuario_id);
        header("Location: historico.php?sucesso=transacao_deletada");
        exit();
    }
}

$filtros = [
    'tipo'           => $_GET['tipo'] ?? '',
    'categoria_id'   => $_GET['categoria_id'] ?? '',
    'forma_pagamento' => $_GET['forma_pagamento'] ?? '',
    'data_inicio'     => $_GET['data_inicio'] ?? '',
    'data_fim'        => $_GET['data_fim'] ?? '',
    'valor'           => $_GET['valor'] ?? '',
    'busca'           => $_GET['busca'] ?? ''
];

$transacoes = $transactionModel->listarComFiltros($usuario_id, $filtros);
$categorias = $transactionModel->listarCategorias();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Transações - SmartFinance</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css">
    <style>
        body { background-color: #121212 !important; color: #fff; }
        .card { background-color: #1e1e1e !important; border: 1px solid #333 !important; }
        .form-control, .form-select { background-color: #2d2d2d !important; color: #fff !important; border-color: #444 !important; }
        .form-control:focus, .form-select:focus { background-color: #2d2d2d !important; color: #fff !important; border-color: #0d6efd !important; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
  <div class="container">
    <a class="navbar-brand fw-bold text-primary" href="dashboard.php"><i class="bi bi-wallet2"></i> SmartFinance</a>
    <div class="navbar-nav me-auto">
        <a class="nav-link text-white-50" href="dashboard.php">Painel Principal</a>
        <a class="nav-link active fw-bold text-white" href="historico.php">Histórico</a>
    </div>
    <div class="d-flex align-items-center">
        <span class="navbar-text me-3 text-white">Olá, <strong><?= htmlspecialchars($_SESSION['usuario_nome']); ?></strong></span>
        <a href="../logout.php" class="btn btn-outline-danger btn-sm"><i class="bi bi-box-arrow-right"></i> Sair</a>
    </div>
  </div>
</nav>

<div class="container my-4">
    
    <?php if ($erro): ?>
        <div class="alert alert-danger" role="alert"><?= $erro; ?></div>
    <?php endif; ?>
    <?php if (isset($_GET['sucesso'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            Operação realizada com sucesso!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <h2 class="fw-bold text-light mb-4"><i class="bi bi-clock-history"></i> Histórico de Transações</h2>

    <div class="card shadow-sm rounded-3 mb-4">
        <div class="card-body p-4">
            <h5 class="fw-bold text-light mb-3"><i class="bi bi-funnel"></i> Filtrar e Pesquisar</h5>
            <form method="GET" action="historico.php" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-light">Tipo</label>
                    <select name="tipo" class="form-select">
                        <option value="">Todos (Entradas e Saídas)</option>
                        <option value="entrada" <?= $filtros['tipo'] === 'entrada' ? 'selected' : ''; ?>>Apenas Entradas</option>
                        <option value="saida" <?= $filtros['tipo'] === 'saida' ? 'selected' : ''; ?>>Apenas Saídas</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-light">Categoria</label>
                    <select name="categoria_id" class="form-select">
                        <option value="">Todas</option>
                        <?php foreach($categorias as $cat): ?>
                            <option value="<?= $cat['id']; ?>" <?= $filtros['categoria_id'] == $cat['id'] ? 'selected' : ''; ?>><?= htmlspecialchars($cat['nome']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-light">Forma de Pagamento</label>
                    <select name="forma_pagamento" class="form-select">
                        <option value="">Todas</option>
                        <option value="Dinheiro" <?= $filtros['forma_pagamento'] === 'Dinheiro' ? 'selected' : ''; ?>>Dinheiro</option>
                        <option value="PIX" <?= $filtros['forma_pagamento'] === 'PIX' ? 'selected' : ''; ?>>PIX</option>
                        <option value="Cartão de Crédito" <?= $filtros['forma_pagamento'] === 'Cartão de Crédito' ? 'selected' : ''; ?>>Cartão de Crédito</option>
                        <option value="Cartão de Débito" <?= $filtros['forma_pagamento'] === 'Cartão de Débito' ? 'selected' : ''; ?>>Cartão de Débito</option>
                        <option value="Transferência Bancária" <?= $filtros['forma_pagamento'] === 'Transferência Bancária' ? 'selected' : ''; ?>>Transferência Bancária</option>
                        <option value="Boleto" <?= $filtros['forma_pagamento'] === 'Boleto' ? 'selected' : ''; ?>>Boleto</option>
                        <option value="Outros" <?= $filtros['forma_pagamento'] === 'Outros' ? 'selected' : ''; ?>>Outros</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-light">Valor Exato (R$)</label>
                    <input type="text" name="valor" class="form-control" placeholder="0,00" value="<?= htmlspecialchars($filtros['valor']); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-light">De (Data Inicial)</label>
                    <input type="date" name="data_inicio" class="form-control" value="<?= htmlspecialchars($filtros['data_inicio']); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-light">Até (Data Final)</label>
                    <input type="date" name="data_fim" class="form-control" value="<?= htmlspecialchars($filtros['data_fim']); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-light">Palavra-Chave / Busca Livre</label>
                    <input type="text" name="busca" class="form-control" placeholder="Pesquise por motivo ou observação..." value="<?= htmlspecialchars($filtros['busca']); ?>">
                </div>
                <div class="col-md-2 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary w-100 fw-bold"><i class="bi bi-search"></i> Buscar</button>
                    <a href="historico.php" class="btn btn-outline-light w-100 fw-bold" title="Limpar Filtros"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm rounded-3">
        <div class="card-body p-4">
            <div class="table-responsive">
                <table class="table table-dark table-hover table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Tipo</th>
                            <th>Descrição / Motivo</th>
                            <th>Categoria</th>
                            <th>Forma</th>
                            <th>Data/Hora</th>
                            <th>Observações</th>
                            <th>Valor</th>
                            <th class="text-center">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transacoes)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-white-50">Nenhum registro encontrado para os filtros aplicados.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($transacoes as $t): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-<?= $t['tipo'] === 'entrada' ? 'success' : 'danger'; ?> text-capitalize">
                                            <?= $t['tipo']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($t['motivo_descricao']); ?></strong>
                                        <?php if ($t['emergencial']): ?>
                                            <span class="badge bg-warning text-dark ms-1"><i class="bi bi-exclamation-triangle"></i></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><i class="bi <?= $t['categoria_icone']; ?> text-light me-1"></i> <?= htmlspecialchars($t['categoria_nome']); ?></td>
                                    <td><?= htmlspecialchars($t['forma_pagamento']); ?></td>
                                    <td><?= date('d/m/Y', strtotime($t['data_movimentacao'])); ?> <span class="text-white-50 small"><?= $t['hora_movimentacao']; ?></span></td>
                                    <td><span class="text-white-50 small"><?= htmlspecialchars($t['observacoes'] ?? '---'); ?></span></td>
                                    <td class="fw-bold <?= $t['tipo'] === 'entrada' ? 'text-success' : 'text-danger'; ?>">
                                        R$ <?= number_format($t['valor'], 2, ',', '.'); ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <button class="btn btn-outline-light btn-sm border-0" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#modalEditar"
                                                    data-id="<?= $t['id']; ?>"
                                                    data-tipo="<?= $t['tipo']; ?>"
                                                    data-valor="<?= number_format($t['valor'], 2, ',', '.'); ?>"
                                                    data-motivo="<?= htmlspecialchars($t['motivo_descricao']); ?>"
                                                    data-categoria="<?= $t['categoria_id']; ?>"
                                                    data-forma="<?= $t['forma_pagamento']; ?>"
                                                    data-data="<?= $t['data_movimentacao']; ?>"
                                                    data-hora="<?= $t['hora_movimentacao']; ?>"
                                                    data-emergencial="<?= $t['emergencial']; ?>"
                                                    data-obs="<?= htmlspecialchars($t['observacoes'] ?? ''); ?>"
                                                    onclick="preencherModalEditar(this)">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            
                                            <form action="historico.php" method="POST" onsubmit="return confirm('Excluir permanentemente este registro?');">
                                                <input type="hidden" name="action" value="deletar">
                                                <input type="hidden" name="id" value="<?= $t['id']; ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm border-0"><i class="bi bi-trash"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalEditar" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content rounded-3 bg-dark text-white border-secondary">
      <div class="modal-header border-secondary">
        <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square"></i> Editar Movimentação</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form action="historico.php" method="POST">
          <div class="modal-body">
                <input type="hidden" name="action" value="editar">
                <input type="hidden" name="id" id="editId">
                <input type="hidden" name="tipo" id="editTipo">

                <div class="mb-3">
                    <label for="editValor" class="form-label fw-bold">Valor (R$)</label>
                    <input type="text" class="form-control form-control-lg" id="editValor" name="valor" required>
                </div>

                <div class="mb-3">
                    <label for="editMotivo" class="form-label fw-bold">Descrição / Motivo</label>
                    <input type="text" class="form-control" id="editMotivo" name="motivo_descricao" required>
                </div>

                <div class="mb-3">
                    <label for="editCategoria" class="form-label fw-bold">Categoria</label>
                    <select class="form-select" id="editCategoria" name="categoria_id" required>
                        <?php foreach($categorias as $cat): ?>
                            <option value="<?= $cat['id']; ?>" data-tipo="<?= $cat['tipo']; ?>"><?= htmlspecialchars($cat['nome']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label for="editForma" class="form-label fw-bold">Forma de Recebimento/Pagamento</label>
                    <select class="form-select" id="editForma" name="forma_pagamento" required>
                        <option value="Dinheiro">Dinheiro</option>
                        <option value="PIX">PIX</option>
                        <option value="Cartão de Crédito">Cartão de Crédito</option>
                        <option value="Cartão de Débito">Cartão de Débito</option>
                        <option value="Transferência Bancária">Transferência Bancária</option>
                        <option value="Boleto">Boleto</option>
                        <option value="Outros">Outros</option>
                    </select>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="editData" class="form-label fw-bold">Data</label>
                        <input type="date" class="form-control" id="editData" name="data_movimentacao" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="editHora" class="form-label fw-bold">Hora</label>
                        <input type="time" class="form-control" id="editHora" name="hora_movimentacao">
                    </div>
                </div>

                <div class="mb-3 form-check" id="editContainerEmergencial">
                    <input type="checkbox" class="form-check-input" id="editEmergencial" name="emergencial" value="1">
                    <label class="form-check-label fw-bold text-danger" for="editEmergencial">Este gasto é uma Emergência?</label>
                </div>

                <div class="mb-3">
                    <label for="editObs" class="form-label fw-bold">Observações Adicionais</label>
                    <textarea class="form-control" id="editObs" name="observacoes" rows="2"></textarea>
                </div>
          </div>
          <div class="modal-footer border-secondary">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-primary fw-bold">Salvar Alterações</button>
          </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function preencherModalEditar(botao) {
    const id = botao.getAttribute('data-id');
    const tipo = botao.getAttribute('data-tipo');
    const valor = botao.getAttribute('data-valor');
    const motivo = botao.getAttribute('data-motivo');
    const categoriaId = botao.getAttribute('data-categoria');
    const forma = botao.getAttribute('data-forma');
    const data = botao.getAttribute('data-data');
    const hora = botao.getAttribute('data-hora');
    const emergencial = botao.getAttribute('data-emergencial');
    const obs = botao.getAttribute('data-obs');

    document.getElementById('editId').value = id;
    document.getElementById('editTipo').value = tipo;
    document.getElementById('editValor').value = valor;
    document.getElementById('editMotivo').value = motivo;
    document.getElementById('editForma').value = forma;
    document.getElementById('editData').value = data;
    document.getElementById('editHora').value = hora;
    document.getElementById('editObs').value = obs;

    const containerEmergencial = document.getElementById('editContainerEmergencial');
    const checkboxEmergencial = document.getElementById('editEmergencial');
    
    if(tipo === 'saida') {
        containerEmergencial.classList.remove('d-none');
        checkboxEmergencial.checked = (emergencial === '1');
    } else {
        containerEmergencial.classList.add('d-none');
        checkboxEmergencial.checked = false;
    }

    const optionsCategoria = document.querySelectorAll('#editCategoria option');
    optionsCategoria.forEach(opt => {
        if(opt.getAttribute('data-tipo') === tipo) {
            opt.style.display = 'block';
        } else {
            opt.style.display = 'none';
        }
    });
    document.getElementById('editCategoria').value = categoriaId;
}
</script>
</body>
</html>