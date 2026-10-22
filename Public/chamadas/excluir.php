<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "chamadas";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: ' . BASE_URL . '/chamadas/index.php?erro=nao_encontrada');
    exit;
}

$erro = null;
$pdo = null;
$chamada = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Busca detalhes da chamada e calcula o resumo das presenças na mesma query
    $sql = "
        SELECT 
            c.id, c.data_aula, c.conteudo, 
            t.nome AS turma_nome, t.ano_letivo, 
            d.nome AS disciplina_nome,
            (SELECT COUNT(*) FROM presencas p WHERE p.chamada_id = c.id) AS total_alunos,
            (SELECT COUNT(*) FROM presencas p WHERE p.chamada_id = c.id AND p.status = 'presente') AS total_presentes
        FROM chamadas c
        INNER JOIN disciplinas_turmas dt ON dt.id = c.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        WHERE c.id = :id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $id]);
    $chamada = $stmt->fetch();

    if (!$chamada) {
        header('Location: ' . BASE_URL . '/chamadas/index.php?erro=nao_encontrada');
        exit;
    }

} catch (Throwable $e) {
    $erro = 'Não foi possível carregar os detalhes da chamada.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erro = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if (!$erro && $pdo !== null) {
        try {
            // Como a tabela "presencas" possui ON DELETE CASCADE,
            // ao deletar a chamada, o banco exclui as presenças automaticamente.
            $sqlDelete = "DELETE FROM chamadas WHERE id = :id";
            
            $stmt = $pdo->prepare($sqlDelete);
            $stmt->execute(['id' => $id]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/chamadas/index.php?sucesso=excluida');
            exit;

        } catch (Throwable $e) {
            $erro = 'Ocorreu um erro ao tentar excluir a chamada. Tente novamente.';
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Excluir chamada</h1>
            <p class="text-secondary mb-0">Remover um registro de aula e todas as suas frequências.</p>
        </div>
        <a href="<?= BASE_URL ?>/chamadas/index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Voltar
        </a>
    </div>

    <?php if ($erro): ?>
        <div class="alert alert-danger" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= e($erro) ?>
        </div>
    <?php endif; ?>

    <?php if ($chamada && !$erro): ?>
        <div class="row">
            <div class="col-md-8 col-lg-6 mx-auto">
                <div class="dashboard-panel border-danger">
                    <div class="dashboard-panel-header text-danger bg-danger bg-opacity-10">
                        <h2 class="h5 mb-0">
                            <i class="bi bi-exclamation-octagon me-2"></i> Confirmação de Exclusão
                        </h2>
                    </div>

                    <div class="p-4">
                        <p class="mb-4">
                            Você está prestes a apagar a seguinte chamada. <strong>Esta ação é irreversível</strong> e removerá automaticamente os registros de presença (e faltas) de todos os <?= (int)$chamada['total_alunos'] ?> alunos vinculados a ela.
                        </p>

                        <div class="card bg-light mb-4 border-0">
                            <div class="card-body">
                                <dl class="row mb-0">
                                    <dt class="col-sm-4 text-secondary">Data</dt>
                                    <dd class="col-sm-8 fw-semibold text-danger">
                                        <?= date('d/m/Y', strtotime($chamada['data_aula'])) ?>
                                    </dd>

                                    <dt class="col-sm-4 text-secondary">Turma</dt>
                                    <dd class="col-sm-8 fw-semibold">
                                        <?= e($chamada['turma_nome']) ?> <small class="text-muted">(<?= e($chamada['ano_letivo']) ?>)</small>
                                    </dd>

                                    <dt class="col-sm-4 text-secondary">Disciplina</dt>
                                    <dd class="col-sm-8 fw-semibold"><?= e($chamada['disciplina_nome']) ?></dd>

                                    <dt class="col-sm-4 text-secondary">Conteúdo</dt>
                                    <dd class="col-sm-8"><?= e($chamada['conteudo']) ?></dd>

                                    <dt class="col-sm-4 text-secondary mt-2 border-top pt-2">Resumo</dt>
                                    <dd class="col-sm-8 mt-2 border-top pt-2">
                                        <?= (int)$chamada['total_presentes'] ?> presentes de <?= (int)$chamada['total_alunos'] ?> total.
                                    </dd>
                                </dl>
                            </div>
                        </div>

                        <form method="POST" action="<?= BASE_URL ?>/chamadas/excluir.php?id=<?= (int) $id ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            
                            <div class="d-flex justify-content-end gap-2">
                                <a href="<?= BASE_URL ?>/chamadas/index.php" class="btn btn-outline-secondary">
                                    Cancelar
                                </a>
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