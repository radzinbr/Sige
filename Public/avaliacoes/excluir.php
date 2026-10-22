<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "avaliacoes";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: ' . BASE_URL . '/avaliacoes/index.php?erro=nao_encontrada');
    exit;
}

$erro = null;
$pdo = null;
$avaliacao = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmt = $pdo->prepare("
        SELECT 
            a.id, a.titulo, a.valor_maximo,
            t.nome AS turma_nome, t.ano_letivo,
            d.nome AS disciplina_nome,
            (SELECT COUNT(*) FROM notas n WHERE n.avaliacao_id = a.id) AS total_notas
        FROM avaliacoes a
        INNER JOIN disciplinas_turmas dt ON dt.id = a.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        WHERE a.id = :id
    ");
    $stmt->execute(['id' => $id]);
    $avaliacao = $stmt->fetch();

    if (!$avaliacao) {
        header('Location: ' . BASE_URL . '/avaliacoes/index.php?erro=nao_encontrada');
        exit;
    }

} catch (Throwable $e) {
    $erro = 'Não foi possível carregar os detalhes da avaliação.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erro = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if (!$erro && $pdo !== null) {
        try {
            // A tabela notas possui ON DELETE CASCADE. Apagar aqui limpa as notas automaticamente.
            $stmt = $pdo->prepare("DELETE FROM avaliacoes WHERE id = :id");
            $stmt->execute(['id' => $id]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: ' . BASE_URL . '/avaliacoes/index.php?sucesso=excluida');
            exit;

        } catch (Throwable $e) {
            $erro = 'Ocorreu um erro ao tentar excluir a avaliação. Tente novamente.';
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">
    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Excluir avaliação</h1>
            <p class="text-secondary mb-0">Remova uma prova e todas as notas lançadas nela.</p>
        </div>
        <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Voltar
        </a>
    </div>

    <?php if ($erro): ?>
        <div class="alert alert-danger" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= e($erro) ?>
        </div>
    <?php endif; ?>

    <?php if ($avaliacao && !$erro): ?>
        <div class="row">
            <div class="col-md-8 col-lg-6 mx-auto">
                <div class="dashboard-panel border-danger">
                    <div class="dashboard-panel-header text-danger bg-danger bg-opacity-10">
                        <h2 class="h5 mb-0"><i class="bi bi-exclamation-octagon me-2"></i> Confirmar Exclusão</h2>
                    </div>
                    <div class="p-4">
                        <p>Você está prestes a apagar permanentemente a avaliação abaixo.</p>
                        
                        <?php if ((int)$avaliacao['total_notas'] > 0): ?>
                            <div class="alert alert-warning text-dark">
                                <strong>Atenção:</strong> Existem <strong><?= (int)$avaliacao['total_notas'] ?> notas lançadas</strong> para esta avaliação. Ao excluí-la, o boletim dos alunos perderá essa nota.
                            </div>
                        <?php endif; ?>

                        <div class="card bg-light mb-4 border-0">
                            <div class="card-body">
                                <dl class="row mb-0">
                                    <dt class="col-sm-4 text-secondary">Avaliação</dt>
                                    <dd class="col-sm-8 fw-semibold"><?= e($avaliacao['titulo']) ?> (Max: <?= e((float)$avaliacao['valor_maximo']) ?> pts)</dd>

                                    <dt class="col-sm-4 text-secondary">Turma</dt>
                                    <dd class="col-sm-8"><?= e($avaliacao['turma_nome']) ?> (<?= e($avaliacao['ano_letivo']) ?>)</dd>

                                    <dt class="col-sm-4 text-secondary">Disciplina</dt>
                                    <dd class="col-sm-8"><?= e($avaliacao['disciplina_nome']) ?></dd>
                                </dl>
                            </div>
                        </div>

                        <form method="POST" action="<?= BASE_URL ?>/avaliacoes/excluir.php?id=<?= (int) $id ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            <div class="d-flex justify-content-end gap-2">
                                <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary">Cancelar</a>
                                <button type="submit" class="btn btn-danger">
                                    <i class="bi bi-trash me-1"></i> Apagar Definitivamente
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>