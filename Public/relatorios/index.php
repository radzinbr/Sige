<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "relatorios";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

$turmaId = filter_input(INPUT_GET, 'turma_id', FILTER_VALIDATE_INT) ?: null;
$matriculaId = filter_input(INPUT_GET, 'matricula_id', FILTER_VALIDATE_INT) ?: null;

$listaTurmas = [];
$listaAlunos = [];
$boletim = [];
$infoAluno = null;
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // 1. Carregar todas as turmas que possuem matrículas ativas ou concluídas
    $stmtTurmas = $pdo->query("
        SELECT DISTINCT t.id, t.nome, t.ano_letivo 
        FROM turmas t
        INNER JOIN matriculas m ON m.turma_id = t.id
        WHERE t.excluido_em IS NULL
        ORDER BY t.ano_letivo DESC, t.nome ASC
    ");
    $listaTurmas = $stmtTurmas->fetchAll();

    // 2. Se uma turma foi selecionada, carrega os alunos dela
    if ($turmaId) {
        $stmtAlunos = $pdo->prepare("
            SELECT m.id AS matricula_id, a.nome_completo, a.matricula, m.status
            FROM matriculas m
            INNER JOIN alunos a ON a.id = m.aluno_id
            WHERE m.turma_id = :turma_id
            ORDER BY a.nome_completo ASC
        ");
        $stmtAlunos->execute(['turma_id' => $turmaId]);
        $listaAlunos = $stmtAlunos->fetchAll();
    }

    // 3. Se um aluno (matrícula) foi selecionado, gera o boletim
    if ($turmaId && $matriculaId) {
        
        // Dados do cabeçalho do aluno
        $stmtInfo = $pdo->prepare("
            SELECT 
                a.nome_completo, a.matricula AS codigo_aluno,
                t.nome AS turma_nome, t.ano_letivo, t.turno,
                m.status AS situacao_matricula
            FROM matriculas m
            INNER JOIN alunos a ON a.id = m.aluno_id
            INNER JOIN turmas t ON t.id = m.turma_id
            WHERE m.id = :matricula_id AND m.turma_id = :turma_id
        ");
        $stmtInfo->execute(['matricula_id' => $matriculaId, 'turma_id' => $turmaId]);
        $infoAluno = $stmtInfo->fetch();

        if (!$infoAluno) {
            $erros[] = "A matrícula selecionada não foi encontrada nesta turma.";
        } else {
            // Gerar as linhas do boletim agrupando por disciplina
           $sqlBoletim = "
                SELECT 
                    d.nome AS disciplina_nome,
                    
                    -- Frequência
                    (SELECT COUNT(*) FROM chamadas c WHERE c.disciplina_turma_id = dt.id) AS total_aulas,
                    (
                        SELECT COUNT(*) FROM presencas p 
                        INNER JOIN chamadas c ON c.id = p.chamada_id
                        WHERE c.disciplina_turma_id = dt.id 
                          AND p.matricula_id = :mat_id_1 
                          AND p.status = 'falta'
                    ) AS total_faltas,
                    
                    -- Notas
                    (
                        SELECT SUM(av.valor_maximo) FROM avaliacoes av 
                        WHERE av.disciplina_turma_id = dt.id
                    ) AS pontos_distribuidos,
                    (
                        SELECT SUM(n.nota) FROM notas n
                        INNER JOIN avaliacoes av ON av.id = n.avaliacao_id
                        WHERE av.disciplina_turma_id = dt.id 
                          AND n.matricula_id = :mat_id_2
                    ) AS nota_obtida
                    
                FROM disciplinas_turmas dt
                INNER JOIN disciplinas d ON d.id = dt.disciplina_id
                WHERE dt.turma_id = :turma_id
                ORDER BY d.nome ASC
            ";
            
            $stmtBoletim = $pdo->prepare($sqlBoletim);
            $stmtBoletim->execute([
                'mat_id_1' => $matriculaId,
                'mat_id_2' => $matriculaId,
                'turma_id' => $turmaId
            ]);
            $boletim = $stmtBoletim->fetchAll();
        }
    }

} catch (Throwable $e) {
    $erros[] = 'Erro técnico: ' . $e->getMessage();
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header d-print-none">
        <div>
            <h1 class="h3 mb-1">Boletim Escolar</h1>
            <p class="text-secondary mb-0">Consulte o desempenho individual, notas e faltas dos alunos.</p>
        </div>
    </div>

    <?php if (!empty($erros)): ?>
        <div class="alert alert-danger d-print-none" role="alert">
            <ul class="mb-0">
                <?php foreach ($erros as $erro): ?>
                    <li><?= e($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- FILTROS (Escondido na hora da impressão) -->
    <div class="dashboard-panel mb-4 d-print-none">
        <div class="dashboard-panel-header">
            <h2 class="h5 mb-0">Selecionar Aluno</h2>
        </div>
        <div class="p-4">
            <form method="GET" action="<?= BASE_URL ?>/relatorios/index.php" id="formBoletim">
                <div class="row g-3 align-items-end">
                    
                    <div class="col-md-5">
                        <label for="turma_id" class="form-label">Turma</label>
                        <select class="form-select" id="turma_id" name="turma_id" onchange="document.getElementById('formBoletim').submit()" required>
                            <option value="">Selecione uma turma...</option>
                            <?php foreach ($listaTurmas as $t): ?>
                                <option value="<?= (int) $t['id'] ?>" <?= $turmaId == $t['id'] ? 'selected' : '' ?>>
                                    <?= e($t['nome']) ?> (<?= e($t['ano_letivo']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-5">
                        <label for="matricula_id" class="form-label">Aluno</label>
                        <select class="form-select" id="matricula_id" name="matricula_id" <?= empty($listaAlunos) ? 'disabled' : '' ?> required>
                            <option value="">Selecione o aluno...</option>
                            <?php foreach ($listaAlunos as $aluno): ?>
                                <option value="<?= (int) $aluno['matricula_id'] ?>" <?= $matriculaId == $aluno['matricula_id'] ? 'selected' : '' ?>>
                                    <?= e($aluno['nome_completo']) ?> (Mat: <?= e($aluno['matricula']) ?>)
                                    <?= $aluno['status'] !== 'ativa' ? ' - ' . ucfirst(e($aluno['status'])) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1" <?= empty($listaAlunos) ? 'disabled' : '' ?>>
                            <i class="bi bi-search"></i> Gerar
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- BOLETIM ESCOLAR (Área de Impressão) -->
    <?php if ($infoAluno && empty($erros)): ?>
        <div class="dashboard-panel border-dark">
            
            <!-- Cabeçalho do Boletim -->
            <div class="p-4 border-bottom bg-light">
                <div class="row">
                    <div class="col-8">
                        <h2 class="h4 mb-3 text-uppercase fw-bold">Boletim Escolar</h2>
                        <dl class="row mb-0">
                            <dt class="col-sm-3 text-secondary">Aluno:</dt>
                            <dd class="col-sm-9 fw-bold fs-5"><?= e($infoAluno['nome_completo']) ?></dd>
                            
                            <dt class="col-sm-3 text-secondary">Matrícula:</dt>
                            <dd class="col-sm-9"><?= e($infoAluno['codigo_aluno']) ?></dd>
                        </dl>
                    </div>
                    <div class="col-4 text-end">
                        <dl class="row mb-0 text-start">
                            <dt class="col-sm-5 text-secondary">Ano Letivo:</dt>
                            <dd class="col-sm-7 fw-semibold"><?= e($infoAluno['ano_letivo']) ?></dd>

                            <dt class="col-sm-5 text-secondary">Turma:</dt>
                            <dd class="col-sm-7 fw-semibold"><?= e($infoAluno['turma_nome']) ?></dd>
                            
                            <dt class="col-sm-5 text-secondary">Situação:</dt>
                            <dd class="col-sm-7">
                                <span class="badge text-bg-<?= $infoAluno['situacao_matricula'] === 'ativa' ? 'success' : 'secondary' ?>">
                                    <?= ucfirst(e($infoAluno['situacao_matricula'])) ?>
                                </span>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>

            <!-- Tabela de Notas -->
            <div class="table-responsive p-0">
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
                        <?php if (empty($boletim)): ?>
                            <tr>
                                <td colspan="7" class="py-5 text-muted text-center">
                                    Nenhuma disciplina vinculada a esta turma no momento.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($boletim as $linha): ?>
                                <?php 
                                    // Regras de negócio simuladas para o boletim
                                    
                                    // Frequência
                                    $aulas = (int)$linha['total_aulas'];
                                    $faltas = (int)$linha['total_faltas'];
                                    $frequencia = 100;
                                    
                                    if ($aulas > 0) {
                                        $frequencia = (($aulas - $faltas) / $aulas) * 100;
                                    }

                                    // Notas
                                    $pontos = (float)$linha['pontos_distribuidos'];
                                    $nota = (float)$linha['nota_obtida'];
                                    $aproveitamento = 0;

                                    if ($pontos > 0) {
                                        $aproveitamento = ($nota / $pontos) * 100;
                                    }

                                    // Definindo cores baseadas na média padrão (60% aprova)
                                    $corFreq = $frequencia >= 75 ? 'success' : 'danger';
                                    $corNota = ($pontos == 0) ? 'secondary' : ($aproveitamento >= 60 ? 'primary' : 'danger');

                                    // Texto de Situação
                                    $situacaoTexto = "Em curso";
                                    $situacaoCor = "secondary";

                                    if ($pontos > 0 || $aulas > 0) {
                                        if ($frequencia < 75) {
                                            $situacaoTexto = "Risco por Falta";
                                            $situacaoCor = "danger";
                                        } elseif ($aproveitamento >= 60) {
                                            $situacaoTexto = "Adequado";
                                            $situacaoCor = "success";
                                        } else {
                                            $situacaoTexto = "Abaixo da Média";
                                            $situacaoCor = "warning text-dark";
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
                                        <?= $pontos > 0 ? number_format($pontos, 1, ',', '') : '-' ?>
                                    </td>
                                    
                                    <td class="fs-5 fw-bold text-<?= $corNota ?>">
                                        <?= $pontos > 0 ? number_format($nota, 1, ',', '') : '-' ?>
                                    </td>
                                    
                                    <td>
                                        <span class="badge bg-<?= $situacaoCor ?> px-2 py-1">
                                            <?= $situacaoTexto ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="p-3 bg-light border-top d-flex justify-content-between align-items-center d-print-none">
                <small class="text-muted">
                    * Frequência mínima recomendada: 75% | Média ideal recomendada: 60% dos pontos.
                </small>
                <button onclick="window.print()" class="btn btn-secondary">
                    <i class="bi bi-printer me-1"></i> Imprimir Boletim
                </button>
            </div>
        </div>
        
        <style>
            /* Esconde menus e formata a página na hora de imprimir */
            @media print {
                .sidebar, .navbar, .page-header { display: none !important; }
                .content { margin-left: 0 !important; padding: 0 !important; }
                .dashboard-panel { border: none !important; box-shadow: none !important; }
            }
        </style>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>