<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'professores';

$professores = [];
$erro = null;

$busca = trim($_GET['busca'] ?? '');
$status = trim($_GET['status'] ?? '');

if (!in_array($status, ['ativo', 'inativo'], true)) {
    $status = '';
}

$qtdFiltrosExtras = ($status !== '' ? 1 : 0);
$temFiltroAtivo = ($busca !== '' || $qtdFiltrosExtras > 0);

try {
    $database = new Database();
    $pdo = $database->connect();

    $sql = "
        SELECT
            p.id,
            p.nome_completo,
            p.cpf,
            p.email,
            p.especialidade,
            p.telefone,
            p.status
        FROM professores p
        WHERE p.excluido_em IS NULL
    ";

    $parametros = [];

    if ($busca !== '') {
        $sql .= "
            AND (
                p.nome_completo LIKE :busca_nome
                OR p.cpf LIKE :busca_cpf
                OR p.email LIKE :busca_email
                OR p.especialidade LIKE :busca_esp
            )
        ";
        $termoBusca = '%' . $busca . '%';
        $parametros['busca_nome'] = $termoBusca;
        $parametros['busca_cpf'] = $termoBusca;
        $parametros['busca_email'] = $termoBusca;
        $parametros['busca_esp'] = $termoBusca;
    }

    if ($status !== '') {
        $sql .= " AND p.status = :status";
        $parametros['status'] = $status;
    }

    $sql .= " ORDER BY p.nome_completo ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $professores = $stmt->fetchAll();

} catch (Throwable $e) {
    $erro = 'Não foi possível carregar os professores. Verifique a conexão com o banco de dados.';
}

function e($valor): string
{
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';

?>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Professores</h1>
                <p class="text-muted small mb-0">
                    Gerencie os professores cadastrados na instituição.
                </p>
            </div>

            <a
                href="<?= BASE_URL ?>/professores/cadastrar.php"
                class="btn btn-primary"
            >
                <i class="bi bi-person-plus me-2"></i>
                Novo professor
            </a>
        </div>

        <!-- MENSAGENS -->
        <?php if (isset($_GET['sucesso'])): ?>
            <?php
            $mensagensSucesso = [
                'cadastrado' => 'Professor cadastrado com sucesso.',
                'atualizado' => 'Professor atualizado com sucesso.',
                'excluido'   => 'Professor excluído com sucesso.'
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
                    'nao_encontrado'  => 'Professor não encontrado.',
                    'possui_vinculos' => 'Não foi possível excluir: o professor possui registros vinculados.',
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
                <form method="GET" action="<?= BASE_URL ?>/professores/index.php">
                    <div class="row g-2 align-items-end">

                        <!-- Campo principal de busca + botão de filtros no mobile -->
                        <div class="col-12 col-md-6">
                            <label for="busca" class="form-label small fw-semibold mb-1 d-none d-md-block">
                                Buscar professor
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
                                        placeholder="Nome, CPF, e-mail ou especialidade..."
                                        value="<?= e($busca) ?>"
                                    >

                                    <?php if ($busca !== ''): ?>
                                        <a
                                            href="<?= BASE_URL ?>/professores/index.php?<?= http_build_query(array_filter(['status' => $status])) ?>"
                                            class="input-group-text bg-white text-secondary text-decoration-none"
                                            title="Limpar texto da busca"
                                        >
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <!-- Botão para abrir/fechar Status no celular -->
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary d-md-none flex-shrink-0 position-relative px-3"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#filtrosAvancadosProfessores"
                                    aria-expanded="<?= $qtdFiltrosExtras > 0 ? 'true' : 'false' ?>"
                                    aria-controls="filtrosAvancadosProfessores"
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
                            class="collapse <?= $qtdFiltrosExtras > 0 ? 'show' : '' ?> d-md-block col-12 col-md-6"
                            id="filtrosAvancadosProfessores"
                        >
                            <div class="row g-2 align-items-end pt-1 pt-md-0">
                                <div class="col-12 col-md-7">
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
                                    </select>
                                </div>

                                <div class="col-12 col-md-5 d-grid">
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

                                <?php if ($status !== ''): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Status: <strong><?= $status === 'ativo' ? 'Ativo' : 'Inativo' ?></strong>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <a
                                href="<?= BASE_URL ?>/professores/index.php"
                                class="btn btn-link btn-sm text-decoration-none text-danger p-0"
                            >
                                <i class="bi bi-x-circle me-1"></i>Limpar tudo
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- LISTA DE PROFESSORES -->
        <div class="dashboard-panel">

            <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0">Professores cadastrados</h5>
                    <small class="text-muted">
                        <?= $temFiltroAtivo ? 'Resultado dos filtros aplicados' : 'Todos os registros ativos' ?>
                    </small>
                </div>

                <span class="badge text-bg-secondary">
                    <?= count($professores) ?>
                    <?= count($professores) === 1 ? 'professor' : 'professores' ?>
                </span>
            </div>

            <?php if ($erro !== null): ?>

                <div class="text-center py-4 text-muted">
                    Não foi possível carregar os dados.
                </div>

            <?php elseif (empty($professores)): ?>

                <div class="empty-state text-center py-5 px-3">
                    <i class="bi bi-person-workspace fs-1 text-secondary"></i>
                    <h6 class="mt-3">Nenhum professor encontrado</h6>
                    <p class="text-muted mb-3">
                        Não existem professores para os filtros selecionados.
                    </p>
                    <a
                        href="<?= BASE_URL ?>/professores/cadastrar.php"
                        class="btn btn-primary btn-sm"
                    >
                        <i class="bi bi-person-plus me-1"></i>
                        Novo professor
                    </a>
                </div>

            <?php else: ?>

                <!-- VISUALIZAÇÃO MOBILE: Cartões empilhados (< 768px) -->
                <div class="d-md-none">
                    <?php foreach ($professores as $professor): ?>
                        <?php
                        $inicial = mb_strtoupper(mb_substr($professor['nome_completo'], 0, 1, 'UTF-8'), 'UTF-8');
                        $ativo = ($professor['status'] === 'ativo');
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
                                            <?= e($professor['nome_completo']) ?>
                                        </div>
                                        <small class="text-muted d-block text-truncate">
                                            <?= e($professor['especialidade'] ?: 'Especialidade não informada') ?>
                                        </small>
                                    </div>
                                </div>

                                <span class="badge <?= $ativo ? 'text-bg-success' : 'text-bg-secondary' ?> flex-shrink-0">
                                    <?= $ativo ? 'Ativo' : 'Inativo' ?>
                                </span>
                            </div>

                            <div class="d-flex flex-wrap gap-2 text-muted small mb-3">
                                <?php if (!empty($professor['cpf'])): ?>
                                    <span class="badge bg-light text-dark border font-monospace fw-normal">
                                        CPF: <?= e($professor['cpf']) ?>
                                    </span>
                                <?php endif; ?>

                                <?php if (!empty($professor['telefone'])): ?>
                                    <span class="badge bg-light text-dark border fw-normal">
                                        <i class="bi bi-telephone me-1 text-secondary"></i>
                                        <?= e($professor['telefone']) ?>
                                    </span>
                                <?php endif; ?>

                                <?php if (!empty($professor['email'])): ?>
                                    <span class="badge bg-light text-dark border fw-normal text-truncate" style="max-width: 100%;">
                                        <i class="bi bi-envelope me-1 text-secondary"></i>
                                        <?= e($professor['email']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex gap-2">
                                <a
                                    href="<?= BASE_URL ?>/professores/editar.php?id=<?= (int) $professor['id'] ?>"
                                    class="btn btn-sm btn-outline-primary flex-grow-1"
                                >
                                    <i class="bi bi-pencil me-1"></i> Editar
                                </a>

                                <a
                                    href="<?= BASE_URL ?>/professores/excluir.php?id=<?= (int) $professor['id'] ?>"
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
                                <th>Professor</th>
                                <th>CPF</th>
                                <th>E-mail</th>
                                <th>Telefone</th>
                                <th>Especialidade</th>
                                <th>Status</th>
                                <th class="text-end">Ações</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($professores as $professor): ?>
                                <?php
                                $inicial = mb_strtoupper(mb_substr($professor['nome_completo'], 0, 1, 'UTF-8'), 'UTF-8');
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
                                                <?= e($professor['nome_completo']) ?>
                                            </span>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="font-monospace text-secondary">
                                            <?= e($professor['cpf'] ?: '—') ?>
                                        </span>
                                    </td>

                                    <td class="text-secondary">
                                        <?= e($professor['email'] ?: '—') ?>
                                    </td>

                                    <td class="text-secondary">
                                        <?= e($professor['telefone'] ?: '—') ?>
                                    </td>

                                    <td>
                                        <?php if (!empty($professor['especialidade'])): ?>
                                            <span class="badge bg-light text-dark border fw-normal">
                                                <?= e($professor['especialidade']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if ($professor['status'] === 'ativo'): ?>
                                            <span class="badge text-bg-success">
                                                Ativo
                                            </span>
                                        <?php else: ?>
                                            <span class="badge text-bg-secondary">
                                                Inativo
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a
                                                href="<?= BASE_URL ?>/professores/editar.php?id=<?= (int) $professor['id'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Editar professor"
                                            >
                                                <i class="bi bi-pencil"></i>
                                            </a>

                                            <a
                                                href="<?= BASE_URL ?>/professores/excluir.php?id=<?= (int) $professor['id'] ?>"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Excluir professor"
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