<?php

session_start();

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

exigirAdmin();

$currentPage = 'configuracoes';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$erro = null;
$sucesso = null;
$alunosRevisaoManual = [];
$pdo = null;
$turmas = [];

const FREQUENCIA_MINIMA_PERCENTUAL = 75.0;
const MEDIA_MINIMA_PERCENTUAL = 60.0;

/**
 * Verifica se o aluno atingiu frequência >= 75% e nota >= 60% em todas as disciplinas da turma.
 */
function verificarAprovacaoAluno(PDO $pdo, int $alunoId, int $turmaId): array
{
    $stmt = $pdo->prepare("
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
            (SELECT COALESCE(SUM(av.valor_maximo), 0)
             FROM avaliacoes av
             WHERE av.disciplina_turma_id = dt.id
            ) AS pontos_distribuidos,
            (SELECT COALESCE(SUM(n.valor), 0)
             FROM notas n
             INNER JOIN avaliacoes av ON av.id = n.avaliacao_id
             WHERE av.disciplina_turma_id = dt.id
               AND n.aluno_id = :aluno_id_2
            ) AS nota_obtida
        FROM disciplinas_turmas dt
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id AND d.excluido_em IS NULL
        WHERE dt.turma_id = :turma_id
        ORDER BY d.nome ASC
    ");

    $stmt->execute([
        'aluno_id_1' => $alunoId,
        'aluno_id_2' => $alunoId,
        'turma_id'   => $turmaId
    ]);

    $disciplinas = $stmt->fetchAll();
    $pendencias = [];

    foreach ($disciplinas as $disc) {
        $aulas = (int) $disc['total_aulas'];
        $faltas = (int) $disc['total_faltas'];
        $pontos = (float) $disc['pontos_distribuidos'];
        $nota = (float) $disc['nota_obtida'];

        $motivosDisciplina = [];

        if ($aulas > 0) {
            $frequencia = (($aulas - $faltas) / $aulas) * 100;
            if ($frequencia < FREQUENCIA_MINIMA_PERCENTUAL) {
                $motivosDisciplina[] = 'Frequência ' . number_format($frequencia, 1, ',', '.') . '%';
            }
        }

        if ($pontos > 0) {
            $aproveitamento = ($nota / $pontos) * 100;
            if ($aproveitamento < MEDIA_MINIMA_PERCENTUAL) {
                $motivosDisciplina[] = 'Média ' . number_format($aproveitamento, 1, ',', '.') . '%';
            }
        }

        if (!empty($motivosDisciplina)) {
            $pendencias[] = $disc['disciplina_nome'] . ' (' . implode(' / ', $motivosDisciplina) . ')';
        }
    }

    return [
        'aprovado'   => empty($pendencias),
        'pendencias' => $pendencias
    ];
}

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmtTurmas = $pdo->query("
        SELECT
            t.id,
            t.nome,
            t.ano_letivo,
            t.capacidade,
            (
                SELECT COUNT(*)
                FROM matriculas m
                INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
                WHERE m.turma_id = t.id
                  AND m.status = 'ativa'
            ) AS total_ativos
        FROM turmas t
        WHERE t.status = 'ativa'
          AND t.excluido_em IS NULL
        ORDER BY t.nome ASC
    ");
    $turmas = $stmtTurmas->fetchAll();

} catch (Throwable $e) {
    $erro = 'Não foi possível carregar as turmas ativas.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $erro === null && $pdo !== null) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $anoDestino = filter_input(
        INPUT_POST,
        'ano_destino',
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 2000, 'max_range' => 2155]]
    );

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erro = 'Sessão inválida. Atualize a página e tente novamente.';
    } elseif ($anoDestino === false || $anoDestino === null) {
        $erro = 'Informe um ano letivo válido para o novo ano (entre 2000 e 2155).';
    } else {
        try {
            $pdo->beginTransaction();

            $alunosMovidos = 0;
            $alunosFormados = 0;

            $stmtCheckMatricula = $pdo->prepare("
                SELECT id
                FROM matriculas
                WHERE aluno_id = :aluno_id
                  AND ano_letivo = :ano_letivo
                LIMIT 1
            ");

            $stmtConcluirMatricula = $pdo->prepare("
                UPDATE matriculas
                SET status = 'concluida'
                WHERE id = :matricula_id
                  AND status = 'ativa'
            ");

            $stmtMarcarRevisao = $pdo->prepare("
                UPDATE matriculas
                SET observacoes = :observacoes
                WHERE id = :matricula_id
                  AND status = 'ativa'
            ");

            $stmtInserir = $pdo->prepare("
                INSERT INTO matriculas (
                    aluno_id,
                    turma_id,
                    ano_letivo,
                    data_matricula,
                    status,
                    observacoes
                ) VALUES (
                    :aluno_id,
                    :turma_id,
                    :ano_letivo,
                    CURRENT_DATE,
                    'ativa',
                    'Matrícula gerada na virada de ano'
                )
            ");

            foreach ($turmas as $turma) {
                $turmaId = (int) $turma['id'];
                $acaoRaw = trim((string) ($_POST['map_turma_' . $turmaId] ?? ''));

                $stmtAlunos = $pdo->prepare("
                    SELECT
                        m.id AS matricula_id,
                        m.aluno_id,
                        m.ano_letivo AS ano_origem,
                        m.observacoes,
                        a.nome_completo,
                        a.matricula AS codigo_aluno
                    FROM matriculas m
                    INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
                    WHERE m.turma_id = :turma_id
                      AND m.status = 'ativa'
                      AND m.ano_letivo != :ano_destino
                    ORDER BY a.nome_completo ASC
                ");
                $stmtAlunos->execute([
                    'turma_id'    => $turmaId,
                    'ano_destino' => $anoDestino
                ]);
                $alunos = $stmtAlunos->fetchAll();

                $idDestino = ($acaoRaw === '' || $acaoRaw === 'concluir') ? $turmaId : (int) $acaoRaw;

                foreach ($alunos as $aluno) {
                    $alunoId = (int) $aluno['aluno_id'];
                    $matriculaId = (int) $aluno['matricula_id'];

                    $avaliacaoDesempenho = verificarAprovacaoAluno($pdo, $alunoId, $turmaId);

                    if (!$avaliacaoDesempenho['aprovado']) {
                        $motivoResumo = implode('; ', $avaliacaoDesempenho['pendencias']);
                        $obsAtual = trim((string) ($aluno['observacoes'] ?? ''));
                        $tagRevisao = '[Revisão Manual - Virada ' . $anoDestino . '] ' . $motivoResumo;

                        $novaObs = $obsAtual !== ''
                            ? (str_contains($obsAtual, '[Revisão Manual') ? $obsAtual : $obsAtual . "\n" . $tagRevisao)
                            : $tagRevisao;

                        $stmtMarcarRevisao->execute([
                            'observacoes'  => $novaObs,
                            'matricula_id' => $matriculaId
                        ]);

                        $alunosRevisaoManual[] = [
                            'matricula_id' => $matriculaId,
                            'turma_id'     => $turmaId,
                            'nome'         => $aluno['nome_completo'],
                            'codigo'       => $aluno['codigo_aluno'],
                            'turma'        => $turma['nome'],
                            'ano_origem'   => $aluno['ano_origem'],
                            'pendencias'   => $avaliacaoDesempenho['pendencias']
                        ];
                        continue;
                    }

                    if ($acaoRaw === 'concluir') {
                        $stmtConcluirMatricula->execute(['matricula_id' => $matriculaId]);
                        $alunosFormados++;
                    } else {
                        $stmtConcluirMatricula->execute(['matricula_id' => $matriculaId]);

                        $stmtCheckMatricula->execute([
                            'aluno_id'   => $alunoId,
                            'ano_letivo' => $anoDestino
                        ]);

                        if (!$stmtCheckMatricula->fetch()) {
                            $stmtInserir->execute([
                                'aluno_id'   => $alunoId,
                                'turma_id'   => $idDestino,
                                'ano_letivo' => $anoDestino
                            ]);
                            $alunosMovidos++;
                        }
                    }
                }
            }

            $stmtAtualizaAno = $pdo->prepare("
                UPDATE turmas
                SET ano_letivo = :ano_destino
                WHERE status = 'ativa'
                  AND excluido_em IS NULL
            ");
            $stmtAtualizaAno->execute(['ano_destino' => $anoDestino]);

            $pdo->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            $stmtTurmasRecarga = $pdo->query("
                SELECT
                    t.id,
                    t.nome,
                    t.ano_letivo,
                    t.capacidade,
                    (
                        SELECT COUNT(*)
                        FROM matriculas m
                        INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
                        WHERE m.turma_id = t.id
                          AND m.status = 'ativa'
                    ) AS total_ativos
                FROM turmas t
                WHERE t.status = 'ativa'
                  AND t.excluido_em IS NULL
                ORDER BY t.nome ASC
            ");
            $turmas = $stmtTurmasRecarga->fetchAll();

            $qtdRevisao = count($alunosRevisaoManual);
            $sucesso = "Virada de ano processada para {$anoDestino}:\n"
                     . "• {$alunosMovidos} alunos aprovados e matriculados no novo ano.\n"
                     . "• {$alunosFormados} alunos aprovados e concluídos/formados.\n"
                     . "• {$qtdRevisao} alunos retidos para revisão manual (média ou frequência insuficiente).";

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erro = 'Não foi possível concluir a virada de ano letivo. Tente novamente.';
        }
    }
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<style>
.virada-cards-984 {
    display: block;
}

.virada-tabela-984 {
    display: none;
}

@media (min-width: 984px) {
    .virada-cards-984 {
        display: none;
    }

    .virada-tabela-984 {
        display: block;
    }
}

.content :is(a, button, input, select, textarea):focus-visible {
    outline: 3px solid var(--bs-primary, #0d6efd);
    outline-offset: 2px;
    box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
}

@media (prefers-reduced-motion: reduce) {
    .content *,
    .content *::before,
    .content *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
        scroll-behavior: auto !important;
    }
}
</style>

<main class="content" id="conteudo-principal" aria-labelledby="titulo-virada-ano">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <header class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1" id="titulo-virada-ano">Virada de Ano Letivo</h1>
                <p class="text-muted small mb-0" id="descricao-virada-ano">
                    Alunos com frequência mínima de 75% e média de 60% avançam automaticamente; os demais ficam retidos para revisão manual.
                </p>
            </div>
        </header>

        <!-- MENSAGENS DE ERRO / SUCESSO -->
        <?php if ($erro !== null): ?>
            <div class="alert alert-danger" role="alert" aria-live="assertive">
                <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
                <?= e($erro) ?>
            </div>
        <?php endif; ?>

        <?php if ($sucesso !== null): ?>
            <div class="alert alert-success" role="status" aria-live="polite">
                <i class="bi bi-check-circle-fill me-2" aria-hidden="true"></i>
                <?= nl2br(e($sucesso)) ?>
            </div>
        <?php endif; ?>

        <!-- ALUNOS RETIDOS PARA REVISÃO MANUAL -->
        <?php if (!empty($alunosRevisaoManual)): ?>
            <section class="dashboard-panel mb-3 mb-md-4 border-warning" aria-labelledby="titulo-revisao-manual">
                <div class="dashboard-panel-header bg-warning bg-opacity-10 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h2 class="h5 mb-0 text-dark" id="titulo-revisao-manual">
                        <i class="bi bi-person-exclamation text-dark me-2" aria-hidden="true"></i>
                        Alunos para Revisão Manual
                    </h2>
                    <span class="badge text-bg-warning text-dark">
                        <?= count($alunosRevisaoManual) ?>
                        <?= count($alunosRevisaoManual) === 1 ? 'pendente' : 'pendentes' ?>
                    </span>
                </div>

                <div class="p-3 border-bottom bg-light small text-dark">
                    Estes alunos não atingiram <strong>75% de frequência</strong> ou <strong>60% de aproveitamento</strong> em uma ou mais disciplinas e permaneceram com a matrícula anterior ativa para análise da secretaria.
                </div>

                <div>
                    <?php foreach ($alunosRevisaoManual as $item): ?>
                        <?php $nomeAlunoSafe = e($item['nome']); ?>
                        <div class="p-3 border-bottom d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                            <div>
                                <div class="fw-semibold text-dark">
                                    <?= $nomeAlunoSafe ?>
                                    <span class="text-muted fw-normal font-monospace small">(<?= e($item['codigo']) ?>)</span>
                                </div>
                                <div class="small text-secondary mb-1">
                                    Turma de origem: <strong><?= e($item['turma']) ?></strong> (<?= e($item['ano_origem']) ?>)
                                </div>
                                <div class="d-flex flex-wrap gap-1" aria-label="Pendências de <?= $nomeAlunoSafe ?>">
                                    <?php foreach ($item['pendencias'] as $pendencia): ?>
                                        <span class="badge text-bg-danger fw-normal"><?= e($pendencia) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-2 flex-shrink-0 d-print-none">
                                <a
                                    href="<?= BASE_URL ?>/relatorios/index.php?turma_id=<?= (int) $item['turma_id'] ?>&matricula_id=<?= (int) $item['matricula_id'] ?>"
                                    class="btn btn-sm btn-outline-secondary"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label="Abrir boletim de <?= $nomeAlunoSafe ?> em nova aba"
                                >
                                    <i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i> Boletim
                                </a>
                                <a
                                    href="<?= BASE_URL ?>/matriculas/editar.php?id=<?= (int) $item['matricula_id'] ?>"
                                    class="btn btn-sm btn-outline-primary"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label="Revisar matrícula de <?= $nomeAlunoSafe ?> em nova aba"
                                >
                                    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Revisar matrícula
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- PAINEL PRINCIPAL -->
        <section class="dashboard-panel" aria-labelledby="titulo-destino-aprovados">
            <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                <h2 class="h5 mb-0" id="titulo-destino-aprovados">Para onde os alunos aprovados vão?</h2>
                <span class="badge text-bg-secondary"><?= count($turmas) ?> turmas ativas</span>
            </div>

            <div class="p-3 p-md-4">
                <form
                    method="POST"
                    action="<?= e($_SERVER['PHP_SELF'] ?? '') ?>"
                    aria-describedby="descricao-virada-ano"
                    onsubmit="return confirm('Confirmar a movimentação dos alunos aprovados e a virada de ano? Alunos abaixo da média ou frequência mínima ficarão retidos para revisão manual.');"
                >
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="row g-2 g-md-3 mb-3 mb-md-4 bg-light border rounded-3 p-3 align-items-center">
                        <div class="col-12 col-md-5">
                            <label for="ano_destino" class="form-label fw-bold mb-0">
                                Iniciar novo Ano Letivo *
                            </label>
                        </div>
                        <div class="col-12 col-sm-6 col-md-4">
                            <input
                                type="number"
                                class="form-control fw-bold text-primary"
                                id="ano_destino"
                                name="ano_destino"
                                inputmode="numeric"
                                min="2000"
                                max="2155"
                                value="<?= (int) date('Y') + 1 ?>"
                                required
                            >
                        </div>
                    </div>

                    <?php if (empty($turmas)): ?>
                        <div class="empty-state text-center py-5 px-3" role="status">
                            <i class="bi bi-collection fs-1 text-secondary" aria-hidden="true"></i>
                            <h3 class="h6 mt-3">Nenhuma turma ativa encontrada</h3>
                            <p class="text-muted mb-0">Cadastre ou ative turmas antes de executar a virada de ano.</p>
                        </div>
                    <?php else: ?>

                        <!-- ABAIXO DE 984PX: Cartões empilhados -->
                        <div class="virada-cards-984 mb-3">
                            <?php foreach ($turmas as $turma): ?>
                                <?php
                                $turmaId = (int) $turma['id'];
                                $nomeTurmaSafe = e($turma['nome']);
                                ?>
                                <div class="border rounded-3 p-3 mb-3 bg-white">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div>
                                            <div class="fw-semibold text-dark"><?= $nomeTurmaSafe ?></div>
                                            <small class="text-muted font-monospace">Ano atual: <?= e($turma['ano_letivo']) ?></small>
                                        </div>
                                        <span class="badge text-bg-light border text-dark">
                                            <?= (int) ($turma['total_ativos'] ?? 0) ?> ativos
                                        </span>
                                    </div>

                                    <label for="map_mob_<?= $turmaId ?>" class="form-label small fw-semibold mb-1">
                                        Destino dos alunos aprovados da turma <?= $nomeTurmaSafe ?>
                                    </label>
                                    <select class="form-select" id="map_mob_<?= $turmaId ?>" name="map_turma_<?= $turmaId ?>">
                                        <option value="">Manter os alunos nesta mesma turma</option>
                                        <option value="concluir">Arquivar alunos (Formandos / Concluído)</option>
                                        <optgroup label="Promover alunos para:">
                                            <?php foreach ($turmas as $destino): ?>
                                                <?php if ((int) $destino['id'] !== $turmaId): ?>
                                                    <option value="<?= (int) $destino['id'] ?>">
                                                        <?= e($destino['nome']) ?>
                                                    </option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    </select>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- A PARTIR DE 984PX: Tabela completa -->
                        <div class="table-responsive virada-tabela-984 mb-4">
                            <table class="table table-bordered align-middle mb-0">
                                <caption class="visually-hidden">
                                    Mapeamento de destino dos alunos aprovados por turma ativa na virada de ano letivo
                                </caption>
                                <thead class="table-light">
                                    <tr>
                                        <th scope="col">Turma Atual</th>
                                        <th scope="col" style="width: 150px;">Alunos Ativos</th>
                                        <th scope="col" style="width: 48%;">Destino dos Alunos Aprovados no Ano Novo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($turmas as $turma): ?>
                                        <?php
                                        $turmaId = (int) $turma['id'];
                                        $nomeTurmaSafe = e($turma['nome']);
                                        ?>
                                        <tr>
                                            <th scope="row" class="fw-semibold">
                                                <?= $nomeTurmaSafe ?>
                                                <small class="text-muted font-monospace">(<?= e($turma['ano_letivo']) ?>)</small>
                                            </th>
                                            <td class="text-center font-monospace">
                                                <?= (int) ($turma['total_ativos'] ?? 0) ?>
                                            </td>
                                            <td>
                                                <label for="map_tab_<?= $turmaId ?>" class="visually-hidden">
                                                    Destino dos alunos aprovados da turma <?= $nomeTurmaSafe ?>
                                                </label>
                                                <select class="form-select" id="map_tab_<?= $turmaId ?>" name="map_turma_<?= $turmaId ?>">
                                                    <option value="">Manter os alunos nesta mesma turma</option>
                                                    <option value="concluir">Arquivar alunos (Formandos / Concluído)</option>
                                                    <optgroup label="Promover alunos para:">
                                                        <?php foreach ($turmas as $destino): ?>
                                                            <?php if ((int) $destino['id'] !== $turmaId): ?>
                                                                <option value="<?= (int) $destino['id'] ?>">
                                                                    <?= e($destino['nome']) ?>
                                                                </option>
                                                            <?php endif; ?>
                                                        <?php endforeach; ?>
                                                    </optgroup>
                                                </select>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                    <?php endif; ?>

                    <div class="form-actions d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mt-3 pt-3 border-top">
                        <small class="text-muted">
                            * Critério automático: frequência mínima de 75% e aproveitamento mínimo de 60% em todas as disciplinas.
                        </small>
                        <button type="submit" class="btn btn-primary" <?= empty($turmas) ? 'disabled' : '' ?>>
                            <i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>
                            Executar Virada de Ano
                        </button>
                    </div>
                </form>
            </div>
        </section>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>