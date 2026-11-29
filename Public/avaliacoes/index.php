<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';



$currentPage = 'avaliacoes';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function nomeTipoAvaliacao(string $tipo): string
{
    return match ($tipo) {
        'prova'        => 'Prova',
        'trabalho'     => 'Trabalho',
        'atividade'    => 'Atividade',
        'participacao' => 'Participação',
        'outro'        => 'Outro',
        default        => ucfirst($tipo)
    };
}

$busca = trim($_GET['busca'] ?? '');
$tipo = trim($_GET['tipo'] ?? '');
$anoLetivoRaw = trim($_GET['ano_letivo'] ?? '');

$tiposPermitidos = ['prova', 'trabalho', 'atividade', 'participacao', 'outro'];
if (!in_array($tipo, $tiposPermitidos, true)) {
    $tipo = '';
}

$anoLetivo = '';
if ($anoLetivoRaw !== '') {
    $anoInt = filter_var($anoLetivoRaw, FILTER_VALIDATE_INT);
    if ($anoInt !== false && $anoInt >= 1901 && $anoInt <= 2155) {
        $anoLetivo = (string) $anoInt;
    }
}

$qtdFiltrosExtras = ($tipo !== '' ? 1 : 0) + ($anoLetivo !== '' ? 1 : 0);
$temFiltroAtivo = ($busca !== '' || $qtdFiltrosExtras > 0);

$avaliacoes = [];
$erros = [];
$pdo = null;

$perfilUsuario = $_SESSION['usuario_perfil'] ?? $_SESSION['perfil'] ?? '';
$professorId = $_SESSION['professor_id'] ?? null;

try {
    $database = new Database();
    $pdo = $database->connect();

    $sql = "
        SELECT
            a.id,
            a.titulo,
            a.tipo,
            a.data_avaliacao,
            a.valor_maximo,
            t.nome AS turma_nome,
            t.ano_letivo,
            d.nome AS disciplina_nome,

            (SELECT COUNT(*) FROM notas n WHERE n.avaliacao_id = a.id) AS notas_lancadas,

            (SELECT COUNT(*)
             FROM matriculas m
             INNER JOIN alunos al ON al.id = m.aluno_id AND al.excluido_em IS NULL
             WHERE m.turma_id = t.id
               AND m.ano_letivo = t.ano_letivo
               AND m.status = 'ativa'
            ) AS total_alunos

        FROM avaliacoes a
        INNER JOIN disciplinas_turmas dt ON dt.id = a.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id AND t.excluido_em IS NULL
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id AND d.excluido_em IS NULL
        WHERE 1 = 1
    ";

    $params = [];

    if ($perfilUsuario === 'professor' && !empty($professorId)) {
        $sql .= " AND dt.professor_id = :professor_id";
        $params['professor_id'] = (int) $professorId;
    }

    if ($busca !== '') {
        $sql .= " AND (
            a.titulo LIKE :busca_1
            OR t.nome LIKE :busca_2
            OR d.nome LIKE :busca_3
        )";
        $termoBusca = '%' . $busca . '%';
        $params['busca_1'] = $termoBusca;
        $params['busca_2'] = $termoBusca;
        $params['busca_3'] = $termoBusca;
    }

    if ($tipo !== '') {
        $sql .= " AND a.tipo = :tipo";
        $params['tipo'] = $tipo;
    }

    if ($anoLetivo !== '') {
        $sql .= " AND t.ano_letivo = :ano";
        $params['ano'] = (int) $anoLetivo;
    }

    if (empty($erros)) {
        $sql .= " ORDER BY a.data_avaliacao DESC, t.ano_letivo DESC, t.nome ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $avaliacoes = $stmt->fetchAll();
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar as avaliações.';
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<style>
.avaliacoes-cards-984 {
    display: block;
}

.avaliacoes-tabela-984 {
    display: none;
}

@media (min-width: 984px) {
    .avaliacoes-cards-984 {
        display: none;
    }

    .avaliacoes-tabela-984 {
        display: block;
    }
}
</style>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Avaliações e Notas</h1>
                <p class="text-muted small mb-0">
                    Gerencie provas, trabalhos e o lançamento de notas dos alunos.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/avaliacoes/cadastrar.php" class="btn btn-primary">
                <i class="bi bi-plus-lg me-2"></i>
                Nova avaliação
            </a>
        </div>

        <!-- MENSAGENS DE SUCESSO -->
        <?php if (isset($_GET['sucesso'])): ?>
            <?php
            $mensagens = [
                'cadastrada'   => 'Avaliação criada com sucesso.',
                'atualizada'   => 'Avaliação atualizada com sucesso.',
                'excluida'     => 'Avaliação excluída com sucesso.',
                'notas_salvas' => 'Notas lançadas com sucesso!'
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
                <form method="GET" action="<?= BASE_URL ?>/avaliacoes/index.php">
                    <div class="row g-2 align-items-end">

                        <!-- Campo principal de busca + botão de filtros no mobile -->
                        <div class="col-12 col-md-5">
                            <label for="busca" class="form-label small fw-semibold mb-1 d-none d-md-block">
                                Pesquisar avaliação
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
                                        placeholder="Título, turma ou disciplina..."
                                        value="<?= e($busca) ?>"
                                    >

                                    <?php if ($busca !== ''): ?>
                                        <a
                                            href="<?= BASE_URL ?>/avaliacoes/index.php?<?= http_build_query(array_filter(['tipo' => $tipo, 'ano_letivo' => $anoLetivo])) ?>"
                                            class="input-group-text bg-white text-secondary text-decoration-none"
                                            title="Limpar texto da busca"
                                        >
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <!-- Botão para abrir/fechar Tipo e Ano letivo no celular -->
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary d-md-none flex-shrink-0 position-relative px-3"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#filtrosAvancadosAvaliacoes"
                                    aria-expanded="<?= $qtdFiltrosExtras > 0 ? 'true' : 'false' ?>"
                                    aria-controls="filtrosAvancadosAvaliacoes"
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
                            id="filtrosAvancadosAvaliacoes"
                        >
                            <div class="row g-2 align-items-end pt-1 pt-md-0">
                                <div class="col-6 col-md-5">
                                    <label for="tipo" class="form-label small fw-semibold mb-1">
                                        Tipo
                                    </label>

                                    <select class="form-select" id="tipo" name="tipo">
                                        <option value="">Todos os tipos</option>
                                        <option value="prova" <?= $tipo === 'prova' ? 'selected' : '' ?>>Prova</option>
                                        <option value="trabalho" <?= $tipo === 'trabalho' ? 'selected' : '' ?>>Trabalho</option>
                                        <option value="atividade" <?= $tipo === 'atividade' ? 'selected' : '' ?>>Atividade</option>
                                        <option value="participacao" <?= $tipo === 'participacao' ? 'selected' : '' ?>>Participação</option>
                                        <option value="outro" <?= $tipo === 'outro' ? 'selected' : '' ?>>Outro</option>
                                    </select>
                                </div>

                                <div class="col-6 col-md-3">
                                    <label for="ano_letivo" class="form-label small fw-semibold mb-1">
                                        Ano letivo
                                    </label>

                                    <input
                                        type="number"
                                        class="form-control"
                                        id="ano_letivo"
                                        name="ano_letivo"
                                        inputmode="numeric"
                                        value="<?= e($anoLetivo) ?>"
                                        placeholder="Ex: <?= date('Y') ?>"
                                    >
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

                                <?php if ($tipo !== ''): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Tipo: <strong><?= e(nomeTipoAvaliacao($tipo)) ?></strong>
                                    </span>
                                <?php endif; ?>

                                <?php if ($anoLetivo !== ''): ?>
                                    <span class="badge rounded-pill text-bg-light border fw-normal">
                                        Ano: <strong><?= e($anoLetivo) ?></strong>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <a
                                href="<?= BASE_URL ?>/avaliacoes/index.php"
                                class="btn btn-link btn-sm text-decoration-none text-danger p-0"
                            >
                                <i class="bi bi-x-circle me-1"></i>Limpar tudo
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- LISTA DE AVALIAÇÕES -->
        <div class="dashboard-panel">
            <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                <div>
                    <h2 class="h5 mb-0">Avaliações cadastradas</h2>
                    <small class="text-muted">
                        <?= $temFiltroAtivo ? 'Resultado dos filtros aplicados' : 'Provas, trabalhos e lançamentos' ?>
                    </small>
                </div>

                <span class="badge text-bg-secondary">
                    <?= count($avaliacoes) ?> <?= count($avaliacoes) === 1 ? 'registro' : 'registros' ?>
                </span>
            </div>

            <?php if (empty($avaliacoes)): ?>

                <div class="empty-state text-center py-5 px-3">
                    <i class="bi bi-journal-text fs-1 text-secondary"></i>
                    <h6 class="mt-3">Nenhuma avaliação encontrada</h6>
                    <p class="text-muted mb-3">
                        Cadastre uma avaliação ou altere os filtros da pesquisa.
                    </p>
                    <a
                        href="<?= BASE_URL ?>/avaliacoes/cadastrar.php"
                        class="btn btn-primary btn-sm"
                    >
                        <i class="bi bi-plus-lg me-1"></i>
                        Nova avaliação
                    </a>
                </div>

            <?php else: ?>

                <!-- ABAIXO DE 984PX: Cartões empilhados -->
                <div class="avaliacoes-cards-984">
                    <?php foreach ($avaliacoes as $avaliacao): ?>
                        <?php
                        $lancadas = (int) $avaliacao['notas_lancadas'];
                        $total = (int) $avaliacao['total_alunos'];

                        $statusCor = 'warning';
                        $statusTexto = "Pendentes ($lancadas/$total)";

                        if ($total > 0 && $lancadas >= $total) {
                            $statusCor = 'success';
                            $statusTexto = "Concluído ($lancadas/$total)";
                        } elseif ($lancadas === 0) {
                            $statusCor = 'danger';
                            $statusTexto = "Sem notas (0/$total)";
                        }

                        $dataFormatada = !empty($avaliacao['data_avaliacao'])
                            ? date('d/m/Y', strtotime($avaliacao['data_avaliacao']))
                            : 'Data não definida';
                        ?>
                        <div class="p-3 border-bottom">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <div class="d-flex align-items-center gap-2 overflow-hidden">
                                    <div
                                        class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center flex-shrink-0"
                                        style="width: 38px; height: 38px;"
                                    >
                                        <i class="bi bi-journal-check"></i>
                                    </div>
                                    <div class="overflow-hidden">
                                        <div class="fw-semibold text-dark text-truncate">
                                            <?= e($avaliacao['titulo']) ?>
                                        </div>
                                        <small class="text-muted d-block text-truncate">
                                            <?= e($avaliacao['turma_nome']) ?> (<?= e($avaliacao['ano_letivo']) ?>) — <?= e($avaliacao['disciplina_nome']) ?>
                                        </small>
                                    </div>
                                </div>

                                <span class="badge text-bg-<?= $statusCor ?> flex-shrink-0">
                                    <?= e($statusTexto) ?>
                                </span>
                            </div>

                            <div class="d-flex flex-wrap gap-2 text-muted small mb-3">
                                <span class="badge bg-light text-dark border font-monospace fw-normal">
                                    <i class="bi bi-calendar3 me-1 text-secondary"></i>
                                    <?= e($dataFormatada) ?>
                                </span>

                                <span class="badge bg-light text-dark border fw-normal">
                                    <i class="bi bi-tag me-1 text-secondary"></i>
                                    <?= e(nomeTipoAvaliacao($avaliacao['tipo'])) ?>
                                </span>

                                <span class="badge bg-light text-dark border font-monospace fw-normal">
                                    <i class="bi bi-award me-1 text-secondary"></i>
                                    <?= number_format((float) $avaliacao['valor_maximo'], 1, ',', '.') ?> pts
                                </span>
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <a
                                    href="<?= BASE_URL ?>/avaliacoes/notas.php?id=<?= (int) $avaliacao['id'] ?>"
                                    class="btn btn-sm btn-success flex-grow-1"
                                >
                                    <i class="bi bi-list-check me-1"></i> Notas
                                </a>

                                <a
                                    href="<?= BASE_URL ?>/avaliacoes/editar.php?id=<?= (int) $avaliacao['id'] ?>"
                                    class="btn btn-sm btn-outline-primary"
                                    title="Editar Avaliação"
                                >
                                    <i class="bi bi-pencil-square"></i>
                                </a>

                                <a
                                    href="<?= BASE_URL ?>/avaliacoes/excluir.php?id=<?= (int) $avaliacao['id'] ?>"
                                    class="btn btn-sm btn-outline-danger"
                                    title="Excluir Avaliação"
                                >
                                    <i class="bi bi-trash"></i>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- A PARTIR DE 984PX: Tabela completa -->
                <div class="table-responsive avaliacoes-tabela-984">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Data</th>
                                <th>Turma / Disciplina</th>
                                <th>Avaliação</th>
                                <th>Valor Máximo</th>
                                <th>Status / Lançamentos</th>
                                <th class="text-end">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($avaliacoes as $avaliacao): ?>
                                <?php
                                $lancadas = (int) $avaliacao['notas_lancadas'];
                                $total = (int) $avaliacao['total_alunos'];

                                $statusCor = 'warning';
                                $statusTexto = "Pendentes ($lancadas/$total)";

                                if ($total > 0 && $lancadas >= $total) {
                                    $statusCor = 'success';
                                    $statusTexto = "Concluído ($lancadas/$total)";
                                } elseif ($lancadas === 0) {
                                    $statusCor = 'danger';
                                    $statusTexto = "Sem notas (0/$total)";
                                }
                                ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <?= !empty($avaliacao['data_avaliacao']) ? date('d/m/Y', strtotime($avaliacao['data_avaliacao'])) : 'Não definida' ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark">
                                            <?= e($avaliacao['turma_nome']) ?>
                                            <small class="text-secondary">(<?= e($avaliacao['ano_letivo']) ?>)</small>
                                        </div>
                                        <small class="text-secondary"><?= e($avaliacao['disciplina_nome']) ?></small>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= e($avaliacao['titulo']) ?></div>
                                        <small class="text-secondary"><?= e(nomeTipoAvaliacao($avaliacao['tipo'])) ?></small>
                                    </td>
                                    <td>
                                        <strong><?= number_format((float) $avaliacao['valor_maximo'], 1, ',', '.') ?> pts</strong>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-<?= $statusCor ?>">
                                            <?= e($statusTexto) ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a
                                                href="<?= BASE_URL ?>/avaliacoes/notas.php?id=<?= (int) $avaliacao['id'] ?>"
                                                class="btn btn-sm btn-success"
                                                title="Lançar Notas"
                                            >
                                                <i class="bi bi-list-check me-1"></i> Notas
                                            </a>

                                            <a
                                                href="<?= BASE_URL ?>/avaliacoes/editar.php?id=<?= (int) $avaliacao['id'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Editar Avaliação"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                            </a>

                                            <a
                                                href="<?= BASE_URL ?>/avaliacoes/excluir.php?id=<?= (int) $avaliacao['id'] ?>"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Excluir Avaliação"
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

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>