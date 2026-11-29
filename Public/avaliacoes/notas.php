<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';



$currentPage = 'avaliacoes';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$av_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$av_id || $av_id <= 0) {
    header('Location: ' . BASE_URL . '/avaliacoes/index.php?erro=nao_encontrada');
    exit;
}

$erros = [];
$pdo = null;
$avaliacao = null;
$alunos = [];
$valorMaximo = 0.0;

$perfilUsuario = $_SESSION['usuario_perfil'] ?? $_SESSION['perfil'] ?? '';
$professorId = $_SESSION['professor_id'] ?? null;

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmtAv = $pdo->prepare("
        SELECT
            a.*,
            dt.professor_id,
            t.id AS turma_id,
            t.nome AS turma_nome,
            t.ano_letivo,
            d.nome AS disciplina_nome
        FROM avaliacoes a
        INNER JOIN disciplinas_turmas dt ON dt.id = a.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id AND t.excluido_em IS NULL
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id AND d.excluido_em IS NULL
        WHERE a.id = :id
        LIMIT 1
    ");
    $stmtAv->execute(['id' => $av_id]);
    $avaliacao = $stmtAv->fetch();

    if (!$avaliacao) {
        header('Location: ' . BASE_URL . '/avaliacoes/index.php?erro=nao_encontrada');
        exit;
    }

    if ($perfilUsuario === 'professor' && !empty($professorId) && (int) $avaliacao['professor_id'] !== (int) $professorId) {
        $erros[] = 'Você não possui permissão para lançar notas nesta avaliação.';
        $avaliacao = null;
    }

    if ($avaliacao !== null) {
        $valorMaximo = (float) $avaliacao['valor_maximo'];

        $stmtAlunos = $pdo->prepare("
            SELECT
                m.id AS matricula_id,
                al.id AS aluno_id,
                al.nome_completo,
                al.matricula,
                m.status AS matricula_status,
                n.id AS nota_id,
                n.valor AS nota,
                n.observacao
            FROM matriculas m
            INNER JOIN alunos al ON al.id = m.aluno_id AND al.excluido_em IS NULL
            LEFT JOIN notas n ON n.aluno_id = al.id AND n.avaliacao_id = :av_id
            WHERE m.turma_id = :turma_id
              AND m.ano_letivo = :ano_letivo
              AND (m.status = 'ativa' OR n.id IS NOT NULL)
            ORDER BY al.nome_completo ASC
        ");

        $stmtAlunos->execute([
            'av_id'      => $av_id,
            'turma_id'   => $avaliacao['turma_id'],
            'ano_letivo' => $avaliacao['ano_letivo']
        ]);
        $alunos = $stmtAlunos->fetchAll();
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar as informações para o lançamento de notas.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $avaliacao !== null) {
    $notasEnviadas = (array) ($_POST['notas'] ?? []);
    $obsEnviadas = (array) ($_POST['obs'] ?? []);
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    $notasValidadas = [];
    if (empty($erros)) {
        foreach ($alunos as $aluno) {
            $alunoId = (int) $aluno['aluno_id'];
            $valorNotaInput = trim((string) ($notasEnviadas[$alunoId] ?? ''));
            $obsInput = trim((string) ($obsEnviadas[$alunoId] ?? ''));

            if (mb_strlen($obsInput, 'UTF-8') > 255) {
                $erros[] = "A observação do aluno {$aluno['nome_completo']} deve ter no máximo 255 caracteres.";
                break;
            }

            if ($valorNotaInput !== '') {
                $valorNotaStr = str_replace(',', '.', $valorNotaInput);
                if (!is_numeric($valorNotaStr)) {
                    $erros[] = "A nota do aluno {$aluno['nome_completo']} deve ser um número válido.";
                    break;
                }

                $valorNota = (float) $valorNotaStr;

                if ($valorNota < 0 || $valorNota > $valorMaximo) {
                    $erros[] = "A nota do aluno {$aluno['nome_completo']} deve estar entre 0 e {$valorMaximo}.";
                    break;
                }

                $notasValidadas[$alunoId] = [
                    'nota' => $valorNota,
                    'obs'  => $obsInput !== '' ? $obsInput : null
                ];
            } else {
                $notasValidadas[$alunoId] = null;
            }
        }
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $pdo->beginTransaction();

            $stmtCheck = $pdo->prepare("
                SELECT id
                FROM notas
                WHERE avaliacao_id = :av_id AND aluno_id = :aluno_id
                LIMIT 1
            ");
            $stmtInsert = $pdo->prepare("
                INSERT INTO notas (avaliacao_id, aluno_id, valor, observacao)
                VALUES (:av_id, :aluno_id, :nota, :obs)
            ");
            $stmtUpdate = $pdo->prepare("
                UPDATE notas
                SET valor = :nota, observacao = :obs, atualizado_em = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmtDelete = $pdo->prepare("
                DELETE FROM notas
                WHERE id = :id
            ");

            foreach ($alunos as $aluno) {
                $alunoId = (int) $aluno['aluno_id'];
                $notaValidada = $notasValidadas[$alunoId] ?? null;

                $stmtCheck->execute([
                    'av_id'    => $av_id,
                    'aluno_id' => $alunoId
                ]);
                $notaExistente = $stmtCheck->fetch();

                if ($notaValidada !== null) {
                    if ($notaExistente) {
                        $stmtUpdate->execute([
                            'nota' => $notaValidada['nota'],
                            'obs'  => $notaValidada['obs'],
                            'id'   => $notaExistente['id']
                        ]);
                    } else {
                        $stmtInsert->execute([
                            'av_id'    => $av_id,
                            'aluno_id' => $alunoId,
                            'nota'     => $notaValidada['nota'],
                            'obs'      => $notaValidada['obs']
                        ]);
                    }
                } elseif ($notaExistente) {
                    $stmtDelete->execute(['id' => $notaExistente['id']]);
                }
            }

            $pdo->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/avaliacoes/index.php?sucesso=notas_salvas');
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Ocorreu um erro no banco de dados ao salvar as notas.';
        }
    } else {
        // Preserva valores enviados em caso de erro de validação
        foreach ($alunos as &$alunoRef) {
            $aid = (int) $alunoRef['aluno_id'];
            if (array_key_exists($aid, $notasEnviadas)) {
                $alunoRef['nota'] = $notasEnviadas[$aid];
            }
            if (array_key_exists($aid, $obsEnviadas)) {
                $alunoRef['observacao'] = $obsEnviadas[$aid];
            }
        }
        unset($alunoRef);
    }
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<style>
.notas-cards-984 {
    display: block;
}

.notas-tabela-984 {
    display: none;
}

@media (min-width: 984px) {
    .notas-cards-984 {
        display: none;
    }

    .notas-tabela-984 {
        display: block;
    }
}
</style>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Lançamento de Notas</h1>
                <p class="text-muted small mb-0">
                    Atribua a pontuação alcançada por cada aluno.
                </p>
            </div>
            <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Voltar
            </a>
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

        <!-- RESUMO E PLANILHA DE NOTAS -->
        <?php if ($avaliacao): ?>
            <div class="dashboard-panel mb-3 mb-md-4 border-success border-opacity-25">
                <div class="dashboard-panel-header bg-success bg-opacity-10">
                    <h2 class="h5 mb-0 text-success">Resumo da Avaliação</h2>
                </div>
                <div class="p-3 p-md-4">
                    <div class="row g-2 g-md-3">
                        <div class="col-12 col-md-6">
                            <dl class="row g-2 mb-0 small">
                                <dt class="col-4 text-secondary fw-normal">Título</dt>
                                <dd class="col-8 fw-semibold mb-0"><?= e($avaliacao['titulo']) ?></dd>

                                <dt class="col-4 text-secondary fw-normal">Turma</dt>
                                <dd class="col-8 fw-semibold mb-0"><?= e($avaliacao['turma_nome']) ?> (<?= e($avaliacao['ano_letivo']) ?>)</dd>

                                <dt class="col-4 text-secondary fw-normal">Disciplina</dt>
                                <dd class="col-8 fw-semibold mb-0"><?= e($avaliacao['disciplina_nome']) ?></dd>
                            </dl>
                        </div>
                        <div class="col-12 col-md-6">
                            <dl class="row g-2 mb-0 small">
                                <dt class="col-5 text-secondary fw-normal">Data</dt>
                                <dd class="col-7 fw-semibold font-monospace mb-0">
                                    <?= !empty($avaliacao['data_avaliacao']) ? date('d/m/Y', strtotime($avaliacao['data_avaliacao'])) : 'Não definida' ?>
                                </dd>

                                <dt class="col-5 text-secondary fw-normal">Valor Máximo</dt>
                                <dd class="col-7 fw-bold fs-6 text-success font-monospace mb-0">
                                    <?= e(rtrim(rtrim((string) $valorMaximo, '0'), '.')) ?> pontos
                                </dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            <div class="dashboard-panel">
                <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                    <h2 class="h5 mb-0">Planilha de Notas</h2>
                    <span class="badge text-bg-secondary"><?= count($alunos) ?> alunos</span>
                </div>

                <form method="POST" action="<?= BASE_URL ?>/avaliacoes/notas.php?id=<?= (int) $av_id ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <?php if (empty($alunos)): ?>
                        <div class="empty-state text-center py-5 px-3">
                            <i class="bi bi-people fs-1 text-secondary"></i>
                            <h6 class="mt-3">Nenhum aluno encontrado</h6>
                            <p class="text-muted mb-0">Não há alunos ativos ou notas registradas para esta turma.</p>
                        </div>
                    <?php else: ?>

                        <!-- ABAIXO DE 984PX: Cartões de lançamento -->
                        <div class="notas-cards-984">
                            <?php foreach ($alunos as $aluno): ?>
                                <?php
                                $alunoId = (int) $aluno['aluno_id'];
                                $alunoInativo = $aluno['matricula_status'] !== 'ativa';

                                $notaRaw = (string) ($aluno['nota'] ?? '');
                                $notaExibicao = $notaRaw !== ''
                                    ? (is_numeric($notaRaw) ? rtrim(rtrim($notaRaw, '0'), '.') : $notaRaw)
                                    : '';
                                ?>
                                <div class="p-3 border-bottom <?= $alunoInativo ? 'bg-warning-subtle bg-opacity-25' : '' ?>">
                                    <div class="mb-2">
                                        <div class="fw-semibold text-dark">
                                            <?= e($aluno['nome_completo']) ?>
                                            <?php if ($alunoInativo): ?>
                                                <span class="badge text-bg-warning ms-1">Inativo</span>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-secondary">Mat.: <?= e($aluno['matricula']) ?></small>
                                    </div>

                                    <div class="row g-2">
                                        <div class="col-5 col-sm-4">
                                            <label for="nota_mob_<?= $alunoId ?>" class="form-label small fw-semibold mb-1">
                                                Nota
                                            </label>
                                            <div class="input-group">
                                                <input
                                                    type="text"
                                                    inputmode="decimal"
                                                    class="form-control text-center fw-bold"
                                                    id="nota_mob_<?= $alunoId ?>"
                                                    name="notas[<?= $alunoId ?>]"
                                                    value="<?= e($notaExibicao) ?>"
                                                    placeholder="0,0"
                                                    aria-label="Nota do Aluno"
                                                >
                                                <span class="input-group-text bg-light text-secondary small">
                                                    /<?= e(rtrim(rtrim((string) $valorMaximo, '0'), '.')) ?>
                                                </span>
                                            </div>
                                        </div>

                                        <div class="col-7 col-sm-8">
                                            <label for="obs_mob_<?= $alunoId ?>" class="form-label small fw-semibold mb-1">
                                                Observação (opcional)
                                            </label>
                                            <input
                                                type="text"
                                                class="form-control"
                                                id="obs_mob_<?= $alunoId ?>"
                                                name="obs[<?= $alunoId ?>]"
                                                value="<?= e($aluno['observacao'] ?? '') ?>"
                                                placeholder="Ex: Não entregou anexos"
                                                maxlength="255"
                                            >
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- A PARTIR DE 984PX: Tabela completa -->
                        <div class="table-responsive notas-tabela-984">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Aluno / Matrícula</th>
                                        <th style="width: 160px;">Nota</th>
                                        <th>Observação Curta (opcional)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($alunos as $aluno): ?>
                                        <?php
                                        $alunoId = (int) $aluno['aluno_id'];
                                        $alunoInativo = $aluno['matricula_status'] !== 'ativa';

                                        $notaRaw = (string) ($aluno['nota'] ?? '');
                                        $notaExibicao = $notaRaw !== ''
                                            ? (is_numeric($notaRaw) ? rtrim(rtrim($notaRaw, '0'), '.') : $notaRaw)
                                            : '';
                                        ?>
                                        <tr <?= $alunoInativo ? 'class="table-warning"' : '' ?>>
                                            <td>
                                                <div class="fw-semibold">
                                                    <?= e($aluno['nome_completo']) ?>
                                                    <?php if ($alunoInativo): ?>
                                                        <span class="badge text-bg-warning ms-1">Inativo</span>
                                                    <?php endif; ?>
                                                </div>
                                                <small class="text-secondary">Mat: <?= e($aluno['matricula']) ?></small>
                                            </td>
                                            <td>
                                                <div class="input-group input-group-sm">
                                                    <input
                                                        type="text"
                                                        inputmode="decimal"
                                                        class="form-control text-center fw-bold"
                                                        name="notas[<?= $alunoId ?>]"
                                                        value="<?= e($notaExibicao) ?>"
                                                        placeholder="0,0"
                                                        aria-label="Nota do Aluno"
                                                    >
                                                    <span class="input-group-text bg-light text-secondary">
                                                        / <?= e(rtrim(rtrim((string) $valorMaximo, '0'), '.')) ?>
                                                    </span>
                                                </div>
                                            </td>
                                            <td>
                                                <input
                                                    type="text"
                                                    class="form-control form-control-sm"
                                                    name="obs[<?= $alunoId ?>]"
                                                    value="<?= e($aluno['observacao'] ?? '') ?>"
                                                    placeholder="Ex: Não entregou anexos"
                                                    maxlength="255"
                                                >
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                    <?php endif; ?>

                    <div class="form-actions p-3 p-md-4 bg-light border-top d-flex justify-content-end rounded-bottom">
                        <button type="submit" class="btn btn-success btn-lg" <?= empty($alunos) ? 'disabled' : '' ?>>
                            <i class="bi bi-save me-1"></i> Salvar Todas as Notas
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

    </div>
</main>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>