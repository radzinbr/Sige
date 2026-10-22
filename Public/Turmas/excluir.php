<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = 'turmas';

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: ' . BASE_URL . '/turmas/index.php?erro=nao_encontrada');
    exit;
}

$erro = null;
$pdo = null;
$turma = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Busca a turma garantindo que ela já não esteja excluída
    $stmt = $pdo->prepare("
        SELECT id, nome, ano_letivo, serie, turno, sala 
        FROM turmas 
        WHERE id = :id AND excluido_em IS NULL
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
            // Exclusão Lógica
            $sql = "UPDATE turmas SET excluido_em = CURRENT_TIMESTAMP WHERE id = :id AND excluido_em IS NULL";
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

// Função para exibir o nome bonito do turno
function nomeTurnoExcluirTurma(string $turno): string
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
            <h1 class="h3 mb-1">Excluir turma</h1>
            <p class="text-secondary mb-0">Arquive a turma selecionada.</p>
        </div>

        <a href="<?= BASE_URL ?>/turmas/index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Voltar
        </a>
    </div>

    <?php if ($erro): ?>
        <div class="alert alert-danger" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= e($erro) ?>
        </div>
    <?php endif; ?>

    <?php if ($turma && !$erro): ?>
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
                            Você está prestes a excluir esta turma do sistema.
                        </p>

                        <div class="card bg-light mb-4 border-0">
                            <div class="card-body">
                                <dl class="row mb-0">
                                    <dt class="col-sm-4 text-secondary">Nome</dt>
                                    <dd class="col-sm-8 fw-semibold"><?= e($turma['nome']) ?></dd>

                                    <dt class="col-sm-4 text-secondary">Ano Letivo</dt>
                                    <dd class="col-sm-8"><?= e($turma['ano_letivo']) ?></dd>

                                    <dt class="col-sm-4 text-secondary">Série</dt>
                                    <dd class="col-sm-8"><?= e($turma['serie'] ?: 'Não informada') ?></dd>

                                    <dt class="col-sm-4 text-secondary">Turno</dt>
                                    <dd class="col-sm-8"><?= e(nomeTurnoExcluirTurma($turma['turno'])) ?></dd>
                                    
                                    <dt class="col-sm-4 text-secondary">Sala</dt>
                                    <dd class="col-sm-8"><?= e($turma['sala'] ?: 'Não informada') ?></dd>
                                </dl>
                            </div>
                        </div>

                        <div class="alert alert-warning mb-4" role="alert">
                            <strong>Atenção:</strong> Esta é uma exclusão lógica. A turma será arquivada e não aparecerá mais como opção em novos cadastros de matrícula ou disciplinas, mas o histórico passado será preservado no banco de dados.
                        </div>

                        <form method="POST" action="<?= BASE_URL ?>/turmas/excluir.php?id=<?= (int) $turma['id'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            
                            <div class="d-flex justify-content-end gap-2">
                                <a href="<?= BASE_URL ?>/turmas/index.php" class="btn btn-outline-secondary">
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