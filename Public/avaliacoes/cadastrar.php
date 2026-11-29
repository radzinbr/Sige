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

$valores = [
    'disciplina_turma_id' => '',
    'titulo'              => '',
    'tipo'                => 'prova',
    'data_avaliacao'      => date('Y-m-d'),
    'valor_maximo'        => '10.0',
    'descricao'           => ''
];

$listaDisciplinasTurmas = [];
$erros = [];
$pdo = null;

$perfilUsuario = $_SESSION['usuario_perfil'] ?? $_SESSION['perfil'] ?? '';
$professorId = $_SESSION['professor_id'] ?? null;

try {
    $database = new Database();
    $pdo = $database->connect();

    $sqlDt = "
        SELECT
            dt.id,
            t.nome AS turma_nome,
            t.ano_letivo,
            d.nome AS disciplina_nome,
            p.nome_completo AS professor_nome
        FROM disciplinas_turmas dt
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        LEFT JOIN professores p ON p.id = dt.professor_id AND p.excluido_em IS NULL
        WHERE t.status = 'ativa' AND t.excluido_em IS NULL
          AND d.status = 'ativa' AND d.excluido_em IS NULL
    ";
    $paramsDt = [];

    if ($perfilUsuario === 'professor' && !empty($professorId)) {
        $sqlDt .= " AND dt.professor_id = :professor_id";
        $paramsDt['professor_id'] = (int) $professorId;
    }

    $sqlDt .= " ORDER BY t.ano_letivo DESC, t.nome ASC, d.nome ASC";

    $stmtDt = $pdo->prepare($sqlDt);
    $stmtDt->execute($paramsDt);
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

    $dtId = filter_var($valores['disciplina_turma_id'], FILTER_VALIDATE_INT);
    if (!$dtId || $dtId <= 0) {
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
            $sqlVerifica = "
                SELECT dt.id, dt.professor_id
                FROM disciplinas_turmas dt
                INNER JOIN turmas t ON t.id = dt.turma_id
                INNER JOIN disciplinas d ON d.id = dt.disciplina_id
                WHERE dt.id = :dt_id
                  AND t.status = 'ativa' AND t.excluido_em IS NULL
                  AND d.status = 'ativa' AND d.excluido_em IS NULL
            ";
            $paramsVerifica = ['dt_id' => $dtId];

            if ($perfilUsuario === 'professor' && !empty($professorId)) {
                $sqlVerifica .= " AND dt.professor_id = :professor_id";
                $paramsVerifica['professor_id'] = (int) $professorId;
            }

            $sqlVerifica .= " LIMIT 1";

            $stmtVerifica = $pdo->prepare($sqlVerifica);
            $stmtVerifica->execute($paramsVerifica);

            if (!$stmtVerifica->fetch()) {
                $erros[] = 'A turma e disciplina selecionada não está disponível para receber novas avaliações.';
            }

            if (empty($erros)) {
                $sql = "
                    INSERT INTO avaliacoes (
                        disciplina_turma_id, titulo, tipo, data_avaliacao, valor_maximo, descricao
                    ) VALUES (
                        :dt_id, :titulo, :tipo, :data_avaliacao, :valor_maximo, :descricao
                    )
                ";

                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    'dt_id'          => $dtId,
                    'titulo'         => $valores['titulo'],
                    'tipo'           => $valores['tipo'],
                    'data_avaliacao' => $valores['data_avaliacao'] !== '' ? $valores['data_avaliacao'] : null,
                    'valor_maximo'   => $valorMaximo,
                    'descricao'      => $valores['descricao'] !== '' ? $valores['descricao'] : null
                ]);

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: ' . BASE_URL . '/avaliacoes/index.php?sucesso=cadastrada');
                exit;
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Não foi possível salvar a avaliação. Verifique os dados e tente novamente.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Ocorreu um erro inesperado ao cadastrar a avaliação.';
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
                <h1 class="h3 fw-bold mb-1">Nova avaliação</h1>
                <p class="text-muted small mb-0">
                    Cadastre uma prova, trabalho ou atividade para lançamento de notas.
                </p>
            </div>
            <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Voltar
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

        <!-- FORMULÁRIO DE CADASTRO -->
        <div class="dashboard-panel">
            <div class="dashboard-panel-header">
                <h2 class="h5 mb-0">Dados da Avaliação</h2>
            </div>

            <div class="p-3 p-md-4">
                <form method="POST" action="<?= BASE_URL ?>/avaliacoes/cadastrar.php">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="row g-3 mb-3 mb-md-4">
                        <div class="col-12">
                            <label for="disciplina_turma_id" class="form-label">Turma e Disciplina *</label>
                            <select class="form-select" id="disciplina_turma_id" name="disciplina_turma_id" required>
                                <option value="">Selecione...</option>
                                <?php foreach ($listaDisciplinasTurmas as $dt): ?>
                                    <option value="<?= (int) $dt['id'] ?>" <?= (string) $valores['disciplina_turma_id'] === (string) $dt['id'] ? 'selected' : '' ?>>
                                        <?= e($dt['turma_nome']) ?> (<?= e($dt['ano_letivo']) ?>)
                                        — <?= e($dt['disciplina_nome']) ?>
                                        <?= $dt['professor_nome'] ? ' (Prof. ' . e($dt['professor_nome']) . ')' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (empty($listaDisciplinasTurmas)): ?>
                                <div class="form-text text-danger">Não há turmas e disciplinas ativas disponíveis.</div>
                            <?php endif; ?>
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
                                value="<?= e($valores['titulo']) ?>"
                                placeholder="Ex: Prova Bimestral 1"
                                required
                                maxlength="120"
                            >
                        </div>

                        <div class="col-12 col-sm-6 col-md-3">
                            <label for="tipo" class="form-label">Tipo *</label>
                            <select class="form-select" id="tipo" name="tipo" required>
                                <option value="prova" <?= $valores['tipo'] === 'prova' ? 'selected' : '' ?>>Prova</option>
                                <option value="trabalho" <?= $valores['tipo'] === 'trabalho' ? 'selected' : '' ?>>Trabalho</option>
                                <option value="atividade" <?= $valores['tipo'] === 'atividade' ? 'selected' : '' ?>>Atividade</option>
                                <option value="participacao" <?= $valores['tipo'] === 'participacao' ? 'selected' : '' ?>>Participação</option>
                                <option value="outro" <?= $valores['tipo'] === 'outro' ? 'selected' : '' ?>>Outro</option>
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
                                value="<?= e($valores['valor_maximo']) ?>"
                                required
                            >
                            <div class="form-text">Ex: 10.0</div>
                        </div>

                        <div class="col-6 col-sm-6 col-md-2">
                            <label for="data_avaliacao" class="form-label">Data (Opcional)</label>
                            <input
                                type="date"
                                class="form-control"
                                id="data_avaliacao"
                                name="data_avaliacao"
                                value="<?= e($valores['data_avaliacao']) ?>"
                            >
                        </div>

                        <div class="col-12">
                            <label for="descricao" class="form-label">Descrição ou Instruções (Opcional)</label>
                            <textarea
                                class="form-control"
                                id="descricao"
                                name="descricao"
                                rows="3"
                            ><?= e($valores['descricao']) ?></textarea>
                        </div>
                    </div>

                    <div class="form-actions d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                        <a href="<?= BASE_URL ?>/avaliacoes/index.php" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary" <?= empty($listaDisciplinasTurmas) ? 'disabled' : '' ?>>
                            <i class="bi bi-save me-1"></i> Cadastrar
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>