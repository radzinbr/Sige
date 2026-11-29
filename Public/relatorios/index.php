<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';



$currentPage = 'relatorios';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function nomeTurnoRelatorio(string $turno): string
{
    return match ($turno) {
        'manha'    => 'Manhã',
        'tarde'    => 'Tarde',
        'noite'    => 'Noite',
        'integral' => 'Integral',
        default    => $turno
    };
}

$turmaId = filter_input(INPUT_GET, 'turma_id', FILTER_VALIDATE_INT) ?: null;
$matriculaId = filter_input(INPUT_GET, 'matricula_id', FILTER_VALIDATE_INT) ?: null;

if ($turmaId !== null && $turmaId <= 0) {
    $turmaId = null;
}
if ($matriculaId !== null && $matriculaId <= 0) {
    $matriculaId = null;
}

$listaTurmas = [];
$listaAlunos = [];
$boletim = [];
$infoAluno = null;
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // 1. Carregar turmas não arquivadas que possuem matrículas
    $stmtTurmas = $pdo->query("
        SELECT DISTINCT t.id, t.nome, t.ano_letivo
        FROM turmas t
        INNER JOIN matriculas m ON m.turma_id = t.id
        INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
        WHERE t.excluido_em IS NULL
        ORDER BY t.ano_letivo DESC, t.nome ASC
    ");
    $listaTurmas = $stmtTurmas->fetchAll();

    // 2. Se uma turma foi selecionada, carrega os alunos dela
    if ($turmaId !== null) {
        $stmtAlunos = $pdo->prepare("
            SELECT m.id AS matricula_id, a.id AS aluno_id, a.nome_completo, a.matricula, m.status
            FROM matriculas m
            INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
            WHERE m.turma_id = :turma_id
            ORDER BY a.nome_completo ASC
        ");
        $stmtAlunos->execute(['turma_id' => $turmaId]);
        $listaAlunos = $stmtAlunos->fetchAll();
    }

    // 3. Se um aluno (matrícula) foi selecionado, gera o boletim
    if ($turmaId !== null && $matriculaId !== null) {
        $stmtInfo = $pdo->prepare("
            SELECT
                a.id AS aluno_id,
                a.nome_completo,
                a.matricula AS codigo_aluno,
                t.nome AS turma_nome,
                t.ano_letivo,
                t.turno,
                m.status AS situacao_matricula
            FROM matriculas m
            INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
            INNER JOIN turmas t ON t.id = m.turma_id AND t.excluido_em IS NULL
            WHERE m.id = :matricula_id AND m.turma_id = :turma_id
            LIMIT 1
        ");
        $stmtInfo->execute([
            'matricula_id' => $matriculaId,
            'turma_id'     => $turmaId
        ]);
        $infoAluno = $stmtInfo->fetch();

        if (!$infoAluno) {
            $erros[] = 'A matrícula selecionada não foi encontrada nesta turma.';
        } else {
            $alunoId = (int) $infoAluno['aluno_id'];

            $sqlBoletim = "
                SELECT
                    d.nome AS disciplina_nome,

                    (SELECT COUNT(*)
                     FROM chamadas c
                     WHERE c.disciplina_turma_id = dt.id
                    ) AS total_aulas,

                    (SELECT COUNT(*)
                     FROM presencas p
                     INNER JOIN chamadas c ON c.id = p.chamada_id
                     WHERE c.disciplina_turma_id = dt.id
                       AND p.aluno_id = :aluno_id_1
                       AND p.status = 'falta'
                    ) AS total_faltas,

                    (SELECT SUM(av.valor_maximo)
                     FROM avaliacoes av
                     WHERE av.disciplina_turma_id = dt.id
                    ) AS pontos_distribuidos,

                    (SELECT SUM(n.valor)
                     FROM notas n
                     INNER JOIN avaliacoes av ON av.id = n.avaliacao_id
                     WHERE av.disciplina_turma_id = dt.id
                       AND n.aluno_id = :aluno_id_2
                    ) AS nota_obtida

                FROM disciplinas_turmas dt
                INNER JOIN disciplinas d ON d.id = dt.disciplina_id AND d.excluido_em IS NULL
                WHERE dt.turma_id = :turma_id
                ORDER BY d.nome ASC
            ";

            $stmtBoletim = $pdo->prepare($sqlBoletim);
            $stmtBoletim->execute([
                'aluno_id_1' => $alunoId,
                'aluno_id_2' => $alunoId,
                'turma_id'   => $turmaId
            ]);
            $boletim = $stmtBoletim->fetchAll();
        }
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados do boletim escolar.';
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<style>
.boletim-cards-984 {
    display: block;
}

.boletim-tabela-984 {
    display: none;
}

@media (min-width: 984px) {
    .boletim-cards-984 {
        display: none;
    }

    .boletim-tabela-984 {
        display: block;
    }
}

@media print {
    .sidebar,
    .navbar,
    .page-header,
    .d-print-none {
        display: none !important;
    }

    .content {
        margin-left: 0 !important;
        padding: 0 !important;
    }

    .dashboard-panel {
        border: none !important;
        box-shadow: none !important;
    }

    .boletim-cards-984 {
        display: none !important;
    }

    .boletim-tabela-984 {
        display: block !important;
    }
}
</style>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4 d-print-none">
            <div>
                <h1 class="h3 fw-bold mb-1">Boletim Escolar</h1>
                <p class="text-muted small mb-0">
                    Consulte o desempenho individual, notas e faltas dos alunos.
                </p>
            </div>
        </div>

        <!-- MENSAGENS DE ERRO -->
        <?php if (!empty($erros)): ?>
            <div class="alert alert-danger d-print-none" role="alert">
                <ul class="mb-0 ps-3">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- FILTROS -->
        <div class="dashboard-panel mb-3 mb-md-4 d-print-none">
            <div class="dashboard-panel-header">
                <h2 class="h5 mb-0">Selecionar Aluno</h2>
            </div>
            <div class="p-3 p-md-4">
                <form method="GET" action="<?= BASE_URL ?>/relatorios/index.php" id="formBoletim">
                    <div class="row g-2 g-md-3 align-items-end">

                        <div class="col-12 col-md-5">
                            <label for="turma_id" class="form-label">Turma</label>
                            <select
                                class="form-select"
                                id="turma_id"
                                name="turma_id"
                                onchange="document.getElementById('formBoletim').submit()"
                                required
                            >
                                <option value="">Selecione uma turma...</option>
                                <?php foreach ($listaTurmas as $t): ?>
                                    <option value="<?= (int) $t['id'] ?>" <?= (int) $turmaId === (int) $t['id'] ? 'selected' : '' ?>>
                                        <?= e($t['nome']) ?> (<?= e($t['ano_letivo']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-md-5">
                            <label for="matricula_id" class="form-label">Aluno</label>
                            <select
                                class="form-select"
                                id="matricula_id"
                                name="matricula_id"
                                <?= empty($listaAlunos) ? 'disabled' : '' ?>
                                required
                            >
                                <option value="">Selecione o aluno...</option>
                                <?php foreach ($listaAlunos as $aluno): ?>
                                    <option value="<?= (int) $aluno['matricula_id'] ?>" <?= (int) $matriculaId === (int) $aluno['matricula_id'] ? 'selected' : '' ?>>
                                        <?= e($aluno['nome_completo']) ?> (Mat: <?= e($aluno['matricula']) ?>)
                                        <?= $aluno['status'] !== 'ativa' ? ' - ' . ucfirst(e($aluno['status'])) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-md-2 d-grid">
                            <button type="submit" class="btn btn-primary" <?= empty($listaAlunos) ? 'disabled' : '' ?>>
                                <i class="bi bi-search me-1"></i> Gerar
                            </button>
                        </div>

                    </div>
                </form>
            </div>
        </div>

        <!-- BOLETIM ESCOLAR -->
        <?php if ($infoAluno && empty($erros)): ?>
            <div class="dashboard-panel border-dark">

                <!-- Cabeçalho do Boletim -->
                <div class="p-3 p-md-4 border-bottom bg-light">
                    <div class="row g-3">
                        <div class="col-12 col-md-8">
                            <h2 class="h4 mb-2 mb-md-3 text-uppercase fw-bold">Boletim Escolar</h2>
                            <dl class="row g-1 mb-0 small">
                                <dt class="col-4 col-sm-3 text-secondary">Aluno:</dt>
                                <dd class="col-8 col-sm-9 fw-bold fs-6 mb-1"><?= e($infoAluno['nome_completo']) ?></dd>

                                <dt class="col-4 col-sm-3 text-secondary">Matrícula:</dt>
                                <dd class="col-8 col-sm-9 font-monospace mb-0"><?= e($infoAluno['codigo_aluno']) ?></dd>
                            </dl>
                        </div>
                        <div class="col-12 col-md-4">
                            <dl class="row g-1 mb-0 small">
                                <dt class="col-5 text-secondary">Ano Letivo:</dt>
                                <dd class="col-7 fw-semibold font-monospace mb-1"><?= e($infoAluno['ano_letivo']) ?></dd>

                                <dt class="col-5 text-secondary">Turma:</dt>
                                <dd class="col-7 fw-semibold mb-1">
                                    <?= e($infoAluno['turma_nome']) ?> (<?= e(nomeTurnoRelatorio($infoAluno['turno'])) ?>)
                                </dd>

                                <dt class="col-5 text-secondary">Situação:</dt>
                                <dd class="col-7 mb-0">
                                    <span class="badge text-bg-<?= $infoAluno['situacao_matricula'] === 'ativa' ? 'success' : 'secondary' ?>">
                                        <?= ucfirst(e($infoAluno['situacao_matricula'])) ?>
                                    </span>
                                </dd>
                            </dl>
                        </div>
                    </div>
                </div>

                <?php if (empty($boletim)): ?>
                    <div class="empty-state text-center py-5 px-3">
                        <i class="bi bi-journal-minus fs-1 text-secondary"></i>
                        <h6 class="mt-3">Nenhuma disciplina encontrada</h6>
                        <p class="text-muted mb-0">
                            Nenhuma disciplina vinculada a esta turma no momento.
                        </p>
                    </div>
                <?php else: ?>

                    <!-- ABAIXO DE 984PX: Cartões por disciplina -->
                    <div class="boletim-cards-984">
                        <?php foreach ($boletim as $linha): ?>
                            <?php
                            $aulas = (int) $linha['total_aulas'];
                            $faltas = (int) $linha['total_faltas'];
                            $frequencia = 100.0;

                            if ($aulas > 0) {
                                $frequencia = (($aulas - $faltas) / $aulas) * 100;
                            }

                            $pontos = (float) $linha['pontos_distribuidos'];
                            $nota = (float) $linha['nota_obtida'];
                            $aproveitamento = 0.0;

                            if ($pontos > 0) {
                                $aproveitamento = ($nota / $pontos) * 100;
                            }

                            $corFreq = $frequencia >= 75 ? 'success' : 'danger';
                            $corNota = ($pontos == 0) ? 'secondary' : ($aproveitamento >= 60 ? 'primary' : 'danger');

                            $situacaoTexto = 'Em curso';
                            $situacaoCor = 'secondary';

                            if ($pontos > 0 || $aulas > 0) {
                                if ($frequencia < 75) {
                                    $situacaoTexto = 'Risco por Falta';
                                    $situacaoCor = 'danger';
                                } elseif ($aproveitamento >= 60) {
                                    $situacaoTexto = 'Adequado';
                                    $situacaoCor = 'success';
                                } else {
                                    $situacaoTexto = 'Abaixo da Média';
                                    $situacaoCor = 'warning text-dark';
                                }
                            }
                            ?>
                            <div class="p-3 border-bottom">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                                    <div class="fw-semibold text-dark">
                                        <?= e($linha['disciplina_nome']) ?>
                                    </div>
                                    <span class="badge bg-<?= $situacaoCor ?> flex-shrink-0">
                                        <?= e($situacaoTexto) ?>
                                    </span>
                                </div>

                                <div class="row g-2 text-center small">
                                    <div class="col-4">
                                        <div class="border rounded-2 p-2 bg-light">
                                            <div class="text-muted" style="font-size: 0.72rem;">Aulas / Faltas</div>
                                            <div class="fw-semibold font-monospace">
                                                <?= $aulas ?> / <span class="<?= $faltas > 0 ? 'text-danger' : '' ?>"><?= $faltas ?></span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-4">
                                        <div class="border rounded-2 p-2 bg-light">
                                            <div class="text-muted" style="font-size: 0.72rem;">Frequência</div>
                                            <div class="fw-bold text-<?= $corFreq ?> font-monospace">
                                                <?= $aulas > 0 ? number_format($frequencia, 1, ',', '.') . '%' : '-' ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-4">
                                        <div class="border rounded-2 p-2 bg-light">
                                            <div class="text-muted" style="font-size: 0.72rem;">Nota / Pts</div>
                                            <div class="fw-bold text-<?= $corNota ?> font-monospace">
                                                <?= $pontos > 0 ? number_format($nota, 1, ',', '.') . '/' . number_format($pontos, 1, ',', '.') : '-' ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- A PARTIR DE 984PX: Tabela completa -->
                    <div class="table-responsive boletim-tabela-984 p-0">
                        <table class="table table-bordered table-striped align-middle mb-0 text-center">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-start py-3" style="width: 30%;">Disciplina</th>
                                    <th class="py-3">Aulas</th>
                                    <th class="py-3">Faltas</th>
                                    <th class="py-3">Frequência</th>
                                    <th class="py-3">Pts Distribuídos</th>
                                    <th class="py-3">Nota Obtida</th>
                                    <th class="py-3">Situação Atual</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($boletim as $linha): ?>
                                    <?php
                                    $aulas = (int) $linha['total_aulas'];
                                    $faltas = (int) $linha['total_faltas'];
                                    $frequencia = 100.0;

                                    if ($aulas > 0) {
                                        $frequencia = (($aulas - $faltas) / $aulas) * 100;
                                    }

                                    $pontos = (float) $linha['pontos_distribuidos'];
                                    $nota = (float) $linha['nota_obtida'];
                                    $aproveitamento = 0.0;

                                    if ($pontos > 0) {
                                        $aproveitamento = ($nota / $pontos) * 100;
                                    }

                                    $corFreq = $frequencia >= 75 ? 'success' : 'danger';
                                    $corNota = ($pontos == 0) ? 'secondary' : ($aproveitamento >= 60 ? 'primary' : 'danger');

                                    $situacaoTexto = 'Em curso';
                                    $situacaoCor = 'secondary';

                                    if ($pontos > 0 || $aulas > 0) {
                                        if ($frequencia < 75) {
                                            $situacaoTexto = 'Risco por Falta';
                                            $situacaoCor = 'danger';
                                        } elseif ($aproveitamento >= 60) {
                                            $situacaoTexto = 'Adequado';
                                            $situacaoCor = 'success';
                                        } else {
                                            $situacaoTexto = 'Abaixo da Média';
                                            $situacaoCor = 'warning text-dark';
                                        }
                                    }
                                    ?>
                                    <tr>
                                        <td class="text-start fw-semibold py-3"><?= e($linha['disciplina_nome']) ?></td>
                                        <td><?= $aulas ?></td>
                                        <td class="fw-bold <?= $faltas > 0 ? 'text-danger' : '' ?>"><?= $faltas ?></td>
                                        <td class="text-<?= $corFreq ?> fw-bold">
                                            <?= $aulas > 0 ? number_format($frequencia, 1, ',', '.') . '%' : '-' ?>
                                        </td>
                                        <td class="text-secondary">
                                            <?= $pontos > 0 ? number_format($pontos, 1, ',', '.') : '-' ?>
                                        </td>
                                        <td class="fs-5 fw-bold text-<?= $corNota ?>">
                                            <?= $pontos > 0 ? number_format($nota, 1, ',', '.') : '-' ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?= $situacaoCor ?> px-2 py-1">
                                                <?= e($situacaoTexto) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php endif; ?>

                <div class="form-actions p-3 bg-light border-top d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 d-print-none">
                    <small class="text-muted">
                        Frequência mínima recomendada: 75% | Média ideal recomendada: 60% dos pontos.
                    </small>
                    <button type="button" onclick="window.print()" class="btn btn-secondary">
                        <i class="bi bi-printer me-1"></i> Imprimir Boletim
                    </button>
                </div>
            </div>
        <?php endif; ?>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>