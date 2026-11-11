<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

$currentPage = 'professores';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$busca = trim($_GET['busca'] ?? '');
$status = trim($_GET['status'] ?? '');

if (!in_array($status, ['ativo', 'inativo'], true)) {
    $status = '';
}

$professores = [];
$erro = null;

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
            )
        ";
        $termoBusca = '%' . $busca . '%';
        $parametros['busca_nome'] = $termoBusca;
        $parametros['busca_cpf'] = $termoBusca;
        $parametros['busca_email'] = $termoBusca;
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

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';

?>

<main class="content">
    <div class="container-fluid">

        <!-- CABEÇALHO -->
        <div class="page-header mb-4">
            <div>
                <h1 class="fw-bold mb-1">Professores</h1>
                <p class="text-muted mb-0">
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
            <?php if ($_GET['sucesso'] === 'cadastrado'): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    Professor cadastrado com sucesso!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif ($_GET['sucesso'] === 'atualizado'): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    Professor atualizado com sucesso!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif ($_GET['sucesso'] === 'excluido'): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    Professor excluído com sucesso!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($erro !== null): ?>
            <div class="alert alert-danger">
                <?= e($erro) ?>
            </div>
        <?php endif; ?>

        <!-- FILTROS -->
        <div class="dashboard-panel mb-4">
            <div class="p-3">
                <form method="GET" action="">
                    <div class="row g-3">

                        <div class="col-md-7">
                            <label for="busca" class="form-label">
                                Buscar professor
                            </label>

                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-search"></i>
                                </span>

                                <input
                                    type="text"
                                    id="busca"
                                    name="busca"
                                    class="form-control"
                                    placeholder="Nome, CPF ou e-mail"
                                    value="<?= e($busca) ?>"
                                >
                            </div>
                        </div>

                        <div class="col-md-5">
                            <label for="status" class="form-label">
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

                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-3">
                        <a
                            href="<?= BASE_URL ?>/professores/index.php"
                            class="btn btn-outline-secondary"
                        >
                            Limpar filtros
                        </a>

                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-funnel me-1"></i>
                            Filtrar
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- TABELA -->
        <div class="dashboard-panel">

            <div class="dashboard-panel-header">
                <div>
                    <h5 class="mb-1">Professores cadastrados</h5>
                    <small class="text-muted">
                        Lista de professores do sistema
                    </small>
                </div>

                <span class="badge text-bg-secondary">
                    <?= count($professores) ?>
                    <?= count($professores) === 1 ? 'resultado' : 'resultados' ?>
                </span>
            </div>

            <div class="table-responsive">
                <table class="table align-middle mb-0">

                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>CPF</th>
                            <th>E-mail</th>
                            <th>Telefone</th>
                            <th>Especialidade</th>
                            <th>Status</th>
                            <th class="text-end">Ações</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($erro !== null): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4">
                                    Não foi possível carregar os dados.
                                </td>
                            </tr>
                        <?php elseif (empty($professores)): ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state text-center py-5">
                                        <i class="bi bi-person-workspace fs-1 text-secondary"></i>

                                        <h6 class="mt-3">Nenhum professor encontrado</h6>

                                        <p class="text-muted mb-3">
                                            Cadastre um professor ou altere os filtros da pesquisa.
                                        </p>

                                        <a
                                            href="<?= BASE_URL ?>/professores/cadastrar.php"
                                            class="btn btn-primary btn-sm"
                                        >
                                            <i class="bi bi-person-plus me-1"></i>
                                            Cadastrar primeiro professor
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($professores as $professor): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-primary">
                                            <?= e($professor['nome_completo']) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="font-monospace text-secondary">
                                            <?= e($professor['cpf'] ?: '—') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e($professor['email'] ?: '—') ?>
                                    </td>
                                    
                                    <td>
                                        <?= e($professor['telefone'] ?: '—') ?>
                                    </td>

                                    <td>
                                        <?= e($professor['especialidade'] ?: '—') ?>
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
                        <?php endif; ?>
                    </tbody>

                </table>
            </div>
        </div>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>