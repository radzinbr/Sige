<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';



$currentPage = 'avaliacoes';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: ' . BASE_URL . '/avaliacoes/index.php?erro=nao_encontrada');
    exit;
}

$erros = [];
$pdo = null;
$avaliacao = null;

$perfilUsuario = $_SESSION['usuario_perfil'] ?? $_SESSION['perfil'] ?? '';
$professorId = $_SESSION['professor_id'] ?? null;

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmt = $pdo->prepare("
        SELECT
            a.*,
            dt.professor_id,
            t.nome AS turma_nome,
            t.ano_letivo,
            d.nome AS disciplina_nome
        FROM avaliacoes a
        INNER JOIN disciplinas_turmas dt ON dt.id = a.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id AND t.excluido_em IS NULL
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id AND d.excluido_em IS NULL
        WHERE a.id = :id
        LIMIT 1
    ");
    $stmt->execute(['id' => $id]);
    $avaliacao = $stmt->fetch();

    if (!$avaliacao) {
        header('Location: ' . BASE_URL . '/avaliacoes/index.php?erro=nao_encontrada');
        exit;
    }

    if ($perfilUsuario === 'professor' && !empty($professorId) && (int) $avaliacao['professor_id'] !== (int) $professorId) {
        $erros[] = 'Você não possui permissão para editar esta avaliação.';
        $avaliacao = null;
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados da avaliação.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $avaliacao !== null) {
    $titulo = trim((string) ($_POST['titulo'] ?? ''));
    $tipo = trim((string) ($_POST['tipo'] ?? ''));
    $dataAvaliacao = trim((string) ($_POST['data_avaliacao'] ?? ''));
    $valorMaximo = trim((string) ($_POST['valor_maximo'] ?? ''));
    $descricao = trim((string) ($_POST['descricao'] ?? ''));

    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if ($titulo === '') {
        $erros[] = 'O título da avaliação é obrigatório.';
    } elseif (mb_strlen($titulo, 'UTF-8') > 120) {
        $erros[] = 'O título deve ter no máximo 120 caracteres.';
    }

    $tiposPermitidos = ['prova', 'trabalho', 'atividade', 'participacao', 'outro'];
    if (!in_array($tipo, $tiposPermitidos, true)) {
        $erros[] = 'Selecione um tipo de avaliação válido.';
    }

    $valorNormalizado = str_replace(',', '.', $valorMaximo);
    $valorMaximoFloat = filter_var($valorNormalizado, FILTER_VALIDATE_FLOAT);
    if ($valorMaximoFloat === false || $valorMaximoFloat <= 0 || $valorMaximoFloat > 100) {
        $erros[] = 'Informe um valor máximo válido (ex: 10.0). O limite usual é 100.';
    }

    if ($dataAvaliacao !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataAvaliacao)) {
        $erros[] = 'Informe uma data de avaliação válida.';
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $sql = "
                UPDATE avaliacoes
                SET titulo = :titulo,
                    tipo = :tipo,
                    data_avaliacao = :data_avaliacao,
                    valor_maximo = :valor_maximo,
                    descricao = :descricao
                WHERE id = :id
            ";

            $stmtUpdate = $pdo->prepare($sql);
            $stmtUpdate->execute([
                'titulo'         => $titulo,
                'tipo'           => $tipo,
                'data_avaliacao' => $dataAvaliacao !== '' ? $dataAvaliacao : null,
                'valor_maximo'   => $valorMaximoFloat,
                'descricao'      => $descricao !== '' ? $descricao : null,
                'id'             => $id
            ]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: ' . BASE_URL . '/avaliacoes/index.php?sucesso=atualizada');
            exit;

        } catch (Throwable $e) {
            $erros[] = 'Ocorreu um erro ao salvar as alterações no banco de dados.';
        }
    } else {
        $avaliacao['titulo'] = $titulo;
        $avaliacao['tipo'] = $tipo;
        $avaliacao['data_avaliacao'] = $dataAvaliacao;
        $avaliacao['valor_maximo'] = $valorMaximo;
        $avaliacao['descricao'] = $descricao;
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
                <h1 class="h3 fw-bold mb-1">Editar avaliação</h1>
                <p class="text-muted small mb-0">
                    Altere os detalhes da avaliação.
                </p>
            </div>
            <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Voltar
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

        <!-- FORMULÁRIO DE EDIÇÃO -->
        <?php if ($avaliacao): ?>
            <?php
            $valorExibicao = is_numeric($avaliacao['valor_maximo'])
                ? rtrim(rtrim((string) $avaliacao['valor_maximo'], '0'), '.')
                : (string) $avaliacao['valor_maximo'];
            ?>
            <div class="dashboard-panel">
                <div class="dashboard-panel-header">
                    <h2 class="h5 mb-0">Dados da Avaliação</h2>
                </div>
                <div class="p-3 p-md-4">
                    <form method="POST" action="<?= BASE_URL ?>/avaliacoes/editar.php?id=<?= (int) $id ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                        <div class="row g-3 mb-3 mb-md-4">
                            <div class="col-12">
                                <label class="form-label">Turma e Disciplina</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    disabled
                                    value="<?= e($avaliacao['turma_nome']) ?> (<?= e($avaliacao['ano_letivo']) ?>) — <?= e($avaliacao['disciplina_nome']) ?>"
                                >
                                <div class="form-text text-warning">
                                    <i class="bi bi-info-circle me-1"></i>
                                    Não é possível alterar a turma de uma avaliação já criada para preservar a integridade das notas.
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-md-5">
                                <label for="titulo" class="form-label">Título da Avaliação *</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="titulo"
                                    name="titulo"
                                    value="<?= e($avaliacao['titulo']) ?>"
                                    required
                                    maxlength="120"
                                >
                            </div>

                            <div class="col-12 col-sm-6 col-md-3">
                                <label for="tipo" class="form-label">Tipo *</label>
                                <select class="form-select" id="tipo" name="tipo" required>
                                    <option value="prova" <?= $avaliacao['tipo'] === 'prova' ? 'selected' : '' ?>>Prova</option>
                                    <option value="trabalho" <?= $avaliacao['tipo'] === 'trabalho' ? 'selected' : '' ?>>Trabalho</option>
                                    <option value="atividade" <?= $avaliacao['tipo'] === 'atividade' ? 'selected' : '' ?>>Atividade</option>
                                    <option value="participacao" <?= $avaliacao['tipo'] === 'participacao' ? 'selected' : '' ?>>Participação</option>
                                    <option value="outro" <?= $avaliacao['tipo'] === 'outro' ? 'selected' : '' ?>>Outro</option>
                                </select>
                            </div>

                            <div class="col-6 col-sm-6 col-md-2">
                                <label for="valor_maximo" class="form-label">Valor Máximo *</label>
                                <input
                                    type="number"
                                    step="0.1"
                                    min="0.1"
                                    max="100"
                                    class="form-control"
                                    id="valor_maximo"
                                    name="valor_maximo"
                                    value="<?= e($valorExibicao) ?>"
                                    required
                                >
                            </div>

                            <div class="col-6 col-sm-6 col-md-2">
                                <label for="data_avaliacao" class="form-label">Data</label>
                                <input
                                    type="date"
                                    class="form-control"
                                    id="data_avaliacao"
                                    name="data_avaliacao"
                                    value="<?= e($avaliacao['data_avaliacao']) ?>"
                                >
                            </div>

                            <div class="col-12">
                                <label for="descricao" class="form-label">Descrição ou Instruções</label>
                                <textarea
                                    class="form-control"
                                    id="descricao"
                                    name="descricao"
                                    rows="3"
                                ><?= e($avaliacao['descricao']) ?></textarea>
                            </div>
                        </div>

                        <div class="form-actions d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                            <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary">Cancelar</a>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save me-1"></i> Salvar Alterações
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>