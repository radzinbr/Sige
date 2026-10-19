<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "matriculas";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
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
            a.excluido_em AS aluno_excluido_em,

            t.id AS turma_id,
            t.nome AS turma_nome,
            t.ano_letivo AS turma_ano,
            t.turno,
            t.excluido_em AS turma_excluida_em

        FROM matriculas m

        INNER JOIN alunos a
            ON a.id = m.aluno_id

        INNER JOIN turmas t
            ON t.id = m.turma_id

        WHERE 1 = 1
    ";

    $params = [];

    if ($busca !== '') {
        $sql .= "
            AND (
                a.nome_completo LIKE :nome
                OR a.matricula LIKE :codigo
                OR t.nome LIKE :turma
            )
        ";

        $termo = '%' . $busca . '%';

        $params['nome'] = $termo;
        $params['codigo'] = $termo;
        $params['turma'] = $termo;
    }

    if ($ano !== '') {
        $anoValidado = filter_var(
            $ano,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 2000, 'max_range' => 2155]]
        );

        if ($anoValidado === false) {
            $erros[] = 'Informe um ano letivo válido.';
        } else {
            $sql .= ' AND m.ano_letivo = :ano';
            $params['ano'] = $anoValidado;
        }
    }

    if ($status !== '') {
        if (!in_array($status, $statusValidos, true)) {
            $erros[] = 'O status informado é inválido.';
        } else {
            $sql .= ' AND m.status = :status';
            $params['status'] = $status;
        }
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

function classeStatusMatricula(string $status): string
{
    return match ($status) {
        'ativa' => 'success',
        'trancada' => 'warning',
        'cancelada' => 'danger',
        'concluida' => 'primary',
        default => 'secondary'
    };
}

function nomeStatusMatricula(string $status): string
{
    return match ($status) {
        'ativa' => 'Ativa',
        'trancada' => 'Trancada',
        'cancelada' => 'Cancelada',
        'concluida' => 'Concluída',
        default => 'Desconhecida'
    };
}

function nomeTurnoMatricula(string $turno): string
{
    return match ($turno) {
        'manha' => 'Manhã',
        'tarde' => 'Tarde',
        'noite' => 'Noite',
        'integral' => 'Integral',
        default => $turno
    };
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Matrículas</h1>
            <p class="text-secondary mb-0">
                Gerencie as matrículas dos alunos nas turmas.
            </p>
        </div>

        <a href="<?= BASE_URL ?>/matriculas/cadastrar.php"
           class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>
            Nova matrícula
        </a>
    </div>

    <?php if (isset($_GET['sucesso'])): ?>
        <?php
        $mensagens = [
            'cadastrada' => 'Matrícula cadastrada com sucesso.',
            'atualizada' => 'Matrícula atualizada com sucesso.',
            'cancelada' => 'Matrícula cancelada com sucesso.'
        ];

        $mensagem = $mensagens[$_GET['sucesso']] ?? null;
        ?>

        <?php if ($mensagem): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= e($mensagem) ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"
                        aria-label="Fechar"></button>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (isset($_GET['erro']) && $_GET['erro'] === 'nao_encontrada'): ?>
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            A matrícula solicitada não foi encontrada.

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fechar"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($erros)): ?>
        <div class="alert alert-danger" role="alert">
            <strong>Ocorreu um problema:</strong>

            <ul class="mb-0 mt-2">
                <?php foreach ($erros as $erro): ?>
                    <li><?= e($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="dashboard-panel mb-4">
        <div class="dashboard-panel-header">
            <h2 class="h5 mb-0">Pesquisar matrículas</h2>
        </div>

        <div class="p-4">
            <form method="GET"
                  action="<?= BASE_URL ?>/matriculas/index.php">

                <div class="row g-3 align-items-end">

                    <div class="col-lg-5 col-md-6">
                        <label for="busca" class="form-label">
                            Aluno ou turma
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="busca"
                            name="busca"
                            value="<?= e($busca) ?>"
                            placeholder="Nome, matrícula ou turma"
                        >
                    </div>

                    <div class="col-lg-2 col-md-6">
                        <label for="ano" class="form-label">
                            Ano letivo
                        </label>

                        <input
                            type="number"
                            class="form-control"
                            id="ano"
                            name="ano"
                            min="2000"
                            max="2155"
                            value="<?= e($ano) ?>"
                            placeholder="Ex.: 2026"
                        >
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label for="status" class="form-label">
                            Situação
                        </label>

                        <select class="form-select" id="status" name="status">
                            <option value="">Todas as situações</option>

                            <option value="ativa"
                                <?= $status === 'ativa' ? 'selected' : '' ?>>
                                Ativa
                            </option>

                            <option value="trancada"
                                <?= $status === 'trancada' ? 'selected' : '' ?>>
                                Trancada
                            </option>

                            <option value="cancelada"
                                <?= $status === 'cancelada' ? 'selected' : '' ?>>
                                Cancelada
                            </option>

                            <option value="concluida"
                                <?= $status === 'concluida' ? 'selected' : '' ?>>
                                Concluída
                            </option>
                        </select>
                    </div>

                    <div class="col-lg-2 col-md-6 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1">
                            <i class="bi bi-search me-1"></i>
                            Buscar
                        </button>

                        <a href="<?= BASE_URL ?>/matriculas/index.php"
                           class="btn btn-outline-secondary"
                           title="Limpar filtros"
                           aria-label="Limpar filtros">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    </div>

                </div>
            </form>
        </div>
    </div>

    <div class="dashboard-panel">
        <div class="dashboard-panel-header d-flex justify-content-between align-items-center">
            <h2 class="h5 mb-0">Matrículas cadastradas</h2>

            <span class="badge text-bg-secondary">
                <?= count($matriculas) ?>
                <?= count($matriculas) === 1 ? 'registro' : 'registros' ?>
            </span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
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
                    <?php if (empty($matriculas)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5">
                                <div class="empty-state">
                                    <i class="bi bi-journal-x fs-1 text-secondary"></i>

                                    <p class="mt-3 mb-1 fw-semibold">
                                        Nenhuma matrícula encontrada
                                    </p>

                                    <p class="text-secondary mb-0">
                                        Cadastre uma matrícula ou altere os filtros.
                                    </p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>

                        <?php foreach ($matriculas as $matricula): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold">
                                        <?= e($matricula['aluno_nome']) ?>
                                    </div>

                                    <small class="text-secondary">
                                        <?= e($matricula['codigo_aluno']) ?>

                                        <?php if ($matricula['aluno_excluido_em'] !== null): ?>
                                            <span class="text-warning">
                                                (aluno arquivado)
                                            </span>
                                        <?php endif; ?>
                                    </small>
                                </td>

                                <td>
                                    <div class="fw-semibold">
                                        <?= e($matricula['turma_nome']) ?>
                                    </div>

                                    <small class="text-secondary">
                                        <?= e(nomeTurnoMatricula($matricula['turno'])) ?>

                                        <?php if ($matricula['turma_excluida_em'] !== null): ?>
                                            <span class="text-warning">
                                                (turma arquivada)
                                            </span>
                                        <?php endif; ?>
                                    </small>
                                </td>

                                <td>
                                    <?= e($matricula['ano_letivo']) ?>
                                </td>

                                <td>
                                    <?= !empty($matricula['data_matricula'])
                                        ? e(date(
                                            'd/m/Y',
                                            strtotime($matricula['data_matricula'])
                                        ))
                                        : '—' ?>
                                </td>

                                <td>
                                    <span class="badge text-bg-<?= e(
                                        classeStatusMatricula($matricula['status'])
                                    ) ?>">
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

                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>
```