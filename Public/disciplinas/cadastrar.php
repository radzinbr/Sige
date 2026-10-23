<?php

session_start();

// Protege a página exigindo login
require_once __DIR__ . '/../../config/auth.php';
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

$valores = [
    'nome' => '',
    'descricao' => '',
    'carga_horaria' => '',
    'status' => 'ativa',
    'turma_id' => '',
    'professor_id' => ''
];

$turmas = [];
$professores = [];
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Carregar turmas ativas para o select
    $stmtTurmas = $pdo->query("SELECT id, nome, ano_letivo FROM turmas WHERE status = 'ativa' AND excluido_em IS NULL ORDER BY ano_letivo DESC, nome ASC");
    $turmas = $stmtTurmas->fetchAll();

    // Carregar professores ativos para o select
    $stmtProfessores = $pdo->query("SELECT id, nome_completo FROM professores WHERE status = 'ativo' AND excluido_em IS NULL ORDER BY nome_completo ASC");
    $professores = $stmtProfessores->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach ($valores as $campo => $valor) {
            $valores[$campo] = trim((string) ($_POST[$campo] ?? ''));
        }

        $token = (string) ($_POST['csrf_token'] ?? '');

        if (!hash_equals($_SESSION['csrf_token'], $token)) {
            $erros[] = 'A sessão do formulário expirou. Atualize a página e tente novamente.';
        }

        // Validar nome
        if ($valores['nome'] === '') {
            $erros[] = 'O nome da disciplina é obrigatório.';
        } elseif (mb_strlen($valores['nome']) > 100) {
            $erros[] = 'O nome deve ter no máximo 100 caracteres.';
        }

        // Validar descrição
        if (mb_strlen($valores['descricao']) > 65535) {
            $erros[] = 'A descrição é muito longa.';
        }

        // Validar carga horária
        if ($valores['carga_horaria'] !== '') {
            $cargaHoraria = filter_var($valores['carga_horaria'], FILTER_VALIDATE_INT);
            if ($cargaHoraria === false || $cargaHoraria < 1 || $cargaHoraria > 65535) {
                $erros[] = 'A carga horária deve ser um número inteiro entre 1 e 65535.';
            }
        }

        // Validar status
        if (!in_array($valores['status'], ['ativa', 'inativa'], true)) {
            $erros[] = 'Selecione um status válido.';
        }

        // Validar turma opcional/obrigatória (caso queira associar imediatamente)
        $turmaId = $valores['turma_id'] !== '' ? filter_var($valores['turma_id'], FILTER_VALIDATE_INT) : null;
        $professorId = $valores['professor_id'] !== '' ? filter_var($valores['professor_id'], FILTER_VALIDATE_INT) : null;

        if (empty($erros)) {
            $pdo->beginTransaction();

            // 1. Inserir a disciplina no catálogo geral
            $sql = 'INSERT INTO disciplinas (nome, descricao, carga_horaria, status)
                    VALUES (:nome, :descricao, :carga_horaria, :status)';

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'nome' => $valores['nome'],
                'descricao' => $valores['descricao'] !== '' ? $valores['descricao'] : null,
                'carga_horaria' => $valores['carga_horaria'] !== '' ? (int) $valores['carga_horaria'] : null,
                'status' => $valores['status']
            ]);

            $disciplinaId = $pdo->lastInsertId();

            // 2. Se uma turma foi selecionada, faz a associação na tabela disciplinas_turmas
            if ($turmaId) {
                $sqlDt = 'INSERT INTO disciplinas_turmas (turma_id, disciplina_id, professor_id)
                          VALUES (:turma_id, :disciplina_id, :professor_id)';
                
                $stmtDt = $pdo->prepare($sqlDt);
                $stmtDt->execute([
                    'turma_id' => $turmaId,
                    'disciplina_id' => $disciplinaId,
                    'professor_id' => $professorId !== false ? $professorId : null
                ]);
            }

            $pdo->commit();

            header('Location: ' . BASE_URL . '/disciplinas/index.php?sucesso=cadastrada');
            exit;
        }
    }
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000') {
        $erros[] = 'Já existe uma disciplina com esse nome ou esta associação já foi cadastrada.';
    } else {
        $erros[] = 'Não foi possível salvar a disciplina. Verifique o banco de dados.';
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $erros[] = 'Ocorreu um erro inesperado. Tente novamente.';
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<main class="content">

    <div class="page-header d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Nova disciplina</h1>
            <p class="text-secondary mb-0">Cadastre a disciplina e opcionalmente associe a uma turma e professor.</p>
        </div>
        <a href="<?= BASE_URL ?>/disciplinas/index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Voltar
        </a>
    </div>

    <?php if (!empty($erros)): ?>
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                <?php foreach ($erros as $erro): ?>
                    <li><?= e($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="dashboard-panel">

        <div class="dashboard-panel-header">
            <h2 class="h5 mb-0">Informações da disciplina</h2>
        </div>

        <div class="p-4">
            <form method="POST" action="">

                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <div class="row g-3">
                    <div class="col-md-8">
                        <label for="nome" class="form-label fw-semibold">Nome da disciplina *</label>
                        <input
                            type="text"
                            class="form-control"
                            id="nome"
                            name="nome"
                            maxlength="100"
                            value="<?= e($valores['nome']) ?>"
                            placeholder="Ex.: Matemática"
                            required
                        >
                    </div>

                    <div class="col-md-4">
                        <label for="carga_horaria" class="form-label fw-semibold">Carga horária (horas)</label>
                        <input
                            type="number"
                            class="form-control"
                            id="carga_horaria"
                            name="carga_horaria"
                            min="1"
                            max="65535"
                            step="1"
                            value="<?= e($valores['carga_horaria']) ?>"
                            placeholder="Ex.: 80"
                        >
                    </div>

                    <!-- Associação opcional com Turma e Professor -->
                    <div class="col-md-6">
                        <label for="turma_id" class="form-label fw-semibold">Vincular à Turma (Opcional)</label>
                        <select class="form-select" id="turma_id" name="turma_id">
                            <option value="">Nenhuma turma no momento</option>
                            <?php foreach ($turmas as $turma): ?>
                                <option value="<?= (int)$turma['id'] ?>" <?= $valores['turma_id'] == $turma['id'] ? 'selected' : '' ?>>
                                    <?= e($turma['nome']) ?> (<?= e($turma['ano_letivo']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Associa esta disciplina diretamente a uma turma.</div>
                    </div>

                    <div class="col-md-6">
                        <label for="professor_id" class="form-label fw-semibold">Professor Responsável (Opcional)</label>
                        <select class="form-select" id="professor_id" name="professor_id">
                            <option value="">Nenhum professor definido</option>
                            <?php foreach ($professores as $prof): ?>
                                <option value="<?= (int)$prof['id'] ?>" <?= $valores['professor_id'] == $prof['id'] ? 'selected' : '' ?>>
                                    <?= e($prof['nome_completo']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Necessário selecionar uma turma acima para vincular o professor.</div>
                    </div>

                    <div class="col-12">
                        <label for="descricao" class="form-label fw-semibold">Descrição</label>
                        <textarea
                            class="form-control"
                            id="descricao"
                            name="descricao"
                            rows="4"
                            placeholder="Descreva os conteúdos ou objetivos da disciplina..."
                        ><?= e($valores['descricao']) ?></textarea>
                    </div>

                    <div class="col-md-4">
                        <label for="status" class="form-label fw-semibold">Status *</label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="ativa" <?= $valores['status'] === 'ativa' ? 'selected' : '' ?>>Ativa</option>
                            <option value="inativa" <?= $valores['status'] === 'inativa' ? 'selected' : '' ?>>Inativa</option>
                        </select>
                    </div>
                </div>

                <div class="form-actions mt-4 pt-3 border-top d-flex justify-content-end gap-2">
                    <a href="<?= BASE_URL ?>/disciplinas/index.php" class="btn btn-outline-secondary px-4">
                        Cancelar
                    </a>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-save me-1"></i> Salvar disciplina
                    </button>
                </div>

            </form>
        </div>

    </div>

</main>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>