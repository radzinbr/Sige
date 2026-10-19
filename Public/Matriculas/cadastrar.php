```php
<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "matriculas";
function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$anoAtual = (int) date('Y');

$valores = [
    'aluno_id' => '',
    'turma_id' => '',
    'ano_letivo' => (string) $anoAtual,
    'data_matricula' => date('Y-m-d'),
    'status' => 'ativa',
    'observacoes' => ''
];

$alunos = [];
$turmas = [];
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Somente alunos ativos e não arquivados.
    $stmtAlunos = $pdo->query(
        "SELECT id, matricula, nome_completo
         FROM alunos
         WHERE status = 'ativo'
           AND excluido_em IS NULL
         ORDER BY nome_completo ASC"
    );

    $alunos = $stmtAlunos->fetchAll();

    // Somente turmas ativas e não arquivadas.
    $stmtTurmas = $pdo->query(
        "SELECT
            t.id,
            t.nome,
            t.ano_letivo,
            t.serie,
            t.turno,
            t.capacidade,
            (
                SELECT COUNT(*)
                FROM matriculas m
                WHERE m.turma_id = t.id
                  AND m.ano_letivo = t.ano_letivo
                  AND m.status = 'ativa'
            ) AS total_matriculados
         FROM turmas t
         WHERE t.status = 'ativa'
           AND t.excluido_em IS NULL
         ORDER BY t.ano_letivo DESC, t.nome ASC"
    );

    $turmas = $stmtTurmas->fetchAll();

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados necessários para a matrícula.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $valorPadrao) {
        $valores[$campo] = trim(
            (string) ($_POST[$campo] ?? $valorPadrao)
        );
    }

    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    // Validar aluno.
    $alunoId = filter_var(
        $valores['aluno_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($alunoId === false) {
        $erros[] = 'Selecione um aluno válido.';
    }

    // Validar turma.
    $turmaId = filter_var(
        $valores['turma_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($turmaId === false) {
        $erros[] = 'Selecione uma turma válida.';
    }

    // Validar ano letivo.
    $anoLetivo = filter_var(
        $valores['ano_letivo'],
        FILTER_VALIDATE_INT,
        ['options' => [
            'min_range' => 2000,
            'max_range' => 2155
        ]]
    );

    if ($anoLetivo === false) {
        $erros[] = 'Informe um ano letivo válido.';
    }

    // Validar data.
    $dataValida = false;

    if (
        preg_match(
            '/^(\d{4})-(\d{2})-(\d{2})$/',
            $valores['data_matricula'],
            $partes
        )
    ) {
        $dataValida = checkdate(
            (int) $partes[2],
            (int) $partes[3],
            (int) $partes[1]
        );
    }

    if (!$dataValida) {
        $erros[] = 'Informe uma data de matrícula válida.';
    }

    // Validar status inicial.
    if ($valores['status'] !== 'ativa') {
        $erros[] = 'Uma nova matrícula deve ser cadastrada como ativa.';
    }

    // Validar observações.
    if (mb_strlen($valores['observacoes'], 'UTF-8') > 65535) {
        $erros[] = 'O campo de observações é muito longo.';
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $pdo->beginTransaction();

            // Confirmar que o aluno continua ativo e não arquivado.
            $stmtAluno = $pdo->prepare(
                "SELECT id
                 FROM alunos
                 WHERE id = :id
                   AND status = 'ativo'
                   AND excluido_em IS NULL
                 FOR UPDATE"
            );

            $stmtAluno->execute(['id' => $alunoId]);

            if (!$stmtAluno->fetch()) {
                $erros[] = 'O aluno selecionado não está ativo ou foi arquivado.';
            }

            // Confirmar que a turma está ativa e corresponde ao ano letivo.
            $stmtTurma = $pdo->prepare(
                "SELECT id, capacidade
                 FROM turmas
                 WHERE id = :id
                   AND ano_letivo = :ano
                   AND status = 'ativa'
                   AND excluido_em IS NULL
                 FOR UPDATE"
            );

            $stmtTurma->execute([
                'id' => $turmaId,
                'ano' => $anoLetivo
            ]);

            $turma = $stmtTurma->fetch();

            if (!$turma) {
                $erros[] = 'A turma selecionada não está ativa ou não corresponde ao ano letivo informado.';
            }

            // Impedir outra matrícula do aluno no mesmo ano.
            // A verificação inclui matrículas canceladas, pois a tabela
            // possui uma restrição UNIQUE para aluno_id e ano_letivo.
            if (empty($erros)) {
                $stmtDuplicidade = $pdo->prepare(
                    "SELECT id
                     FROM matriculas
                     WHERE aluno_id = :aluno_id
                       AND ano_letivo = :ano
                     LIMIT 1"
                );

                $stmtDuplicidade->execute([
                    'aluno_id' => $alunoId,
                    'ano' => $anoLetivo
                ]);

                if ($stmtDuplicidade->fetch()) {
                    $erros[] = 'Este aluno já possui uma matrícula registrada para o ano letivo informado.';
                }
            }

            // Verificar capacidade da turma.
            if (empty($erros) && $turma) {
                if ($turma['capacidade'] !== null) {
                    $stmtCapacidade = $pdo->prepare(
                        "SELECT COUNT(*)
                         FROM matriculas
                         WHERE turma_id = :turma_id
                           AND ano_letivo = :ano
                           AND status = 'ativa'"
                    );

                    $stmtCapacidade->execute([
                        'turma_id' => $turmaId,
                        'ano' => $anoLetivo
                    ]);

                    $totalMatriculados = (int) $stmtCapacidade->fetchColumn();

                    if ($totalMatriculados >= (int) $turma['capacidade']) {
                        $erros[] = 'A turma selecionada atingiu sua capacidade máxima.';
                    }
                }
            }

            if (empty($erros)) {
                $sql = "INSERT INTO matriculas (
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
                            :data_matricula,
                            :status,
                            :observacoes
                        )";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    'aluno_id' => $alunoId,
                    'turma_id' => $turmaId,
                    'ano_letivo' => $anoLetivo,
                    'data_matricula' => $valores['data_matricula'],
                    'status' => 'ativa',
                    'observacoes' => $valores['observacoes'] !== ''
                        ? $valores['observacoes']
                        : null
                ]);

                $pdo->commit();

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header(
                    'Location: ' . BASE_URL .
                    '/matriculas/index.php?sucesso=cadastrada'
                );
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
                $erros[] = 'Já existe uma matrícula para este aluno no ano letivo informado.';
            } else {
                $erros[] = 'Não foi possível cadastrar a matrícula. Tente novamente.';
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erros[] = 'Ocorreu um erro ao processar a matrícula.';
        }
    }
}

function nomeTurnoCadastro(string $turno): string
{
    return match ($turno) {
        'manha' => 'Manhã',
        'tarde' => 'Tarde',
        'noite' => 'Noite',
        'integral' => 'Integral',
        default => $turno
    };
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Nova matrícula</h1>
            <p class="text-secondary mb-0">
                Vincule um aluno a uma turma.
            </p>
        </div>

        <a href="<?= BASE_URL ?>/matriculas/index.php"
           class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>
            Voltar
        </a>
    </div>

    <?php if (!empty($erros)): ?>
        <div class="alert alert-danger" role="alert">
            <strong>Não foi possível cadastrar a matrícula:</strong>

            <ul class="mb-0 mt-2">
                <?php foreach ($erros as $erro): ?>
                    <li><?= e($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (empty($alunos)): ?>
        <div class="alert alert-warning" role="alert">
            Não há alunos ativos disponíveis para matrícula.
            Cadastre ou reative um aluno antes de continuar.
        </div>
    <?php endif; ?>

    <?php if (empty($turmas)): ?>
        <div class="alert alert-warning" role="alert">
            Não há turmas ativas disponíveis.
            Cadastre ou reative uma turma antes de continuar.
        </div>
    <?php endif; ?>

    <div class="dashboard-panel">
        <div class="dashboard-panel-header">
            <h2 class="h5 mb-0">Dados da matrícula</h2>
        </div>

        <div class="p-4">
            <form method="POST"
                  action="<?= BASE_URL ?>/matriculas/cadastrar.php">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION['csrf_token']) ?>">

                <div class="form-section-title mb-3">
                    Aluno e turma
                </div>

                <div class="row g-3">

                    <div class="col-md-6">
                        <label for="aluno_id" class="form-label">
                            Aluno *
                        </label>

                        <select class="form-select"
                                id="aluno_id"
                                name="aluno_id"
                                required>
                            <option value="">Selecione um aluno</option>

                            <?php foreach ($alunos as $aluno): ?>
                                <option
                                    value="<?= (int) $aluno['id'] ?>"
                                    <?= $valores['aluno_id'] == $aluno['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($aluno['nome_completo']) ?>
                                    — <?= e($aluno['matricula']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="turma_id" class="form-label">
                            Turma *
                        </label>

                        <select class="form-select"
                                id="turma_id"
                                name="turma_id"
                                required>
                            <option value="">Selecione uma turma</option>

                            <?php foreach ($turmas as $turma): ?>
                                <?php
                                $capacidade = $turma['capacidade'];

                                $lotada = $capacidade !== null
                                    && (int) $turma['total_matriculados'] >= (int) $capacidade;
                                ?>

                                <option
                                    value="<?= (int) $turma['id'] ?>"
                                    data-ano="<?= (int) $turma['ano_letivo'] ?>"
                                    <?= $valores['turma_id'] == $turma['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($turma['nome']) ?>
                                    — <?= e($turma['ano_letivo']) ?>
                                    — <?= e($turma['serie'] ?? 'Série não informada') ?>
                                    — <?= e(nomeTurnoCadastro($turma['turno'])) ?>
                                    <?php if ($capacidade !== null): ?>
                                        (<?= (int) $turma['total_matriculados'] ?>/<?= (int) $capacidade ?> vagas)
                                    <?php endif; ?>
                                    <?= $lotada ? ' — LOTADA' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <div class="form-text">
                            O ano letivo da turma deve corresponder ao ano da matrícula.
                            A disponibilidade de vagas será verificada ao salvar.
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label for="ano_letivo" class="form-label">
                            Ano letivo *
                        </label>

                        <input
                            type="number"
                            class="form-control"
                            id="ano_letivo"
                            name="ano_letivo"
                            min="2000"
                            max="2155"
                            value="<?= e($valores['ano_letivo']) ?>"
                            required
                        >
                    </div>

                    <div class="col-md-4">
                        <label for="data_matricula" class="form-label">
                            Data da matrícula *
                        </label>

                        <input
                            type="date"
                            class="form-control"
                            id="data_matricula"
                            name="data_matricula"
                            value="<?= e($valores['data_matricula']) ?>"
                            required
                        >
                    </div>

                    <div class="col-md-4">
                        <label for="status" class="form-label">
                            Situação inicial
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            value="Ativa"
                            disabled
                        >

                        <input type="hidden" name="status" value="ativa">
                    </div>

                    <div class="col-12">
                        <label for="observacoes" class="form-label">
                            Observações
                        </label>

                        <textarea
                            class="form-control"
                            id="observacoes"
                            name="observacoes"
                            rows="4"
                            placeholder="Informações adicionais, se necessário"
                        ><?= e($valores['observacoes']) ?></textarea>
                    </div>

                </div>

                <div class="form-actions d-flex justify-content-end gap-2 mt-4">
                    <a href="<?= BASE_URL ?>/matriculas/index.php"
                       class="btn btn-outline-secondary">
                        Cancelar
                    </a>

                    <button
                        type="submit"
                        class="btn btn-primary"
                        <?= empty($alunos) || empty($turmas) ? 'disabled' : '' ?>
                    >
                        <i class="bi bi-check-lg me-1"></i>
                        Cadastrar matrícula
                    </button>
                </div>

            </form>
        </div>
    </div>

</div>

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

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>