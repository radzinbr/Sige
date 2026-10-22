<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = 'professores';

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: ' . BASE_URL . '/professores/index.php?erro=nao_encontrado');
    exit;
}

$erro = null;
$pdo = null;
$professor = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Busca o professor garantindo que ele já não esteja excluído
    $stmt = $pdo->prepare("
        SELECT id, nome_completo, cpf, especialidade, status 
        FROM professores 
        WHERE id = :id AND excluido_em IS NULL
    ");
    $stmt->execute(['id' => $id]);
    $professor = $stmt->fetch();

    if (!$professor) {
        header('Location: ' . BASE_URL . '/professores/index.php?erro=nao_encontrado');
        exit;
    }

} catch (Throwable $e) {
    $erro = 'Não foi possível carregar os detalhes do professor.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erro = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if (!$erro && $pdo !== null) {
        try {
            // Exclusão Lógica
            $sql = "UPDATE professores SET excluido_em = CURRENT_TIMESTAMP WHERE id = :id AND excluido_em IS NULL";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['id' => $id]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/professores/index.php?sucesso=excluido');
            exit;

        } catch (Throwable $e) {
            $erro = 'Ocorreu um erro ao tentar excluir o professor. Tente novamente.';
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Excluir professor</h1>
            <p class="text-secondary mb-0">Arquive o cadastro selecionado.</p>
        </div>

        <a href="<?= BASE_URL ?>/professores/index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Voltar
        </a>
    </div>

    <?php if ($erro): ?>
        <div class="alert alert-danger" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= e($erro) ?>
        </div>
    <?php endif; ?>

    <?php if ($professor && !$erro): ?>
        <div class="row">
            <div class="col-md-8 col-lg-6 mx-auto">
                <div class="dashboard-panel border-danger">
                    <div class="dashboard-panel-header text-danger bg-danger bg-opacity-10">
                        <h2 class="h5 mb-0">
                            <i class="bi bi-exclamation-triangle me-2"></i> Confirmação de Exclusão
                        </h2>
                    </div>

                    <div class="p-4">
                        <p class="mb-4">
                            Você está prestes a excluir este professor do sistema.
                        </p>

                        <div class="card bg-light mb-4 border-0">
                            <div class="card-body">
                                <dl class="row mb-0">
                                    <dt class="col-sm-4 text-secondary">Nome</dt>
                                    <dd class="col-sm-8 fw-semibold"><?= e($professor['nome_completo']) ?></dd>

                                    <dt class="col-sm-4 text-secondary">CPF</dt>
                                    <dd class="col-sm-8"><?= e($professor['cpf'] ?: 'Não informado') ?></dd>

                                    <dt class="col-sm-4 text-secondary">Especialidade</dt>
                                    <dd class="col-sm-8"><?= e($professor['especialidade'] ?: 'Não informada') ?></dd>

                                    <dt class="col-sm-4 text-secondary">Status</dt>
                                    <dd class="col-sm-8">
                                        <span class="badge text-bg-<?= $professor['status'] === 'ativo' ? 'success' : 'secondary' ?>">
                                            <?= e(ucfirst($professor['status'])) ?>
                                        </span>
                                    </dd>
                                </dl>
                            </div>
                        </div>

                        <div class="alert alert-warning mb-4" role="alert">
                            <strong>Atenção:</strong> Esta é uma exclusão lógica. O cadastro será arquivado e ocultado de novas listagens, mas o histórico de disciplinas e turmas antigas vinculadas a este professor será preservado no banco de dados.
                        </div>

                        <form method="POST" action="<?= BASE_URL ?>/professores/excluir.php?id=<?= (int) $professor['id'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            
                            <div class="d-flex justify-content-end gap-2">
                                <a href="<?= BASE_URL ?>/professores/index.php" class="btn btn-outline-secondary">
                                    Cancelar
                                </a>
                                <button type="submit" class="btn btn-danger">
                                    <i class="bi bi-trash me-1"></i> Confirmar Exclusão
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