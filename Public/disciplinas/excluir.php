<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'disciplinas';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: ' . BASE_URL . '/disciplinas/index.php?erro=nao_encontrada');
    exit;
}

$erros = [];
$pdo = null;
$disciplina = null;
$totalVinculosAtivos = 0;

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmt = $pdo->prepare("
        SELECT
            d.id,
            d.nome,
            d.descricao,
            d.carga_horaria,
            d.status,
            (
                SELECT COUNT(*)
                FROM disciplinas_turmas dt
                INNER JOIN turmas t ON t.id = dt.turma_id AND t.excluido_em IS NULL
                WHERE dt.disciplina_id = d.id
                  AND t.status = 'ativa'
            ) AS vinculos_ativos
        FROM disciplinas d
        WHERE d.id = :id
          AND d.excluido_em IS NULL
        LIMIT 1
    ");
    $stmt->execute(['id' => $id]);
    $disciplina = $stmt->fetch();

    if (!$disciplina) {
        header('Location: ' . BASE_URL . '/disciplinas/index.php?erro=nao_encontrada');
        exit;
    }

    $totalVinculosAtivos = (int) ($disciplina['vinculos_ativos'] ?? 0);

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados da disciplina.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $disciplina !== null) {
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if ($totalVinculosAtivos > 0) {
        $erros[] = 'Não é possível remover esta disciplina enquanto ela estiver vinculada a turmas ativas.';
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $stmtDelete = $pdo->prepare("
                UPDATE disciplinas
                SET status = 'inativa',
                    excluido_em = CURRENT_TIMESTAMP,
                    atualizado_em = CURRENT_TIMESTAMP
                WHERE id = :id
                  AND excluido_em IS NULL
            ");
            $stmtDelete->execute(['id' => $id]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/disciplinas/index.php?sucesso=excluida');
            exit;

        } catch (Throwable $e) {
            $erros[] = 'Não foi possível remover a disciplina. Tente novamente.';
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
                <h1 class="h3 fw-bold mb-1">Remover disciplina</h1>
                <p class="text-muted small mb-0">
                    Confirme o arquivamento da disciplina selecionada.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/disciplinas/index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>
                Voltar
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

        <!-- CONFIRMAÇÃO DE EXCLUSÃO -->
        <?php if ($disciplina): ?>
            <?php
            $carga = $disciplina['carga_horaria'] !== null && $disciplina['carga_horaria'] !== ''
                ? (int) $disciplina['carga_horaria'] . 'h'
                : 'Não informada';
            ?>
            <div class="dashboard-panel border-danger border-opacity-25">
                <div class="dashboard-panel-header bg-danger bg-opacity-10">
                    <h2 class="h5 mb-0 text-danger">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        Confirmar remoção
                    </h2>
                </div>

                <div class="p-3 p-md-4">
                    <?php if ($totalVinculosAtivos > 0): ?>
                        <div class="alert alert-warning mb-3" role="alert">
                            <strong>Atenção:</strong> Esta disciplina está vinculada a
                            <strong><?= $totalVinculosAtivos ?></strong>
                            <?= $totalVinculosAtivos === 1 ? 'turma ativa' : 'turmas ativas' ?>.
                            Remova os vínculos nas turmas antes de arquivá-la.
                        </div>
                    <?php else: ?>
                        <p class="mb-3">
                            Tem certeza de que deseja remover a disciplina abaixo? O registro será arquivado e deixará de aparecer nas seleções de novas turmas, preservando o histórico de chamadas e avaliações anteriores.
                        </p>
                    <?php endif; ?>

                    <div class="border rounded-3 p-3 bg-light mb-4">
                        <dl class="row g-2 mb-0 small">
                            <dt class="col-4 col-sm-3 text-secondary">Disciplina:</dt>
                            <dd class="col-8 col-sm-9 fw-semibold text-dark mb-1">
                                <?= e($disciplina['nome']) ?>
                            </dd>

                            <dt class="col-4 col-sm-3 text-secondary">Carga horária:</dt>
                            <dd class="col-8 col-sm-9 font-monospace mb-1">
                                <?= e($carga) ?>
                            </dd>

                            <dt class="col-4 col-sm-3 text-secondary">Status atual:</dt>
                            <dd class="col-8 col-sm-9 mb-1">
                                <span class="badge text-bg-<?= ($disciplina['status'] ?? '') === 'ativa' ? 'success' : 'secondary' ?>">
                                    <?= ($disciplina['status'] ?? '') === 'ativa' ? 'Ativa' : 'Inativa' ?>
                                </span>
                            </dd>

                            <?php if (!empty($disciplina['descricao'])): ?>
                                <dt class="col-4 col-sm-3 text-secondary">Descrição:</dt>
                                <dd class="col-8 col-sm-9 text-secondary mb-0">
                                    <?= e($disciplina['descricao']) ?>
                                </dd>
                            <?php endif; ?>
                        </dl>
                    </div>

                    <form method="POST" action="<?= BASE_URL ?>/disciplinas/excluir.php?id=<?= (int) $id ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                        <div class="form-actions d-flex justify-content-end gap-2 pt-3 border-top">
                            <a href="<?= BASE_URL ?>/disciplinas/index.php" class="btn btn-outline-secondary">
                                Cancelar
                            </a>

                            <button
                                type="submit"
                                class="btn btn-danger"
                                <?= $totalVinculosAtivos > 0 ? 'disabled' : '' ?>
                            >
                                <i class="bi bi-trash me-1"></i>
                                Confirmar remoção
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>