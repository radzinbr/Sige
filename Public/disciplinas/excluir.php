
<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "disciplinas";
function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: ' . BASE_URL . '/disciplinas/index.php');
    exit;
}

$pdo = null;
$disciplina = null;
$erros = [];

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmt = $pdo->prepare(
        "SELECT id, nome, descricao, carga_horaria, status
         FROM disciplinas
         WHERE id = :id
           AND excluido_em IS NULL
         LIMIT 1"
    );

    $stmt->execute(['id' => $id]);
    $disciplina = $stmt->fetch();

    if (!$disciplina) {
        header('Location: ' . BASE_URL . '/disciplinas/index.php?erro=nao_encontrada');
        exit;
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados da disciplina.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null && $disciplina) {
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if (empty($erros)) {
        try {
            $stmt = $pdo->prepare(
                "UPDATE disciplinas
                 SET excluido_em = CURRENT_TIMESTAMP
                 WHERE id = :id
                   AND excluido_em IS NULL"
            );

            $stmt->execute(['id' => $id]);

            if ($stmt->rowCount() > 0) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header(
                    'Location: ' . BASE_URL .
                    '/disciplinas/index.php?sucesso=excluida'
                );
                exit;
            }

            $erros[] = 'A disciplina não foi encontrada ou já foi excluída.';

        } catch (PDOException $e) {
            $erros[] = 'Não foi possível excluir a disciplina. Tente novamente.';
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>


<div class="content">
    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Excluir disciplina</h1>
            <p class="text-secondary mb-0">
                Confirme os dados antes de continuar.
            </p>
        </div>

        <a href="<?= BASE_URL ?>/disciplinas/index.php"
           class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>
            Voltar
        </a>
    </div>

    <?php if (!empty($erros)): ?>
        <div class="alert alert-danger" role="alert">
            <strong>Não foi possível concluir a operação:</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($erros as $erro): ?>
                    <li><?= e($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($disciplina): ?>
        <div class="dashboard-panel">
            <div class="dashboard-panel-header">
                <h2 class="h5 mb-0">Confirmar exclusão</h2>
            </div>

            <div class="p-4">
                <div class="alert alert-warning" role="alert">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    Tem certeza de que deseja excluir esta disciplina?
                    Ela deixará de aparecer nas listagens, mas seus dados
                    serão mantidos no banco de dados.
                </div>

                <dl class="row mb-4">
                    <dt class="col-sm-3">Nome</dt>
                    <dd class="col-sm-9"><?= e($disciplina['nome']) ?></dd>

                    <dt class="col-sm-3">Descrição</dt>
                    <dd class="col-sm-9">
                        <?= $disciplina['descricao'] !== null
                            && $disciplina['descricao'] !== ''
                            ? nl2br(e($disciplina['descricao']))
                            : 'Não informada' ?>
                    </dd>

                    <dt class="col-sm-3">Carga horária</dt>
                    <dd class="col-sm-9">
                        <?= $disciplina['carga_horaria'] !== null
                            ? e($disciplina['carga_horaria']) . ' horas'
                            : 'Não informada' ?>
                    </dd>

                    <dt class="col-sm-3">Status</dt>
                    <dd class="col-sm-9">
                        <?= $disciplina['status'] === 'ativa' ? 'Ativa' : 'Inativa' ?>
                    </dd>
                </dl>

                <form method="POST"
                      action="<?= BASE_URL ?>/disciplinas/excluir.php?id=<?= (int) $id ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="form-actions d-flex justify-content-end gap-2">
                        <a href="<?= BASE_URL ?>/disciplinas/index.php"
                           class="btn btn-outline-secondary">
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
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>
