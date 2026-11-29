<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

$currentPage = 'chamadas';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$erros = [];
$pdo = null;
$etapa = 1;

$hoje = date('Y-m-d');
$ontem = date('Y-m-d', strtotime('-1 day'));
$anteontem = date('Y-m-d', strtotime('-2 days'));

$dtId = filter_input(INPUT_GET, 'dt_id', FILTER_VALIDATE_INT) ?: null;
$dataAula = trim((string) (filter_input(INPUT_GET, 'data_aula') ?: $hoje));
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

    // Carregar turmas e disciplinas ativas
    $sqlDt = "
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
        LEFT JOIN professores p ON p.id = dt.professor_id AND p.excluido_em IS NULL
        WHERE t.status = 'ativa'
          AND t.excluido_em IS NULL
          AND d.status = 'ativa'
          AND d.excluido_em IS NULL
    ";

    $paramsDt = [];
    $perfilUsuario = $_SESSION['usuario_perfil'] ?? $_SESSION['perfil'] ?? '';
    $professorId = $_SESSION['professor_id'] ?? null;

    if ($perfilUsuario === 'professor' && !empty($professorId)) {
        $sqlDt .= " AND dt.professor_id = :professor_id";
        $paramsDt['professor_id'] = (int) $professorId;
    }

    $sqlDt .= " ORDER BY t.ano_letivo DESC, t.nome ASC, d.nome ASC";

    $stmtDt = $pdo->prepare($sqlDt);
    $stmtDt->execute($paramsDt);
    $listaDisciplinasTurmas = $stmtDt->fetchAll();

    foreach ($listaDisciplinasTurmas as $dt) {
        $tid = (int) $dt['turma_id'];

        if (!isset($turmasAgrupadas[$tid])) {
            $turmasAgrupadas[$tid] = [
                'nome' => $dt['turma_nome'] . ' (' . $dt['ano_letivo'] . ')',
                'disciplinas' => []
            ];
        }

        $turmasAgrupadas[$tid]['disciplinas'][] = [
            'dt_id' => (int) $dt['id'],
            'nome'  => $dt['disciplina_nome'] . ($dt['professor_nome'] ? ' — Prof. ' . $dt['professor_nome'] : '')
        ];

        if ((int) $dtId === (int) $dt['id']) {
            $turmaSelecionadaAtual = $tid;
        }
    }

    if ($dtId && $dataAula) {
        $etapa = 2;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataAula)) {
            $erros[] = 'Data da aula inválida.';
            $etapa = 1;
        } elseif ($dataAula > $hoje) {
            $erros[] = 'Não é permitido registrar chamadas para datas futuras.';
            $etapa = 1;
        }

        if ($etapa === 2) {
            $sqlInfo = "
                SELECT t.id AS turma_id, t.ano_letivo, t.nome AS turma_nome, d.nome AS disciplina_nome
                FROM disciplinas_turmas dt
                INNER JOIN turmas t ON t.id = dt.turma_id AND t.excluido_em IS NULL
                INNER JOIN disciplinas d ON d.id = dt.disciplina_id AND d.excluido_em IS NULL
                WHERE dt.id = :dt_id
            ";
            $paramsInfo = ['dt_id' => $dtId];

            if ($perfilUsuario === 'professor' && !empty($professorId)) {
                $sqlInfo .= " AND dt.professor_id = :professor_id";
                $paramsInfo['professor_id'] = (int) $professorId;
            }

            $stmtInfo = $pdo->prepare($sqlInfo);
            $stmtInfo->execute($paramsInfo);
            $turmaInfo = $stmtInfo->fetch();

            if (!$turmaInfo) {
                $erros[] = 'Associação de Turma/Disciplina não encontrada ou sem permissão de acesso.';
                $etapa = 1;
            }
        }

        if ($etapa === 2) {
            $stmtAlunos = $pdo->prepare("
                SELECT m.id AS matricula_id, a.id AS aluno_id, a.nome_completo, a.matricula
                FROM matriculas m
                INNER JOIN alunos a ON a.id = m.aluno_id
                WHERE m.turma_id = :turma_id
                  AND m.ano_letivo = :ano_letivo
                  AND m.status = 'ativa'
                  AND a.excluido_em IS NULL
                ORDER BY a.nome_completo ASC
            ");
            $stmtAlunos->execute([
                'turma_id'   => $turmaInfo['turma_id'],
                'ano_letivo' => $turmaInfo['ano_letivo']
            ]);
            $alunos = $stmtAlunos->fetchAll();

            if (empty($alunos)) {
                $erros[] = 'Não há alunos com matrícula ativa nesta turma.';
                $etapa = 1;
            }
        }
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados necessários do banco de dados.';
}

// Processamento da Etapa 2 (Salvar no Banco via POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $etapa === 2) {
    $conteudo = trim((string) ($_POST['conteudo'] ?? ''));
    $observacoes = trim((string) ($_POST['observacoes'] ?? ''));
    $presencasMarcadas = (array) ($_POST['presencas'] ?? []);
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if ($conteudo === '') {
        $erros[] = 'O preenchimento do conteúdo da aula é obrigatório.';
    } elseif (mb_strlen($conteudo) > 255) {
        $erros[] = 'O conteúdo da aula deve ter no máximo 255 caracteres.';
    }

    $statusPermitidos = ['presente', 'falta', 'justificada', 'atraso'];
    foreach ($alunos as $aluno) {
        $matId = $aluno['matricula_id'];
        if (!isset($presencasMarcadas[$matId]) || !in_array($presencasMarcadas[$matId], $statusPermitidos, true)) {
            $erros[] = 'A situação de presença do aluno ' . $aluno['nome_completo'] . ' é inválida ou não foi informada.';
            break;
        }
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $pdo->beginTransaction();

            $stmtVerifica = $pdo->prepare("
                SELECT id
                FROM chamadas
                WHERE disciplina_turma_id = :dt_id AND data_aula = :data_aula
                FOR UPDATE
            ");
            $stmtVerifica->execute([
                'dt_id'     => $dtId,
                'data_aula' => $dataAula
            ]);

            if ($stmtVerifica->fetch()) {
                throw new RuntimeException('DUPLICADA');
            }

            $sqlChamada = "
                INSERT INTO chamadas (disciplina_turma_id, data_aula, conteudo, observacoes)
                VALUES (:dt_id, :data_aula, :conteudo, :observacoes)
            ";
            $stmtChamada = $pdo->prepare($sqlChamada);
            $stmtChamada->execute([
                'dt_id'       => $dtId,
                'data_aula'   => $dataAula,
                'conteudo'    => $conteudo,
                'observacoes' => $observacoes !== '' ? $observacoes : null
            ]);

            $chamadaId = $pdo->lastInsertId();

            $sqlPresenca = "
                INSERT INTO presencas (chamada_id, aluno_id, status)
                VALUES (:chamada_id, :aluno_id, :status)
            ";
            $stmtPresenca = $pdo->prepare($sqlPresenca);

            foreach ($alunos as $aluno) {
                $stmtPresenca->execute([
                    'chamada_id' => $chamadaId,
                    'aluno_id'   => $aluno['aluno_id'],
                    'status'     => $presencasMarcadas[$aluno['matricula_id']]
                ]);
            }

            $pdo->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/chamadas/index.php?sucesso=cadastrada');
            exit;

        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getMessage() === 'DUPLICADA') {
                $erros[] = 'Já existe uma chamada registrada para esta disciplina nesta data.';
            } else {
                $erros[] = 'Erro ao processar a requisição.';
            }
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

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Nova chamada</h1>
                <p class="text-muted small mb-0">
                    Registre o conteúdo ministrado e a frequência dos alunos.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/chamadas/index.php" class="btn btn-outline-secondary">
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

        <?php if ($etapa === 1): ?>
            <div class="row">
                <div class="col-12 col-lg-8">
                    <div class="dashboard-panel">
                        <div class="dashboard-panel-header">
                            <h2 class="h5 mb-0">1. Identificação da Aula</h2>
                        </div>

                        <div class="p-3 p-md-4">
                            <form method="GET" action="<?= BASE_URL ?>/chamadas/cadastrar.php">

                                <div class="row g-3 mb-3 mb-md-4">
                                    <div class="col-12 col-md-6">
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
                                            <div class="form-text text-danger">Não há turmas ativas com disciplinas disponíveis.</div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="dt_id" class="form-label">Disciplina *</label>
                                        <select class="form-select" id="dt_id" name="dt_id" required <?= !$dtId ? 'disabled' : '' ?>>
                                            <option value="">Primeiro selecione a turma...</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="mb-4">
                                    <label for="data_aula" class="form-label">Data da Aula *</label>
                                    <input
                                        type="date"
                                        class="form-control form-control-lg"
                                        id="data_aula"
                                        name="data_aula"
                                        value="<?= e($dataAula) ?>"
                                        required
                                        max="<?= e($hoje) ?>"
                                    >

                                    <!-- Atalhos rápidos para facilitar o toque no celular e tablet -->
                                    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                                        <span class="small text-muted">Atalhos:</span>
                                        <button
                                            type="button"
                                            class="btn btn-sm <?= $dataAula === $hoje ? 'btn-primary' : 'btn-outline-secondary' ?> js-atalho-data"
                                            data-data="<?= e($hoje) ?>"
                                        >
                                            Hoje (<?= date('d/m', strtotime($hoje)) ?>)
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm <?= $dataAula === $ontem ? 'btn-primary' : 'btn-outline-secondary' ?> js-atalho-data"
                                            data-data="<?= e($ontem) ?>"
                                        >
                                            Ontem (<?= date('d/m', strtotime($ontem)) ?>)
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm <?= $dataAula === $anteontem ? 'btn-primary' : 'btn-outline-secondary' ?> js-atalho-data"
                                            data-data="<?= e($anteontem) ?>"
                                        >
                                            <?= date('d/m', strtotime($anteontem)) ?>
                                        </button>
                                    </div>

                                    <div class="form-text mt-1">
                                        Toque no campo para abrir o calendário ou use os atalhos. Não é permitido registrar aulas futuras.
                                    </div>
                                </div>

                                <div class="form-actions d-flex justify-content-end pt-3 border-top">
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

            <script>
            document.addEventListener('DOMContentLoaded', function() {
                const turmas = <?= json_encode($turmasAgrupadas, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
                const selectTurma = document.getElementById('select_turma');
                const selectDt = document.getElementById('dt_id');
                const inputData = document.getElementById('data_aula');
                const botoesAtalho = document.querySelectorAll('.js-atalho-data');
                const currentDtId = '<?= (int) $dtId ?>';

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
                        if (String(disc.dt_id) === String(selectedDtId)) {
                            option.selected = true;
                        }
                        selectDt.appendChild(option);
                    });
                }

                function atualizarDestaqueAtalho() {
                    if (!inputData) return;
                    botoesAtalho.forEach(function(btn) {
                        const ativo = btn.dataset.data === inputData.value;
                        btn.classList.toggle('btn-primary', ativo);
                        btn.classList.toggle('btn-outline-secondary', !ativo);
                    });
                }

                if (selectTurma && selectDt) {
                    selectTurma.addEventListener('change', function() {
                        updateDisciplinas(this.value);
                    });

                    if (selectTurma.value) {
                        updateDisciplinas(selectTurma.value, currentDtId);
                    }
                }

                if (inputData) {
                    botoesAtalho.forEach(function(btn) {
                        btn.addEventListener('click', function() {
                            inputData.value = this.dataset.data;
                            atualizarDestaqueAtalho();
                        });
                    });

                    inputData.addEventListener('change', atualizarDestaqueAtalho);
                }
            });
            </script>
        <?php endif; ?>

        <?php if ($etapa === 2): ?>
            <form method="POST" action="<?= BASE_URL ?>/chamadas/cadastrar.php?dt_id=<?= (int) $dtId ?>&data_aula=<?= e($dataAula) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <div class="row g-3 g-md-4">
                    <div class="col-12 col-lg-4">
                        <div class="dashboard-panel mb-3 mb-md-4">
                            <div class="dashboard-panel-header">
                                <h2 class="h5 mb-0">Resumo da Aula</h2>
                            </div>
                            <div class="p-3 p-md-4">
                                <dl class="mb-0 small">
                                    <dt class="text-secondary fw-normal">Turma</dt>
                                    <dd class="fw-semibold mb-2"><?= e($turmaInfo['turma_nome']) ?> (<?= e($turmaInfo['ano_letivo']) ?>)</dd>

                                    <dt class="text-secondary fw-normal">Disciplina</dt>
                                    <dd class="fw-semibold mb-2"><?= e($turmaInfo['disciplina_nome']) ?></dd>

                                    <dt class="text-secondary fw-normal">Data</dt>
                                    <dd class="fw-semibold text-primary font-monospace mb-0"><?= date('d/m/Y', strtotime($dataAula)) ?></dd>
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
                            <div class="p-3 p-md-4">
                                <div class="mb-3">
                                    <label for="conteudo" class="form-label">Conteúdo da Aula *</label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        id="conteudo"
                                        name="conteudo"
                                        value="<?= e($conteudo) ?>"
                                        placeholder="Ex: Equações de 2º Grau"
                                        required
                                        maxlength="255"
                                    >
                                </div>

                                <div>
                                    <label for="observacoes" class="form-label">Observações</label>
                                    <textarea
                                        class="form-control"
                                        id="observacoes"
                                        name="observacoes"
                                        rows="3"
                                        placeholder="Opcional."
                                    ><?= e($observacoes) ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-lg-8">
                        <div class="dashboard-panel h-100">
                            <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                                <h2 class="h5 mb-0">Lista de Frequência</h2>
                                <span class="badge text-bg-secondary"><?= count($alunos) ?> alunos</span>
                            </div>

                            <!-- VISUALIZAÇÃO MOBILE: Cartões com botões de frequência fáceis de tocar -->
                            <div class="d-md-none">
                                <?php
                                $opcoesFrequencia = [
                                    'presente'    => ['label' => 'Presente',    'btn' => 'btn-outline-success'],
                                    'falta'       => ['label' => 'Falta',       'btn' => 'btn-outline-danger'],
                                    'atraso'      => ['label' => 'Atraso',      'btn' => 'btn-outline-warning'],
                                    'justificada' => ['label' => 'Justificada', 'btn' => 'btn-outline-info'],
                                ];
                                ?>
                                <?php foreach ($alunos as $aluno): ?>
                                    <?php
                                    $matId = (int) $aluno['matricula_id'];
                                    $statusAtual = $presencasMarcadas[$matId] ?? 'presente';
                                    ?>
                                    <div class="p-3 border-bottom">
                                        <div class="mb-2">
                                            <div class="fw-semibold text-dark"><?= e($aluno['nome_completo']) ?></div>
                                            <small class="text-secondary">Mat.: <?= e($aluno['matricula']) ?></small>
                                        </div>

                                        <div class="row g-2" role="group" aria-label="Frequência de <?= e($aluno['nome_completo']) ?>">
                                            <?php foreach ($opcoesFrequencia as $valorOp => $cfgOp): ?>
                                                <?php $inputId = "freq_{$matId}_{$valorOp}"; ?>
                                                <div class="col-6">
                                                    <input
                                                        type="radio"
                                                        class="btn-check"
                                                        name="presencas[<?= $matId ?>]"
                                                        id="<?= e($inputId) ?>"
                                                        value="<?= e($valorOp) ?>"
                                                        <?= $statusAtual === $valorOp ? 'checked' : '' ?>
                                                        required
                                                    >
                                                    <label class="btn btn-sm <?= $cfgOp['btn'] ?> w-100" for="<?= e($inputId) ?>">
                                                        <?= e($cfgOp['label']) ?>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- VISUALIZAÇÃO TABLET E DESKTOP -->
                            <div class="table-responsive d-none d-md-block">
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
                                            $matId = (int) $aluno['matricula_id'];
                                            $statusAtual = $presencasMarcadas[$matId] ?? 'presente';
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-semibold"><?= e($aluno['nome_completo']) ?></div>
                                                    <small class="text-secondary">Mat.: <?= e($aluno['matricula']) ?></small>
                                                </td>
                                                <td class="text-center">
                                                    <input
                                                        class="form-check-input fs-5"
                                                        type="radio"
                                                        name="presencas[<?= $matId ?>]"
                                                        value="presente"
                                                        <?= $statusAtual === 'presente' ? 'checked' : '' ?>
                                                        required
                                                    >
                                                </td>
                                                <td class="text-center">
                                                    <input
                                                        class="form-check-input fs-5"
                                                        type="radio"
                                                        name="presencas[<?= $matId ?>]"
                                                        value="falta"
                                                        <?= $statusAtual === 'falta' ? 'checked' : '' ?>
                                                    >
                                                </td>
                                                <td class="text-center">
                                                    <input
                                                        class="form-check-input fs-5"
                                                        type="radio"
                                                        name="presencas[<?= $matId ?>]"
                                                        value="atraso"
                                                        <?= $statusAtual === 'atraso' ? 'checked' : '' ?>
                                                    >
                                                </td>
                                                <td class="text-center">
                                                    <input
                                                        class="form-check-input fs-5"
                                                        type="radio"
                                                        name="presencas[<?= $matId ?>]"
                                                        value="justificada"
                                                        <?= $statusAtual === 'justificada' ? 'checked' : '' ?>
                                                    >
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div class="p-3 p-md-4 border-top bg-light text-end rounded-bottom">
                                <button type="submit" class="btn btn-primary btn-lg w-100 w-sm-auto">
                                    <i class="bi bi-save me-1"></i> Salvar Chamada
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        <?php endif; ?>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>