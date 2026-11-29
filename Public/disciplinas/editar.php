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

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmt = $pdo->prepare("
        SELECT id, nome, descricao, carga_horaria, status
        FROM disciplinas
        WHERE id = :id
          AND excluido_em IS NULL
        LIMIT 1
    ");
    $stmt->execute(['id' => $id]);
    $disciplina = $stmt->fetch();

    if (!$disciplina) {
        header('Location: ' . BASE_URL . '/disciplinas/index.php?erro=nao_encontrada');
        exit;
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados da disciplina.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $disciplina !== null) {
    $nome = trim((string) ($_POST['nome'] ?? ''));
    $cargaHorariaInput = trim((string) ($_POST['carga_horaria'] ?? ''));
    $status = trim((string) ($_POST['status'] ?? 'ativa'));
    $descricao = trim((string) ($_POST['descricao'] ?? ''));
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if ($nome === '') {
        $erros[] = 'O nome da disciplina é obrigatório.';
    } elseif (mb_strlen($nome, 'UTF-8') > 120) {
        $erros[] = 'O nome da disciplina deve ter no máximo 120 caracteres.';
    }

    $cargaHoraria = null;
    if ($cargaHorariaInput !== '') {
        $cargaValidada = filter_var(
            $cargaHorariaInput,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 9999]]
        );

        if ($cargaValidada === false) {
            $erros[] = 'Informe uma carga horária válida (número inteiro entre 1 e 9999).';
        } else {
            $cargaHoraria = $cargaValidada;
        }
    }

    $statusPermitidos = ['ativa', 'inativa'];
    if (!in_array($status, $statusPermitidos, true)) {
        $erros[] = 'Selecione um status válido.';
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $sql = "
                UPDATE disciplinas
                SET nome = :nome,
                    descricao = :descricao,
                    carga_horaria = :carga_horaria,
                    status = :status,
                    atualizado_em = CURRENT_TIMESTAMP
                WHERE id = :id
                  AND excluido_em IS NULL
            ";

            $stmtUpdate = $pdo->prepare($sql);
            $stmtUpdate->execute([
                'nome'          => $nome,
                'descricao'     => $descricao !== '' ? $descricao : null,
                'carga_horaria' => $cargaHoraria,
                'status'        => $status,
                'id'            => $id
            ]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/disciplinas/index.php?sucesso=atualizada');
            exit;

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $erros[] = 'Já existe outra disciplina cadastrada com este nome.';
            } else {
                $erros[] = 'Não foi possível salvar as alterações da disciplina.';
            }
        } catch (Throwable $e) {
            $erros[] = 'Ocorreu um erro inesperado ao atualizar a disciplina.';
        }
    } else {
        $disciplina['nome'] = $nome;
        $disciplina['carga_horaria'] = $cargaHorariaInput;
        $disciplina['status'] = $status;
        $disciplina['descricao'] = $descricao;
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
                <h1 class="h3 fw-bold mb-1">Editar disciplina</h1>
                <p class="text-muted small mb-0">
                    Atualize os dados e a situação da disciplina.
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
                <strong>Ocorreram problemas:</strong>
                <ul class="mb-0 mt-2 ps-3">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- FORMULÁRIO DE EDIÇÃO -->
        <?php if ($disciplina): ?>
            <div class="dashboard-panel">
                <div class="dashboard-panel-header">
                    <h2 class="h5 mb-0">Dados da disciplina</h2>
                </div>

                <div class="p-3 p-md-4">
                    <form method="POST" action="<?= BASE_URL ?>/disciplinas/editar.php?id=<?= (int) $id ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                        <div class="row g-3">
                            <div class="col-12 col-md-8">
                                <label for="nome" class="form-label">Nome da disciplina *</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="nome"
                                    name="nome"
                                    value="<?= e($disciplina['nome']) ?>"
                                    required
                                    maxlength="120"
                                >
                            </div>

                            <div class="col-12 col-sm-6 col-md-4">
                                <label for="carga_horaria" class="form-label">Carga horária (h)</label>
                                <input
                                    type="number"
                                    class="form-control"
                                    id="carga_horaria"
                                    name="carga_horaria"
                                    inputmode="numeric"
                                    min="1"
                                    max="9999"
                                    value="<?= e($disciplina['carga_horaria'] ?? '') ?>"
                                    placeholder="Ex.: 80"
                                >
                                <div class="form-text">Opcional. Total de horas da disciplina.</div>
                            </div>

                            <div class="col-12 col-sm-6 col-md-4">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="ativa" <?= ($disciplina['status'] ?? '') === 'ativa' ? 'selected' : '' ?>>Ativa</option>
                                    <option value="inativa" <?= ($disciplina['status'] ?? '') === 'inativa' ? 'selected' : '' ?>>Inativa</option>
                                </select>
                            </div>

                            <div class="col-12 col-md-8">
                                <label for="descricao" class="form-label">Descrição ou ementa resumida</label>
                                <textarea
                                    class="form-control"
                                    id="descricao"
                                    name="descricao"
                                    rows="3"
                                    placeholder="Opcional. Principais tópicos abordados"
                                ><?= e($disciplina['descricao'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <div class="form-actions d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                            <a href="<?= BASE_URL ?>/disciplinas/index.php" class="btn btn-outline-secondary">
                                Cancelar
                            </a>

                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save me-1"></i>
                                Salvar alterações
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>