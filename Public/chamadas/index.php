<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "chamadas";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

$busca = trim($_GET['busca'] ?? '');
$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');

$chamadas = [];
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Consulta unida com todos os campos necessários para a listagem e filtros
    $sql = "
        SELECT 
            c.id,
            c.data_aula,
            c.conteudo,
            dt.id AS dt_id,
            t.nome AS turma_nome,
            t.ano_letivo,
            d.nome AS disciplina_nome
        FROM chamadas c
        INNER JOIN disciplinas_turmas dt ON dt.id = c.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        WHERE 1 = 1
    ";

    $params = [];

    // Filtro por termo (turma ou disciplina ou conteúdo)
    if ($busca !== '') {
        $sql .= " AND (
            t.nome LIKE :busca_1 OR 
            d.nome LIKE :busca_2 OR 
            c.conteudo LIKE :busca_3
        )";
        $termoBusca = '%' . $busca . '%';
        $params['busca_1'] = $termoBusca;
        $params['busca_2'] = $termoBusca;
        $params['busca_3'] = $termoBusca;
    }

    // Filtro de data inicial
    if ($dataInicio !== '') {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicio)) {
            $sql .= " AND c.data_aula >= :data_inicio";
            $params['data_inicio'] = $dataInicio;
        } else {
            $erros[] = "Data inicial inválida.";
        }
    }

    // Filtro de data final''
    if ($dataFim !== '') {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFim)) {
            $sql .= " AND c.data_aula <= :data_fim";
            $params['data_fim'] = $dataFim;
        } else {
            $erros[] = "Data final inválida.";
        }
    }

    if (empty($erros)) {
        $sql .= " ORDER BY c.data_aula DESC, t.nome ASC, d.nome ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $chamadas = $stmt->fetchAll();
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar a lista de chamadas. ERRO DO BANCO: ' . $e->getMessage();
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Chamadas (Diário de Classe)</h1>
            <p class="text-secondary mb-0">
                Acompanhe as aulas registradas e a frequência dos alunos.
            </p>
        </div>

        <a href="<?= BASE_URL ?>/chamadas/cadastrar.php" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>
            Nova chamada
        </a>
    </div>

    <?php if (isset($_GET['sucesso'])): ?>
        <?php
        $mensagens = [
            'cadastrada' => 'Chamada registrada com sucesso.',
            'atualizada' => 'Chamada atualizada com sucesso.',
            'excluida' => 'Chamada excluída com sucesso.'
        ];
        $mensagem = $mensagens[$_GET['sucesso']] ?? null;
        ?>
        <?php if ($mensagem): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= e($mensagem) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (!empty($erros)): ?>
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                <?php foreach ($erros as $erro): ?>
                    <li><?= e($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="dashboard-panel mb-4">
        <div class="dashboard-panel-header">
            <h2 class="h5 mb-0">Filtrar histórico</h2>
        </div>
        <div class="p-4">
            <form method="GET" action="<?= BASE_URL ?>/chamadas/index.php">
                <div class="row g-3 align-items-end">
                    
                    <div class="col-md-5">
                        <label for="busca" class="form-label">Turma, Disciplina ou Conteúdo</label>
                        <input type="text" class="form-control" id="busca" name="busca" 
                               value="<?= e($busca) ?>" placeholder="Ex: 1A, Matemática...">
                    </div>

                    <div class="col-md-3">
                        <label for="data_inicio" class="form-label">Data inicial</label>
                        <input type="date" class="form-control" id="data_inicio" name="data_inicio" 
                               value="<?= e($dataInicio) ?>">
                    </div>

                    <div class="col-md-2">
                        <label for="data_fim" class="form-label">Data final</label>
                        <input type="date" class="form-control" id="data_fim" name="data_fim" 
                               value="<?= e($dataFim) ?>">
                    </div>

                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1">
                            <i class="bi bi-search"></i> Filtrar
                        </button>
                        <a href="<?= BASE_URL ?>/chamadas/index.php" class="btn btn-outline-secondary" title="Limpar">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="dashboard-panel">
        <div class="dashboard-panel-header d-flex justify-content-between align-items-center">
            <h2 class="h5 mb-0">Aulas registradas</h2>
            <span class="badge text-bg-secondary">
                <?= count($chamadas) ?> <?= count($chamadas) === 1 ? 'aula' : 'aulas' ?>
            </span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Turma / Ano</th>
                        <th>Disciplina</th>
                        <th>Conteúdo</th>
                        <th class="text-end">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($chamadas)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5">
                                <div class="empty-state">
                                    <i class="bi bi-calendar2-x fs-1 text-secondary"></i>
                                    <p class="mt-3 mb-1 fw-semibold">Nenhuma chamada encontrada</p>
                                    <p class="text-secondary mb-0">Registre uma nova aula para começar.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($chamadas as $chamada): ?>
                            <tr>
                                <td class="fw-semibold">
                                    <?= date('d/m/Y', strtotime($chamada['data_aula'])) ?>
                                </td>
                                <td>
                                    <?= e($chamada['turma_nome']) ?> <br>
                                    <small class="text-secondary"><?= e($chamada['ano_letivo']) ?></small>
                                </td>
                                <td><?= e($chamada['disciplina_nome']) ?></td>
                                <td>
                                    <?php 
                                        $conteudo = $chamada['conteudo'];
                                        echo e(mb_strimwidth((string)$conteudo, 0, 40, "..."));
                                    ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="<?= BASE_URL ?>/chamadas/editar.php?id=<?= (int) $chamada['id'] ?>" 
                                           class="btn btn-sm btn-outline-primary" title="Editar chamada/presenças">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <a href="<?= BASE_URL ?>/chamadas/excluir.php?id=<?= (int) $chamada['id'] ?>" 
                                           class="btn btn-sm btn-outline-danger" title="Excluir chamada">
                                            <i class="bi bi-trash"></i>
                                        </a>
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

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>