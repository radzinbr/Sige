<?php

session_start();
require_once __DIR__ . '/../../config/auth.php'; // Protege a página exigindo login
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

$erros = [];
$pdo = null;
$etapa = 1;

// Variáveis de estado
$dtId = filter_input(INPUT_GET, 'dt_id', FILTER_VALIDATE_INT) ?: null;
$dataAula = filter_input(INPUT_GET, 'data_aula') ?: date('Y-m-d');
$conteudo = '';
$observacoes = '';
$presencasMarcadas = [];

$turmasAgrupadas = [];
$alunos = [];
$turmaInfo = null;
$turmaSelecionadaAtual = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Carregar opções para a Etapa 1 (Apenas turmas e disciplinas ativas)
    $stmtDt = $pdo->query("
        SELECT 
            dt.id, 
            t.id AS turma_id,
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
          AND dt.professor_id IS NOT NULL
        ORDER BY t.ano_letivo DESC, t.nome ASC, d.nome ASC
    ");
    $listaDisciplinasTurmas = $stmtDt->fetchAll();

    // Agrupar as disciplinas por turma para os Selects Separados
    foreach ($listaDisciplinasTurmas as $dt) {
        $tid = $dt['turma_id'];
        
        if (!isset($turmasAgrupadas[$tid])) {
            $turmasAgrupadas[$tid] = [
                'nome' => $dt['turma_nome'] . ' (' . $dt['ano_letivo'] . ')',
                'disciplinas' => []
            ];
        }
        
        $turmasAgrupadas[$tid]['disciplinas'][] = [
            'dt_id' => $dt['id'],
            'nome' => $dt['disciplina_nome'] . ($dt['professor_nome'] ? ' — Prof. ' . $dt['professor_nome'] : '')
        ];

        if ($dtId == $dt['id']) {
            $turmaSelecionadaAtual = $tid;
        }
    }

    // Se estivermos na Etapa 2 (GET com parâmetros ou falha no POST)
    if ($dtId && $dataAula) {
        $etapa = 2;

        // 1. Validar Data
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataAula)) {
            $erros[] = "Data da aula inválida.";
            $etapa = 1;
        }

        if ($etapa === 2) {
            // 2. Verificar se já existe chamada para esta turma/disciplina nesta data
            $stmtVerifica = $pdo->prepare("
                SELECT id FROM chamadas 
                WHERE disciplina_turma_id = :dt_id AND data_aula = :data_aula
            ");
            $stmtVerifica->execute([
                'dt_id' => $dtId,
                'data_aula' => $dataAula
            ]);
            $chamadaExistente = $stmtVerifica->fetch();

            if ($chamadaExistente) {
                $erros[] = "Já existe uma chamada registrada para esta disciplina nesta data.";
                $etapa = 1;
            }
        }

        if ($etapa === 2) {
            // 3. Carregar informações da Turma e Associação
            $stmtInfo = $pdo->prepare("
                SELECT t.id AS turma_id, t.ano_letivo, t.nome AS turma_nome, d.nome AS disciplina_nome
                FROM disciplinas_turmas dt
                INNER JOIN turmas t ON t.id = dt.turma_id
                INNER JOIN disciplinas d ON d.id = dt.disciplina_id
                WHERE dt.id = :dt_id
            ");
            $stmtInfo->execute(['dt_id' => $dtId]);
            $turmaInfo = $stmtInfo->fetch();

            if (!$turmaInfo) {
                $erros[] = "Associação de Turma/Disciplina não encontrada.";
                $etapa = 1;
            }
        }

        if ($etapa === 2) {
            // 4. Carregar os Alunos Matriculados (Ativos)
            $stmtAlunos = $pdo->prepare("
                SELECT m.id AS matricula_id, a.nome_completo, a.matricula
                FROM matriculas m
                INNER JOIN alunos a ON a.id = m.aluno_id
                WHERE m.turma_id = :turma_id
                  AND m.ano_letivo = :ano_letivo
                  AND m.status = 'ativa'
                ORDER BY a.nome_completo ASC
            ");
            $stmtAlunos->execute([
                'turma_id' => $turmaInfo['turma_id'],
                'ano_letivo' => $turmaInfo['ano_letivo']
            ]);
            $alunos = $stmtAlunos->fetchAll();

            if (empty($alunos)) {
                $erros[] = "Não há alunos com matrícula ativa nesta turma.";
                $etapa = 1;
            }
        }
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados necessários do banco de dados.';
}

// Processamento da Etapa 2 (Salvar no Banco via POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $etapa === 2) {
    $conteudo = trim((string)($_POST['conteudo'] ?? ''));
    $observacoes = trim((string)($_POST['observacoes'] ?? ''));
    $presencasMarcadas = (array)($_POST['presencas'] ?? []);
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
        if (!isset($presencasMarcadas[$matId]) || !in_array($presencasMarcadas[$matId], $statusPermitidos, true)) {
            $erros[] = "A situação de presença do aluno " . $aluno['nome_completo'] . " é inválida ou não foi informada.";
            break;
        }
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $pdo->beginTransaction();

            // 1. Inserir a Chamada
            $sqlChamada = "INSERT INTO chamadas (disciplina_turma_id, data_aula, conteudo, observacoes) 
                           VALUES (:dt_id, :data_aula, :conteudo, :observacoes)";
            $stmtChamada = $pdo->prepare($sqlChamada);
            $stmtChamada->execute([
                'dt_id' => $dtId,
                'data_aula' => $dataAula,
                'conteudo' => $conteudo,
                'observacoes' => $observacoes !== '' ? $observacoes : null
            ]);
            
            $chamadaId = $pdo->lastInsertId();

            // 2. Inserir as Presenças
            $sqlPresenca = "INSERT INTO presencas (chamada_id, matricula_id, status) 
                            VALUES (:chamada_id, :matricula_id, :status)";
            $stmtPresenca = $pdo->prepare($sqlPresenca);

            foreach ($alunos as $aluno) {
                $stmtPresenca->execute([
                    'chamada_id' => $chamadaId,
                    'matricula_id' => $aluno['matricula_id'],
                    'status' => $presencasMarcadas[$aluno['matricula_id']]
                ]);
            }

            $pdo->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/chamadas/index.php?sucesso=cadastrada');
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                $erros[] = 'Já existe uma chamada registrada para esta data (conflito de exclusividade).';
            } else {
                $erros[] = 'Erro no banco de dados ao salvar a chamada.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Ocorreu um erro inesperado ao salvar a chamada.';
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Nova chamada</h1>
            <p class="text-secondary mb-0">
                Registre o conteúdo ministrado e a frequência dos alunos.
            </p>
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

    <?php if ($etapa === 1): ?>
        <!-- ETAPA 1: SELECIONAR TURMA E DATA COM CAMPOS SEPARADOS -->
        <div class="row">
            <div class="col-lg-8">
                <div class="dashboard-panel">
                    <div class="dashboard-panel-header">
                        <h2 class="h5 mb-0">1. Identificação da Aula</h2>
                    </div>
                    
                    <div class="p-4">
                        <form method="GET" action="<?= BASE_URL ?>/chamadas/cadastrar.php">
                            
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label for="select_turma" class="form-label">Turma *</label>
                                    <select class="form-select" id="select_turma" required>
                                        <option value="">Selecione a turma...</option>
                                        <?php foreach ($turmasAgrupadas as $tid => $dados): ?>
                                            <option value="<?= $tid ?>" <?= $turmaSelecionadaAtual == $tid ? 'selected' : '' ?>>
                                                <?= e($dados['nome']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (empty($turmasAgrupadas)): ?>
                                        <div class="form-text text-danger">Não há turmas com disciplinas atribuídas.</div>
                                    <?php endif; ?>
                                </div>

                                <div class="col-md-6">
                                    <label for="dt_id" class="form-label">Disciplina *</label>
                                    <select class="form-select" id="dt_id" name="dt_id" required <?= !$dtId ? 'disabled' : '' ?>>
                                        <option value="">Primeiro selecione a turma...</option>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="data_aula" class="form-label">Data da Aula *</label>
                                <input type="date" class="form-control" id="data_aula" name="data_aula" 
                                       value="<?= e($dataAula) ?>" required max="<?= date('Y-m-d') ?>">
                                <div class="form-text">Não é permitido registrar aulas futuras.</div>
                            </div>

                            <div class="form-actions d-flex justify-content-end">
                                <button type="submit" class="btn btn-primary" <?= empty($turmasAgrupadas) ? 'disabled' : '' ?>>
                                    Continuar para chamada
                                    <i class="bi bi-arrow-right ms-1"></i>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Script para tornar os campos dependentes (Turma -> Disciplina) -->
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Trazemos as turmas e disciplinas do PHP para o JavaScript
            const turmas = <?= json_encode($turmasAgrupadas, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
            const selectTurma = document.getElementById('select_turma');
            const selectDt = document.getElementById('dt_id');
            const currentDtId = '<?= $dtId ?>';

            // Função que atualiza as opções de disciplina dependendo da turma selecionada
            function updateDisciplinas(turmaId, selectedDtId = null) {
                selectDt.innerHTML = '<option value="">Selecione a disciplina...</option>';
                
                if (!turmaId || !turmas[turmaId]) {
                    selectDt.disabled = true;
                    selectDt.innerHTML = '<option value="">Primeiro selecione a turma...</option>';
                    return;
                }

                selectDt.disabled = false;
                turmas[turmaId].disciplinas.forEach(function(disc) {
                    const option = document.createElement('option');
                    option.value = disc.dt_id;
                    option.textContent = disc.nome;
                    if (disc.dt_id == selectedDtId) {
                        option.selected = true;
                    }
                    selectDt.appendChild(option);
                });
            }

            // Monitora a troca de Turma
            selectTurma.addEventListener('change', function() {
                updateDisciplinas(this.value);
            });

            // Se o PHP já enviou uma turma pré-selecionada (ex: se o usuário recarregou a página), disparamos a função
            if (selectTurma.value) {
                updateDisciplinas(selectTurma.value, currentDtId);
            }
        });
        </script>
    <?php endif; ?>

    <?php if ($etapa === 2): ?>
        <!-- ETAPA 2: PREENCHER CONTEÚDO E PRESENÇAS -->
        <form method="POST" action="<?= BASE_URL ?>/chamadas/cadastrar.php?dt_id=<?= (int)$dtId ?>&data_aula=<?= e($dataAula) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            
            <div class="row g-4">
                <!-- Informações da Aula -->
                <div class="col-lg-4">
                    <div class="dashboard-panel mb-4">
                        <div class="dashboard-panel-header">
                            <h2 class="h5 mb-0">Resumo da Aula</h2>
                        </div>
                        <div class="p-4">
                            <dl class="mb-0">
                                <dt class="text-secondary fw-normal">Turma</dt>
                                <dd class="fw-semibold"><?= e($turmaInfo['turma_nome']) ?> (<?= e($turmaInfo['ano_letivo']) ?>)</dd>
                                
                                <dt class="text-secondary fw-normal">Disciplina</dt>
                                <dd class="fw-semibold"><?= e($turmaInfo['disciplina_nome']) ?></dd>
                                
                                <dt class="text-secondary fw-normal">Data</dt>
                                <dd class="fw-semibold text-primary"><?= date('d/m/Y', strtotime($dataAula)) ?></dd>
                            </dl>
                            
                            <a href="<?= BASE_URL ?>/chamadas/cadastrar.php" class="btn btn-sm btn-outline-secondary w-100 mt-3">
                                Mudar Turma ou Data
                            </a>
                        </div>
                    </div>

                    <div class="dashboard-panel">
                        <div class="dashboard-panel-header">
                            <h2 class="h5 mb-0">Conteúdo Ministrado</h2>
                        </div>
                        <div class="p-4">
                            <div class="mb-3">
                                <label for="conteudo" class="form-label">Conteúdo da Aula *</label>
                                <input type="text" class="form-control" id="conteudo" name="conteudo" 
                                       value="<?= e($conteudo) ?>" placeholder="Ex: Equações de 2º Grau" required maxlength="255">
                            </div>
                            
                            <div>
                                <label for="observacoes" class="form-label">Observações</label>
                                <textarea class="form-control" id="observacoes" name="observacoes" rows="3" 
                                          placeholder="Opcional. Ex: Aula interrompida por evento."><?= e($observacoes) ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Lista de Alunos (Frequência) -->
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
                                        <th class="text-center" style="width: 100px;">Presente</th>
                                        <th class="text-center" style="width: 100px;">Falta</th>
                                        <th class="text-center" style="width: 100px;">Atraso</th>
                                        <th class="text-center" style="width: 100px;">Justificada</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($alunos as $aluno): ?>
                                        <?php 
                                            $matId = $aluno['matricula_id'];
                                            // Por padrão, marca como 'presente' caso não tenha sido enviado no POST
                                            $statusAtual = $presencasMarcadas[$matId] ?? 'presente';
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold"><?= e($aluno['nome_completo']) ?></div>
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
                                <i class="bi bi-save me-1"></i> Salvar Chamada
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>