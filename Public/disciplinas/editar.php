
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

$valores = [
    'nome' => '',
    'descricao' => '',
    'carga_horaria' => '',
    'status' => 'ativa'
];

$erros = [];
$pdo = null;
$disciplina = null;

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

    $valores = [
        'nome' => $disciplina['nome'],
        'descricao' => $disciplina['descricao'] ?? '',
        'carga_horaria' => $disciplina['carga_horaria'] ?? '',
        'status' => $disciplina['status']
    ];

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar a disciplina.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null && $disciplina) {
    foreach ($valores as $campo => $valorPadrao) {
        $valores[$campo] = trim((string) ($_POST[$campo] ?? $valorPadrao));
    }

    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if ($valores['nome'] === '') {
        $erros[] = 'O nome da disciplina é obrigatório.';
    } elseif (mb_strlen($valores['nome'], 'UTF-8') > 100) {
        $erros[] = 'O nome deve ter no máximo 100 caracteres.';
    }

    if (mb_strlen($valores['descricao'], 'UTF-8') > 65535) {
        $erros[] = 'A descrição é muito longa.';
    }

    if ($valores['carga_horaria'] !== '') {
        $cargaHoraria = filter_var(
            $valores['carga_horaria'],
            FILTER_VALIDATE_INT
        );

        if ($cargaHoraria === false || $cargaHoraria < 1 || $cargaHoraria > 65535) {
            $erros[] = 'A carga horária deve ser um número entre 1 e 65535.';
        }
    }

    if (!in_array($valores['status'], ['ativa', 'inativa'], true)) {
        $erros[] = 'Selecione um status válido.';
    }

    if (empty($erros)) {
        try {
            $stmtDuplicidade = $pdo->prepare(
                "SELECT id
                 FROM disciplinas
                 WHERE nome = :nome
                   AND id <> :id
                 LIMIT 1"
            );

            $stmtDuplicidade->execute([
                'nome' => $valores['nome'],
                'id' => $id
            ]);

            if ($stmtDuplicidade->fetch()) {
                $erros[] = 'Já existe uma disciplina com esse nome.';
            }
        } catch (PDOException $e) {
            $erros[] = 'Não foi possível validar o nome da disciplina.';
        }
    }

    if (empty($erros)) {
        try {
            $sql = "UPDATE disciplinas
                    SET nome = :nome,
                        descricao = :descricao,
                        carga_horaria = :carga_horaria,
                        status = :status
                    WHERE id = :id
                      AND excluido_em IS NULL";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                'nome' => $valores['nome'],
                'descricao' => $valores['descricao'] !== ''
                    ? $valores['descricao']
                    : null,
                'carga_horaria' => $valores['carga_horaria'] !== ''
                    ? (int) $valores['carga_horaria']
                    : null,
                'status' => $valores['status'],
                'id' => $id
            ]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/disciplinas/index.php?sucesso=atualizada');
            exit;

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $erros[] = 'Já existe uma disciplina com esse nome.';
            } else {
                $erros[] = 'Não foi possível atualizar a disciplina.';
            }
        }
    }
}

require_once __DIR__ . '/../../views/layouts/sidebar.php';
require_once __DIR__ . '/../../views/layouts/header.php';
?>

<div class="content">
    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Editar disciplina</h1>
            <p class="text-secondary mb-0">
                Atualize as informações da disciplina cadastrada.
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
            <strong>Não foi possível salvar as alterações:</strong>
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
                <h2 class="h5 mb-0">Dados da disciplina</h2>
            </div>

            <div class="p-4">
                <form method="POST"
                      action="<?= BASE_URL ?>/disciplinas/editar.php?id=<?= (int) $id ?>"
                      novalidate>

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="form-section-title mb-3">
                        Informações gerais
                    </div>

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="nome" class="form-label">
                                Nome da disciplina *
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="nome"
                                name="nome"
                                maxlength="100"
                                value="<?= e($valores['nome']) ?>"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label for="carga_horaria" class="form-label">
                                Carga horária
                            </label>
                            <input
                                type="number"
                                class="form-control"
                                id="carga_horaria"
                                name="carga_horaria"
                                min="1"
                                max="65535"
                                step="1"
                                value="<?= e($valores['carga_horaria']) ?>"
                            >
                            <div class="form-text">
                                Informe a carga horária, se aplicável.
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="descricao" class="form-label">
                                Descrição
                            </label>
                            <textarea
                                class="form-control"
                                id="descricao"
                                name="descricao"
                                rows="4"
                            ><?= e($valores['descricao']) ?></textarea>
                        </div>

                        <div class="col-md-4">
                            <label for="status" class="form-label">
                                Status *
                            </label>
                            <select
                                class="form-select"
                                id="status"
                                name="status"
                                required
                            >
                                <option value="ativa"
                                    <?= $valores['status'] === 'ativa' ? 'selected' : '' ?>>
                                    Ativa
                                </option>
                                <option value="inativa"
                                    <?= $valores['status'] === 'inativa' ? 'selected' : '' ?>>
                                    Inativa
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="form-actions d-flex justify-content-end gap-2 mt-4">
                        <a href="<?= BASE_URL ?>/disciplinas/index.php"
                           class="btn btn-outline-secondary">
                            Cancelar
                        </a>

                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i>
                            Salvar alterações
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>
