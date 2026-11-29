<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';



$currentPage = 'presencas';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$dtId = filter_input(INPUT_GET, 'dt_id', FILTER_VALIDATE_INT) ?: null;
if ($dtId !== null && $dtId <= 0) {
    $dtId = null;
}

$listaDisciplinasTurmas = [];
$turmaInfo = null;
$alunosResumo = [];
$erros = [];
$pdo = null;

$perfilUsuario = $_SESSION['usuario_perfil'] ?? $_SESSION['perfil'] ?? '';
$professorId = $_SESSION['professor_id'] ?? null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // 1. Carregar lista de opções para o filtro (Apenas turmas e disciplinas ativas)
    $sqlDt = "
        SELECT
            dt.id,
            t.nome AS turma_nome,
            t.ano_letivo,
            d.nome AS disciplina_nome
        FROM disciplinas_turmas dt
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        WHERE t.status = 'ativa' AND t.excluido_em IS NULL
          AND d.status = 'ativa' AND d.excluido_em IS NULL
    ";
    $paramsDt = [];

    if ($perfilUsuario === 'professor' && !empty($professorId)) {
        $sqlDt .= " AND dt.professor_id = :professor_id";
        $paramsDt['professor_id'] = (int) $professorId;
    }

    $sqlDt .= " ORDER BY t.ano_letivo DESC, t.nome ASC, d.nome ASC";

    $stmtDt = $pdo->prepare($sqlDt);
    $stmtDt->execute($paramsDt);
    $listaDisciplinasTurmas = $stmtDt->fetchAll();

    // 2. Se uma Turma/Disciplina foi selecionada, gerar o relatório
    if ($dtId !== null) {
        $stmtInfo = $pdo->prepare("
            SELECT
                dt.id,
                dt.professor_id,
                t.id AS turma_id,
                t.ano_letivo,
                t.nome AS turma_nome,
                d.nome AS disciplina_nome,
                (SELECT COUNT(*) FROM chamadas c WHERE c.disciplina_turma_id = dt.id) AS total_aulas_dadas
            FROM disciplinas_turmas dt
            INNER JOIN turmas t ON t.id = dt.turma_id AND t.excluido_em IS NULL
            INNER JOIN disciplinas d ON d.id = dt.disciplina_id AND d.excluido_em IS NULL
            WHERE dt.id = :dt_id
            LIMIT 1
        ");
        $stmtInfo->execute(['dt_id' => $dtId]);
        $turmaInfo = $stmtInfo->fetch();

        if (!$turmaInfo) {
            $erros[] = 'A associação de turma e disciplina selecionada não foi encontrada.';
        } elseif ($perfilUsuario === 'professor' && !empty($professorId) && (int) $turmaInfo['professor_id'] !== (int) $professorId) {
            $erros[] = 'Você não possui permissão para visualizar o mapa desta turma/disciplina.';
            $turmaInfo = null;
        } else {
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
                INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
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
                'turma_id'      => $turmaInfo['turma_id'],
                'ano_letivo'    => $turmaInfo['ano_letivo']
            ]);

            $alunosResumo = $stmtResumo->fetchAll();
        }
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados consolidados do banco de dados.';
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<style>
.mapa-cards-984 {
    display: block;
}

.mapa-tabela-984 {
    display: none;
}

@media (min-width: 984px) {
    .mapa-cards-984 {
        display: none;
    }

    .mapa-tabela-984 {
        display: block;
    }
}
</style>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Mapa de Frequência</h1>
                <p class="text-muted small mb-0">
                    Visualize o consolidado de presenças e faltas por turma e disciplina.
                </p>
            </div>
        </div>

        <!-- MENSAGENS DE ERRO -->
        <?php if (!empty($erros)): ?>
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0 ps-3">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- FILTRO DE TURMA E DISCIPLINA -->
        <div class="dashboard-panel mb-3 mb-md-4">
            <div class="dashboard-panel-header">
                <h2 class="h5 mb-0">Filtro de Turma e Disciplina</h2>
            </div>
            <div class="p-3 p-md-4">
                <form method="GET" action="<?= BASE_URL ?>/presencas/index.php">
                    <div class="row g-2 g-md-3 align-items-end">
                        <div class="col-12 col-md-9">
                            <label for="dt_id" class="form-label">Selecione a Turma/Disciplina</label>
                            <select class="form-select" id="dt_id" name="dt_id" required>
                                <option value="">Selecione...</option>
                                <?php foreach ($listaDisciplinasTurmas as $dt): ?>
                                    <option value="<?= (int) $dt['id'] ?>" <?= (int) $dtId === (int) $dt['id'] ? 'selected' : '' ?>>
                                        <?= e($dt['turma_nome']) ?> (<?= e($dt['ano_letivo']) ?>) — <?= e($dt['disciplina_nome']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-md-3 d-flex gap-2">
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

        <!-- RELATÓRIO CONSOLIDADO -->
        <?php if ($dtId !== null && $turmaInfo !== null && empty($erros)): ?>
            <div class="dashboard-panel border-primary border-opacity-25">
                <div class="dashboard-panel-header bg-primary bg-opacity-10 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h2 class="h5 mb-0 text-primary">
                        Relatório Consolidado: <?= e($turmaInfo['turma_nome']) ?> — <?= e($turmaInfo['disciplina_nome']) ?>
                    </h2>
                    <span class="badge text-bg-primary flex-shrink-0">
                        <?= (int) $turmaInfo['total_aulas_dadas'] ?> <?= (int) $turmaInfo['total_aulas_dadas'] === 1 ? 'aula registrada' : 'aulas registradas' ?>
                    </span>
                </div>

                <?php if (empty($alunosResumo)): ?>
                    <div class="empty-state text-center py-5 px-3">
                        <i class="bi bi-clipboard-x fs-1 text-secondary"></i>
                        <h6 class="mt-3">Nenhum aluno encontrado</h6>
                        <p class="text-muted mb-0">
                            Não há alunos com matrícula ativa ou registros de presença para os critérios selecionados.
                        </p>
                    </div>
                <?php else: ?>

                    <!-- ABAIXO DE 984PX: Cartões consolidados por aluno -->
                    <div class="mapa-cards-984">
                        <?php foreach ($alunosResumo as $aluno): ?>
                            <?php
                            $alunoInativo = $aluno['matricula_status'] !== 'ativa';
                            $totalRegistros = (int) $aluno['total_registros'];
                            $totalPresente = (int) $aluno['total_presente'];
                            $totalFalta = (int) $aluno['total_falta'];
                            $totalAtraso = (int) $aluno['total_atraso'];
                            $totalJustificada = (int) $aluno['total_justificada'];

                            $frequencia = 0;
                            if ($totalRegistros > 0) {
                                $presencasComputadas = $totalPresente + $totalAtraso;
                                $frequencia = ($presencasComputadas / $totalRegistros) * 100;
                            }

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
                            <div class="p-3 border-bottom <?= $alunoInativo ? 'bg-warning-subtle bg-opacity-25' : '' ?>">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                                    <div class="overflow-hidden">
                                        <div class="fw-semibold text-dark text-truncate">
                                            <?= e($aluno['nome_completo']) ?>
                                            <?php if ($alunoInativo): ?>
                                                <span class="badge text-bg-warning ms-1">Inativo</span>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-secondary d-block">Mat.: <?= e($aluno['matricula']) ?></small>
                                    </div>

                                    <?php if ($totalRegistros > 0): ?>
                                        <span class="badge text-bg-<?= $corBadgeFreq ?> fs-6 flex-shrink-0 font-monospace">
                                            <?= number_format($frequencia, 1, ',', '.') ?>%
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-secondary border flex-shrink-0">—</span>
                                    <?php endif; ?>
                                </div>

                                <div class="row g-2 text-center small">
                                    <div class="col-4 col-sm-2">
                                        <div class="border rounded-2 p-2 bg-light">
                                            <div class="text-muted" style="font-size: 0.72rem;">Aulas</div>
                                            <div class="fw-semibold text-dark"><?= $totalRegistros ?></div>
                                        </div>
                                    </div>
                                    <div class="col-4 col-sm-2">
                                        <div class="border rounded-2 p-2 bg-light">
                                            <div class="text-muted" style="font-size: 0.72rem;">Presenças</div>
                                            <div class="fw-semibold text-success"><?= $totalPresente ?></div>
                                        </div>
                                    </div>
                                    <div class="col-4 col-sm-2">
                                        <div class="border rounded-2 p-2 bg-light">
                                            <div class="text-muted" style="font-size: 0.72rem;">Faltas</div>
                                            <div class="fw-semibold text-danger"><?= $totalFalta ?></div>
                                        </div>
                                    </div>
                                    <div class="col-6 col-sm-3">
                                        <div class="border rounded-2 p-2 bg-light">
                                            <div class="text-muted" style="font-size: 0.72rem;">Atrasos</div>
                                            <div class="fw-semibold text-warning"><?= $totalAtraso ?></div>
                                        </div>
                                    </div>
                                    <div class="col-6 col-sm-3">
                                        <div class="border rounded-2 p-2 bg-light">
                                            <div class="text-muted" style="font-size: 0.72rem;">Justificadas</div>
                                            <div class="fw-semibold text-info"><?= $totalJustificada ?></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- A PARTIR DE 984PX: Tabela consolidada completa -->
                    <div class="table-responsive mapa-tabela-984">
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
                                <?php foreach ($alunosResumo as $aluno): ?>
                                    <?php
                                    $alunoInativo = $aluno['matricula_status'] !== 'ativa';
                                    $totalRegistros = (int) $aluno['total_registros'];
                                    $totalPresente = (int) $aluno['total_presente'];
                                    $totalFalta = (int) $aluno['total_falta'];
                                    $totalAtraso = (int) $aluno['total_atraso'];
                                    $totalJustificada = (int) $aluno['total_justificada'];

                                    $frequencia = 0;
                                    if ($totalRegistros > 0) {
                                        $presencasComputadas = $totalPresente + $totalAtraso;
                                        $frequencia = ($presencasComputadas / $totalRegistros) * 100;
                                    }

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
                                        <td class="fw-semibold text-success"><?= $totalPresente ?></td>
                                        <td class="fw-semibold text-danger"><?= $totalFalta ?></td>
                                        <td class="text-warning"><?= $totalAtraso ?></td>
                                        <td class="text-info"><?= $totalJustificada ?></td>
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
                            </tbody>
                        </table>
                    </div>

                    <div class="p-3 bg-light border-top text-secondary small">
                        <strong>Nota sobre o cálculo de Frequência %:</strong>
                        Faltas diminuem a porcentagem. Atrasos são computados como presença. Faltas justificadas constam no registro mas reduzem o % de presença efetiva em sala. O total de "Aulas (Aluno)" pode ser menor que o total da turma se o aluno entrou no meio do ano.
                    </div>

                <?php endif; ?>
            </div>
        <?php endif; ?>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>