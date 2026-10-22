<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "chamadas";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: ' . BASE_URL . '/chamadas/index.php?erro=nao_encontrada');
    exit;
}

$erros = [];
$pdo = null;
$chamada = null;
$alunos = [];
$presencasMarcadas = [];

try {
    $database = new Database();
    $pdo = $database->connect();

    // 1. Carregar os dados da chamada atual
    $stmtChamada = $pdo->prepare("
        SELECT 
            c.id, c.data_aula, c.conteudo, c.observacoes, c.disciplina_turma_id,
            t.id AS turma_id, t.nome AS turma_nome, t.ano_letivo,
            d.nome AS disciplina_nome
        FROM chamadas c
        INNER JOIN disciplinas_turmas dt ON dt.id = c.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        WHERE c.id = :id
    ");
    $stmtChamada->execute(['id' => $id]);
    $chamada = $stmtChamada->fetch();

    if (!$chamada) {
        header('Location: ' . BASE_URL . '/chamadas/index.php?erro=nao_encontrada');
        exit;
    }

    // 2. Carregar alunos
    // Trazemos matrículas ATIVAS ou que JÁ TENHAM PRESENÇA nesta chamada.
    // Isso garante que alunos transferidos/cancelados não sumam do histórico de chamadas passadas.
    $stmtAlunos = $pdo->prepare("
        SELECT 
            m.id AS matricula_id, 
            a.nome_completo, 
            a.matricula,
            m.status AS matricula_status,
            p.status AS presenca_status
        FROM matriculas m
        INNER JOIN alunos a ON a.id = m.aluno_id
        LEFT JOIN presencas p ON p.matricula_id = m.id AND p.chamada_id = :chamada_id
        WHERE m.turma_id = :turma_id
          AND m.ano_letivo = :ano_letivo
          AND (m.status = 'ativa' OR p.id IS NOT NULL)
        ORDER BY a.nome_completo ASC
    ");
    $stmtAlunos->execute([
        'chamada_id' => $id,
        'turma_id' => $chamada['turma_id'],
        'ano_letivo' => $chamada['ano_letivo']
    ]);
    
    $alunos = $stmtAlunos->fetchAll();

    // Preencher as presenças marcadas atuais para a view
    foreach ($alunos as $aluno) {
        // Se já tiver no banco, usa. Se for matrícula ativa nova que entrou depois da chamada, padrão 'presente'
        $presencasMarcadas[$aluno['matricula_id']] = $aluno['presenca_status'] ?? 'presente';
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados da chamada.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conteudo = trim((string)($_POST['conteudo'] ?? ''));
    $observacoes = trim((string)($_POST['observacoes'] ?? ''));
    $presencasPost = (array)($_POST['presencas'] ?? []);
    $token = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if ($conteudo === '') {
        $erros[] = 'O preenchimento do conteúdo da aula é obrigatório.';
    }

    $statusPermitidos = ['presente', 'falta', 'justificada', 'atraso'];
    foreach ($alunos as $aluno) {
        $matId = $aluno['matricula_id'];
        if (!isset($presencasPost[$matId]) || !in_array($presencasPost[$matId], $statusPermitidos, true)) {
            $erros[] = "A situação de presença do aluno " . $aluno['nome_completo'] . " é inválida ou não foi informada.";
            break;
        }
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $pdo->beginTransaction();

            // Atualiza os dados base da chamada
            $stmtUpdate = $pdo->prepare("
                UPDATE chamadas 
                SET conteudo = :conteudo, 
                    observacoes = :observacoes
                WHERE id = :id
            ");
            $stmtUpdate->execute([
                'conteudo' => $conteudo,
                'observacoes' => $observacoes !== '' ? $observacoes : null,
                'id' => $id
            ]);

            // Atualiza (ou insere) cada presença
            $stmtCheck = $pdo->prepare("SELECT id FROM presencas WHERE chamada_id = :chamada_id AND matricula_id = :mat_id");
            $stmtInsert = $pdo->prepare("INSERT INTO presencas (chamada_id, matricula_id, status) VALUES (:chamada_id, :mat_id, :status)");
            $stmtUpdatePresenca = $pdo->prepare("UPDATE presencas SET status = :status WHERE id = :id");

            foreach ($alunos as $aluno) {
                $matId = $aluno['matricula_id'];
                $novoStatus = $presencasPost[$matId];

                $stmtCheck->execute(['chamada_id' => $id, 'mat_id' => $matId]);
                $presencaExistente = $stmtCheck->fetch();

                if ($presencaExistente) {
                    $stmtUpdatePresenca->execute([
                        'status' => $novoStatus,
                        'id' => $presencaExistente['id']
                    ]);
                } else {
                    $stmtInsert->execute([
                        'chamada_id' => $id,
                        'mat_id' => $matId,
                        'status' => $novoStatus
                    ]);
                }
            }

            $pdo->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/chamadas/index.php?sucesso=atualizada');
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Ocorreu um erro ao salvar as alterações da chamada.';
        }
    } else {
        // Se houve erro de validação, manter os dados que o usuário preencheu no formulário
        $chamada['conteudo'] = $conteudo;
        $chamada['observacoes'] = $observacoes;
        $presencasMarcadas = $presencasPost;
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">
    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Editar chamada</h1>
            <p class="text-secondary mb-0">Modifique o conteúdo ou corrija as faltas registradas.</p>
        </div>
        <a href="<?= BASE_URL ?>/chamadas/index.php" class="btn btn-outline-secondary">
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

    <?php if ($chamada): ?>
        <form method="POST" action="<?= BASE_URL ?>/chamadas/editar.php?id=<?= (int)$id ?>">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="dashboard-panel mb-4 border-primary border-opacity-25">
                        <div class="dashboard-panel-header bg-primary bg-opacity-10">
                            <h2 class="h5 mb-0 text-primary">Informações da Aula</h2>
                        </div>
                        <div class="p-4">
                            <dl class="mb-0">
                                <dt class="text-secondary fw-normal">Turma</dt>
                                <dd class="fw-semibold"><?= e($chamada['turma_nome']) ?> (<?= e($chamada['ano_letivo']) ?>)</dd>
                                
                                <dt class="text-secondary fw-normal">Disciplina</dt>
                                <dd class="fw-semibold"><?= e($chamada['disciplina_nome']) ?></dd>
                                
                                <dt class="text-secondary fw-normal">Data</dt>
                                <dd class="fw-semibold mb-0"><?= date('d/m/Y', strtotime($chamada['data_aula'])) ?></dd>
                            </dl>
                            <div class="mt-3 form-text text-warning">
                                <i class="bi bi-info-circle"></i> Para alterar a data ou a turma, você deve excluir esta chamada e criar uma nova.
                            </div>
                        </div>
                    </div>

                    <div class="dashboard-panel">
                        <div class="dashboard-panel-header">
                            <h2 class="h5 mb-0">Conteúdo</h2>
                        </div>
                        <div class="p-4">
                            <div class="mb-3">
                                <label for="conteudo" class="form-label">Conteúdo da Aula *</label>
                                <input type="text" class="form-control" id="conteudo" name="conteudo" 
                                       value="<?= e($chamada['conteudo']) ?>" required maxlength="255">
                            </div>
                            
                            <div>
                                <label for="observacoes" class="form-label">Observações</label>
                                <textarea class="form-control" id="observacoes" name="observacoes" rows="3"><?= e($chamada['observacoes']) ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="dashboard-panel h-100">
                        <div class="dashboard-panel-header d-flex justify-content-between align-items-center">
                            <h2 class="h5 mb-0">Lista de Frequência</h2>
                            <span class="badge bg-secondary"><?= count($alunos) ?> alunos</span>
                        </div>
                        
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Aluno</th>
                                        <th class="text-center" style="width: 90px;">Presente</th>
                                        <th class="text-center" style="width: 90px;">Falta</th>
                                        <th class="text-center" style="width: 90px;">Atraso</th>
                                        <th class="text-center" style="width: 90px;">Justificada</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($alunos as $aluno): ?>
                                        <?php 
                                            $matId = $aluno['matricula_id'];
                                            $statusAtual = $presencasMarcadas[$matId] ?? 'presente';
                                            $alunoInativo = $aluno['matricula_status'] !== 'ativa';
                                        ?>
                                        <tr <?= $alunoInativo ? 'class="table-warning"' : '' ?>>
                                            <td>
                                                <div class="fw-semibold">
                                                    <?= e($aluno['nome_completo']) ?>
                                                    <?php if ($alunoInativo): ?>
                                                        <span class="badge text-bg-warning ms-1" title="Matrícula <?= e($aluno['matricula_status']) ?>">
                                                            Inativo
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <small class="text-secondary">Mat.: <?= e($aluno['matricula']) ?></small>
                                            </td>
                                            <td class="text-center">
                                                <input class="form-check-input fs-5" type="radio" 
                                                       name="presencas[<?= $matId ?>]" value="presente" 
                                                       <?= $statusAtual === 'presente' ? 'checked' : '' ?> required>
                                            </td>
                                            <td class="text-center">
                                                <input class="form-check-input fs-5" type="radio" 
                                                       name="presencas[<?= $matId ?>]" value="falta" 
                                                       <?= $statusAtual === 'falta' ? 'checked' : '' ?>>
                                            </td>
                                            <td class="text-center">
                                                <input class="form-check-input fs-5" type="radio" 
                                                       name="presencas[<?= $matId ?>]" value="atraso" 
                                                       <?= $statusAtual === 'atraso' ? 'checked' : '' ?>>
                                            </td>
                                            <td class="text-center">
                                                <input class="form-check-input fs-5" type="radio" 
                                                       name="presencas[<?= $matId ?>]" value="justificada" 
                                                       <?= $statusAtual === 'justificada' ? 'checked' : '' ?>>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="p-4 border-top bg-light text-end rounded-bottom">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="bi bi-save me-1"></i> Salvar Alterações
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>