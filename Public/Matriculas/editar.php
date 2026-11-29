<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'matriculas';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function nomeTurnoEditar(string $turno): string
{
    return match ($turno) {
        'manha'    => 'Manhã',
        'tarde'    => 'Tarde',
        'noite'    => 'Noite',
        'integral' => 'Integral',
        default    => $turno
    };
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: ' . BASE_URL . '/matriculas/index.php?erro=nao_encontrada');
    exit;
}

$valores = [
    'aluno_id'       => '',
    'turma_id'       => '',
    'ano_letivo'     => '',
    'data_matricula' => '',
    'status'         => 'ativa',
    'observacoes'    => ''
];

$alunos = [];
$turmas = [];
$erros = [];
$pdo = null;
$matriculaAtual = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmtMatricula = $pdo->prepare("
        SELECT id, aluno_id, turma_id, ano_letivo, data_matricula, status, observacoes
        FROM matriculas
        WHERE id = :id
        LIMIT 1
    ");
    $stmtMatricula->execute(['id' => $id]);
    $matriculaAtual = $stmtMatricula->fetch();

    if (!$matriculaAtual) {
        header('Location: ' . BASE_URL . '/matriculas/index.php?erro=nao_encontrada');
        exit;
    }

    $stmtAlunos = $pdo->prepare("
        SELECT id, matricula, nome_completo, status, excluido_em
        FROM alunos
        WHERE (status = 'ativo' AND excluido_em IS NULL)
           OR id = :id_atual
        ORDER BY nome_completo ASC
    ");
    $stmtAlunos->execute(['id_atual' => $matriculaAtual['aluno_id']]);
    $alunos = $stmtAlunos->fetchAll();

    $stmtTurmas = $pdo->prepare("
        SELECT
            t.id,
            t.nome,
            t.ano_letivo,
            t.serie,
            t.turno,
            t.capacidade,
            t.status,
            t.excluido_em,
            (
                SELECT COUNT(*)
                FROM matriculas m
                INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
                WHERE m.turma_id = t.id
                  AND m.ano_letivo = t.ano_letivo
                  AND m.status = 'ativa'
                  AND m.id != :id_matricula
            ) AS ocupacao_outros
        FROM turmas t
        WHERE (t.status = 'ativa' AND t.excluido_em IS NULL)
           OR t.id = :id_atual
        ORDER BY t.ano_letivo DESC, t.nome ASC
    ");
    $stmtTurmas->execute([
        'id_atual'     => $matriculaAtual['turma_id'],
        'id_matricula' => $id
    ]);
    $turmas = $stmtTurmas->fetchAll();

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados para edição.';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $matriculaAtual !== null) {
    $valores = [
        'aluno_id'       => (string) ($matriculaAtual['aluno_id'] ?? ''),
        'turma_id'       => (string) ($matriculaAtual['turma_id'] ?? ''),
        'ano_letivo'     => (string) ($matriculaAtual['ano_letivo'] ?? ''),
        'data_matricula' => (string) ($matriculaAtual['data_matricula'] ?? ''),
        'status'         => (string) ($matriculaAtual['status'] ?? 'ativa'),
        'observacoes'    => (string) ($matriculaAtual['observacoes'] ?? '')
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $matriculaAtual !== null) {
    $valores = [
        'aluno_id'       => trim((string) ($_POST['aluno_id'] ?? '')),
        'turma_id'       => trim((string) ($_POST['turma_id'] ?? '')),
        'ano_letivo'     => trim((string) ($_POST['ano_letivo'] ?? '')),
        'data_matricula' => trim((string) ($_POST['data_matricula'] ?? '')),
        'status'         => trim((string) ($_POST['status'] ?? '')),
        'observacoes'    => trim((string) ($_POST['observacoes'] ?? ''))
    ];

    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    $alunoId = filter_var(
        $valores['aluno_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($alunoId === false) {
        $erros[] = 'Selecione um aluno válido.';
    }

    $turmaId = filter_var(
        $valores['turma_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($turmaId === false) {
        $erros[] = 'Selecione uma turma válida.';
    }

    $anoLetivo = filter_var(
        $valores['ano_letivo'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 2000, 'max_range' => 2155]]
    );
    if ($anoLetivo === false) {
        $erros[] = 'Informe um ano letivo válido.';
    }

    $dataValida = false;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valores['data_matricula'], $partes)) {
        $dataValida = checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]);
    }
    if (!$dataValida) {
        $erros[] = 'Informe uma data de matrícula válida.';
    }

    $statusPermitidos = ['ativa', 'trancada', 'cancelada', 'concluida'];
    if (!in_array($valores['status'], $statusPermitidos, true)) {
        $erros[] = 'Situação da matrícula inválida.';
    }

    if (mb_strlen($valores['observacoes'], 'UTF-8') > 65535) {
        $erros[] = 'O campo de observações é muito longo.';
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $pdo->beginTransaction();

            $stmtAluno = $pdo->prepare("
                SELECT id, status, excluido_em
                FROM alunos
                WHERE id = :id
                FOR UPDATE
            ");
            $stmtAluno->execute(['id' => $alunoId]);
            $alunoDb = $stmtAluno->fetch();

            if (!$alunoDb) {
                $erros[] = 'O aluno selecionado não foi encontrado no sistema.';
            } elseif ($valores['status'] === 'ativa' && ($alunoDb['excluido_em'] !== null || $alunoDb['status'] !== 'ativo')) {
                $erros[] = 'Não é possível manter a matrícula ativa para um aluno inativo ou arquivado.';
            }

            $stmtTurma = $pdo->prepare("
                SELECT id, capacidade
                FROM turmas
                WHERE id = :id
                  AND ano_letivo = :ano
                FOR UPDATE
            ");
            $stmtTurma->execute([
                'id'  => $turmaId,
                'ano' => $anoLetivo
            ]);
            $turma = $stmtTurma->fetch();

            if (!$turma) {
                $erros[] = 'A turma selecionada não foi encontrada ou o ano letivo não corresponde.';
            }

            if (empty($erros)) {
                $stmtDuplicidade = $pdo->prepare("
                    SELECT id
                    FROM matriculas
                    WHERE aluno_id = :aluno_id
                      AND ano_letivo = :ano
                      AND id != :id_matricula
                    LIMIT 1
                ");
                $stmtDuplicidade->execute([
                    'aluno_id'     => $alunoId,
                    'ano'          => $anoLetivo,
                    'id_matricula' => $id
                ]);

                if ($stmtDuplicidade->fetch()) {
                    $erros[] = 'Este aluno já possui uma matrícula registrada para o ano letivo informado em outra turma.';
                }
            }

            if (empty($erros) && $turma && $valores['status'] === 'ativa') {
                if ($turma['capacidade'] !== null) {
                    $stmtCapacidade = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM matriculas m
                        INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
                        WHERE m.turma_id = :turma_id
                          AND m.ano_letivo = :ano
                          AND m.status = 'ativa'
                          AND m.id != :id_matricula
                    ");
                    $stmtCapacidade->execute([
                        'turma_id'     => $turmaId,
                        'ano'          => $anoLetivo,
                        'id_matricula' => $id
                    ]);
                    $totalMatriculados = (int) $stmtCapacidade->fetchColumn();

                    if ($totalMatriculados >= (int) $turma['capacidade']) {
                        $erros[] = 'Não é possível ativar esta matrícula pois a turma atingiu a capacidade máxima.';
                    }
                }
            }

            if (empty($erros)) {
                $sql = "
                    UPDATE matriculas
                    SET aluno_id = :aluno_id,
                        turma_id = :turma_id,
                        ano_letivo = :ano_letivo,
                        data_matricula = :data_matricula,
                        status = :status,
                        observacoes = :observacoes
                    WHERE id = :id
                ";

                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'aluno_id'       => $alunoId,
                    'turma_id'       => $turmaId,
                    'ano_letivo'     => $anoLetivo,
                    'data_matricula' => $valores['data_matricula'],
                    'status'         => $valores['status'],
                    'observacoes'    => $valores['observacoes'] !== '' ? $valores['observacoes'] : null,
                    'id'             => $id
                ]);

                $pdo->commit();
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: ' . BASE_URL . '/matriculas/index.php?sucesso=atualizada');
                exit;
            }

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                $erros[] = 'Conflito de dados. Verifique se a matrícula já não está registrada.';
            } else {
                $erros[] = 'Não foi possível atualizar a matrícula. Erro de banco de dados.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Ocorreu um erro inesperado ao processar a atualização.';
        }
    }
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Editar matrícula</h1>
                <p class="text-muted small mb-0">
                    Altere os dados, mude a turma ou atualize a situação da matrícula.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/matriculas/index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>
                Voltar
            </a>
        </div>

        <!-- MENSAGENS DE ERRO -->
        <?php if (!empty($erros)): ?>
            <div class="alert alert-danger" role="alert">
                <strong>Não foi possível atualizar a matrícula:</strong>
                <ul class="mb-0 mt-2 ps-3">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- FORMULÁRIO DE EDIÇÃO -->
        <?php if ($matriculaAtual): ?>
            <div class="dashboard-panel">
                <div class="dashboard-panel-header">
                    <h2 class="h5 mb-0">Dados da matrícula #<?= (int) $id ?></h2>
                </div>

                <div class="p-3 p-md-4">
                    <form method="POST" action="<?= BASE_URL ?>/matriculas/editar.php?id=<?= (int) $id ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                        <div class="form-section-title mb-3">
                            Aluno e turma
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="aluno_id" class="form-label">Aluno *</label>
                                <select class="form-select" id="aluno_id" name="aluno_id" required>
                                    <option value="">Selecione um aluno</option>
                                    <?php foreach ($alunos as $aluno): ?>
                                        <?php
                                        $statusAviso = '';
                                        if ($aluno['excluido_em'] !== null) {
                                            $statusAviso = ' (Arquivado)';
                                        } elseif ($aluno['status'] !== 'ativo') {
                                            $statusAviso = ' (Inativo)';
                                        }
                                        ?>
                                        <option value="<?= (int) $aluno['id'] ?>" <?= (string) $valores['aluno_id'] === (string) $aluno['id'] ? 'selected' : '' ?>>
                                            <?= e($aluno['nome_completo']) ?> — <?= e($aluno['matricula']) ?><?= e($statusAviso) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="turma_id" class="form-label">Turma *</label>
                                <select class="form-select" id="turma_id" name="turma_id" required>
                                    <option value="">Selecione uma turma</option>
                                    <?php foreach ($turmas as $turma): ?>
                                        <?php
                                        $capacidade = $turma['capacidade'];
                                        $lotada = $capacidade !== null && (int) $turma['ocupacao_outros'] >= (int) $capacidade;

                                        $statusAviso = '';
                                        if ($turma['excluido_em'] !== null) {
                                            $statusAviso = ' (Arquivada)';
                                        } elseif ($turma['status'] !== 'ativa') {
                                            $statusAviso = ' (Inativa)';
                                        }
                                        ?>
                                        <option
                                            value="<?= (int) $turma['id'] ?>"
                                            data-ano="<?= (int) $turma['ano_letivo'] ?>"
                                            <?= (string) $valores['turma_id'] === (string) $turma['id'] ? 'selected' : '' ?>
                                        >
                                            <?= e($turma['nome']) ?> — <?= e($turma['ano_letivo']) ?>
                                            — <?= e($turma['serie'] ?? 'Série não informada') ?>
                                            — <?= e(nomeTurnoEditar($turma['turno'])) ?>
                                            <?php if ($capacidade !== null): ?>
                                                (<?= (int) $turma['ocupacao_outros'] ?>/<?= (int) $capacidade ?> vagas)
                                            <?php endif; ?>
                                            <?= $lotada ? ' — LOTADA' : '' ?>
                                            <?= e($statusAviso) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">
                                    O ano letivo da turma será atualizado no campo abaixo caso você altere a turma.
                                </div>
                            </div>

                            <div class="col-12 col-sm-6 col-md-4">
                                <label for="ano_letivo" class="form-label">Ano letivo *</label>
                                <input
                                    type="number"
                                    class="form-control"
                                    id="ano_letivo"
                                    name="ano_letivo"
                                    inputmode="numeric"
                                    min="2000"
                                    max="2155"
                                    value="<?= e($valores['ano_letivo']) ?>"
                                    required
                                    readonly
                                >
                                <div class="form-text">Vinculado automaticamente à turma escolhida.</div>
                            </div>

                            <div class="col-12 col-sm-6 col-md-4">
                                <label for="data_matricula" class="form-label">Data da matrícula *</label>
                                <input
                                    type="date"
                                    class="form-control"
                                    id="data_matricula"
                                    name="data_matricula"
                                    value="<?= e($valores['data_matricula']) ?>"
                                    required
                                >
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="status" class="form-label">Situação *</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="ativa" <?= $valores['status'] === 'ativa' ? 'selected' : '' ?>>Ativa</option>
                                    <option value="trancada" <?= $valores['status'] === 'trancada' ? 'selected' : '' ?>>Trancada</option>
                                    <option value="cancelada" <?= $valores['status'] === 'cancelada' ? 'selected' : '' ?>>Cancelada</option>
                                    <option value="concluida" <?= $valores['status'] === 'concluida' ? 'selected' : '' ?>>Concluída</option>
                                </select>
                            </div>

                            <div class="col-12">
                                <label for="observacoes" class="form-label">Observações</label>
                                <textarea
                                    class="form-control"
                                    id="observacoes"
                                    name="observacoes"
                                    rows="4"
                                    placeholder="Informações adicionais, se necessário"
                                ><?= e($valores['observacoes']) ?></textarea>
                            </div>
                        </div>

                        <div class="form-actions d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                            <a href="<?= BASE_URL ?>/matriculas/index.php" class="btn btn-outline-secondary">
                                Cancelar
                            </a>
                            <button type="submit" class="btn btn-primary" <?= empty($alunos) || empty($turmas) ? 'disabled' : '' ?>>
                                <i class="bi bi-save me-1"></i>
                                Salvar alterações
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const turmaSelect = document.getElementById('turma_id');
    const anoInput = document.getElementById('ano_letivo');

    if (!turmaSelect || !anoInput) {
        return;
    }

    turmaSelect.addEventListener('change', function () {
        const opcao = turmaSelect.options[turmaSelect.selectedIndex];
        const anoTurma = opcao ? opcao.dataset.ano : '';

        if (anoTurma) {
            anoInput.value = anoTurma;
        }
    });
});
</script>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>