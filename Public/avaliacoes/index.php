<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "avaliacoes";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

$busca = trim($_GET['busca'] ?? '');
$tipo = trim($_GET['tipo'] ?? '');
$anoLetivo = trim($_GET['ano_letivo'] ?? '');

$avaliacoes = [];
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Query principal cruzando avaliações, turmas, disciplinas
    // e usando subqueries para mostrar o progresso de notas lançadas
    $sql = "
        SELECT 
            a.id, 
            a.titulo, 
            a.tipo, 
            a.data_avaliacao, 
            a.valor_maximo,
            t.nome AS turma_nome, 
            t.ano_letivo,
            d.nome AS disciplina_nome,
            
            -- Conta quantas notas já foram lançadas para esta avaliação
            (SELECT COUNT(*) FROM notas n WHERE n.avaliacao_id = a.id) AS notas_lancadas,
            
            -- Conta quantos alunos estão ativos nesta turma no momento
            (SELECT COUNT(*) 
             FROM matriculas m 
             WHERE m.turma_id = t.id AND m.ano_letivo = t.ano_letivo AND m.status = 'ativa'
            ) AS total_alunos
            
        FROM avaliacoes a
        INNER JOIN disciplinas_turmas dt ON dt.id = a.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        WHERE 1 = 1
    ";

    $params = [];

    if ($busca !== '') {
        $sql .= " AND (a.titulo LIKE :busca OR t.nome LIKE :busca OR d.nome LIKE :busca)";
        $params['busca'] = '%' . $busca . '%';
    }

    if ($tipo !== '') {
        $sql .= " AND a.tipo = :tipo";
        $params['tipo'] = $tipo;
    }

    if ($anoLetivo !== '') {
        $sql .= " AND t.ano_letivo = :ano";
        $params['ano'] = $anoLetivo;
    }

    if (empty($erros)) {
        $sql .= " ORDER BY a.data_avaliacao DESC, t.ano_letivo DESC, t.nome ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $avaliacoes = $stmt->fetchAll();
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar as avaliações.';
}

function nomeTipoAvaliacao(string $tipo): string
{
    return match ($tipo) {
        'prova' => 'Prova',
        'trabalho' => 'Trabalho',
        'atividade' => 'Atividade',
        'participacao' => 'Participação',
        'outro' => 'Outro',
        default => ucfirst($tipo)
    };
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Avaliações e Notas</h1>
            <p class="text-secondary mb-0">
                Gerencie provas, trabalhos e o lançamento de notas dos alunos.
            </p>
        </div>

        <a href="<?= BASE_URL ?>/avaliacoes/cadastrar.php" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>
            Nova avaliação
        </a>
    </div>

    <?php if (isset($_GET['sucesso'])): ?>
        <?php
        $mensagens = [
            'cadastrada' => 'Avaliação criada com sucesso.',
            'atualizada' => 'Avaliação atualizada com sucesso.',
            'excluida' => 'Avaliação excluída com sucesso.',
            'notas_salvas' => 'Notas lançadas com sucesso!'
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
            <h2 class="h5 mb-0">Pesquisar Avaliações</h2>
        </div>
        <div class="p-4">
            <form method="GET" action="<?= BASE_URL ?>/avaliacoes/index.php">
                <div class="row g-3 align-items-end">
                    
                    <div class="col-md-5">
                        <label for="busca" class="form-label">Título, Turma ou Disciplina</label>
                        <input type="text" class="form-control" id="busca" name="busca" 
                               value="<?= e($busca) ?>" placeholder="Ex: Prova Bimestral, 1A, História...">
                    </div>

                    <div class="col-md-3">
                        <label for="tipo" class="form-label">Tipo</label>
                        <select class="form-select" id="tipo" name="tipo">
                            <option value="">Todos os tipos</option>
                            <option value="prova" <?= $tipo === 'prova' ? 'selected' : '' ?>>Prova</option>
                            <option value="trabalho" <?= $tipo === 'trabalho' ? 'selected' : '' ?>>Trabalho</option>
                            <option value="atividade" <?= $tipo === 'atividade' ? 'selected' : '' ?>>Atividade</option>
                            <option value="participacao" <?= $tipo === 'participacao' ? 'selected' : '' ?>>Participação</option>
                            <option value="outro" <?= $tipo === 'outro' ? 'selected' : '' ?>>Outro</option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label for="ano_letivo" class="form-label">Ano Letivo</label>
                        <input type="number" class="form-control" id="ano_letivo" name="ano_letivo" 
                               value="<?= e($anoLetivo) ?>" placeholder="Ex: <?= date('Y') ?>">
                    </div>

                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1">
                            <i class="bi bi-search"></i> Buscar
                        </button>
                        <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary" title="Limpar filtros">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="dashboard-panel">
        <div class="dashboard-panel-header d-flex justify-content-between align-items-center">
            <h2 class="h5 mb-0">Avaliações cadastradas</h2>
            <span class="badge text-bg-secondary">
                <?= count($avaliacoes) ?> <?= count($avaliacoes) === 1 ? 'registro' : 'registros' ?>
            </span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Data</th>
                        <th>Turma / Disciplina</th>
                        <th>Avaliação</th>
                        <th>Valor Máximo</th>
                        <th>Status / Lançamentos</th>
                        <th class="text-end">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($avaliacoes)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-secondary">
                                <i class="bi bi-journal-text fs-1"></i>
                                <p class="mt-2 mb-0">Nenhuma avaliação encontrada.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($avaliacoes as $avaliacao): ?>
                            <?php 
                                $lancadas = (int)$avaliacao['notas_lancadas'];
                                $total = (int)$avaliacao['total_alunos'];
                                
                                // Determina se todas as notas foram lançadas
                                $statusCor = 'warning'; // Pendente
                                $statusTexto = "Pendentes ($lancadas/$total)";
                                
                                if ($total > 0 && $lancadas >= $total) {
                                    $statusCor = 'success';
                                    $statusTexto = "Concluído ($lancadas/$total)";
                                } elseif ($lancadas === 0) {
                                    $statusCor = 'danger';
                                    $statusTexto = "Sem notas (0/$total)";
                                }
                            ?>
                            <tr>
                                <td class="fw-semibold">
                                    <?= !empty($avaliacao['data_avaliacao']) ? date('d/m/Y', strtotime($avaliacao['data_avaliacao'])) : 'Não definida' ?>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($avaliacao['turma_nome']) ?> <small class="text-secondary">(<?= e($avaliacao['ano_letivo']) ?>)</small></div>
                                    <small class="text-secondary"><?= e($avaliacao['disciplina_nome']) ?></small>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($avaliacao['titulo']) ?></div>
                                    <small class="text-secondary"><?= e(nomeTipoAvaliacao($avaliacao['tipo'])) ?></small>
                                </td>
                                <td>
                                    <strong><?= number_format($avaliacao['valor_maximo'], 1, ',', '') ?> pts</strong>
                                </td>
                                <td>
                                    <span class="badge text-bg-<?= $statusCor ?>">
                                        <?= $statusTexto ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <!-- Botão principal: Lançar Notas -->
                                        <a href="<?= BASE_URL ?>/avaliacoes/notas.php?id=<?= (int) $avaliacao['id'] ?>" 
                                           class="btn btn-sm btn-success" title="Lançar Notas">
                                            <i class="bi bi-list-check me-1"></i> Notas
                                        </a>
                                        
                                        <!-- Botão secundário: Editar os dados da prova -->
                                        <a href="<?= BASE_URL ?>/avaliacoes/editar.php?id=<?= (int) $avaliacao['id'] ?>" 
                                           class="btn btn-sm btn-outline-primary" title="Editar Avaliação">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        
                                        <!-- Botão de exclusão -->
                                        <a href="<?= BASE_URL ?>/avaliacoes/excluir.php?id=<?= (int) $avaliacao['id'] ?>" 
                                           class="btn btn-sm btn-outline-danger" title="Excluir Avaliação">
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