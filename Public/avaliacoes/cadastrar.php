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

$valores = [
    'disciplina_turma_id' => '',
    'titulo' => '',
    'tipo' => 'prova',
    'data_avaliacao' => date('Y-m-d'),
    'valor_maximo' => '10.0',
    'descricao' => ''
];

$listaDisciplinasTurmas = [];
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Carregar opções de Turmas/Disciplinas ativas
    $stmtDt = $pdo->query("
        SELECT 
            dt.id, 
            t.nome AS turma_nome, 
            t.ano_letivo, 
            d.nome AS disciplina_nome,
            p.nome_completo AS professor_nome
        FROM disciplinas_turmas dt
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        LEFT JOIN professores p ON p.id = dt.professor_id
        WHERE t.status = 'ativa' AND t.excluido_em IS NULL
          AND d.status = 'ativa'
        ORDER BY t.ano_letivo DESC, t.nome ASC, d.nome ASC
    ");
    $listaDisciplinasTurmas = $stmtDt->fetchAll();

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar as turmas e disciplinas.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $valorPadrao) {
        $valores[$campo] = trim((string) ($_POST[$campo] ?? ''));
    }

    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    // Validações
    $dtId = filter_var($valores['disciplina_turma_id'], FILTER_VALIDATE_INT);
    if (!$dtId) {
        $erros[] = 'Selecione a turma e disciplina válida.';
    }

    if ($valores['titulo'] === '') {
        $erros[] = 'O título da avaliação é obrigatório.';
    } elseif (mb_strlen($valores['titulo'], 'UTF-8') > 120) {
        $erros[] = 'O título deve ter no máximo 120 caracteres.';
    }

    $tiposPermitidos = ['prova', 'trabalho', 'atividade', 'participacao', 'outro'];
    if (!in_array($valores['tipo'], $tiposPermitidos, true)) {
        $erros[] = 'Selecione um tipo de avaliação válido.';
    }

    $valorMaximo = filter_var($valores['valor_maximo'], FILTER_VALIDATE_FLOAT);
    if ($valorMaximo === false || $valorMaximo <= 0 || $valorMaximo > 100) {
        $erros[] = 'Informe um valor máximo válido (ex: 10.0). O limite usual é 100.';
    }

    $dataValida = true;
    if ($valores['data_avaliacao'] !== '') {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $valores['data_avaliacao'])) {
            $dataValida = false;
        }
    }
    if (!$dataValida) {
        $erros[] = 'Informe uma data de avaliação válida.';
    }

    if (empty($erros) && $pdo !== null) {
        try {
            // Verificar se a disciplina_turma_id existe e está ativa
            $stmtVerifica = $pdo->prepare("
                SELECT dt.id FROM disciplinas_turmas dt
                INNER JOIN turmas t ON t.id = dt.turma_id
                WHERE dt.id = :dt_id AND t.status = 'ativa' AND t.excluido_em IS NULL
            ");
            $stmtVerifica->execute(['dt_id' => $dtId]);
            if (!$stmtVerifica->fetch()) {
                $erros[] = 'A turma selecionada não está disponível para receber novas avaliações.';
            }

            if (empty($erros)) {
                $sql = "INSERT INTO avaliacoes (
                            disciplina_turma_id, titulo, tipo, data_avaliacao, valor_maximo, descricao
                        ) VALUES (
                            :dt_id, :titulo, :tipo, :data_avaliacao, :valor_maximo, :descricao
                        )";
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'dt_id' => $dtId,
                    'titulo' => $valores['titulo'],
                    'tipo' => $valores['tipo'],
                    'data_avaliacao' => $valores['data_avaliacao'] !== '' ? $valores['data_avaliacao'] : null,
                    'valor_maximo' => $valorMaximo,
                    'descricao' => $valores['descricao'] !== '' ? $valores['descricao'] : null
                ]);

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: ' . BASE_URL . '/avaliacoes/index.php?sucesso=cadastrada');
                exit;
            }

       } catch (PDOException $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    
    // ADICIONE ESTA LINHA TEMPORARIAMENTE:
    $erros[] = 'ERRO TÉCNICO: ' . $e->getMessage();
}   
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">
    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Nova avaliação</h1>
            <p class="text-secondary mb-0">Cadastre uma prova, trabalho ou atividade para lançamento de notas.</p>
        </div>
        <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Voltar
        </a>
    </div>

    <?php if (!empty($erros)): ?>
        <div class="alert alert-danger" role="alert">
            <strong>Ocorreram problemas:</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($erros as $erro): ?>
                    <li><?= e($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="dashboard-panel">
        <div class="dashboard-panel-header">
            <h2 class="h5 mb-0">Dados da Avaliação</h2>
        </div>

        <div class="p-4">
            <form method="POST" action="<?= BASE_URL ?>/avaliacoes/cadastrar.php">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <div class="row g-3 mb-4">
                    <div class="col-md-12">
                        <label for="disciplina_turma_id" class="form-label">Turma e Disciplina *</label>
                        <select class="form-select" id="disciplina_turma_id" name="disciplina_turma_id" required>
                            <option value="">Selecione...</option>
                            <?php foreach ($listaDisciplinasTurmas as $dt): ?>
                                <option value="<?= (int) $dt['id'] ?>" <?= $valores['disciplina_turma_id'] == $dt['id'] ? 'selected' : '' ?>>
                                    <?= e($dt['turma_nome']) ?> (<?= e($dt['ano_letivo']) ?>) 
                                    — <?= e($dt['disciplina_nome']) ?>
                                    <?= $dt['professor_nome'] ? ' (Prof. ' . e($dt['professor_nome']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-5">
                        <label for="titulo" class="form-label">Título da Avaliação *</label>
                        <input type="text" class="form-control" id="titulo" name="titulo" 
                               value="<?= e($valores['titulo']) ?>" placeholder="Ex: Prova Bimestral 1" required maxlength="120">
                    </div>

                    <div class="col-md-3">
                        <label for="tipo" class="form-label">Tipo *</label>
                        <select class="form-select" id="tipo" name="tipo" required>
                            <option value="prova" <?= $valores['tipo'] === 'prova' ? 'selected' : '' ?>>Prova</option>
                            <option value="trabalho" <?= $valores['tipo'] === 'trabalho' ? 'selected' : '' ?>>Trabalho</option>
                            <option value="atividade" <?= $valores['tipo'] === 'atividade' ? 'selected' : '' ?>>Atividade</option>
                            <option value="participacao" <?= $valores['tipo'] === 'participacao' ? 'selected' : '' ?>>Participação</option>
                            <option value="outro" <?= $valores['tipo'] === 'outro' ? 'selected' : '' ?>>Outro</option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label for="valor_maximo" class="form-label">Valor Máximo *</label>
                        <input type="number" step="0.1" min="0.1" max="100" class="form-control" id="valor_maximo" name="valor_maximo" 
                               value="<?= e($valores['valor_maximo']) ?>" required>
                        <div class="form-text">Ex: 10.0</div>
                    </div>

                    <div class="col-md-2">
                        <label for="data_avaliacao" class="form-label">Data (Opcional)</label>
                        <input type="date" class="form-control" id="data_avaliacao" name="data_avaliacao" 
                               value="<?= e($valores['data_avaliacao']) ?>">
                    </div>

                    <div class="col-12">
                        <label for="descricao" class="form-label">Descrição ou Instruções (Opcional)</label>
                        <textarea class="form-control" id="descricao" name="descricao" rows="3"><?= e($valores['descricao']) ?></textarea>
                    </div>
                </div>

                <div class="form-actions d-flex justify-content-end gap-2 mt-4">
                    <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary" <?= empty($listaDisciplinasTurmas) ? 'disabled' : '' ?>>
                        <i class="bi bi-save me-1"></i> Cadastrar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>