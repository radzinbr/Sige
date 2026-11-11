<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "presencas";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

$dtId = filter_input(INPUT_GET, 'dt_id', FILTER_VALIDATE_INT) ?: null;

$listaDisciplinasTurmas = [];
$turmaInfo = null;
$alunosResumo = [];
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // 1. Carregar lista de opções para o filtro (Apenas turmas e disciplinas ativas)
    $stmtDt = $pdo->query("
        SELECT 
            dt.id, 
            t.nome AS turma_nome, 
            t.ano_letivo, 
            d.nome AS disciplina_nome
        FROM disciplinas_turmas dt
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        WHERE t.status = 'ativa' AND t.excluido_em IS NULL
          AND d.status = 'ativa'
        ORDER BY t.ano_letivo DESC, t.nome ASC, d.nome ASC
    ");
    $listaDisciplinasTurmas = $stmtDt->fetchAll();

    // 2. Se uma Turma/Disciplina foi selecionada, gerar o relatório
    if ($dtId) {
        
        // Obter informações básicas da associação
        $stmtInfo = $pdo->prepare("
            SELECT 
                dt.id, t.id AS turma_id, t.ano_letivo, t.nome AS turma_nome, 
                d.nome AS disciplina_nome,
                (SELECT COUNT(*) FROM chamadas c WHERE c.disciplina_turma_id = dt.id) AS total_aulas_dadas
            FROM disciplinas_turmas dt
            INNER JOIN turmas t ON t.id = dt.turma_id
            INNER JOIN disciplinas d ON d.id = dt.disciplina_id
            WHERE dt.id = :dt_id
        ");
        $stmtInfo->execute(['dt_id' => $dtId]);
        $turmaInfo = $stmtInfo->fetch();

        if (!$turmaInfo) {
            $erros[] = "A associação de turma e disciplina selecionada não foi encontrada.";
        } else {
            // Obter o resumo de presenças por aluno
            // Traz alunos ativos OU alunos inativos que possuem algum registro de presença nessa disciplina
            // Obter o resumo de presenças por aluno
            $sqlResumo = "
                SELECT 
                    a.nome_completo, 
                    a.matricula,
                    m.status AS matricula_status,
                    SUM(CASE WHEN p.status = 'presente' THEN 1 ELSE 0 END) AS total_presente,
                    SUM(CASE WHEN p.status = 'falta' THEN 1 ELSE 0 END) AS total_falta,
                    SUM(CASE WHEN p.status = 'atraso' THEN 1 ELSE 0 END) AS total_atraso,
                    SUM(CASE WHEN p.status = 'justificada' THEN 1 ELSE 0 END) AS total_justificada,
                    COUNT(p.id) AS total_registros
                FROM matriculas m
                INNER JOIN alunos a ON a.id = m.aluno_id
                LEFT JOIN chamadas c ON c.disciplina_turma_id = :dt_id_chamada
                LEFT JOIN presencas p ON p.chamada_id = c.id AND p.aluno_id = a.id
                WHERE m.turma_id = :turma_id
                  AND m.ano_letivo = :ano_letivo
                  AND (m.status = 'ativa' OR p.id IS NOT NULL)
                GROUP BY m.id, a.id
                ORDER BY a.nome_completo ASC
            ";
            
            $stmtResumo = $pdo->prepare($sqlResumo);
            $stmtResumo->execute([
                'dt_id_chamada' => $dtId,
                'turma_id' => $turmaInfo['turma_id'],
                'ano_letivo' => $turmaInfo['ano_letivo']
            ]);
            
            $alunosResumo = $stmtResumo->fetchAll();
        }
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados consolidados do banco de dados.';
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Mapa de Frequência</h1>
            <p class="text-secondary mb-0">
                Visualize o consolidado de presenças e faltas por turma e disciplina.
            </p>
        </div>
    </div>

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
            <h2 class="h5 mb-0">Filtro de Turma e Disciplina</h2>
        </div>
        <div class="p-4">
            <form method="GET" action="<?= BASE_URL ?>/presencas/index.php">
                <div class="row g-3 align-items-end">
                    <div class="col-md-9">
                        <label for="dt_id" class="form-label">Selecione a Turma/Disciplina</label>
                        <select class="form-select" id="dt_id" name="dt_id" required>
                            <option value="">Selecione...</option>
                            <?php foreach ($listaDisciplinasTurmas as $dt): ?>
                                <option value="<?= (int) $dt['id'] ?>" <?= $dtId == $dt['id'] ? 'selected' : '' ?>>
                                    <?= e($dt['turma_nome']) ?> (<?= e($dt['ano_letivo']) ?>) — <?= e($dt['disciplina_nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1">
                            <i class="bi bi-file-earmark-bar-graph me-1"></i> Gerar Mapa
                        </button>
                        <a href="<?= BASE_URL ?>/presencas/index.php" class="btn btn-outline-secondary" title="Limpar">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php if ($dtId && empty($erros)): ?>
        <div class="dashboard-panel border-primary border-opacity-25">
            <div class="dashboard-panel-header bg-primary bg-opacity-10 d-flex justify-content-between align-items-center">
                <h2 class="h5 mb-0 text-primary">
                    Relatório Consolidado: <?= e($turmaInfo['turma_nome']) ?> — <?= e($turmaInfo['disciplina_nome']) ?>
                </h2>
                <span class="badge text-bg-primary">
                    <?= (int)$turmaInfo['total_aulas_dadas'] ?> aulas registradas
                </span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle text-center mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-start">Aluno</th>
                            <th>Aulas (Aluno)</th>
                            <th class="text-success">Presenças</th>
                            <th class="text-danger">Faltas</th>
                            <th class="text-warning">Atrasos</th>
                            <th class="text-info">Justificadas</th>
                            <th>Frequência %</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($alunosResumo)): ?>
                            <tr>
                                <td colspan="7" class="py-5 text-secondary">
                                    Nenhum aluno encontrado para os critérios selecionados.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($alunosResumo as $aluno): ?>
                                <?php 
                                    $alunoInativo = $aluno['matricula_status'] !== 'ativa';
                                    $totalRegistros = (int)$aluno['total_registros'];
                                    
                                    // Cálculo de Frequência
                                    // Atrasos geralmente contam como presença parcial (ou total, dependendo da regra da escola). 
                                    // Justificadas geralmente não contam como falta reprovatória, mas reduz o % bruto se não tratada.
                                    // Para este cálculo base: (Presentes + Atrasos) / Total de Registros
                                    $frequencia = 0;
                                    if ($totalRegistros > 0) {
                                        $presencasComputadas = (int)$aluno['total_presente'] + (int)$aluno['total_atraso'];
                                        $frequencia = ($presencasComputadas / $totalRegistros) * 100;
                                    }
                                    
                                    // Define cor do badge de frequência (Abaixo de 75% é alerta vermelho)
                                    $corBadgeFreq = 'secondary';
                                    if ($totalRegistros > 0) {
                                        if ($frequencia >= 75) {
                                            $corBadgeFreq = 'success';
                                        } elseif ($frequencia >= 60) {
                                            $corBadgeFreq = 'warning';
                                        } else {
                                            $corBadgeFreq = 'danger';
                                        }
                                    }
                                ?>
                                <tr <?= $alunoInativo ? 'class="table-warning"' : '' ?>>
                                    <td class="text-start">
                                        <div class="fw-semibold">
                                            <?= e($aluno['nome_completo']) ?>
                                            <?php if ($alunoInativo): ?>
                                                <span class="badge text-bg-warning ms-1">Inativo</span>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-secondary">Mat.: <?= e($aluno['matricula']) ?></small>
                                    </td>
                                    <td><?= $totalRegistros ?></td>
                                    <td class="fw-semibold text-success"><?= (int)$aluno['total_presente'] ?></td>
                                    <td class="fw-semibold text-danger"><?= (int)$aluno['total_falta'] ?></td>
                                    <td class="text-warning"><?= (int)$aluno['total_atraso'] ?></td>
                                    <td class="text-info"><?= (int)$aluno['total_justificada'] ?></td>
                                    <td>
                                        <?php if ($totalRegistros > 0): ?>
                                            <span class="badge text-bg-<?= $corBadgeFreq ?> fs-6">
                                                <?= number_format($frequencia, 1, ',', '.') ?>%
                                            </span>
                                        <?php else: ?>
                                            <span class="text-secondary">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($alunosResumo)): ?>
                <div class="p-3 bg-light border-top text-secondary small">
                    <strong>Nota sobre o cálculo de Frequência %:</strong> 
                    Faltas diminuem a porcentagem. Atrasos são computados como presença. Faltas justificadas constam no registro mas reduzem o % de presença efetiva em sala. O total de "Aulas (Aluno)" pode ser menor que o total da turma se o aluno entrou no meio do ano.
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>