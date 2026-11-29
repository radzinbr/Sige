<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'alunos';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (!$id || $id <= 0)) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
}

if (!$id || $id <= 0) {
    header('Location: ' . BASE_URL . '/alunos/index.php?erro=id_invalido');
    exit;
}

$erro = null;
$pdo = null;
$aluno = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Busca o aluno ativo e sua turma atual (se houver), garantindo que não esteja excluído
    $stmt = $pdo->prepare("
        SELECT
            a.id,
            a.nome_completo,
            a.matricula,
            t.nome AS turma_nome,
            t.ano_letivo
        FROM alunos a
        LEFT JOIN matriculas m
            ON m.aluno_id = a.id
            AND m.status = 'ativa'
        LEFT JOIN turmas t
            ON t.id = m.turma_id
        WHERE a.id = :id
          AND a.excluido_em IS NULL
        LIMIT 1
    ");
    $stmt->execute(['id' => $id]);
    $aluno = $stmt->fetch();

    if (!$aluno) {
        header('Location: ' . BASE_URL . '/alunos/index.php?erro=nao_encontrado');
        exit;
    }

} catch (Throwable $e) {
    $erro = 'Não foi possível carregar os detalhes do aluno.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aluno !== null && $pdo !== null) {
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erro = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if ($erro === null) {
        try {
            $pdo->beginTransaction();

            // 1. Exclusão lógica do aluno
            $stmtAluno = $pdo->prepare("
                UPDATE alunos
                SET excluido_em = CURRENT_TIMESTAMP
                WHERE id = :id
                  AND excluido_em IS NULL
            ");
            $stmtAluno->execute(['id' => $id]);

            // 2. Cancela matrícula ativa vigente, preservando o histórico no banco
            $stmtMatricula = $pdo->prepare("
                UPDATE matriculas
                SET status = 'cancelada'
                WHERE aluno_id = :id
                  AND status = 'ativa'
            ");
            $stmtMatricula->execute(['id' => $id]);

            $pdo->commit();

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/alunos/index.php?sucesso=excluido');
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erro = 'Ocorreu um erro ao tentar excluir o aluno. Tente novamente.';
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Excluir aluno</h1>
                <p class="text-muted small mb-0">
                    Arquive o cadastro selecionado sem apagar o histórico escolar.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/alunos/index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>
                Voltar
            </a>
        </div>

        <!-- ALERTA DE ERRO -->
        <?php if ($erro !== null): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <?= e($erro) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
            </div>
        <?php endif; ?>

        <!-- CARTÃO DE CONFIRMAÇÃO -->
        <?php if ($aluno !== null): ?>
            <?php
            $inicial = mb_strtoupper(mb_substr($aluno['nome_completo'], 0, 1, 'UTF-8'), 'UTF-8');
            ?>
            <div class="row justify-content-center">
                <div class="col-12 col-md-9 col-lg-7 col-xl-6">
                    <div class="dashboard-panel border-danger">

                        <div class="dashboard-panel-header text-danger bg-danger bg-opacity-10 d-flex flex-row justify-content-between align-items-center">
                            <h2 class="h5 mb-0">
                                <i class="bi bi-exclamation-triangle me-2"></i>
                                Confirmação de exclusão
                            </h2>
                        </div>

                        <div class="p-3 p-md-4">
                            <p class="text-secondary mb-3">
                                Você está prestes a arquivar o cadastro deste aluno no sistema:
                            </p>

                            <!-- RESUMO DO ALUNO -->
                            <div class="card bg-light border-0 mb-3">
                                <div class="card-body p-3">
                                    <div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom">
                                        <div
                                            class="rounded-circle bg-danger-subtle text-danger fw-bold d-flex align-items-center justify-content-center flex-shrink-0"
                                            style="width: 44px; height: 44px; font-size: 1.1rem;"
                                        >
                                            <?= e($inicial) ?>
                                        </div>
                                        <div class="overflow-hidden">
                                            <div class="fw-bold text-dark text-truncate">
                                                <?= e($aluno['nome_completo']) ?>
                                            </div>
                                            <small class="font-monospace text-muted">
                                                Matrícula: <?= e($aluno['matricula']) ?>
                                            </small>
                                        </div>
                                    </div>

                                    <dl class="row small mb-0">
                                        <dt class="col-5 col-sm-4 text-secondary">Turma atual</dt>
                                        <dd class="col-7 col-sm-8 mb-0 fw-medium">
                                            <?php if (!empty($aluno['turma_nome'])): ?>
                                                <?= e($aluno['turma_nome']) ?> (<?= e($aluno['ano_letivo']) ?>)
                                            <?php else: ?>
                                                <span class="text-muted fst-italic">Sem turma ativa</span>
                                            <?php endif; ?>
                                        </dd>
                                    </dl>
                                </div>
                            </div>

                            <!-- AVISO DE EXCLUSÃO LÓGICA -->
                            <div class="alert alert-warning small mb-4" role="alert">
                                <strong>Atenção:</strong> Esta é uma exclusão lógica. O aluno será ocultado das listagens e sua matrícula ativa será encerrada, mas todo o histórico de notas e chamadas anteriores permanecerá preservado no banco de dados.
                            </div>

                            <!-- FORMULÁRIO DE CONFIRMAÇÃO -->
                            <form method="POST" action="<?= BASE_URL ?>/alunos/excluir.php?id=<?= (int) $aluno['id'] ?>">
                                <input type="hidden" name="id" value="<?= (int) $aluno['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                                <div class="form-actions d-flex justify-content-end gap-2 pt-3 border-top">
                                    <a href="<?= BASE_URL ?>/alunos/index.php" class="btn btn-outline-secondary">
                                        Cancelar
                                    </a>

                                    <button type="submit" class="btn btn-danger">
                                        <i class="bi bi-trash me-1"></i>
                                        Confirmar exclusão
                                    </button>
                                </div>
                            </form>
                        </div>

                    </div>
                </div>
            </div>
        <?php endif; ?>

    </div>
</main>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>