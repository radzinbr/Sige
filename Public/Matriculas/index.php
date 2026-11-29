<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';



$currentPage = 'matriculas';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function classeStatusMatricula(string $status): string
{
    return match ($status) {
        'ativa'     => 'success',
        'trancada'  => 'warning',
        'cancelada' => 'danger',
        'concluida' => 'primary',
        default     => 'secondary'
    };
}

function nomeStatusMatricula(string $status): string
{
    return match ($status) {
        'ativa'     => 'Ativa',
        'trancada'  => 'Trancada',
        'cancelada' => 'Cancelada',
        'concluida' => 'Concluída',
        default     => 'Desconhecida'
    };
}

function nomeTurnoMatricula(string $turno): string
{
    return match ($turno) {
        'manha'    => 'Manhã',
        'tarde'    => 'Tarde',
        'noite'    => 'Noite',
        'integral' => 'Integral',
        default    => $turno
    };
}

$busca = trim($_GET['busca'] ?? '');
$ano = trim($_GET['ano'] ?? '');
$status = trim($_GET['status'] ?? '');

$matriculas = [];
$erros = [];
$pdo = null;

$statusValidos = [
    'ativa',
    'trancada',
    'cancelada',
    'concluida'
];

if ($status !== '' && !in_array($status, $statusValidos, true)) {
    $erros[] = 'O status informado é inválido.';
    $status = '';
}

$anoValidado = null;
if ($ano !== '') {
    $anoInt = filter_var(
        $ano,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 2000, 'max_range' => 2155]]
    );

    if ($anoInt === false) {
        $erros[] = 'Informe um ano letivo válido.';
    } else {
        $anoValidado = $anoInt;
    }
}

$qtdFiltrosExtras = ($anoValidado !== null ? 1 : 0) + ($status !== '' ? 1 : 0);
$temFiltroAtivo = ($busca !== '' || $qtdFiltrosExtras > 0);

try {
    $database = new Database();
    $pdo = $database->connect();

    $sql = "
        SELECT
            m.id,
            m.ano_letivo,
            m.data_matricula,
            m.status,
            m.observacoes,

            a.id AS aluno_id,
            a.matricula AS codigo_aluno,
            a.nome_completo AS aluno_nome,

            t.id AS turma_id,
            t.nome AS turma_nome,
            t.ano_letivo AS turma_ano,
            t.turno

        FROM matriculas m

        INNER JOIN alunos a
            ON a.id = m.aluno_id AND a.excluido_em IS NULL

        INNER JOIN turmas t
            ON t.id = m.turma_id AND t.excluido_em IS NULL

        WHERE 1 = 1
    ";

    $params = [];

    if ($busca !== '') {
        $sql .= "
            AND (
                a.nome_completo LIKE :busca_1
                OR a.matricula LIKE :busca_2
                OR t.nome LIKE :busca_3
            )
        ";

        $termo = '%' . $busca . '%';

        $params['busca_1'] = $termo;
        $params['busca_2'] = $termo;
        $params['busca_3'] = $termo;
    }

    if ($anoValidado !== null) {
        $sql .= ' AND m.ano_letivo = :ano';
        $params['ano'] = $anoValidado;
    }

    if ($status !== '') {
        $sql .= ' AND m.status = :status';
        $params['status'] = $status;
    }

    if (empty($erros)) {
        $sql .= "
            ORDER BY
                m.ano_letivo DESC,
                a.nome_completo ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $matriculas = $stmt->fetchAll();
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar as matrículas.';
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<style>
.matriculas-cards-984 {
    display: block;
}

.matriculas-tabela-984 {
    display: none;
}

@media (min-width: 984px) {
    .matriculas-cards-984 {
        display: none;
    }

    .matriculas-tabela-984 {
        display: block;
    }
}
</style>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Matrículas</h1>
                <p class="text-muted small mb-0">
                    Gerencie as matrículas dos alunos nas turmas.
                </p>
            </div>

            <a
                href="<?= BASE_URL ?>/matriculas/cadastrar.php"
                class="btn btn-primary"
            >
                <i class="bi bi-plus-lg me-2"></i>
                Nova matrícula
            </a>
        </div>

        <!-- MENSAGENS DE SUCESSO -->
        <?php if (isset($_GET['sucesso'])): ?>
            <?php
            $mensagens = [
                'cadastrada' => 'Matrícula cadastrada com sucesso.',
                'atualizada' => 'Matrícula atualizada com sucesso.',
                'cancelada'  => 'Matrícula cancelada com sucesso.'
            ];

            $mensagem = $mensagens[$_GET['sucesso']] ?? null;
            ?>

            <?php if ($mensagem): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= e($mensagem) ?>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"
                        aria-label="Fechar"
                    ></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- AVISO DE NÃO ENCONTRADA -->
        <?php if (isset($_GET['erro']) && $_GET['erro'] === 'nao_encontrada'): ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                A matrícula solicitada não foi encontrada.

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fechar"
                ></button>
            </div>
        <?php endif; ?>

        <!-- MENSAGENS DE ERRO -->
        <?php if (!empty($erros)): ?>
            <div class="alert alert-danger" role="alert">
                <strong>Ocorreu um problema:</strong>

                <ul class="mb-0 mt-2 ps-3">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- BUSCA E FILTROS RESPONSIVOS -->
        <div class="dashboard-panel mb-3 mb-md-4">
            <div class="p-3">
                <form method="GET" action="<?= BASE_URL ?>/matriculas/index.php">
                    <div class="row g-2 align-items-end">

                        <!-- Campo principal de busca + botão de filtros no mobile -->
                        <div class="col-12 col-md-5">
                            <label for="busca" class="form-label small fw-semibold mb-1 d-none d-md-block">
                                Aluno ou turma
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
                                        placeholder="Nome, matrícula ou turma..."
                                        value="<?= e($busca) ?>"
                                    >

                                    <?php if ($busca !== ''): ?>
                                        <a
                                            href="<?= BASE_URL ?>/matriculas/index.php?<?= http_build_query(array_filter(['ano' => $anoValidado, 'status' => $status])) ?>"
                                            class="input-group-text bg-white text-secondary text-decoration-none"
                                            title="Limpar texto da busca"
                                        >
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <!-- Botão para abrir/fechar Ano e Situação no celular -->
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary d-md-none flex-shrink-0 position-relative px-3"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#filtrosAvancadosMatriculas"
                                    aria-expanded="<?= $qtdFiltrosExtras > 0 ? 'true' : 'false' ?>"
                                    aria-controls="filtrosAvancadosMatriculas"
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
                            id="filtrosAvancadosMatriculas"
                        >
                            <div class="row g-2 align-items-end pt-1 pt-md-0">
                                <div class="col-6 col-md-3">
                                    <label for="ano" class="form-label small fw-semibold mb-1">
                                        Ano letivo
                                    </label>

                                    <input
                                        type="number"
                                        class="form-control"
                                        id="ano"
                                        name="ano"
                                        inputmode="numeric"
                                        min="2000"
                                        max="2155"
                                        value="<?= e($ano) ?>"
                                        placeholder="Ex.: <?= date('Y') ?>"
                                    >
                                </div>

                                <div class="col-6 col-md-5">
                                    <label for="status" class="form-label small fw-semibold mb-1">
                                        Situação
                                    </label>

                                    <select class="form-select" id="status" name="status">
                                        <option value="">Todas as situações</option>
                                        <option value="ativa" <?= $status === 'ativa' ? 'selected' : '' ?>>Ativa</option>
                                        <option value="trancada" <?= $status === 'trancada' ? 'selected' : '' ?>>Trancada</option>
                                        <option value="cancelada" <?= $status === 'cancelada' ? 'selected' : '' ?>>Cancelada</option>
                                        <option value="concluida" <?= $status === 'concluida' ? 'selected' : '' ?>>Concluída</option>
                                    </select>
                                </div>

                                <div class="col-12 col-md-4 d-grid">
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

                                <?php if ($anoValidado !== null): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Ano: <strong><?= e($anoValidado) ?></strong>
                                    </span>
                                <?php endif; ?>

                                <?php if ($status !== ''): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Situação: <strong><?= e(nomeStatusMatricula($status)) ?></strong>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <a
                                href="<?= BASE_URL ?>/matriculas/index.php"
                                class="btn btn-link btn-sm text-decoration-none text-danger p-0"
                            >
                                <i class="bi bi-x-circle me-1"></i>Limpar tudo
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- LISTA DE MATRÍCULAS -->
        <div class="dashboard-panel">
            <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                <div>
                    <h2 class="h5 mb-0">Matrículas cadastradas</h2>
                    <small class="text-muted">
                        <?= $temFiltroAtivo ? 'Resultado dos filtros aplicados' : 'Vínculos de alunos com turmas' ?>
                    </small>
                </div>

                <span class="badge text-bg-secondary">
                    <?= count($matriculas) ?>
                    <?= count($matriculas) === 1 ? 'registro' : 'registros' ?>
                </span>
            </div>

            <?php if (empty($matriculas)): ?>

                <div class="empty-state text-center py-5 px-3">
                    <i class="bi bi-journal-x fs-1 text-secondary"></i>

                    <h6 class="mt-3">Nenhuma matrícula encontrada</h6>

                    <p class="text-muted mb-3">
                        Cadastre uma matrícula ou altere os filtros.
                    </p>

                    <a
                        href="<?= BASE_URL ?>/matriculas/cadastrar.php"
                        class="btn btn-primary btn-sm"
                    >
                        <i class="bi bi-plus-lg me-1"></i>
                        Nova matrícula
                    </a>
                </div>

            <?php else: ?>

                <!-- ABAIXO DE 984PX: Cartões empilhados -->
                <div class="matriculas-cards-984">
                    <?php foreach ($matriculas as $matricula): ?>
                        <?php
                        $partesNome = preg_split('/\s+/', trim((string) $matricula['aluno_nome']));
                        $iniciais = '';
                        if (!empty($partesNome[0])) {
                            $iniciais .= mb_strtoupper(mb_substr($partesNome[0], 0, 1, 'UTF-8'), 'UTF-8');
                        }
                        if (!empty($partesNome[1])) {
                            $iniciais .= mb_strtoupper(mb_substr($partesNome[1], 0, 1, 'UTF-8'), 'UTF-8');
                        }
                        if ($iniciais === '') {
                            $iniciais = 'AL';
                        }

                        $dataMat = !empty($matricula['data_matricula'])
                            ? date('d/m/Y', strtotime($matricula['data_matricula']))
                            : '—';
                        ?>
                        <div class="p-3 border-bottom">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <div class="d-flex align-items-center gap-2 overflow-hidden">
                                    <div
                                        class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center flex-shrink-0"
                                        style="width: 38px; height: 38px;"
                                    >
                                        <?= e($iniciais) ?>
                                    </div>
                                    <div class="overflow-hidden">
                                        <div class="fw-semibold text-dark text-truncate">
                                            <?= e($matricula['aluno_nome']) ?>
                                        </div>
                                        <small class="text-muted d-block text-truncate font-monospace">
                                            <?= e($matricula['codigo_aluno']) ?>
                                        </small>
                                    </div>
                                </div>

                                <span class="badge text-bg-<?= e(classeStatusMatricula($matricula['status'])) ?> flex-shrink-0">
                                    <?= e(nomeStatusMatricula($matricula['status'])) ?>
                                </span>
                            </div>

                            <div class="d-flex flex-wrap gap-2 text-muted small mb-3">
                                <span class="badge bg-light text-dark border fw-normal">
                                    <i class="bi bi-collection me-1 text-secondary"></i>
                                    <?= e($matricula['turma_nome']) ?> (<?= e(nomeTurnoMatricula($matricula['turno'])) ?>)
                                </span>

                                <span class="badge bg-light text-dark border font-monospace fw-normal">
                                    <i class="bi bi-calendar3 me-1 text-secondary"></i>
                                    <?= e($matricula['ano_letivo']) ?>
                                </span>

                                <span class="badge bg-light text-dark border font-monospace fw-normal">
                                    Matrícula: <?= e($dataMat) ?>
                                </span>
                            </div>

                            <div class="d-flex gap-2">
                                <a
                                    href="<?= BASE_URL ?>/matriculas/editar.php?id=<?= (int) $matricula['id'] ?>"
                                    class="btn btn-sm btn-outline-primary flex-grow-1"
                                >
                                    <i class="bi bi-pencil-square me-1"></i> Editar
                                </a>

                                <a
                                    href="<?= BASE_URL ?>/matriculas/excluir.php?id=<?= (int) $matricula['id'] ?>"
                                    class="btn btn-sm btn-outline-danger flex-grow-1"
                                >
                                    <i class="bi bi-x-circle me-1"></i> Cancelar
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- A PARTIR DE 984PX: Tabela completa -->
                <div class="table-responsive matriculas-tabela-984">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Aluno</th>
                                <th>Turma</th>
                                <th>Ano letivo</th>
                                <th>Data da matrícula</th>
                                <th>Situação</th>
                                <th class="text-end">Ações</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($matriculas as $matricula): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold">
                                            <?= e($matricula['aluno_nome']) ?>
                                        </div>

                                        <small class="text-secondary font-monospace">
                                            <?= e($matricula['codigo_aluno']) ?>
                                        </small>
                                    </td>

                                    <td>
                                        <div class="fw-semibold">
                                            <?= e($matricula['turma_nome']) ?>
                                        </div>

                                        <small class="text-secondary">
                                            <?= e(nomeTurnoMatricula($matricula['turno'])) ?>
                                        </small>
                                    </td>

                                    <td>
                                        <?= e($matricula['ano_letivo']) ?>
                                    </td>

                                    <td>
                                        <?= !empty($matricula['data_matricula'])
                                            ? e(date('d/m/Y', strtotime($matricula['data_matricula'])))
                                            : '—' ?>
                                    </td>

                                    <td>
                                        <span class="badge text-bg-<?= e(classeStatusMatricula($matricula['status'])) ?>">
                                            <?= e(nomeStatusMatricula($matricula['status'])) ?>
                                        </span>
                                    </td>

                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a
                                                href="<?= BASE_URL ?>/matriculas/editar.php?id=<?= (int) $matricula['id'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Editar matrícula"
                                                aria-label="Editar matrícula"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                            </a>

                                            <a
                                                href="<?= BASE_URL ?>/matriculas/excluir.php?id=<?= (int) $matricula['id'] ?>"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Cancelar matrícula"
                                                aria-label="Cancelar matrícula"
                                            >
                                                <i class="bi bi-x-circle"></i>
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