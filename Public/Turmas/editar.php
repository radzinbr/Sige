<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'turmas';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: ' . BASE_URL . '/turmas/index.php?erro=nao_encontrada');
    exit;
}

$erros = [];
$pdo = null;
$turma = null;
$totalMatriculadosAtivos = 0;

$turnosPermitidos = ['manha', 'tarde', 'noite', 'integral'];
$statusPermitidos = ['ativa', 'inativa'];

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmt = $pdo->prepare("
        SELECT
            t.id,
            t.nome,
            t.ano_letivo,
            t.serie,
            t.turno,
            t.capacidade,
            t.status,
            (
                SELECT COUNT(*)
                FROM matriculas m
                INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
                WHERE m.turma_id = t.id
                  AND m.ano_letivo = t.ano_letivo
                  AND m.status = 'ativa'
            ) AS total_matriculados
        FROM turmas t
        WHERE t.id = :id
          AND t.excluido_em IS NULL
        LIMIT 1
    ");
    $stmt->execute(['id' => $id]);
    $turma = $stmt->fetch();

    if (!$turma) {
        header('Location: ' . BASE_URL . '/turmas/index.php?erro=nao_encontrada');
        exit;
    }

    $totalMatriculadosAtivos = (int) ($turma['total_matriculados'] ?? 0);

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados da turma.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $turma !== null) {
    $nome = trim((string) ($_POST['nome'] ?? ''));
    $anoLetivoInput = trim((string) ($_POST['ano_letivo'] ?? ''));
    $serie = trim((string) ($_POST['serie'] ?? ''));
    $turno = trim((string) ($_POST['turno'] ?? ''));
    $capacidadeInput = trim((string) ($_POST['capacidade'] ?? ''));
    $status = trim((string) ($_POST['status'] ?? 'ativa'));
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if ($nome === '') {
        $erros[] = 'O nome da turma é obrigatório.';
    } elseif (mb_strlen($nome, 'UTF-8') > 80) {
        $erros[] = 'O nome da turma deve ter no máximo 80 caracteres.';
    }

    $anoLetivo = filter_var(
        $anoLetivoInput,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 2000, 'max_range' => 2155]]
    );
    if ($anoLetivo === false) {
        $erros[] = 'Informe um ano letivo válido (entre 2000 e 2155).';
    }

    if ($serie !== '' && mb_strlen($serie, 'UTF-8') > 60) {
        $erros[] = 'A série deve ter no máximo 60 caracteres.';
    }

    if (!in_array($turno, $turnosPermitidos, true)) {
        $erros[] = 'Selecione um turno válido.';
    }

    $capacidade = null;
    if ($capacidadeInput !== '') {
        $capacidadeValidada = filter_var(
            $capacidadeInput,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 500]]
        );

        if ($capacidadeValidada === false) {
            $erros[] = 'Informe uma capacidade válida (entre 1 e 500 vagas) ou deixe em branco.';
        } elseif ($capacidadeValidada < $totalMatriculadosAtivos) {
            $erros[] = "A capacidade não pode ser menor que o total de alunos atualmente matriculados ({$totalMatriculadosAtivos}).";
        } else {
            $capacidade = $capacidadeValidada;
        }
    }

    if (!in_array($status, $statusPermitidos, true)) {
        $erros[] = 'Selecione um status válido.';
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $stmtDuplicada = $pdo->prepare("
                SELECT id
                FROM turmas
                WHERE nome = :nome
                  AND ano_letivo = :ano_letivo
                  AND id <> :id
                  AND excluido_em IS NULL
                LIMIT 1
            ");
            $stmtDuplicada->execute([
                'nome'       => $nome,
                'ano_letivo' => $anoLetivo,
                'id'         => $id
            ]);

            if ($stmtDuplicada->fetch()) {
                $erros[] = 'Já existe outra turma ativa com este nome no ano letivo informado.';
            }

            if (empty($erros)) {
                $sql = "
                    UPDATE turmas
                    SET nome = :nome,
                        ano_letivo = :ano_letivo,
                        serie = :serie,
                        turno = :turno,
                        capacidade = :capacidade,
                        status = :status
                    WHERE id = :id
                      AND excluido_em IS NULL
                ";

                $stmtUpdate = $pdo->prepare($sql);
                $stmtUpdate->execute([
                    'nome'       => $nome,
                    'ano_letivo' => $anoLetivo,
                    'serie'      => $serie !== '' ? $serie : null,
                    'turno'      => $turno,
                    'capacidade' => $capacidade,
                    'status'     => $status,
                    'id'         => $id
                ]);

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: ' . BASE_URL . '/turmas/index.php?sucesso=atualizada');
                exit;
            }

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $erros[] = 'Já existe uma turma cadastrada com este nome e ano letivo.';
            } else {
                $erros[] = 'Não foi possível salvar as alterações da turma.';
            }
        } catch (Throwable $e) {
            $erros[] = 'Ocorreu um erro inesperado ao atualizar a turma.';
        }
    }

    $turma['nome'] = $nome;
    $turma['ano_letivo'] = $anoLetivoInput;
    $turma['serie'] = $serie;
    $turma['turno'] = $turno;
    $turma['capacidade'] = $capacidadeInput;
    $turma['status'] = $status;
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Editar turma</h1>
                <p class="text-muted small mb-0">
                    Atualize as informações, capacidade e situação da turma.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/turmas/index.php" class="btn btn-outline-secondary">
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
        <?php if ($turma): ?>
            <div class="dashboard-panel">
                <div class="dashboard-panel-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h2 class="h5 mb-0">Dados da turma</h2>
                    <span class="badge text-bg-light border text-dark">
                        <?= $totalMatriculadosAtivos ?>
                        <?= $totalMatriculadosAtivos === 1 ? 'aluno matriculado' : 'alunos matriculados' ?>
                    </span>
                </div>

                <div class="p-3 p-md-4">
                    <form method="POST" action="<?= BASE_URL ?>/turmas/editar.php?id=<?= (int) $id ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                        <div class="form-section-title mb-3">
                            Identificação e período
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-12 col-md-5">
                                <label for="nome" class="form-label">Nome da turma *</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="nome"
                                    name="nome"
                                    value="<?= e($turma['nome']) ?>"
                                    required
                                    maxlength="80"
                                >
                            </div>

                            <div class="col-6 col-sm-6 col-md-3">
                                <label for="ano_letivo" class="form-label">Ano letivo *</label>
                                <input
                                    type="number"
                                    class="form-control"
                                    id="ano_letivo"
                                    name="ano_letivo"
                                    inputmode="numeric"
                                    min="2000"
                                    max="2155"
                                    value="<?= e($turma['ano_letivo']) ?>"
                                    required
                                >
                            </div>

                            <div class="col-6 col-sm-6 col-md-4">
                                <label for="serie" class="form-label">Série / Etapa</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="serie"
                                    name="serie"
                                    value="<?= e($turma['serie'] ?? '') ?>"
                                    placeholder="Ex.: 1º Ano EM"
                                    maxlength="60"
                                >
                            </div>
                        </div>

                        <div class="form-section-title mb-3">
                            Configuração e vagas
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-sm-6 col-md-4">
                                <label for="turno" class="form-label">Turno *</label>
                                <select class="form-select" id="turno" name="turno" required>
                                    <option value="manha" <?= ($turma['turno'] ?? '') === 'manha' ? 'selected' : '' ?>>Manhã</option>
                                    <option value="tarde" <?= ($turma['turno'] ?? '') === 'tarde' ? 'selected' : '' ?>>Tarde</option>
                                    <option value="noite" <?= ($turma['turno'] ?? '') === 'noite' ? 'selected' : '' ?>>Noite</option>
                                    <option value="integral" <?= ($turma['turno'] ?? '') === 'integral' ? 'selected' : '' ?>>Integral</option>
                                </select>
                            </div>

                            <div class="col-6 col-sm-6 col-md-4">
                                <label for="capacidade" class="form-label">Capacidade máxima</label>
                                <input
                                    type="number"
                                    class="form-control"
                                    id="capacidade"
                                    name="capacidade"
                                    inputmode="numeric"
                                    min="<?= max(1, $totalMatriculadosAtivos) ?>"
                                    max="500"
                                    value="<?= e($turma['capacidade'] ?? '') ?>"
                                    placeholder="Sem limite"
                                >
                                <div class="form-text">
                                    Mínimo atual: <?= $totalMatriculadosAtivos ?> <?= $totalMatriculadosAtivos === 1 ? 'vaga ocupada' : 'vagas ocupadas' ?>.
                                </div>
                            </div>

                            <div class="col-6 col-sm-6 col-md-4">
                                <label for="status" class="form-label">Status *</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="ativa" <?= ($turma['status'] ?? '') === 'ativa' ? 'selected' : '' ?>>Ativa</option>
                                    <option value="inativa" <?= ($turma['status'] ?? '') === 'inativa' ? 'selected' : '' ?>>Inativa</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-actions d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                            <a href="<?= BASE_URL ?>/turmas/index.php" class="btn btn-outline-secondary">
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