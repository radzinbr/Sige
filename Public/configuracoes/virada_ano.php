<?php

session_start();

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "configuracoes";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$erro = null;
$sucesso = null;
$pdo = null;
$turmas = [];

try {
    $database = new Database();
    $pdo = $database->connect();
    
    // Busca todas as turmas ativas
    $stmtTurmas = $pdo->query("SELECT id, nome, ano_letivo FROM turmas WHERE status = 'ativa' AND excluido_em IS NULL ORDER BY nome ASC");
    $turmas = $stmtTurmas->fetchAll();
    
} catch (Throwable $e) {
    $erro = "Não foi possível conectar ao banco de dados.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$erro) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $anoDestino = filter_input(INPUT_POST, 'ano_destino', FILTER_VALIDATE_INT);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erro = 'Sessão inválida. Atualize a página e tente novamente.';
    } elseif (!$anoDestino) {
        $erro = 'Informe um ano letivo válido para o novo ano.';
    } else {
        try {
            $pdo->beginTransaction();

            $alunosMovidos = 0;
            $alunosFormados = 0;
            
            // Statement para verificar se aluno já existe no ano destino
            $stmtCheckMatricula = $pdo->prepare("SELECT id FROM matriculas WHERE aluno_id = ? AND ano_letivo = ?");

            foreach ($turmas as $turma) {
                $acao = $_POST['map_turma_' . $turma['id']] ?? '';
                
                // CORREÇÃO: Pega os alunos ativos desta turma, MAS ignora quem já foi promovido para o ano destino (Evita o Efeito Dominó)
                $stmtAlunos = $pdo->prepare("SELECT aluno_id FROM matriculas WHERE turma_id = ? AND status = 'ativa' AND ano_letivo != ?");
                $stmtAlunos->execute([$turma['id'], $anoDestino]);
                $alunos = $stmtAlunos->fetchAll();
                
                if ($acao === 'concluir') {
                    // Marca as matrículas antigas como concluídas (Formandos)
                    $pdo->prepare("UPDATE matriculas SET status = 'concluida' WHERE turma_id = ? AND status = 'ativa' AND ano_letivo != ?")->execute([$turma['id'], $anoDestino]);
                    $alunosFormados += count($alunos);
                    
                } else {
                    // Se estiver vazio (''), a pessoa fica na mesma turma (id atual). Se tiver número, vai pra turma destino.
                    $idDestino = ($acao === '') ? $turma['id'] : (int)$acao;
                    
                    // 1. Encerra a matrícula atual com sucesso (apenas do ano que está acabando)
                    $pdo->prepare("UPDATE matriculas SET status = 'concluida' WHERE turma_id = ? AND status = 'ativa' AND ano_letivo != ?")->execute([$turma['id'], $anoDestino]);
                    
                    // 2. Insere a nova matrícula no ano novo
                    $stmtIns = $pdo->prepare("
                        INSERT INTO matriculas (aluno_id, turma_id, ano_letivo, data_matricula, status, observacoes) 
                        VALUES (?, ?, ?, CURRENT_DATE, 'ativa', 'Matrícula gerada na virada de ano')
                    ");
                    
                    foreach ($alunos as $aluno) {
                        $stmtCheckMatricula->execute([$aluno['aluno_id'], $anoDestino]);
                        if (!$stmtCheckMatricula->fetch()) {
                            $stmtIns->execute([$aluno['aluno_id'], $idDestino, $anoDestino]);
                            $alunosMovidos++;
                        }
                    }
                }
            }
            
            // Ao final de tudo, atualiza o ano letivo de todas as turmas ativas
            $pdo->prepare("UPDATE turmas SET ano_letivo = ? WHERE status = 'ativa' AND excluido_em IS NULL")->execute([$anoDestino]);

            $pdo->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            
            // Recarrega as turmas para a tela exibir o ano novo atualizado
            $turmas = $pdo->query("SELECT id, nome, ano_letivo FROM turmas WHERE status = 'ativa' AND excluido_em IS NULL ORDER BY nome ASC")->fetchAll();
            
            $sucesso = "Virada de ano realizada com sucesso para o ano {$anoDestino}! <br>• {$alunosMovidos} alunos matriculados no novo ano.<br>• {$alunosFormados} alunos concluídos/formados.";

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erro = "Erro técnico: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">
    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Virada de Ano Letivo</h1>
            <p class="text-secondary mb-0">Mova os alunos para a próxima etapa e deixe as turmas iniciais livres para os novatos.</p>
        </div>
    </div>

    <?php if ($erro): ?>
        <div class="alert alert-danger" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= e($erro) ?>
        </div>
    <?php endif; ?>

    <?php if ($sucesso): ?>
        <div class="alert alert-success" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?= $sucesso ?>
        </div>
    <?php endif; ?>

    <div class="dashboard-panel">
        <div class="dashboard-panel-header">
            <h2 class="h5 mb-0">Para onde os alunos vão?</h2>
        </div>
        
        <div class="p-4">
            <form method="POST" action="" onsubmit="return confirm('Confirmar a movimentação dos alunos e a virada de ano?');">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <div class="row mb-4 bg-light p-3 rounded align-items-center">
                    <div class="col-md-4">
                        <label for="ano_destino" class="form-label fw-bold mb-0">Iniciar novo Ano Letivo:</label>
                    </div>
                    <div class="col-md-4">
                        <input type="number" class="form-control fw-bold text-primary" id="ano_destino" name="ano_destino" value="<?= date('Y') + 1 ?>" required>
                    </div>
                </div>

                <div class="table-responsive mb-4">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Turma Atual</th>
                                <th style="width: 50%;">Destino dos Alunos no Ano Novo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($turmas as $turma): ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <?= e($turma['nome']) ?> <small class="text-muted">(<?= e($turma['ano_letivo']) ?>)</small>
                                    </td>
                                    <td>
                                        <select class="form-select" name="map_turma_<?= $turma['id'] ?>">
                                            <option value="">Manter os alunos nesta mesma turma</option>
                                            <option value="concluir" class="text-success fw-bold">✓ Arquivar alunos (Formandos / Concluído)</option>
                                            <optgroup label="Promover alunos para:">
                                                <?php foreach ($turmas as $destino): ?>
                                                    <?php if ($destino['id'] !== $turma['id']): ?>
                                                        <option value="<?= $destino['id'] ?>"><?= e($destino['nome']) ?></option>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </optgroup>
                                        </select>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <small class="text-muted">* As turmas que ficarem sem alunos estarão automaticamente prontas para receber matrículas de novatos.</small>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-arrow-right-circle me-1"></i> Executar Virada de Ano
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>