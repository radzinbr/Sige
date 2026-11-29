<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'alunos';

$alunos = [];
$turmas = [];
$erro = null;

$busca = trim($_GET['busca'] ?? '');
$turmaId = filter_input(INPUT_GET, 'turma', FILTER_VALIDATE_INT);
$status = $_GET['status'] ?? '';

if (!in_array($status, ['ativo', 'inativo', 'transferido', 'concluido'], true)) {
    $status = '';
}

if (!$turmaId || $turmaId <= 0) {
    $turmaId = null;
}

$qtdFiltrosExtras = ($turmaId !== null ? 1 : 0) + ($status !== '' ? 1 : 0);
$temFiltroAtivo = ($busca !== '' || $qtdFiltrosExtras > 0);
$turmaSelecionadaNome = '';

try {
    $database = new Database();
    $pdo = $database->connect();

    // 1. Carrega as turmas disponíveis para o filtro
    $stmtTurmas = $pdo->query("
        SELECT id, nome, ano_letivo 
        FROM turmas 
        WHERE status = 'ativa' AND excluido_em IS NULL 
        ORDER BY ano_letivo DESC, nome ASC
    ");
    $turmas = $stmtTurmas->fetchAll();

    if ($turmaId !== null) {
        foreach ($turmas as $t) {
            if ((int) $t['id'] === $turmaId) {
                $turmaSelecionadaNome = $t['nome'] . ' (' . $t['ano_letivo'] . ')';
                break;
            }
        }
    }

    // 2. Monta a consulta de alunos com suporte a busca, filtro de turma e status
    $sql = "
        SELECT
            a.id,
            a.matricula,
            a.nome_completo,
            a.data_nascimento,
            a.status,
            t.nome AS turma_nome,
            t.ano_letivo
        FROM alunos a
        LEFT JOIN matriculas m
            ON m.aluno_id = a.id
            AND m.status = 'ativa'
        LEFT JOIN turmas t
            ON t.id = m.turma_id
        WHERE a.excluido_em IS NULL
    ";

    $params = [];

    if ($busca !== '') {
        $sql .= " AND (a.nome_completo LIKE :nome OR a.matricula LIKE :matricula)";
        $params['nome'] = '%' . $busca . '%';
        $params['matricula'] = '%' . $busca . '%';
    }

    if ($turmaId !== null && $turmaId > 0) {
        $sql .= " AND t.id = :turma_id";
        $params['turma_id'] = $turmaId;
    }

    if ($status !== '') {
        $sql .= " AND a.status = :status";
        $params['status'] = $status;
    }

    $sql .= " ORDER BY a.nome_completo ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $alunos = $stmt->fetchAll();

} catch (Throwable $e) {
    $erro = 'Não foi possível carregar os alunos. Verifique a conexão e a estrutura do banco de dados.';
}

function e($valor): string
{
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function obterBadgeStatus(string $status): array
{
    return match ($status) {
        'ativo'       => ['classe' => 'text-bg-success',   'texto' => 'Ativo'],
        'transferido' => ['classe' => 'text-bg-warning',   'texto' => 'Transferido'],
        'concluido'   => ['classe' => 'text-bg-info',      'texto' => 'Concluído'],
        default       => ['classe' => 'text-bg-secondary', 'texto' => ucfirst($status)],
    };
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';

?>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Alunos</h1>
                <p class="text-muted small mb-0">
                    Gerencie os alunos cadastrados no sistema.
                </p>
            </div>

            <a
                href="<?= BASE_URL ?>/alunos/cadastrar.php"
                class="btn btn-primary"
            >
                <i class="bi bi-person-plus me-2"></i>
                Cadastrar aluno
            </a>
        </div>

        <!-- MENSAGENS -->
        <?php if (isset($_GET['sucesso'])): ?>
            <?php
            $mensagensSucesso = [
                'cadastrado' => 'Aluno cadastrado com sucesso.',
                'atualizado' => 'Aluno atualizado com sucesso.',
                'excluido'   => 'Aluno excluído com sucesso.'
            ];
            $msgSucesso = $mensagensSucesso[$_GET['sucesso']] ?? null;
            ?>
            <?php if ($msgSucesso): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?= e($msgSucesso) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (isset($_GET['erro'])): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php
                $mensagens = [
                    'id_invalido'     => 'O ID informado é inválido.',
                    'nao_encontrado'  => 'Aluno não encontrado.',
                    'possui_vinculos' => 'Não foi possível excluir: o aluno possui registros vinculados.',
                    'banco'           => 'Ocorreu um erro ao acessar o banco de dados.'
                ];

                echo e($mensagens[$_GET['erro']] ?? 'Ocorreu um erro.');
                ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
            </div>
        <?php endif; ?>

        <?php if ($erro !== null): ?>
            <div class="alert alert-danger">
                <?= e($erro) ?>
            </div>
        <?php endif; ?>

        <!-- BUSCA E FILTROS RESPONSIVOS -->
        <div class="dashboard-panel mb-3 mb-md-4">
            <div class="p-3">
                <form method="GET" action="<?= BASE_URL ?>/alunos/index.php">
                    <div class="row g-2 align-items-end">

                        <!-- Campo principal de busca + botão de filtros no mobile -->
                        <div class="col-12 col-md-5">
                            <label for="busca" class="form-label small fw-semibold mb-1 d-none d-md-block">
                                Buscar aluno
                            </label>

                            <div class="d-flex gap-2">
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0">
                                        <i class="bi bi-search text-secondary"></i>
                                    </span>

                                    <input
                                        type="text"
                                        id="busca"
                                        name="busca"
                                        class="form-control border-start-0 <?= $busca !== '' ? 'border-end-0' : '' ?>"
                                        placeholder="Nome ou matrícula..."
                                        value="<?= e($busca) ?>"
                                    >

                                    <?php if ($busca !== ''): ?>
                                        <a
                                            href="<?= BASE_URL ?>/alunos/index.php?<?= http_build_query(array_filter(['turma' => $turmaId, 'status' => $status])) ?>"
                                            class="input-group-text bg-white text-secondary text-decoration-none"
                                            title="Limpar texto da busca"
                                        >
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <!-- Botão para abrir/fechar Turma e Status no celular -->
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary d-md-none flex-shrink-0 position-relative px-3"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#filtrosAvancadosAlunos"
                                    aria-expanded="<?= $qtdFiltrosExtras > 0 ? 'true' : 'false' ?>"
                                    aria-controls="filtrosAvancadosAlunos"
                                    title="Filtros avançados"
                                >
                                    <i class="bi bi-sliders"></i>
                                    <?php if ($qtdFiltrosExtras > 0): ?>
                                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-primary">
                                            <?= $qtdFiltrosExtras ?>
                                        </span>
                                    <?php endif; ?>
                                </button>
                            </div>
                        </div>

                        <!-- Filtros secundários: recolhíveis no celular, visíveis no tablet/desktop -->
                        <div
                            class="collapse <?= $qtdFiltrosExtras > 0 ? 'show' : '' ?> d-md-block col-12 col-md-7"
                            id="filtrosAvancadosAlunos"
                        >
                            <div class="row g-2 align-items-end pt-1 pt-md-0">
                                <div class="col-6 col-md-5">
                                    <label for="turma" class="form-label small fw-semibold mb-1">
                                        Turma
                                    </label>

                                    <select
                                        id="turma"
                                        name="turma"
                                        class="form-select"
                                    >
                                        <option value="">Todas</option>

                                        <?php foreach ($turmas as $turma): ?>
                                            <option
                                                value="<?= (int) $turma['id'] ?>"
                                                <?= $turmaId === (int) $turma['id'] ? 'selected' : '' ?>
                                            >
                                                <?= e($turma['nome']) ?> (<?= e($turma['ano_letivo']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-6 col-md-4">
                                    <label for="status" class="form-label small fw-semibold mb-1">
                                        Status
                                    </label>

                                    <select
                                        id="status"
                                        name="status"
                                        class="form-select"
                                    >
                                        <option value="">Todos</option>
                                        <option value="ativo" <?= $status === 'ativo' ? 'selected' : '' ?>>
                                            Ativo
                                        </option>
                                        <option value="inativo" <?= $status === 'inativo' ? 'selected' : '' ?>>
                                            Inativo
                                        </option>
                                        <option value="transferido" <?= $status === 'transferido' ? 'selected' : '' ?>>
                                            Transferido
                                        </option>
                                        <option value="concluido" <?= $status === 'concluido' ? 'selected' : '' ?>>
                                            Concluído
                                        </option>
                                    </select>
                                </div>

                                <div class="col-12 col-md-3 d-grid">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-search me-1"></i>
                                        Buscar
                                    </button>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Resumo dos filtros ativos -->
                    <?php if ($temFiltroAtivo): ?>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-2 border-top">
                            <div class="d-flex flex-wrap align-items-center gap-1 small">
                                <span class="text-muted me-1">Filtros ativos:</span>

                                <?php if ($busca !== ''): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Busca: <strong><?= e($busca) ?></strong>
                                    </span>
                                <?php endif; ?>

                                <?php if ($turmaId !== null && $turmaSelecionadaNome !== ''): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Turma: <strong><?= e($turmaSelecionadaNome) ?></strong>
                                    </span>
                                <?php endif; ?>

                                <?php if ($status !== ''): ?>
                                    <?php $badgeFiltroStatus = obterBadgeStatus($status); ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Status: <strong><?= e($badgeFiltroStatus['texto']) ?></strong>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <a
                                href="<?= BASE_URL ?>/alunos/index.php"
                                class="btn btn-link btn-sm text-decoration-none text-danger p-0"
                            >
                                <i class="bi bi-x-circle me-1"></i>Limpar tudo
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- LISTA DE ALUNOS -->
        <div class="dashboard-panel">

            <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0">Alunos cadastrados</h5>
                    <small class="text-muted">
                        <?= $temFiltroAtivo ? 'Resultado dos filtros aplicados' : 'Todos os registros ativos' ?>
                    </small>
                </div>

                <span class="badge text-bg-secondary">
                    <?= count($alunos) ?>
                    <?= count($alunos) === 1 ? 'aluno' : 'alunos' ?>
                </span>
            </div>

            <?php if ($erro !== null): ?>

                <div class="text-center py-4 text-muted">
                    Não foi possível carregar os dados.
                </div>

            <?php elseif (empty($alunos)): ?>

                <div class="empty-state text-center py-5 px-3">
                    <i class="bi bi-people fs-1 text-secondary"></i>
                    <h6 class="mt-3">Nenhum aluno encontrado</h6>
                    <p class="text-muted mb-3">
                        Não existem alunos para os filtros selecionados.
                    </p>
                    <a
                        href="<?= BASE_URL ?>/alunos/cadastrar.php"
                        class="btn btn-primary btn-sm"
                    >
                        <i class="bi bi-person-plus me-1"></i>
                        Cadastrar aluno
                    </a>
                </div>

            <?php else: ?>

                <!-- VISUALIZAÇÃO MOBILE: Cartões empilhados (< 768px) -->
                <div class="d-md-none">
                    <?php foreach ($alunos as $aluno): ?>
                        <?php
                        $badge = obterBadgeStatus($aluno['status']);
                        $inicial = mb_strtoupper(mb_substr($aluno['nome_completo'], 0, 1, 'UTF-8'), 'UTF-8');
                        ?>
                        <div class="p-3 border-bottom">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <div class="d-flex align-items-center gap-2 overflow-hidden">
                                    <div
                                        class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center flex-shrink-0"
                                        style="width: 38px; height: 38px;"
                                    >
                                        <?= e($inicial) ?>
                                    </div>
                                    <div class="overflow-hidden">
                                        <div class="fw-semibold text-dark text-truncate">
                                            <?= e($aluno['nome_completo']) ?>
                                        </div>
                                        <small class="font-monospace text-muted">
                                            Matrícula: <?= e($aluno['matricula']) ?>
                                        </small>
                                    </div>
                                </div>

                                <span class="badge <?= $badge['classe'] ?> flex-shrink-0">
                                    <?= e($badge['texto']) ?>
                                </span>
                            </div>

                            <div class="d-flex flex-wrap gap-2 text-muted small mb-3">
                                <span class="badge bg-light text-dark border fw-normal">
                                    <i class="bi bi-building me-1 text-secondary"></i>
                                    <?php if ($aluno['turma_nome']): ?>
                                        <?= e($aluno['turma_nome']) ?> (<?= e($aluno['ano_letivo']) ?>)
                                    <?php else: ?>
                                        Sem turma
                                    <?php endif; ?>
                                </span>

                                <?php if (!empty($aluno['data_nascimento'])): ?>
                                    <span class="badge bg-light text-dark border fw-normal">
                                        <i class="bi bi-cake2 me-1 text-secondary"></i>
                                        <?= date('d/m/Y', strtotime($aluno['data_nascimento'])) ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex gap-2">
                                <a
                                    href="<?= BASE_URL ?>/alunos/editar.php?id=<?= (int) $aluno['id'] ?>"
                                    class="btn btn-sm btn-outline-primary flex-grow-1"
                                >
                                    <i class="bi bi-pencil me-1"></i> Editar
                                </a>

                                <a
                                    href="<?= BASE_URL ?>/alunos/excluir.php?id=<?= (int) $aluno['id'] ?>"
                                    class="btn btn-sm btn-outline-danger flex-grow-1"
                                >
                                    <i class="bi bi-trash me-1"></i> Excluir
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- VISUALIZAÇÃO TABLET E DESKTOP: Tabela completa (>= 768px) -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle mb-0">

                        <thead class="table-light">
                            <tr>
                                <th>Aluno</th>
                                <th>Matrícula</th>
                                <th>Turma</th>
                                <th class="d-none d-lg-table-cell">Nascimento</th>
                                <th>Status</th>
                                <th class="text-end">Ações</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($alunos as $aluno): ?>
                                <?php
                                $badge = obterBadgeStatus($aluno['status']);
                                $inicial = mb_strtoupper(mb_substr($aluno['nome_completo'], 0, 1, 'UTF-8'), 'UTF-8');
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div
                                                class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center flex-shrink-0"
                                                style="width: 34px; height: 34px; font-size: 0.85rem;"
                                            >
                                                <?= e($inicial) ?>
                                            </div>
                                            <span class="fw-semibold text-dark">
                                                <?= e($aluno['nome_completo']) ?>
                                            </span>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="badge bg-light text-secondary border font-monospace">
                                            <?= e($aluno['matricula']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?php if ($aluno['turma_nome']): ?>
                                            <span class="fw-medium"><?= e($aluno['turma_nome']) ?></span>
                                            <small class="text-muted">(<?= e($aluno['ano_letivo']) ?>)</small>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic">Sem turma</span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="d-none d-lg-table-cell text-secondary">
                                        <?php if (!empty($aluno['data_nascimento'])): ?>
                                            <?= date('d/m/Y', strtotime($aluno['data_nascimento'])) ?>
                                        <?php else: ?>
                                            <span class="text-muted">Não informado</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <span class="badge <?= $badge['classe'] ?>">
                                            <?= e($badge['texto']) ?>
                                        </span>
                                    </td>

                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a
                                                href="<?= BASE_URL ?>/alunos/editar.php?id=<?= (int) $aluno['id'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Editar aluno"
                                            >
                                                <i class="bi bi-pencil"></i>
                                            </a>

                                            <a
                                                href="<?= BASE_URL ?>/alunos/excluir.php?id=<?= (int) $aluno['id'] ?>"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Excluir aluno"
                                            >
                                                <i class="bi bi-trash"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>

                    </table>
                </div>

            <?php endif; ?>
        </div>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>