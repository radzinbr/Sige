<?php
session_start();

// Protege a página: se não estiver logado, vai para o login.php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

$currentPage = "inicio";
$isAdmin = (($_SESSION['usuario_perfil'] ?? '') === 'admin');

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

$totalAlunos = 0;
$totalProfessores = 0;
$totalTurmas = 0;
$totalDisciplinas = 0;
$chamadasRecentes = [];
$erroBanco = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Total de alunos ativos
    $totalAlunos = $pdo->query("
        SELECT COUNT(*) FROM alunos 
        WHERE status = 'ativo' AND excluido_em IS NULL
    ")->fetchColumn();

    // Total de professores ativos
    $totalProfessores = $pdo->query("
        SELECT COUNT(*) FROM professores 
        WHERE status = 'ativo' AND excluido_em IS NULL
    ")->fetchColumn();

    // Total de turmas ativas
    $totalTurmas = $pdo->query("
        SELECT COUNT(*) FROM turmas 
        WHERE status = 'ativa' AND excluido_em IS NULL
    ")->fetchColumn();

    // Total de disciplinas ativas
    $totalDisciplinas = $pdo->query("
        SELECT COUNT(*) FROM disciplinas 
        WHERE status = 'ativa' AND excluido_em IS NULL
    ")->fetchColumn();

    // Busca as 5 chamadas mais recentes dinamicamente
    $chamadasRecentes = $pdo->query("
        SELECT 
            c.id, c.data_aula, 
            t.nome AS turma_nome, 
            d.nome AS disciplina_nome,
            p.nome_completo AS professor_nome,
            (SELECT COUNT(*) FROM presencas pr WHERE pr.chamada_id = c.id AND pr.status = 'presente') AS total_presentes,
            (SELECT COUNT(*) FROM presencas pr WHERE pr.chamada_id = c.id AND pr.status = 'falta') AS total_faltas
        FROM chamadas c
        INNER JOIN disciplinas_turmas dt ON dt.id = c.disciplina_turma_id
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        LEFT JOIN professores p ON p.id = dt.professor_id
        ORDER BY c.data_aula DESC, c.id DESC
        LIMIT 5
    ")->fetchAll();

} catch (Throwable $e) {
    $erroBanco = "Não foi possível carregar os dados do painel no momento.";
}

// Buscar dados reais de frequência do banco para o gráfico
$dadosFrequencia = [
    'presente' => 0,
    'falta' => 0,
    'atraso' => 0,
    'justificada' => 0
];

try {
    if (isset($pdo) && $pdo !== null) {
        $stmtFreq = $pdo->query("
            SELECT status, COUNT(*) as total 
            FROM presencas 
            GROUP BY status
        ");
        while ($row = $stmtFreq->fetch()) {
            if (isset($dadosFrequencia[$row['status']])) {
                $dadosFrequencia[$row['status']] = (int) $row['total'];
            }
        }
    }
} catch (Throwable $e) {
    // Mantém os valores zerados caso ocorra algum erro na tabela
}

include __DIR__ . '/../views/layouts/header.php';
include __DIR__ . '/../views/layouts/sidebar.php';
?>

<main class="content">
    <div class="container-fluid px-0">

        <!-- Cabeçalho -->
        <div class="dashboard-header mb-3 mb-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h1 class="h3 fw-bold mb-1">Dashboard</h1>
                <p class="text-muted small mb-0">Visão geral do sistema escolar.</p>
            </div>
            <div>
                <span class="badge bg-white text-secondary border fw-normal px-3 py-2">
                    <i class="bi bi-calendar3 me-1"></i>
                    <?= date('d/m/Y') ?>
                </span>
            </div>
        </div>

        <?php if ($erroBanco): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle me-1"></i> <?= e($erroBanco) ?>
            </div>
        <?php endif; ?>

        <!-- Cards de informações (2x2 no celular, 4 colunas no desktop) -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-6 col-xl-3">
                <div class="dashboard-card h-100 flex-column flex-sm-row align-items-start align-items-sm-center">
                    <div class="dashboard-card-icon bg-primary text-white rounded-3 mb-2 mb-sm-0">
                        <i class="bi bi-people-fill fs-5"></i>
                    </div>
                    <div class="ms-sm-3">
                        <span class="dashboard-card-title d-block text-secondary small">Alunos</span>
                        <h3 class="dashboard-card-value mb-0"><?= (int) $totalAlunos ?></h3>
                        <small class="text-muted d-none d-sm-inline">Ativos no sistema</small>
                    </div>
                </div>
            </div>

            <div class="col-6 col-xl-3">
                <div class="dashboard-card h-100 flex-column flex-sm-row align-items-start align-items-sm-center">
                    <div class="dashboard-card-icon bg-success text-white rounded-3 mb-2 mb-sm-0">
                        <i class="bi bi-person-badge fs-5"></i>
                    </div>
                    <div class="ms-sm-3">
                        <span class="dashboard-card-title d-block text-secondary small">Professores</span>
                        <h3 class="dashboard-card-value mb-0"><?= (int) $totalProfessores ?></h3>
                        <small class="text-muted d-none d-sm-inline">Ativos no sistema</small>
                    </div>
                </div>
            </div>

            <div class="col-6 col-xl-3">
                <div class="dashboard-card h-100 flex-column flex-sm-row align-items-start align-items-sm-center">
                    <div class="dashboard-card-icon bg-warning text-dark rounded-3 mb-2 mb-sm-0">
                        <i class="bi bi-building fs-5"></i>
                    </div>
                    <div class="ms-sm-3">
                        <span class="dashboard-card-title d-block text-secondary small">Turmas</span>
                        <h3 class="dashboard-card-value mb-0"><?= (int) $totalTurmas ?></h3>
                        <small class="text-muted d-none d-sm-inline">Em andamento</small>
                    </div>
                </div>
            </div>

            <div class="col-6 col-xl-3">
                <div class="dashboard-card h-100 flex-column flex-sm-row align-items-start align-items-sm-center">
                    <div class="dashboard-card-icon bg-danger text-white rounded-3 mb-2 mb-sm-0">
                        <i class="bi bi-book fs-5"></i>
                    </div>
                    <div class="ms-sm-3">
                        <span class="dashboard-card-title d-block text-secondary small">Disciplinas</span>
                        <h3 class="dashboard-card-value mb-0"><?= (int) $totalDisciplinas ?></h3>
                        <small class="text-muted d-none d-sm-inline">Cadastradas</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Seção do Gráfico e Ações Rápidas -->
        <div class="row g-3 g-md-4 mb-4">
            <!-- Gráfico de Coluna de Frequência -->
            <div class="col-lg-8">
                <div class="dashboard-panel h-100">
                    <div class="dashboard-panel-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <h5 class="mb-0">Frequência dos alunos</h5>
                            <small class="text-muted">Visão geral consolidada das chamadas</small>
                        </div>
                        <a href="<?= BASE_URL ?>/presencas/index.php" class="btn btn-sm btn-outline-primary">
                            Ver relatório
                        </a>
                    </div>

                    <div class="p-3 p-md-4">
                        <div class="chart-wrapper">
                            <canvas id="graficoFrequenciaColuna"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ações Rápidas -->
            <div class="col-lg-4">
                <div class="dashboard-panel h-100">
                    <div class="dashboard-panel-header">
                        <h5 class="mb-0">Ações rápidas</h5>
                        <small class="text-muted">Atalhos para o seu trabalho</small>
                    </div>
                    <div class="list-group list-group-flush">
                        <?php if ($isAdmin): ?>
                            <a href="<?= BASE_URL ?>/alunos/cadastrar.php"
                                class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3 px-3">
                                <div><i class="bi bi-person-plus text-primary me-2"></i> Cadastrar aluno</div>
                                <i class="bi bi-chevron-right small text-muted"></i>
                            </a>
                            <a href="<?= BASE_URL ?>/professores/cadastrar.php"
                                class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3 px-3">
                                <div><i class="bi bi-person-badge text-success me-2"></i> Cadastrar professor</div>
                                <i class="bi bi-chevron-right small text-muted"></i>
                            </a>
                            <a href="<?= BASE_URL ?>/turmas/cadastrar.php"
                                class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3 px-3">
                                <div><i class="bi bi-building-add text-warning me-2"></i> Criar turma</div>
                                <i class="bi bi-chevron-right small text-muted"></i>
                            </a>
                        <?php endif; ?>

                        <a href="<?= BASE_URL ?>/chamadas/cadastrar.php"
                            class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3 px-3">
                            <div><i class="bi bi-calendar-check text-info me-2"></i> Fazer chamada</div>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                        <a href="<?= BASE_URL ?>/avaliacoes/index.php"
                            class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3 px-3">
                            <div><i class="bi bi-journal-check text-danger me-2"></i> Lançar notas</div>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Chamadas Recentes -->
        <div class="row">
            <div class="col-12">
                <div class="dashboard-panel">
                    <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center gap-2">
                        <div>
                            <h5 class="mb-0">Chamadas recentes</h5>
                            <small class="text-muted">Últimos diários preenchidos</small>
                        </div>
                        <a href="<?= BASE_URL ?>/chamadas/index.php" class="btn btn-sm btn-outline-primary flex-shrink-0">
                            Ver todas
                        </a>
                    </div>

                    <?php if (empty($chamadasRecentes)): ?>

                        <div class="text-center py-5 px-3">
                            <i class="bi bi-calendar-x fs-1 text-secondary"></i>
                            <h6 class="mt-3 mb-1">Nenhuma chamada registrada</h6>
                            <p class="text-muted small mb-3">
                                Ainda não existem diários preenchidos no sistema.
                            </p>
                            <a href="<?= BASE_URL ?>/chamadas/cadastrar.php" class="btn btn-primary btn-sm">
                                <i class="bi bi-calendar-check me-1"></i> Fazer primeira chamada
                            </a>
                        </div>

                    <?php else: ?>

                        <!-- VISUALIZAÇÃO MOBILE: Cartões empilhados (< 768px) -->
                        <div class="d-md-none">
                            <?php foreach ($chamadasRecentes as $chamada): ?>
                                <?php
                                $presentes = (int) $chamada['total_presentes'];
                                $faltas = (int) $chamada['total_faltas'];
                                ?>
                                <div class="p-3 border-bottom">
                                    <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                        <div class="overflow-hidden">
                                            <div class="fw-semibold text-dark text-truncate">
                                                <?= e($chamada['disciplina_nome']) ?>
                                            </div>
                                            <small class="text-muted d-block text-truncate">
                                                <i class="bi bi-building me-1"></i><?= e($chamada['turma_nome']) ?>
                                            </small>
                                        </div>

                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle flex-shrink-0">
                                            <i class="bi bi-calendar3 me-1"></i><?= date('d/m/Y', strtotime($chamada['data_aula'])) ?>
                                        </span>
                                    </div>

                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-1">
                                        <small class="text-secondary text-truncate">
                                            <i class="bi bi-person me-1"></i>
                                            <?= $chamada['professor_nome'] ? e($chamada['professor_nome']) : 'Não atribuído' ?>
                                        </small>

                                        <div class="d-inline-flex gap-2 flex-shrink-0">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                <i class="bi bi-check-circle me-1"></i><?= $presentes ?> <?= $presentes === 1 ? 'presente' : 'presentes' ?>
                                            </span>

                                            <span class="badge <?= $faltas > 0 ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-light text-secondary border' ?>">
                                                <i class="bi bi-x-circle me-1"></i><?= $faltas ?> <?= $faltas === 1 ? 'falta' : 'faltas' ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- VISUALIZAÇÃO TABLET E DESKTOP: Tabela completa (>= 768px) -->
                        <div class="table-responsive d-none d-md-block">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Data</th>
                                        <th>Turma</th>
                                        <th>Disciplina</th>
                                        <th>Professor</th>
                                        <th class="text-center">Presenças</th>
                                        <th class="text-center">Faltas</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($chamadasRecentes as $chamada): ?>
                                        <?php
                                        $presentes = (int) $chamada['total_presentes'];
                                        $faltas = (int) $chamada['total_faltas'];
                                        ?>
                                        <tr>
                                            <td class="fw-semibold text-primary">
                                                <?= date('d/m/Y', strtotime($chamada['data_aula'])) ?>
                                            </td>
                                            <td class="fw-medium"><?= e($chamada['turma_nome']) ?></td>
                                            <td><?= e($chamada['disciplina_nome']) ?></td>
                                            <td class="text-secondary">
                                                <?= $chamada['professor_nome'] ? e($chamada['professor_nome']) : '<span class="text-muted fst-italic">Não atribuído</span>' ?>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                                    <?= $presentes ?>
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge <?= $faltas > 0 ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-light text-secondary border' ?> px-2 py-1">
                                                    <?= $faltas ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
</main>

<!-- Importação do Chart.js via CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const ctx = document.getElementById('graficoFrequenciaColuna');
    if (!ctx) return;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: ['Presentes', 'Faltas', 'Atrasos', 'Justificadas'],
            datasets: [{
                label: 'Ocorrências',
                data: [
                    <?= $dadosFrequencia['presente'] ?>,
                    <?= $dadosFrequencia['falta'] ?>,
                    <?= $dadosFrequencia['atraso'] ?>,
                    <?= $dadosFrequencia['justificada'] ?>
                ],
                backgroundColor: [
                    'rgba(25, 135, 84, 0.75)',
                    'rgba(220, 53, 69, 0.75)',
                    'rgba(255, 193, 7, 0.75)',
                    'rgba(13, 110, 253, 0.75)'
                ],
                borderColor: [
                    'rgb(25, 135, 84)',
                    'rgb(220, 53, 69)',
                    'rgb(255, 193, 7)',
                    'rgb(13, 110, 253)'
                ],
                borderWidth: 1,
                borderRadius: 6,
                maxBarThickness: 56
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0
                    },
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    }
                },
                x: {
                    grid: {
                        display: false
                    },
                    ticks: {
                        font: {
                            size: 12
                        }
                    }
                } 
            },
            plugins: {
                legend: {
                    display: false
                }
            }
        }
    });
});
</script>

<?php include __DIR__ . '/../views/layouts/footer.php'; ?>