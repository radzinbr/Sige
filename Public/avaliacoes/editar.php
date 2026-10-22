<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "avaliacoes";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: ' . BASE_URL . '/avaliacoes/index.php?erro=nao_encontrada');
    exit;
}

$erros = [];
$pdo = null;
$avaliacao = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmt = $pdo->prepare("
        SELECT 
            a.*, 
            t.nome AS turma_nome, 
            t.ano_letivo, 
            d.nome AS disciplina_nome
        FROM avaliacoes a
        INNER JOIN disciplinas_turmas dt ON dt.id = a.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        WHERE a.id = :id
    ");
    $stmt->execute(['id' => $id]);
    $avaliacao = $stmt->fetch();

    if (!$avaliacao) {
        header('Location: ' . BASE_URL . '/avaliacoes/index.php?erro=nao_encontrada');
        exit;
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados da avaliação.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
    }

    $tiposPermitidos = ['prova', 'trabalho', 'atividade', 'participacao', 'outro'];
    if (!in_array($tipo, $tiposPermitidos, true)) {
        $erros[] = 'Selecione um tipo de avaliação válido.';
    }

    // Aceita vírgula ou ponto no PHP
    $valorMaximoFloat = (float) str_replace(',', '.', $valorMaximo);
    if ($valorMaximoFloat <= 0 || $valorMaximoFloat > 100) {
        $erros[] = 'Informe um valor máximo válido (ex: 10.0).';
    }

    if ($dataAvaliacao !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataAvaliacao)) {
        $erros[] = 'Informe uma data de avaliação válida.';
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $sql = "UPDATE avaliacoes SET 
                        titulo = :titulo, 
                        tipo = :tipo, 
                        data_avaliacao = :data_avaliacao, 
                        valor_maximo = :valor_maximo, 
                        descricao = :descricao
                    WHERE id = :id";
            
            $stmtUpdate = $pdo->prepare($sql);
            $stmtUpdate->execute([
                'titulo' => $titulo,
                'tipo' => $tipo,
                'data_avaliacao' => $dataAvaliacao !== '' ? $dataAvaliacao : null,
                'valor_maximo' => $valorMaximoFloat,
                'descricao' => $descricao !== '' ? $descricao : null,
                'id' => $id
            ]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: ' . BASE_URL . '/avaliacoes/index.php?sucesso=atualizada');
            exit;

        } catch (Throwable $e) {
            $erros[] = 'Ocorreu um erro ao salvar as alterações no banco de dados.';
        }
    } else {
        // Mantém os dados preenchidos em caso de erro
        $avaliacao['titulo'] = $titulo;
        $avaliacao['tipo'] = $tipo;
        $avaliacao['data_avaliacao'] = $dataAvaliacao;
        $avaliacao['valor_maximo'] = $valorMaximo;
        $avaliacao['descricao'] = $descricao;
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">
    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Editar avaliação</h1>
            <p class="text-secondary mb-0">Altere os detalhes da avaliação.</p>
        </div>
        <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary">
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

    <?php if ($avaliacao): ?>
        <div class="dashboard-panel">
            <div class="dashboard-panel-header">
                <h2 class="h5 mb-0">Dados da Avaliação</h2>
            </div>
            <div class="p-4">
                <form method="POST" action="<?= BASE_URL ?>/avaliacoes/editar.php?id=<?= (int)$id ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="row g-3 mb-4">
                        <div class="col-md-12">
                            <label class="form-label">Turma e Disciplina</label>
                            <input type="text" class="form-control" disabled 
                                   value="<?= e($avaliacao['turma_nome']) ?> (<?= e($avaliacao['ano_letivo']) ?>) — <?= e($avaliacao['disciplina_nome']) ?>">
                            <div class="form-text text-warning">
                                <i class="bi bi-info-circle"></i> Não é possível alterar a turma de uma avaliação já criada para preservar a integridade das notas.
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="titulo" class="form-label">Título da Avaliação *</label>
                            <input type="text" class="form-control" id="titulo" name="titulo" 
                                   value="<?= e($avaliacao['titulo']) ?>" required maxlength="120">
                        </div>

                        <div class="col-md-3">
                            <label for="tipo" class="form-label">Tipo *</label>
                            <select class="form-select" id="tipo" name="tipo" required>
                                <option value="prova" <?= $avaliacao['tipo'] === 'prova' ? 'selected' : '' ?>>Prova</option>
                                <option value="trabalho" <?= $avaliacao['tipo'] === 'trabalho' ? 'selected' : '' ?>>Trabalho</option>
                                <option value="atividade" <?= $avaliacao['tipo'] === 'atividade' ? 'selected' : '' ?>>Atividade</option>
                                <option value="participacao" <?= $avaliacao['tipo'] === 'participacao' ? 'selected' : '' ?>>Participação</option>
                                <option value="outro" <?= $avaliacao['tipo'] === 'outro' ? 'selected' : '' ?>>Outro</option>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label for="valor_maximo" class="form-label">Valor Máximo *</label>
                            <input type="number" step="0.1" min="0.1" max="100" class="form-control" id="valor_maximo" name="valor_maximo" 
                                   value="<?= e(rtrim(rtrim((string)$avaliacao['valor_maximo'], '0'), '.')) ?>" required>
                        </div>

                        <div class="col-md-2">
                            <label for="data_avaliacao" class="form-label">Data</label>
                            <input type="date" class="form-control" id="data_avaliacao" name="data_avaliacao" 
                                   value="<?= e($avaliacao['data_avaliacao']) ?>">
                        </div>

                        <div class="col-12">
                            <label for="descricao" class="form-label">Descrição ou Instruções</label>
                            <textarea class="form-control" id="descricao" name="descricao" rows="3"><?= e($avaliacao['descricao']) ?></textarea>
                        </div>
                    </div>

                    <div class="form-actions d-flex justify-content-end gap-2 mt-4">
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

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>