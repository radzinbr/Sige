<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'turmas';

$turmas = [];
$anos = [];
$erro = null;

$busca = trim($_GET['busca'] ?? '');
$ano = filter_input(INPUT_GET, 'ano', FILTER_VALIDATE_INT);
$status = trim($_GET['status'] ?? '');

$statusPermitidos = ['ativa', 'inativa', 'concluida'];
if (!in_array($status, $statusPermitidos, true)) {
    $status = '';
}

if (!$ano || $ano <= 0) {
    $ano = null;
}

$qtdFiltrosExtras = ($ano !== null ? 1 : 0) + ($status !== '' ? 1 : 0);
$temFiltroAtivo = ($busca !== '' || $qtdFiltrosExtras > 0);

try {
    $database = new Database();
    $pdo = $database->connect();

    // 1. Buscar os anos letivos disponíveis para o filtro
    $stmtAnos = $pdo->query("
        SELECT DISTINCT ano_letivo
        FROM turmas
        WHERE excluido_em IS NULL
        ORDER BY ano_letivo DESC
    ");
    $anos = $stmtAnos->fetchAll(PDO::FETCH_COLUMN);

    // 2. Montar a consulta de turmas com contagem de alunos ativos e professores atribuídos
    $sql = "
        SELECT
            t.id,
            t.nome,
            t.ano_letivo,
            t.serie,
            t.turno,
            t.sala,
            t.capacidade,
            t.status,
            COUNT(
                DISTINCT CASE
                    WHEN m.status = 'ativa' AND a.excluido_em IS NULL
                    THEN m.aluno_id
                END
            ) AS total_alunos,
            (
                SELECT GROUP_CONCAT(DISTINCT p.nome_completo ORDER BY p.nome_completo ASC SEPARATOR ', ')
                FROM disciplinas_turmas dt
                INNER JOIN professores p ON p.id = dt.professor_id AND p.excluido_em IS NULL
                WHERE dt.turma_id = t.id
            ) AS professores_atribuidos
        FROM turmas t
        LEFT JOIN matriculas m
            ON m.turma_id = t.id
        LEFT JOIN alunos a
            ON a.id = m.aluno_id
        WHERE t.excluido_em IS NULL
    ";

    $parametros = [];

    if ($busca !== '') {
        $sql .= " AND (
            t.nome LIKE :busca_nome
            OR t.serie LIKE :busca_serie
            OR t.sala LIKE :busca_sala
        )";

        $termoBusca = '%' . $busca . '%';
        $parametros['busca_nome'] = $termoBusca;
        $parametros['busca_serie'] = $termoBusca;
        $parametros['busca_sala'] = $termoBusca;
    }

    if ($ano !== null) {
        $sql .= " AND t.ano_letivo = :ano";
        $parametros['ano'] = $ano;
    }

    if ($status !== '') {
        $sql .= " AND t.status = :status";
        $parametros['status'] = $status;
    }

    $sql .= "
        GROUP BY
            t.id,
            t.nome,
            t.ano_letivo,
            t.serie,
            t.turno,
            t.sala,
            t.capacidade,
            t.status
        ORDER BY t.ano_letivo DESC, t.nome ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $turmas = $stmt->fetchAll();

} catch (Throwable $e) {
    $erro = 'Não foi possível carregar as turmas. Verifique a conexão e a estrutura do banco de dados.';
}

function e($valor): string
{
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function obterBadgeStatusTurma(string $status): array
{
    return match ($status) {
        'ativa'     => ['classe' => 'text-bg-success',   'texto' => 'Ativa'],
        'concluida' => ['classe' => 'text-bg-info',      'texto' => 'Concluída'],
        default     => ['classe' => 'text-bg-secondary', 'texto' => 'Inativa'],
    };
}

function formatarTurno(string $turno): string
{
    return match ($turno) {
        'manha'    => 'Manhã',
        'tarde'    => 'Tarde',
        'noite'    => 'Noite',
        'integral' => 'Integral',
        default    => ucfirst($turno),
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
                <h1 class="h3 fw-bold mb-1">Turmas</h1>
                <p class="text-muted small mb-0">
                    Gerencie as turmas cadastradas no sistema.
                </p>
            </div>

            <a
                href="<?= BASE_URL ?>/turmas/cadastrar.php"
                class="btn btn-primary"
            >
                <i class="bi bi-plus-lg me-2"></i>
                Nova turma
            </a>
        </div>

        <!-- MENSAGENS -->
        <?php if (isset($_GET['sucesso'])): ?>
            <?php
            $mensagensSucesso = [
                'cadastrada' => 'Turma cadastrada com sucesso.',
                'atualizada' => 'Turma atualizada com sucesso.',
                'excluida'   => 'Turma excluída com sucesso.'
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
                    'nao_encontrada'  => 'Turma não encontrada.',
                    'possui_vinculos' => 'Não foi possível excluir: a turma possui registros vinculados.',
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
                <form method="GET" action="<?= BASE_URL ?>/turmas/index.php">
                    <div class="row g-2 align-items-end">

                        <!-- Campo principal de busca + botão de filtros no mobile -->
                        <div class="col-12 col-md-5">
                            <label for="busca" class="form-label small fw-semibold mb-1 d-none d-md-block">
                                Buscar turma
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
                                        placeholder="Nome, série ou sala..."
                                        value="<?= e($busca) ?>"
                                    >

                                    <?php if ($busca !== ''): ?>
                                        <a
                                            href="<?= BASE_URL ?>/turmas/index.php?<?= http_build_query(array_filter(['ano' => $ano, 'status' => $status])) ?>"
                                            class="input-group-text bg-white text-secondary text-decoration-none"
                                            title="Limpar texto da busca"
                                        >
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <!-- Botão para abrir/fechar Ano letivo e Status no celular -->
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary d-md-none flex-shrink-0 position-relative px-3"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#filtrosAvancadosTurmas"
                                    aria-expanded="<?= $qtdFiltrosExtras > 0 ? 'true' : 'false' ?>"
                                    aria-controls="filtrosAvancadosTurmas"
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
                            id="filtrosAvancadosTurmas"
                        >
                            <div class="row g-2 align-items-end pt-1 pt-md-0">
                                <div class="col-6 col-md-4">
                                    <label for="ano" class="form-label small fw-semibold mb-1">
                                        Ano letivo
                                    </label>

                                    <select
                                        id="ano"
                                        name="ano"
                                        class="form-select"
                                    >
                                        <option value="">Todos</option>

                                        <?php foreach ($anos as $anoDisponivel): ?>
                                            <option
                                                value="<?= (int) $anoDisponivel ?>"
                                                <?= $ano === (int) $anoDisponivel ? 'selected' : '' ?>
                                            >
                                                <?= e($anoDisponivel) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-6 col-md-5">
                                    <label for="status" class="form-label small fw-semibold mb-1">
                                        Status
                                    </label>

                                    <select
                                        id="status"
                                        name="status"
                                        class="form-select"
                                    >
                                        <option value="">Todos</option>
                                        <option value="ativa" <?= $status === 'ativa' ? 'selected' : '' ?>>
                                            Ativa
                                        </option>
                                        <option value="inativa" <?= $status === 'inativa' ? 'selected' : '' ?>>
                                            Inativa
                                        </option>
                                        <option value="concluida" <?= $status === 'concluida' ? 'selected' : '' ?>>
                                            Concluída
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

                                <?php if ($ano !== null): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Ano: <strong><?= e($ano) ?></strong>
                                    </span>
                                <?php endif; ?>

                                <?php if ($status !== ''): ?>
                                    <?php $badgeFiltroStatus = obterBadgeStatusTurma($status); ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Status: <strong><?= e($badgeFiltroStatus['texto']) ?></strong>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <a
                                href="<?= BASE_URL ?>/turmas/index.php"
                                class="btn btn-link btn-sm text-decoration-none text-danger p-0"
                            >
                                <i class="bi bi-x-circle me-1"></i>Limpar tudo
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- LISTA DE TURMAS -->
        <div class="dashboard-panel">

            <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0">Turmas cadastradas</h5>
                    <small class="text-muted">
                        <?= $temFiltroAtivo ? 'Resultado dos filtros aplicados' : 'Todos os registros ativos' ?>
                    </small>
                </div>

                <span class="badge text-bg-secondary">
                    <?= count($turmas) ?>
                    <?= count($turmas) === 1 ? 'turma' : 'turmas' ?>
                </span>
            </div>

            <?php if ($erro !== null): ?>

                <div class="text-center py-4 text-muted">
                    Não foi possível carregar os dados.
                </div>

            <?php elseif (empty($turmas)): ?>

                <div class="empty-state text-center py-5 px-3">
                    <i class="bi bi-building fs-1 text-secondary"></i>
                    <h6 class="mt-3">Nenhuma turma encontrada</h6>
                    <p class="text-muted mb-3">
                        Não existem turmas para os filtros selecionados.
                    </p>
                    <a
                        href="<?= BASE_URL ?>/turmas/cadastrar.php"
                        class="btn btn-primary btn-sm"
                    >
                        <i class="bi bi-plus-lg me-1"></i>
                        Nova turma
                    </a>
                </div>

            <?php else: ?>

                <!-- VISUALIZAÇÃO MOBILE: Cartões empilhados (< 768px) -->
                <div class="d-md-none">
                    <?php foreach ($turmas as $turma): ?>
                        <?php
                        $badge = obterBadgeStatusTurma($turma['status']);
                        $turnoFormatado = formatarTurno($turma['turno']);
                        ?>
                        <div class="p-3 border-bottom">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <div class="d-flex align-items-center gap-2 overflow-hidden">
                                    <div
                                        class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center flex-shrink-0"
                                        style="width: 38px; height: 38px;"
                                    >
                                        <i class="bi bi-building"></i>
                                    </div>
                                    <div class="overflow-hidden">
                                        <div class="fw-semibold text-dark text-truncate">
                                            <?= e($turma['nome']) ?>
                                        </div>
                                        <small class="text-muted d-block text-truncate">
                                            <?= !empty($turma['serie']) ? e($turma['serie']) : 'Série não informada' ?>
                                        </small>
                                    </div>
                                </div>

                                <span class="badge <?= $badge['classe'] ?> flex-shrink-0">
                                    <?= e($badge['texto']) ?>
                                </span>
                            </div>

                            <div class="d-flex flex-wrap gap-2 text-muted small mb-3">
                                <span class="badge bg-light text-dark border font-monospace fw-normal">
                                    <i class="bi bi-calendar3 me-1 text-secondary"></i>
                                    <?= e($turma['ano_letivo']) ?>
                                </span>

                                <span class="badge bg-light text-dark border fw-normal">
                                    <i class="bi bi-clock me-1 text-secondary"></i>
                                    <?= e($turnoFormatado) ?>
                                </span>

                                <?php if (!empty($turma['sala'])): ?>
                                    <span class="badge bg-light text-dark border fw-normal">
                                        <i class="bi bi-door-open me-1 text-secondary"></i>
                                        Sala <?= e($turma['sala']) ?>
                                    </span>
                                <?php endif; ?>

                                <span class="badge bg-light text-dark border fw-normal">
                                    <i class="bi bi-people me-1 text-secondary"></i>
                                    <?= (int) $turma['total_alunos'] ?><?= $turma['capacidade'] !== null ? ' / ' . (int) $turma['capacidade'] : '' ?> alunos
                                </span>

                                <?php if (!empty($turma['professores_atribuidos'])): ?>
                                    <span class="badge bg-light text-dark border fw-normal text-truncate" style="max-width: 100%;">
                                        <i class="bi bi-person-workspace me-1 text-secondary"></i>
                                        <?= e($turma['professores_atribuidos']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex gap-2">
                                <a
                                    href="<?= BASE_URL ?>/turmas/editar.php?id=<?= (int) $turma['id'] ?>"
                                    class="btn btn-sm btn-outline-primary flex-grow-1"
                                >
                                    <i class="bi bi-pencil me-1"></i> Editar
                                </a>

                                <a
                                    href="<?= BASE_URL ?>/turmas/excluir.php?id=<?= (int) $turma['id'] ?>"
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
                                <th>Turma</th>
                                <th>Ano letivo</th>
                                <th>Turno</th>
                                <th class="d-none d-lg-table-cell">Sala</th>
                                <th class="d-none d-lg-table-cell">Professores</th>
                                <th>Alunos</th>
                                <th>Status</th>
                                <th class="text-end">Ações</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($turmas as $turma): ?>
                                <?php
                                $badge = obterBadgeStatusTurma($turma['status']);
                                $turnoFormatado = formatarTurno($turma['turno']);
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div
                                                class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center flex-shrink-0"
                                                style="width: 34px; height: 34px; font-size: 0.85rem;"
                                            >
                                                <i class="bi bi-building"></i>
                                            </div>
                                            <div>
                                                <div class="fw-semibold text-dark"><?= e($turma['nome']) ?></div>
                                                <?php if (!empty($turma['serie'])): ?>
                                                    <small class="text-muted"><?= e($turma['serie']) ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="badge bg-light text-secondary border font-monospace">
                                            <?= e($turma['ano_letivo']) ?>
                                        </span>
                                    </td>

                                    <td class="text-secondary">
                                        <?= e($turnoFormatado) ?>
                                    </td>

                                    <td class="d-none d-lg-table-cell text-secondary">
                                        <?= e($turma['sala'] ?: '—') ?>
                                    </td>

                                    <td class="d-none d-lg-table-cell">
                                        <?php if (!empty($turma['professores_atribuidos'])): ?>
                                            <span class="small text-secondary" title="<?= e($turma['professores_atribuidos']) ?>">
                                                <?php
                                                $profs = $turma['professores_atribuidos'];
                                                echo mb_strlen($profs) > 28 ? e(mb_substr($profs, 0, 28)) . '...' : e($profs);
                                                ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="small text-muted fst-italic">Nenhum</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <span class="fw-medium"><?= (int) $turma['total_alunos'] ?></span>
                                        <?php if ($turma['capacidade'] !== null): ?>
                                            <span class="text-secondary small">
                                                / <?= (int) $turma['capacidade'] ?>
                                            </span>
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
                                                href="<?= BASE_URL ?>/turmas/editar.php?id=<?= (int) $turma['id'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Editar turma"
                                            >
                                                <i class="bi bi-pencil"></i>
                                            </a>

                                            <a
                                                href="<?= BASE_URL ?>/turmas/excluir.php?id=<?= (int) $turma['id'] ?>"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Excluir turma"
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