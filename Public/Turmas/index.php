<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

$currentPage = 'turmas';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$busca = trim($_GET['busca'] ?? ''); 
$ano = trim($_GET['ano'] ?? '');
$status = trim($_GET['status'] ?? '');

$statusPermitidos = ['ativa', 'inativa', 'concluida'];
if (!in_array($status, $statusPermitidos, true)) {
    $status = '';
}

$turmas = [];
$anos = [];
$erro = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Buscar os anos letivos disponíveis.
    $stmtAnos = $pdo->query("
        SELECT DISTINCT ano_letivo
        FROM turmas
        WHERE excluido_em IS NULL
        ORDER BY ano_letivo DESC
    ");
    $anos = $stmtAnos->fetchAll(PDO::FETCH_COLUMN);

    // Montar a consulta de turmas incluindo os professores atribuídos
    // CORREÇÃO: Adicionado LEFT JOIN alunos a e "AND a.excluido_em IS NULL" no COUNT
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
                SELECT GROUP_CONCAT(DISTINCT p.nome_completo SEPARATOR ', ')
                FROM disciplinas_turmas dt
                INNER JOIN professores p ON p.id = dt.professor_id
                WHERE dt.turma_id = t.id
            ) AS professores_atribuidos
        FROM turmas t
        LEFT JOIN matriculas m
            ON m.turma_id = t.id
            AND m.ano_letivo = t.ano_letivo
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

    if ($ano !== '' && ctype_digit($ano)) {
        $sql .= " AND t.ano_letivo = :ano";
        $parametros['ano'] = (int) $ano;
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
    $erro = 'Não foi possível carregar as turmas. Verifique a conexão com o banco de dados.';
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php'; 
?>

<main class="content">
    <div class="container-fluid">

        <!-- CABEÇALHO -->
        <div class="page-header mb-4">
            <div>
                <h1 class="fw-bold mb-1">Turmas</h1>
                <p class="text-muted mb-0">
                    Gerencie as turmas cadastradas no sistema.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/turmas/cadastrar.php" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1"></i>
                Nova turma
            </a>
        </div>

        <!-- MENSAGENS -->
        <?php if (isset($_GET['sucesso'])): ?>
            <?php if ($_GET['sucesso'] === 'cadastrada'): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    Turma cadastrada com sucesso!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif ($_GET['sucesso'] === 'atualizada'): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    Turma atualizada com sucesso!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif ($_GET['sucesso'] === 'excluida'): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    Turma excluída com sucesso!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($erro !== null): ?>
            <div class="alert alert-danger" role="alert">
                <?= e($erro) ?>
            </div>
        <?php endif; ?>

        <!-- FILTROS -->
        <div class="dashboard-panel mb-4">
            <div class="p-3">
                <form method="GET" action="">
                    <div class="row g-3">

                        <div class="col-md-5">
                            <label for="busca" class="form-label">
                                Pesquisar
                            </label>
                            <input
                                type="search"
                                name="busca"
                                id="busca"
                                class="form-control"
                                placeholder="Nome, série ou sala"
                                value="<?= e($busca) ?>"
                            >
                        </div>

                        <div class="col-md-3">
                            <label for="ano" class="form-label">
                                Ano letivo
                            </label>
                            <select name="ano" id="ano" class="form-select">
                                <option value="">Todos os anos</option>
                                <?php foreach ($anos as $anoDisponivel): ?>
                                    <option
                                        value="<?= e($anoDisponivel) ?>"
                                        <?= $ano === (string) $anoDisponivel ? 'selected' : '' ?>
                                    >
                                        <?= e($anoDisponivel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label for="status" class="form-label">
                                Status
                            </label>
                            <select name="status" id="status" class="form-select">
                                <option value="">Todos</option>
                                <option value="ativa" <?= $status === 'ativa' ? 'selected' : '' ?>>Ativa</option>
                                <option value="inativa" <?= $status === 'inativa' ? 'selected' : '' ?>>Inativa</option>
                                <option value="concluida" <?= $status === 'concluida' ? 'selected' : '' ?>>Concluída</option>
                            </select>
                        </div>

                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-3">
                        <a href="<?= BASE_URL ?>/turmas/index.php" class="btn btn-outline-secondary">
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
                    <h5 class="mb-1">Turmas cadastradas</h5>
                    <small class="text-muted">Lista de turmas do sistema</small>
                </div>
                <span class="badge text-bg-secondary">
                    <?= count($turmas) ?>
                    <?= count($turmas) === 1 ? 'resultado' : 'resultados' ?>
                </span>
            </div>

            <div class="table-responsive">
                <table class="table align-middle mb-0">

                    <thead>
                        <tr>
                            <th>Turma</th>
                            <th>Ano letivo</th>
                            <th>Turno</th>
                            <th>Sala</th>
                            <th>Professores</th>
                            <th>Alunos</th>
                            <th>Status</th>
                            <th class="text-end">Ações</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($erro !== null): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    Não foi possível carregar os dados.
                                </td>
                            </tr>
                        <?php elseif (empty($turmas)): ?>
                            <tr>
                                <td colspan="8">
                                    <div class="empty-state text-center py-5">
                                        <i class="bi bi-people fs-1 text-secondary"></i>
                                        <h6 class="mt-3">Nenhuma turma encontrada</h6>
                                        <p class="text-muted mb-3">
                                            Cadastre uma turma ou altere os filtros da pesquisa.
                                        </p>
                                        <a href="<?= BASE_URL ?>/turmas/cadastrar.php" class="btn btn-primary btn-sm">
                                            <i class="bi bi-plus-lg me-1"></i>
                                            Cadastrar primeira turma
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($turmas as $turma): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-primary"><?= e($turma['nome']) ?></div>
                                        <?php if (!empty($turma['serie'])): ?>
                                            <small class="text-muted"><?= e($turma['serie']) ?></small>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <span class="font-monospace text-secondary"><?= e($turma['ano_letivo']) ?></span>
                                    </td>

                                    <td>
                                        <?php
                                        $turnos = [
                                            'manha' => 'Manhã',
                                            'tarde' => 'Tarde',
                                            'noite' => 'Noite',
                                            'integral' => 'Integral'
                                        ];
                                        ?>
                                        <?= e($turnos[$turma['turno']] ?? $turma['turno']) ?>
                                    </td>

                                    <td><?= e($turma['sala'] ?: '—') ?></td>

                                    <td>
                                        <?php if (!empty($turma['professores_atribuidos'])): ?>
                                            <span class="small text-secondary" title="<?= e($turma['professores_atribuidos']) ?>">
                                                <?php 
                                                    $profs = $turma['professores_atribuidos'];
                                                    echo mb_strlen($profs) > 25 ? e(mb_substr($profs, 0, 25)) . '...' : e($profs);
                                                ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="small text-muted fst-italic">Nenhum</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?= (int) $turma['total_alunos'] ?>
                                        <?php if ($turma['capacidade'] !== null): ?>
                                            <span class="text-secondary small">
                                                / <?= (int) $turma['capacidade'] ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php
                                        $statusTurma = [
                                            'ativa' => 'success',
                                            'inativa' => 'secondary',
                                            'concluida' => 'info'
                                        ];
                                        $cor = $statusTurma[$turma['status']] ?? 'secondary';
                                        $nomesStatus = [
                                            'ativa' => 'Ativa',
                                            'inativa' => 'Inativa',
                                            'concluida' => 'Concluída'
                                        ];
                                        ?>
                                        <span class="badge text-bg-<?= e($cor) ?>">
                                            <?= e($nomesStatus[$turma['status']] ?? $turma['status']) ?>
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
                        <?php endif; ?>
                    </tbody>

                </table>
            </div>
        </div>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>