<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';



$currentPage = 'disciplinas';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$busca = trim($_GET['busca'] ?? '');
$status = trim($_GET['status'] ?? '');

$statusPermitidos = ['ativa', 'inativa'];
if (!in_array($status, $statusPermitidos, true)) {
    $status = '';
}

$temFiltroAtivo = ($busca !== '' || $status !== '');

$disciplinas = [];
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    $sql = "
        SELECT
            d.id,
            d.nome,
            d.descricao,
            d.carga_horaria,
            d.status,
            d.criado_em
        FROM disciplinas d
        WHERE d.excluido_em IS NULL
    ";

    $params = [];

    if ($busca !== '') {
        $sql .= "
            AND (
                d.nome LIKE :busca_1
                OR d.descricao LIKE :busca_2
            )
        ";
        $termo = '%' . $busca . '%';
        $params['busca_1'] = $termo;
        $params['busca_2'] = $termo;
    }

    if ($status !== '') {
        $sql .= " AND d.status = :status";
        $params['status'] = $status;
    }

    $sql .= " ORDER BY d.nome ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $disciplinas = $stmt->fetchAll();

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar as disciplinas.';
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<style>
.disciplinas-cards-984 {
    display: block;
}

.disciplinas-tabela-984 {
    display: none;
}

@media (min-width: 984px) {
    .disciplinas-cards-984 {
        display: none;
    }

    .disciplinas-tabela-984 {
        display: block;
    }
}
</style>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Disciplinas</h1>
                <p class="text-muted small mb-0">
                    Gerencie as disciplinas disponíveis para vinculação às turmas.
                </p>
            </div>

            <a
                href="<?= BASE_URL ?>/disciplinas/cadastrar.php"
                class="btn btn-primary"
            >
                <i class="bi bi-plus-lg me-2"></i>
                Nova disciplina
            </a>
        </div>

        <!-- MENSAGENS DE SUCESSO -->
        <?php if (isset($_GET['sucesso'])): ?>
            <?php
            $mensagens = [
                'cadastrada' => 'Disciplina cadastrada com sucesso.',
                'atualizada' => 'Disciplina atualizada com sucesso.',
                'excluida'   => 'Disciplina removida com sucesso.'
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
                A disciplina solicitada não foi encontrada.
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
                <ul class="mb-0 ps-3">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- BUSCA E FILTRO -->
        <div class="dashboard-panel mb-3 mb-md-4">
            <div class="p-3">
                <form method="GET" action="<?= BASE_URL ?>/disciplinas/index.php">
                    <div class="row g-2 align-items-end">

                        <div class="col-12 col-md-7">
                            <label for="busca" class="form-label small fw-semibold mb-1 d-none d-md-block">
                                Pesquisar disciplina
                            </label>

                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0">
                                    <i class="bi bi-search text-secondary"></i>
                                </span>

                                <input
                                    type="text"
                                    id="busca"
                                    name="busca"
                                    class="form-control border-start-0 <?= $busca !== '' ? 'border-end-0' : '' ?>"
                                    placeholder="Nome ou descrição da disciplina..."
                                    value="<?= e($busca) ?>"
                                >

                                <?php if ($busca !== ''): ?>
                                    <a
                                        href="<?= BASE_URL ?>/disciplinas/index.php?<?= http_build_query(array_filter(['status' => $status])) ?>"
                                        class="input-group-text bg-white text-secondary text-decoration-none"
                                        title="Limpar texto da busca"
                                    >
                                        <i class="bi bi-x-lg"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col-6 col-md-3">
                            <label for="status" class="form-label small fw-semibold mb-1">
                                Status
                            </label>

                            <select class="form-select" id="status" name="status">
                                <option value="">Todos</option>
                                <option value="ativa" <?= $status === 'ativa' ? 'selected' : '' ?>>Ativa</option>
                                <option value="inativa" <?= $status === 'inativa' ? 'selected' : '' ?>>Inativa</option>
                            </select>
                        </div>

                        <div class="col-6 col-md-2 d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-search me-1"></i>
                                Buscar
                            </button>
                        </div>

                    </div>

                    <?php if ($temFiltroAtivo): ?>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-2 border-top">
                            <div class="d-flex flex-wrap align-items-center gap-1 small">
                                <span class="text-muted me-1">Filtros ativos:</span>

                                <?php if ($busca !== ''): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Busca: <strong><?= e($busca) ?></strong>
                                    </span>
                                <?php endif; ?>

                                <?php if ($status !== ''): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Status: <strong><?= $status === 'ativa' ? 'Ativa' : 'Inativa' ?></strong>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <a
                                href="<?= BASE_URL ?>/disciplinas/index.php"
                                class="btn btn-link btn-sm text-decoration-none text-danger p-0"
                            >
                                <i class="bi bi-x-circle me-1"></i>Limpar tudo
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- LISTA DE DISCIPLINAS -->
        <div class="dashboard-panel">
            <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                <div>
                    <h2 class="h5 mb-0">Disciplinas cadastradas</h2>
                    <small class="text-muted">
                        <?= $temFiltroAtivo ? 'Resultado dos filtros aplicados' : 'Grade curricular cadastrada' ?>
                    </small>
                </div>

                <span class="badge text-bg-secondary">
                    <?= count($disciplinas) ?>
                    <?= count($disciplinas) === 1 ? 'registro' : 'registros' ?>
                </span>
            </div>

            <?php if (empty($disciplinas)): ?>

                <div class="empty-state text-center py-5 px-3">
                    <i class="bi bi-book fs-1 text-secondary"></i>
                    <h6 class="mt-3">Nenhuma disciplina encontrada</h6>
                    <p class="text-muted mb-3">
                        Cadastre uma nova disciplina ou altere os filtros de busca.
                    </p>
                    <a
                        href="<?= BASE_URL ?>/disciplinas/cadastrar.php"
                        class="btn btn-primary btn-sm"
                    >
                        <i class="bi bi-plus-lg me-1"></i>
                        Nova disciplina
                    </a>
                </div>

            <?php else: ?>

                <!-- ABAIXO DE 984PX: Cartões empilhados -->
                <div class="disciplinas-cards-984">
                    <?php foreach ($disciplinas as $disciplina): ?>
                        <?php
                        $ativa = ($disciplina['status'] ?? '') === 'ativa';
                        $carga = $disciplina['carga_horaria'] !== null && $disciplina['carga_horaria'] !== ''
                            ? (int) $disciplina['carga_horaria'] . 'h'
                            : 'Não informada';
                        ?>
                        <div class="p-3 border-bottom">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <div class="overflow-hidden">
                                    <div class="fw-semibold text-dark text-truncate">
                                        <?= e($disciplina['nome']) ?>
                                    </div>
                                    <small class="text-muted d-block">
                                        Carga horária: <span class="font-monospace"><?= e($carga) ?></span>
                                    </small>
                                </div>

                                <span class="badge text-bg-<?= $ativa ? 'success' : 'secondary' ?> flex-shrink-0">
                                    <?= $ativa ? 'Ativa' : 'Inativa' ?>
                                </span>
                            </div>

                            <?php if (!empty($disciplina['descricao'])): ?>
                                <p class="text-secondary small mb-3">
                                    <?= e($disciplina['descricao']) ?>
                                </p>
                            <?php else: ?>
                                <div class="mb-2"></div>
                            <?php endif; ?>

                            <div class="d-flex gap-2">
                                <a
                                    href="<?= BASE_URL ?>/disciplinas/editar.php?id=<?= (int) $disciplina['id'] ?>"
                                    class="btn btn-sm btn-outline-primary flex-grow-1"
                                >
                                    <i class="bi bi-pencil-square me-1"></i> Editar
                                </a>

                                <a
                                    href="<?= BASE_URL ?>/disciplinas/excluir.php?id=<?= (int) $disciplina['id'] ?>"
                                    class="btn btn-sm btn-outline-danger flex-grow-1"
                                >
                                    <i class="bi bi-trash me-1"></i> Excluir
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- A PARTIR DE 984PX: Tabela completa -->
                <div class="table-responsive disciplinas-tabela-984">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Disciplina</th>
                                <th>Carga horária</th>
                                <th>Status</th>
                                <th class="text-end">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($disciplinas as $disciplina): ?>
                                <?php
                                $ativa = ($disciplina['status'] ?? '') === 'ativa';
                                $carga = $disciplina['carga_horaria'] !== null && $disciplina['carga_horaria'] !== ''
                                    ? (int) $disciplina['carga_horaria'] . 'h'
                                    : '—';
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark">
                                            <?= e($disciplina['nome']) ?>
                                        </div>
                                        <?php if (!empty($disciplina['descricao'])): ?>
                                            <small class="text-secondary d-block">
                                                <?= e($disciplina['descricao']) ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="font-monospace"><?= e($carga) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-<?= $ativa ? 'success' : 'secondary' ?>">
                                            <?= $ativa ? 'Ativa' : 'Inativa' ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a
                                                href="<?= BASE_URL ?>/disciplinas/editar.php?id=<?= (int) $disciplina['id'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Editar disciplina"
                                                aria-label="Editar disciplina"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                            </a>

                                            <a
                                                href="<?= BASE_URL ?>/disciplinas/excluir.php?id=<?= (int) $disciplina['id'] ?>"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Excluir disciplina"
                                                aria-label="Excluir disciplina"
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