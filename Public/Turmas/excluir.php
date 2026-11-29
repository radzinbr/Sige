<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'turmas';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: ' . BASE_URL . '/turmas/index.php?erro=id_invalido');
    exit;
}

$erro = null;
$pdo = null;
$turma = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Busca a turma garantindo que ela ainda não esteja excluída e conta os alunos ativos
    $stmt = $pdo->prepare("
        SELECT
            t.id,
            t.nome,
            t.ano_letivo,
            t.serie,
            t.turno,
            t.sala,
            COUNT(
                DISTINCT CASE
                    WHEN m.status = 'ativa' AND a.excluido_em IS NULL
                    THEN m.aluno_id
                END
            ) AS total_alunos
        FROM turmas t
        LEFT JOIN matriculas m ON m.turma_id = t.id
        LEFT JOIN alunos a ON a.id = m.aluno_id
        WHERE t.id = :id AND t.excluido_em IS NULL
        GROUP BY t.id, t.nome, t.ano_letivo, t.serie, t.turno, t.sala
    ");
    $stmt->execute(['id' => $id]);
    $turma = $stmt->fetch();

    if (!$turma) {
        header('Location: ' . BASE_URL . '/turmas/index.php?erro=nao_encontrada');
        exit;
    }

} catch (Throwable $e) {
    $erro = 'Não foi possível carregar os detalhes da turma.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erro = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if (!$erro && $pdo !== null) {
        try {
            // Exclusão lógica (RN05)
            $sql = "
                UPDATE turmas
                SET status = 'inativa',
                    excluido_em = CURRENT_TIMESTAMP
                WHERE id = :id AND excluido_em IS NULL
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['id' => $id]);

            if ($stmt->rowCount() === 0) {
                $erro = 'A turma já foi removida ou não foi encontrada.';
            } else {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header('Location: ' . BASE_URL . '/turmas/index.php?sucesso=excluida');
                exit;
            }

        } catch (Throwable $e) {
            $erro = 'Ocorreu um erro ao tentar excluir a turma. Tente novamente.';
        }
    }
}

function nomeTurnoExcluirTurma(string $turno): string
{
    return match ($turno) {
        'manha'    => 'Manhã',
        'tarde'    => 'Tarde',
        'noite'    => 'Noite',
        'integral' => 'Integral',
        default    => ucfirst($turno)
    };
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Excluir turma</h1>
                <p class="text-muted small mb-0">
                    Arquive a turma selecionada mantendo o histórico escolar preservado.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/turmas/index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Voltar
            </a>
        </div>

        <!-- ALERTA DE ERRO -->
        <?php if ($erro !== null): ?>
            <div class="alert alert-danger" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <?= e($erro) ?>
            </div>
        <?php endif; ?>

        <!-- CARTÃO DE CONFIRMAÇÃO -->
        <?php if ($turma): ?>
            <div class="row justify-content-center">
                <div class="col-12 col-md-8 col-lg-6">
                    <div class="dashboard-panel border-danger">
                        <div class="dashboard-panel-header text-danger bg-danger bg-opacity-10">
                            <h2 class="h5 mb-0">
                                <i class="bi bi-exclamation-triangle me-2"></i>
                                Confirmação de Exclusão
                            </h2>
                        </div>

                        <div class="p-3 p-md-4">
                            <p class="mb-3">
                                Você está prestes a excluir esta turma do sistema.
                            </p>

                            <div class="card bg-light mb-3 mb-md-4 border-0">
                                <div class="card-body p-3">
                                    <dl class="row g-2 mb-0 small">
                                        <dt class="col-4 text-secondary">Nome</dt>
                                        <dd class="col-8 fw-semibold text-dark mb-0"><?= e($turma['nome']) ?></dd>

                                        <dt class="col-4 text-secondary">Ano letivo</dt>
                                        <dd class="col-8 font-monospace mb-0"><?= e($turma['ano_letivo']) ?></dd>

                                        <dt class="col-4 text-secondary">Série</dt>
                                        <dd class="col-8 mb-0"><?= e($turma['serie'] ?: 'Não informada') ?></dd>

                                        <dt class="col-4 text-secondary">Turno</dt>
                                        <dd class="col-8 mb-0"><?= e(nomeTurnoExcluirTurma($turma['turno'])) ?></dd>

                                        <dt class="col-4 text-secondary">Sala</dt>
                                        <dd class="col-8 mb-0"><?= e($turma['sala'] ?: 'Não informada') ?></dd>

                                        <dt class="col-4 text-secondary">Alunos ativos</dt>
                                        <dd class="col-8 mb-0">
                                            <?= (int) $turma['total_alunos'] ?>
                                            <?= (int) $turma['total_alunos'] === 1 ? 'aluno matriculado' : 'alunos matriculados' ?>
                                        </dd>
                                    </dl>
                                </div>
                            </div>

                            <div class="alert alert-warning small mb-4" role="alert">
                                <strong>Atenção:</strong> Esta é uma exclusão lógica. A turma será arquivada e não aparecerá mais como opção em novos cadastros de matrícula ou disciplinas, mas o histórico passado será preservado no banco de dados.
                            </div>

                            <form method="POST" action="<?= BASE_URL ?>/turmas/excluir.php?id=<?= (int) $turma['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                                <div class="form-actions d-flex justify-content-end gap-2 pt-3 border-top">
                                    <a href="<?= BASE_URL ?>/turmas/index.php" class="btn btn-outline-secondary">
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

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>