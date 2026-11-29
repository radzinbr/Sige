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

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: ' . BASE_URL . '/chamadas/index.php?erro=nao_encontrada');
    exit;
}

$erros = [];
$pdo = null;
$chamada = null;
$alunos = [];
$presencasMarcadas = [];

$perfilUsuario = $_SESSION['usuario_perfil'] ?? $_SESSION['perfil'] ?? '';
$professorId = $_SESSION['professor_id'] ?? null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // 1. Carregar os dados da chamada atual
    $sqlChamada = "
        SELECT
            c.id,
            c.data_aula,
            c.conteudo,
            c.observacoes,
            c.disciplina_turma_id,
            dt.professor_id,
            t.id AS turma_id,
            t.nome AS turma_nome,
            t.ano_letivo,
            d.nome AS disciplina_nome
        FROM chamadas c
        INNER JOIN disciplinas_turmas dt ON dt.id = c.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id AND t.excluido_em IS NULL
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id AND d.excluido_em IS NULL
        WHERE c.id = :id
        LIMIT 1
    ";
    $stmtChamada = $pdo->prepare($sqlChamada);
    $stmtChamada->execute(['id' => $id]);
    $chamada = $stmtChamada->fetch();

    if (!$chamada) {
        header('Location: ' . BASE_URL . '/chamadas/index.php?erro=nao_encontrada');
        exit;
    }

    if ($perfilUsuario === 'professor' && !empty($professorId) && (int) $chamada['professor_id'] !== (int) $professorId) {
        $erros[] = 'Você não possui permissão para editar esta chamada.';
        $chamada = null;
    }

    // 2. Carregar alunos da turma/ano e presenças já registradas para a chamada
    if ($chamada !== null) {
        $stmtAlunos = $pdo->prepare("
            SELECT
                m.id AS matricula_id,
                a.id AS aluno_id,
                a.nome_completo,
                a.matricula,
                m.status AS matricula_status,
                p.status AS presenca_status
            FROM matriculas m
            INNER JOIN alunos a ON a.id = m.aluno_id AND a.excluido_em IS NULL
            LEFT JOIN presencas p ON p.aluno_id = a.id AND p.chamada_id = :chamada_id
            WHERE m.turma_id = :turma_id
              AND m.ano_letivo = :ano_letivo
              AND (m.status = 'ativa' OR p.id IS NOT NULL)
            ORDER BY a.nome_completo ASC
        ");
        $stmtAlunos->execute([
            'chamada_id' => $id,
            'turma_id'   => $chamada['turma_id'],
            'ano_letivo' => $chamada['ano_letivo']
        ]);

        $alunos = $stmtAlunos->fetchAll();

        foreach ($alunos as $aluno) {
            $presencasMarcadas[$aluno['matricula_id']] = $aluno['presenca_status'] ?? 'presente';
        }
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados da chamada.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $chamada !== null) {
    $conteudo = trim((string) ($_POST['conteudo'] ?? ''));
    $observacoes = trim((string) ($_POST['observacoes'] ?? ''));
    $presencasPost = (array) ($_POST['presencas'] ?? []);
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
        if (!isset($presencasPost[$matId]) || !in_array($presencasPost[$matId], $statusPermitidos, true)) {
            $erros[] = 'A situação de presença do aluno ' . $aluno['nome_completo'] . ' é inválida ou não foi informada.';
            break;
        }
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $pdo->beginTransaction();

            $stmtUpdate = $pdo->prepare("
                UPDATE chamadas
                SET conteudo = :conteudo,
                    observacoes = :observacoes
                WHERE id = :id
            ");
            $stmtUpdate->execute([
                'conteudo'    => $conteudo,
                'observacoes' => $observacoes !== '' ? $observacoes : null,
                'id'          => $id
            ]);

            $stmtCheck = $pdo->prepare("
                SELECT id
                FROM presencas
                WHERE chamada_id = :chamada_id AND aluno_id = :aluno_id
                LIMIT 1
            ");
            $stmtInsert = $pdo->prepare("
                INSERT INTO presencas (chamada_id, aluno_id, status)
                VALUES (:chamada_id, :aluno_id, :status)
            ");
            $stmtUpdatePresenca = $pdo->prepare("
                UPDATE presencas
                SET status = :status
                WHERE id = :id
            ");

            foreach ($alunos as $aluno) {
                $matId = $aluno['matricula_id'];
                $alunoId = $aluno['aluno_id'];
                $novoStatus = $presencasPost[$matId];

                $stmtCheck->execute([
                    'chamada_id' => $id,
                    'aluno_id'   => $alunoId
                ]);
                $presencaExistente = $stmtCheck->fetch();

                if ($presencaExistente) {
                    $stmtUpdatePresenca->execute([
                        'status' => $novoStatus,
                        'id'     => $presencaExistente['id']
                    ]);
                } else {
                    $stmtInsert->execute([
                        'chamada_id' => $id,
                        'aluno_id'   => $alunoId,
                        'status'     => $novoStatus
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
        $chamada['conteudo'] = $conteudo;
        $chamada['observacoes'] = $observacoes;
        $presencasMarcadas = $presencasPost;
    }
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<style>
.frequencia-cards-984 {
    display: block;
}

.frequencia-tabela-984 {
    display: none;
}

@media (min-width: 984px) {
    .frequencia-cards-984 {
        display: none;
    }

    .frequencia-tabela-984 {
        display: block;
    }
}
</style>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Editar chamada</h1>
                <p class="text-muted small mb-0">
                    Modifique o conteúdo ou corrija as presenças registradas.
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

        <!-- FORMULÁRIO DE EDIÇÃO -->
        <?php if ($chamada): ?>
            <form method="POST" action="<?= BASE_URL ?>/chamadas/editar.php?id=<?= (int) $id ?>">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <div class="row g-3 g-md-4">
                    <div class="col-12 col-lg-4">
                        <div class="dashboard-panel mb-3 mb-md-4 border-primary border-opacity-25">
                            <div class="dashboard-panel-header bg-primary bg-opacity-10">
                                <h2 class="h5 mb-0 text-primary">Informações da Aula</h2>
                            </div>
                            <div class="p-3 p-md-4">
                                <dl class="row g-2 mb-0 small">
                                    <dt class="col-4 text-secondary fw-normal">Turma</dt>
                                    <dd class="col-8 fw-semibold mb-0"><?= e($chamada['turma_nome']) ?> (<?= e($chamada['ano_letivo']) ?>)</dd>

                                    <dt class="col-4 text-secondary fw-normal">Disciplina</dt>
                                    <dd class="col-8 fw-semibold mb-0"><?= e($chamada['disciplina_nome']) ?></dd>

                                    <dt class="col-4 text-secondary fw-normal">Data</dt>
                                    <dd class="col-8 fw-semibold font-monospace mb-0"><?= date('d/m/Y', strtotime($chamada['data_aula'])) ?></dd>
                                </dl>
                                <div class="mt-3 form-text text-warning">
                                    <i class="bi bi-info-circle me-1"></i>
                                    Para alterar a data ou a turma, exclua esta chamada e registre uma nova.
                                </div>
                            </div>
                        </div>

                        <div class="dashboard-panel">
                            <div class="dashboard-panel-header">
                                <h2 class="h5 mb-0">Conteúdo</h2>
                            </div>
                            <div class="p-3 p-md-4">
                                <div class="mb-3">
                                    <label for="conteudo" class="form-label">Conteúdo da Aula *</label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        id="conteudo"
                                        name="conteudo"
                                        value="<?= e($chamada['conteudo']) ?>"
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
                                    ><?= e($chamada['observacoes']) ?></textarea>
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

                            <!-- ABAIXO DE 984PX: Cartões touch-friendly -->
                            <div class="frequencia-cards-984">
                                <?php foreach ($alunos as $aluno): ?>
                                    <?php
                                    $matId = (int) $aluno['matricula_id'];
                                    $statusAtual = $presencasMarcadas[$matId] ?? 'presente';
                                    $alunoInativo = $aluno['matricula_status'] !== 'ativa';
                                    $opcoesPresenca = [
                                        'presente'    => ['label' => 'Presente',    'btn' => 'btn-outline-success'],
                                        'falta'       => ['label' => 'Falta',       'btn' => 'btn-outline-danger'],
                                        'atraso'      => ['label' => 'Atraso',      'btn' => 'btn-outline-warning'],
                                        'justificada' => ['label' => 'Justificada', 'btn' => 'btn-outline-info'],
                                    ];
                                    ?>
                                    <div class="p-3 border-bottom <?= $alunoInativo ? 'bg-warning-subtle bg-opacity-25' : '' ?>">
                                        <div class="fw-semibold text-dark">
                                            <?= e($aluno['nome_completo']) ?>
                                            <?php if ($alunoInativo): ?>
                                                <span class="badge text-bg-warning ms-1">Inativo</span>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-secondary d-block mb-2">Mat.: <?= e($aluno['matricula']) ?></small>

                                        <div class="row g-2">
                                            <?php foreach ($opcoesPresenca as $valorOpcao => $cfg): ?>
                                                <?php $inputId = "edit_mob_{$matId}_{$valorOpcao}"; ?>
                                                <div class="col-6">
                                                    <input
                                                        type="radio"
                                                        class="btn-check"
                                                        name="presencas[<?= $matId ?>]"
                                                        id="<?= $inputId ?>"
                                                        value="<?= $valorOpcao ?>"
                                                        <?= $statusAtual === $valorOpcao ? 'checked' : '' ?>
                                                        required
                                                    >
                                                    <label class="btn btn-sm <?= $cfg['btn'] ?> w-100" for="<?= $inputId ?>">
                                                        <?= $cfg['label'] ?>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- A PARTIR DE 984PX: Tabela completa -->
                            <div class="table-responsive frequencia-tabela-984">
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
                                            $matId = (int) $aluno['matricula_id'];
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

                            <div class="form-actions p-3 p-md-4 border-top bg-light d-flex justify-content-end rounded-bottom">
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
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>