<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

$currentPage = 'chamadas';

$chamadas = [];
$erros = [];
$pdo = null;

$busca = trim($_GET['busca'] ?? '');
$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');

$dataInicioValida = '';
$dataFimValida = '';

if ($dataInicio !== '') {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicio)) {
        $dataInicioValida = $dataInicio;
    } else {
        $erros[] = 'Data inicial inválida.';
    }
}

if ($dataFim !== '') {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFim)) {
        $dataFimValida = $dataFim;
    } else {
        $erros[] = 'Data final inválida.';
    }
}

$qtdFiltrosExtras = ($dataInicioValida !== '' ? 1 : 0) + ($dataFimValida !== '' ? 1 : 0);
$temFiltroAtivo = ($busca !== '' || $qtdFiltrosExtras > 0);

try {
    $database = new Database();
    $pdo = $database->connect();

    $sql = "
        SELECT
            c.id,
            c.data_aula,
            c.conteudo,
            dt.id AS dt_id,
            t.nome AS turma_nome,
            t.ano_letivo,
            d.nome AS disciplina_nome
        FROM chamadas c
        INNER JOIN disciplinas_turmas dt ON dt.id = c.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id AND t.excluido_em IS NULL
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id AND d.excluido_em IS NULL
        WHERE 1 = 1
    ";

    $params = [];

    // Restringe às turmas/disciplinas atribuídas quando o usuário for professor
    $perfilUsuario = $_SESSION['usuario_perfil'] ?? $_SESSION['perfil'] ?? '';
    $professorId = $_SESSION['professor_id'] ?? null;

    if ($perfilUsuario === 'professor' && !empty($professorId)) {
        $sql .= " AND dt.professor_id = :professor_id";
        $params['professor_id'] = (int) $professorId;
    }

    if ($busca !== '') {
        $sql .= " AND (
            t.nome LIKE :busca_1
            OR d.nome LIKE :busca_2
            OR c.conteudo LIKE :busca_3
        )";
        $termoBusca = '%' . $busca . '%';
        $params['busca_1'] = $termoBusca;
        $params['busca_2'] = $termoBusca;
        $params['busca_3'] = $termoBusca;
    }

    if ($dataInicioValida !== '') {
        $sql .= " AND c.data_aula >= :data_inicio";
        $params['data_inicio'] = $dataInicioValida;
    }

    if ($dataFimValida !== '') {
        $sql .= " AND c.data_aula <= :data_fim";
        $params['data_fim'] = $dataFimValida;
    }

    if (empty($erros)) {
        $sql .= " ORDER BY c.data_aula DESC, t.nome ASC, d.nome ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $chamadas = $stmt->fetchAll();
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar a lista de chamadas. Verifique a conexão com o banco de dados.';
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
                <h1 class="h3 fw-bold mb-1">Chamadas</h1>
                <p class="text-muted small mb-0">
                    Acompanhe as aulas registradas e a frequência dos alunos.
                </p>
            </div>

            <a
                href="<?= BASE_URL ?>/chamadas/cadastrar.php"
                class="btn btn-primary"
            >
                <i class="bi bi-plus-lg me-2"></i>
                Nova chamada
            </a>
        </div>

        <!-- MENSAGENS DE SUCESSO -->
        <?php if (isset($_GET['sucesso'])): ?>
            <?php
            $mensagens = [
                'cadastrada' => 'Chamada registrada com sucesso.',
                'atualizada' => 'Chamada atualizada com sucesso.',
                'excluida'   => 'Chamada excluída com sucesso.'
            ];
            $mensagem = $mensagens[$_GET['sucesso']] ?? null;
            ?>
            <?php if ($mensagem): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= e($mensagem) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
                </div>
            <?php endif; ?>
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

        <!-- BUSCA E FILTROS RESPONSIVOS -->
        <div class="dashboard-panel mb-3 mb-md-4">
            <div class="p-3">
                <form method="GET" action="<?= BASE_URL ?>/chamadas/index.php">
                    <div class="row g-2 align-items-end">

                        <!-- Campo principal de busca + botão de filtros no mobile -->
                        <div class="col-12 col-md-5">
                            <label for="busca" class="form-label small fw-semibold mb-1 d-none d-md-block">
                                Buscar chamada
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
                                        placeholder="Turma, disciplina ou conteúdo..."
                                        value="<?= e($busca) ?>"
                                    >

                                    <?php if ($busca !== ''): ?>
                                        <a
                                            href="<?= BASE_URL ?>/chamadas/index.php?<?= http_build_query(array_filter(['data_inicio' => $dataInicioValida, 'data_fim' => $dataFimValida])) ?>"
                                            class="input-group-text bg-white text-secondary text-decoration-none"
                                            title="Limpar texto da busca"
                                        >
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <!-- Botão para abrir/fechar Datas no celular -->
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary d-md-none flex-shrink-0 position-relative px-3"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#filtrosAvancadosChamadas"
                                    aria-expanded="<?= $qtdFiltrosExtras > 0 ? 'true' : 'false' ?>"
                                    aria-controls="filtrosAvancadosChamadas"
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
                            id="filtrosAvancadosChamadas"
                        >
                            <div class="row g-2 align-items-end pt-1 pt-md-0">
                                <div class="col-6 col-md-4">
                                    <label for="data_inicio" class="form-label small fw-semibold mb-1">
                                        Data inicial
                                    </label>

                                    <input
                                        type="date"
                                        id="data_inicio"
                                        name="data_inicio"
                                        class="form-control"
                                        value="<?= e($dataInicio) ?>"
                                    >
                                </div>

                                <div class="col-6 col-md-4">
                                    <label for="data_fim" class="form-label small fw-semibold mb-1">
                                        Data final
                                    </label>

                                    <input
                                        type="date"
                                        id="data_fim"
                                        name="data_fim"
                                        class="form-control"
                                        value="<?= e($dataFim) ?>"
                                    >
                                </div>

                                <div class="col-12 col-md-4 d-grid">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-search me-1"></i>
                                        Filtrar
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

                                <?php if ($dataInicioValida !== ''): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        De: <strong><?= date('d/m/Y', strtotime($dataInicioValida)) ?></strong>
                                    </span>
                                <?php endif; ?>

                                <?php if ($dataFimValida !== ''): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Até: <strong><?= date('d/m/Y', strtotime($dataFimValida)) ?></strong>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <a
                                href="<?= BASE_URL ?>/chamadas/index.php"
                                class="btn btn-link btn-sm text-decoration-none text-danger p-0"
                            >
                                <i class="bi bi-x-circle me-1"></i>Limpar tudo
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- LISTA DE CHAMADAS -->
        <div class="dashboard-panel">

            <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0">Aulas registradas</h5>
                    <small class="text-muted">
                        <?= $temFiltroAtivo ? 'Resultado dos filtros aplicados' : 'Histórico de chamadas do diário' ?>
                    </small>
                </div>

                <span class="badge text-bg-secondary">
                    <?= count($chamadas) ?>
                    <?= count($chamadas) === 1 ? 'aula' : 'aulas' ?>
                </span>
            </div>

            <?php if (empty($chamadas)): ?>

                <div class="empty-state text-center py-5 px-3">
                    <i class="bi bi-calendar2-x fs-1 text-secondary"></i>
                    <h6 class="mt-3">Nenhuma chamada encontrada</h6>
                    <p class="text-muted mb-3">
                        Registre uma nova aula ou altere os filtros da pesquisa.
                    </p>
                    <a
                        href="<?= BASE_URL ?>/chamadas/cadastrar.php"
                        class="btn btn-primary btn-sm"
                    >
                        <i class="bi bi-plus-lg me-1"></i>
                        Nova chamada
                    </a>
                </div>

            <?php else: ?>

                <!-- VISUALIZAÇÃO MOBILE: Cartões empilhados (telas menores que 768px) -->
                <div class="d-md-none">
                    <?php foreach ($chamadas as $chamada): ?>
                        <?php $dataFormatada = date('d/m/Y', strtotime($chamada['data_aula'])); ?>
                        <div class="p-3 border-bottom">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <div class="d-flex align-items-center gap-2 overflow-hidden">
                                    <div
                                        class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center flex-shrink-0"
                                        style="width: 38px; height: 38px;"
                                    >
                                        <i class="bi bi-calendar-check"></i>
                                    </div>
                                    <div class="overflow-hidden">
                                        <div class="fw-semibold text-dark text-truncate">
                                            <?= e($chamada['disciplina_nome']) ?>
                                        </div>
                                        <small class="text-muted d-block text-truncate">
                                            <?= e($chamada['turma_nome']) ?> (<?= e($chamada['ano_letivo']) ?>)
                                        </small>
                                    </div>
                                </div>

                                <span class="badge bg-light text-dark border font-monospace flex-shrink-0">
                                    <?= e($dataFormatada) ?>
                                </span>
                            </div>

                            <p class="text-secondary small mb-3">
                                <?= e($chamada['conteudo'] ?: 'Conteúdo não informado.') ?>
                            </p>

                            <div class="d-flex gap-2">
                                <a
                                    href="<?= BASE_URL ?>/chamadas/editar.php?id=<?= (int) $chamada['id'] ?>"
                                    class="btn btn-sm btn-outline-primary flex-grow-1"
                                >
                                    <i class="bi bi-pencil-square me-1"></i> Editar
                                </a>

                                <a
                                    href="<?= BASE_URL ?>/chamadas/excluir.php?id=<?= (int) $chamada['id'] ?>"
                                    class="btn btn-sm btn-outline-danger flex-grow-1"
                                >
                                    <i class="bi bi-trash me-1"></i> Excluir
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- VISUALIZAÇÃO TABLET E DESKTOP: Tabela completa (telas a partir de 768px) -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Data</th>
                                <th>Turma / Ano</th>
                                <th>Disciplina</th>
                                <th>Conteúdo</th>
                                <th class="text-end">Ações</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($chamadas as $chamada): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-light text-dark border font-monospace">
                                            <?= date('d/m/Y', strtotime($chamada['data_aula'])) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="fw-semibold text-dark"><?= e($chamada['turma_nome']) ?></div>
                                        <small class="text-muted"><?= e($chamada['ano_letivo']) ?></small>
                                    </td>

                                    <td class="text-secondary">
                                        <?= e($chamada['disciplina_nome']) ?>
                                    </td>

                                    <td class="text-secondary">
                                        <?php
                                        $conteudo = (string) ($chamada['conteudo'] ?? '');
                                        echo $conteudo !== ''
                                            ? e(mb_strimwidth($conteudo, 0, 50, '...'))
                                            : '<span class="text-muted fst-italic">Não informado</span>';
                                        ?>
                                    </td>

                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a
                                                href="<?= BASE_URL ?>/chamadas/editar.php?id=<?= (int) $chamada['id'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Editar chamada/presenças"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                            </a>

                                            <a
                                                href="<?= BASE_URL ?>/chamadas/excluir.php?id=<?= (int) $chamada['id'] ?>"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Excluir chamada"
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