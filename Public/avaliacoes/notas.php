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

$av_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$av_id) {
    header('Location: ' . BASE_URL . '/avaliacoes/index.php?erro=nao_encontrada');
    exit;
}

$erros = [];
$pdo = null;
$avaliacao = null;
$alunos = [];

try {
    $database = new Database();
    $pdo = $database->connect();

    // Buscar dados da avaliação e da turma relacionada
    $stmtAv = $pdo->prepare("
        SELECT 
            a.*, 
            t.id AS turma_id, t.nome AS turma_nome, t.ano_letivo, 
            d.nome AS disciplina_nome
        FROM avaliacoes a
        INNER JOIN disciplinas_turmas dt ON dt.id = a.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        WHERE a.id = :id
    ");
    $stmtAv->execute(['id' => $av_id]);
    $avaliacao = $stmtAv->fetch();

    if (!$avaliacao) {
        header('Location: ' . BASE_URL . '/avaliacoes/index.php?erro=nao_encontrada');
        exit;
    }

    $valorMaximo = (float) $avaliacao['valor_maximo'];

    // Buscar alunos e notas já cadastradas
    // Traz ativos OU quem já tiver nota cadastrada (preservar histórico)
    $stmtAlunos = $pdo->prepare("
        SELECT 
            m.id AS matricula_id, 
            al.nome_completo, 
            al.matricula,
            m.status AS matricula_status,
            n.id AS nota_id,
            n.nota,
            n.observacao
        FROM matriculas m
        INNER JOIN alunos al ON al.id = m.aluno_id
        LEFT JOIN notas n ON n.matricula_id = m.id AND n.avaliacao_id = :av_id
        WHERE m.turma_id = :turma_id 
          AND m.ano_letivo = :ano_letivo
          AND (m.status = 'ativa' OR n.id IS NOT NULL)
        ORDER BY al.nome_completo ASC
    ");
    
    $stmtAlunos->execute([
        'av_id' => $av_id,
        'turma_id' => $avaliacao['turma_id'],
        'ano_letivo' => $avaliacao['ano_letivo']
    ]);
    $alunos = $stmtAlunos->fetchAll();

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar as informações para o lançamento de notas.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $notasEnviadas = $_POST['notas'] ?? [];
    $obsEnviadas = $_POST['obs'] ?? [];
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    // Validação
    $notasValidadas = [];
    if (empty($erros)) {
        foreach ($alunos as $aluno) {
            $mat_id = $aluno['matricula_id'];
            $valorNotaInput = trim((string)($notasEnviadas[$mat_id] ?? ''));
            $obsInput = trim((string)($obsEnviadas[$mat_id] ?? ''));

            if ($valorNotaInput !== '') {
                // Aceita vírgula
                $valorNotaStr = str_replace(',', '.', $valorNotaInput);
                if (!is_numeric($valorNotaStr)) {
                    $erros[] = "A nota do aluno {$aluno['nome_completo']} deve ser um número válido.";
                    break;
                }
                
                $valorNota = (float) $valorNotaStr;
                
                if ($valorNota < 0 || $valorNota > $valorMaximo) {
                    $erros[] = "A nota do aluno {$aluno['nome_completo']} deve estar entre 0 e {$valorMaximo}.";
                    break;
                }
                
                $notasValidadas[$mat_id] = [
                    'nota' => $valorNota,
                    'obs' => $obsInput !== '' ? $obsInput : null
                ];
            } else {
                // Se a string estiver vazia, significa "remover a nota" (se existir) ou ignorar
                $notasValidadas[$mat_id] = null;
            }
        }
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $pdo->beginTransaction();

            $stmtCheck = $pdo->prepare("SELECT id FROM notas WHERE avaliacao_id = :av_id AND matricula_id = :mat_id");
            $stmtInsert = $pdo->prepare("INSERT INTO notas (avaliacao_id, matricula_id, nota, observacao) VALUES (:av_id, :mat_id, :nota, :obs)");
            $stmtUpdate = $pdo->prepare("UPDATE notas SET nota = :nota, observacao = :obs, atualizado_em = CURRENT_TIMESTAMP WHERE id = :id");
            $stmtDelete = $pdo->prepare("DELETE FROM notas WHERE id = :id");

            foreach ($alunos as $aluno) {
                $mat_id = $aluno['matricula_id'];
                $notaValidada = $notasValidadas[$mat_id];

                $stmtCheck->execute(['av_id' => $av_id, 'mat_id' => $mat_id]);
                $notaExistente = $stmtCheck->fetch();

                if ($notaValidada !== null) {
                    // Tem nota para salvar
                    if ($notaExistente) {
                        $stmtUpdate->execute([
                            'nota' => $notaValidada['nota'],
                            'obs' => $notaValidada['obs'],
                            'id' => $notaExistente['id']
                        ]);
                    } else {
                        $stmtInsert->execute([
                            'av_id' => $av_id,
                            'mat_id' => $mat_id,
                            'nota' => $notaValidada['nota'],
                            'obs' => $notaValidada['obs']
                        ]);
                    }
                } else {
                    // Professor deixou o campo em branco. Se existia nota, apaga.
                    if ($notaExistente) {
                        $stmtDelete->execute(['id' => $notaExistente['id']]);
                    }
                }
            }

            $pdo->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/avaliacoes/index.php?sucesso=notas_salvas');
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Ocorreu um erro no banco de dados ao salvar as notas.';
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Lançamento de Notas</h1>
            <p class="text-secondary mb-0">Atribua a pontuação alcançada por cada aluno.</p>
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
        <div class="dashboard-panel mb-4 border-success border-opacity-25">
            <div class="dashboard-panel-header bg-success bg-opacity-10">
                <h2 class="h5 mb-0 text-success">Resumo da Avaliação</h2>
            </div>
            <div class="p-4">
                <div class="row">
                    <div class="col-md-6">
                        <dl class="mb-0">
                            <dt class="text-secondary">Título</dt>
                            <dd class="fw-semibold"><?= e($avaliacao['titulo']) ?></dd>
                            
                            <dt class="text-secondary">Turma e Disciplina</dt>
                            <dd><?= e($avaliacao['turma_nome']) ?> — <?= e($avaliacao['disciplina_nome']) ?></dd>
                        </dl>
                    </div>
                    <div class="col-md-6">
                        <dl class="mb-0">
                            <dt class="text-secondary">Data</dt>
                            <dd><?= !empty($avaliacao['data_avaliacao']) ? date('d/m/Y', strtotime($avaliacao['data_avaliacao'])) : 'Não definida' ?></dd>
                            
                            <dt class="text-secondary">Valor Máximo Permitido</dt>
                            <dd class="fw-bold fs-5 text-success"><?= e((float)$avaliacao['valor_maximo']) ?> pontos</dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <div class="dashboard-panel">
            <div class="dashboard-panel-header d-flex justify-content-between align-items-center">
                <h2 class="h5 mb-0">Planilha de Notas</h2>
                <span class="badge text-bg-secondary"><?= count($alunos) ?> alunos</span>
            </div>
            
            <form method="POST" action="<?= BASE_URL ?>/avaliacoes/notas.php?id=<?= (int)$av_id ?>">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Aluno / Matrícula</th>
                                <th style="width: 150px;">Nota</th>
                                <th>Observação Curta (opcional)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($alunos)): ?>
                                <tr>
                                    <td colspan="3" class="text-center py-4">Nenhum aluno ativo encontrado nesta turma.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($alunos as $aluno): ?>
                                    <?php 
                                        $matId = $aluno['matricula_id'];
                                        $alunoInativo = $aluno['matricula_status'] !== 'ativa';
                                        
                                        // Valor da nota formatado para exibir (remove zeros a direita se decimal for zero)
                                        $notaExibicao = '';
                                        if ($aluno['nota'] !== null) {
                                            $notaExibicao = rtrim(rtrim((string)$aluno['nota'], '0'), '.');
                                        }
                                    ?>
                                    <tr <?= $alunoInativo ? 'class="table-warning"' : '' ?>>
                                        <td>
                                            <div class="fw-semibold">
                                                <?= e($aluno['nome_completo']) ?>
                                                <?php if ($alunoInativo): ?>
                                                    <span class="badge text-bg-warning ms-1">Inativo</span>
                                                <?php endif; ?>
                                            </div>
                                            <small class="text-secondary">Mat: <?= e($aluno['matricula']) ?></small>
                                        </td>
                                        <td>
                                            <div class="input-group input-group-sm">
                                                <input type="text" class="form-control text-center fw-bold" 
                                                       name="notas[<?= $matId ?>]" 
                                                       value="<?= e($notaExibicao) ?>" 
                                                       placeholder="0,0"
                                                       aria-label="Nota do Aluno">
                                                <span class="input-group-text bg-light text-secondary">
                                                    / <?= e((float)$avaliacao['valor_maximo']) ?>
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <input type="text" class="form-control form-control-sm" 
                                                   name="obs[<?= $matId ?>]" 
                                                   value="<?= e($aluno['observacao'] ?? '') ?>" 
                                                   placeholder="Ex: Não entregou anexos" maxlength="255">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="p-4 bg-light border-top text-end rounded-bottom">
                    <button type="submit" class="btn btn-success btn-lg" <?= empty($alunos) ? 'disabled' : '' ?>>
                        <i class="bi bi-save me-1"></i> Salvar Todas as Notas
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>