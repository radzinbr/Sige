<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';


$currentPage = 'disciplinas';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$valores = [
    'nome'          => '',
    'carga_horaria' => '',
    'descricao'     => '',
    'status'        => 'ativa'
];

$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();
} catch (Throwable $e) {
    $erros[] = 'Não foi possível conectar ao banco de dados.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $valorPadrao) {
        $valores[$campo] = trim((string) ($_POST[$campo] ?? $valorPadrao));
    }

    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if ($valores['nome'] === '') {
        $erros[] = 'O nome da disciplina é obrigatório.';
    } elseif (mb_strlen($valores['nome'], 'UTF-8') > 120) {
        $erros[] = 'O nome da disciplina deve ter no máximo 120 caracteres.';
    }

    $cargaHoraria = null;
    if ($valores['carga_horaria'] !== '') {
        $cargaValidada = filter_var(
            $valores['carga_horaria'],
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
    if (!in_array($valores['status'], $statusPermitidos, true)) {
        $valores['status'] = 'ativa';
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $sql = "
                INSERT INTO disciplinas (nome, descricao, carga_horaria, status)
                VALUES (:nome, :descricao, :carga_horaria, :status)
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'nome'          => $valores['nome'],
                'descricao'     => $valores['descricao'] !== '' ? $valores['descricao'] : null,
                'carga_horaria' => $cargaHoraria,
                'status'        => $valores['status']
            ]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/disciplinas/index.php?sucesso=cadastrada');
            exit;

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $erros[] = 'Já existe uma disciplina cadastrada com este nome.';
            } else {
                $erros[] = 'Não foi possível cadastrar a disciplina. Tente novamente.';
            }
        } catch (Throwable $e) {
            $erros[] = 'Ocorreu um erro inesperado ao salvar a disciplina.';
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
                <h1 class="h3 fw-bold mb-1">Nova disciplina</h1>
                <p class="text-muted small mb-0">
                    Cadastre uma disciplina para vincular às turmas.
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
                <strong>Não foi possível cadastrar a disciplina:</strong>
                <ul class="mb-0 mt-2 ps-3">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- FORMULÁRIO DE CADASTRO -->
        <div class="dashboard-panel">
            <div class="dashboard-panel-header">
                <h2 class="h5 mb-0">Dados da disciplina</h2>
            </div>

            <div class="p-3 p-md-4">
                <form method="POST" action="<?= BASE_URL ?>/disciplinas/cadastrar.php">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="row g-3">
                        <div class="col-12 col-md-8">
                            <label for="nome" class="form-label">Nome da disciplina *</label>
                            <input
                                type="text"
                                class="form-control"
                                id="nome"
                                name="nome"
                                value="<?= e($valores['nome']) ?>"
                                placeholder="Ex.: Matemática, Banco de Dados"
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
                                value="<?= e($valores['carga_horaria']) ?>"
                                placeholder="Ex.: 80"
                            >
                            <div class="form-text">Opcional. Total de horas da disciplina.</div>
                        </div>

                        <div class="col-12 col-sm-6 col-md-4">
                            <label for="status" class="form-label">Status inicial</label>
                            <select class="form-select" id="status" name="status">
                                <option value="ativa" <?= $valores['status'] === 'ativa' ? 'selected' : '' ?>>Ativa</option>
                                <option value="inativa" <?= $valores['status'] === 'inativa' ? 'selected' : '' ?>>Inativa</option>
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
                            ><?= e($valores['descricao']) ?></textarea>
                        </div>
                    </div>

                    <div class="form-actions d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                        <a href="<?= BASE_URL ?>/disciplinas/index.php" class="btn btn-outline-secondary">
                            Cancelar
                        </a>

                        <button type="submit" class="btn btn-primary" <?= $pdo === null ? 'disabled' : '' ?>>
                            <i class="bi bi-check-lg me-1"></i>
                            Cadastrar disciplina
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>