<?php
session_start();

// Protege a página: se não estiver logado, vai para o login.php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

$currentPage = "inicio";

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
    <div class="container-fluid">

        <!-- Cabeçalho -->
        <div class="dashboard-header mb-4 d-flex justify-content-between align-items-center">
            <div>
                <h1 class="fw-bold mb-1">Dashboard</h1>
                <p class="text-muted mb-0">Visão geral do sistema escolar.</p>
            </div>
            <div>
                <span class="text-muted">
                    <i class="bi bi-calendar3 me-1"></i>
                    <?= date('d/m/Y') ?>
                </span>
            </div>
        </div>

        <?php if ($erroBanco): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle me-1"></i> <?= $erroBanco ?>
            </div>
        <?php endif; ?>

        <!-- Cards de informações -->
        <div class="row g-4 mb-4">
            <div class="col-md-6 col-xl-3">
                <div class="dashboard-card">
                    <div class="dashboard-card-icon bg-primary text-white p-3 rounded">
                        <i class="bi bi-people-fill fs-4"></i>
                    </div>
                    <div class="ms-3">
                        <span class="dashboard-card-title d-block text-secondary">Alunos</span>
                        <h3 class="dashboard-card-value mb-0"><?= (int) $totalAlunos ?></h3>
                        <small class="text-muted">Ativos no sistema</small>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="dashboard-card">
                    <div class="dashboard-card-icon bg-success text-white p-3 rounded">
                        <i class="bi bi-person-badge fs-4"></i>
                    </div>
                    <div class="ms-3">
                        <span class="dashboard-card-title d-block text-secondary">Professores</span>
                        <h3 class="dashboard-card-value mb-0"><?= (int) $totalProfessores ?></h3>
                        <small class="text-muted">Ativos no sistema</small>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="dashboard-card">
                    <div class="dashboard-card-icon bg-warning text-dark p-3 rounded">
                        <i class="bi bi-building fs-4"></i>
                    </div>
                    <div class="ms-3">
                        <span class="dashboard-card-title d-block text-secondary">Turmas</span>
                        <h3 class="dashboard-card-value mb-0"><?= (int) $totalTurmas ?></h3>
                        <small class="text-muted">Em andamento</small>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="dashboard-card">
                    <div class="dashboard-card-icon bg-danger text-white p-3 rounded">
                        <i class="bi bi-book fs-4"></i>
                    </div>
                    <div class="ms-3">
                        <span class="dashboard-card-title d-block text-secondary">Disciplinas</span>
                        <h3 class="dashboard-card-value mb-0"><?= (int) $totalDisciplinas ?></h3>
                        <small class="text-muted">Cadastradas</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Seção do Gráfico e Ações Rápidas Lado a Lado -->
        <div class="row g-4 mb-4">
            <!-- Gráfico de Coluna de Frequência -->
            <div class="col-lg-8">
                <div class="dashboard-panel h-100">
                    <div class="dashboard-panel-header d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-1">Frequência dos alunos</h5>
                            <small class="text-muted">Visão geral consolidada das chamadas</small>
                        </div>
                        <a href="<?= BASE_URL ?>/presencas/index.php" class="btn btn-sm btn-outline-primary">
                            Ver relatório
                        </a>
                    </div>

                    <div class="p-4">
                        <div style="position: relative; height: 280px; width: 100%;">
                            <canvas id="graficoFrequenciaColuna"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ações Rápidas -->
            <div class="col-lg-4">
                <div class="dashboard-panel h-100">
                    <div class="dashboard-panel-header">
                        <h5 class="mb-1">Ações rápidas</h5>
                        <small class="text-muted">Atalhos para o seu trabalho</small>
                    </div>
                    <div class="list-group list-group-flush">
                        <a href="<?= BASE_URL ?>/alunos/cadastrar.php"
                            class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-3">
                            <div><i class="bi bi-person-plus text-primary me-2"></i> Cadastrar aluno</div>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                        <a href="<?= BASE_URL ?>/professores/cadastrar.php"
                            class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-3">
                            <div><i class="bi bi-person-badge text-success me-2"></i> Cadastrar professor</div>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                        <a href="<?= BASE_URL ?>/turmas/cadastrar.php"
                            class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-3">
                            <div><i class="bi bi-building-add text-warning me-2"></i> Criar turma</div>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                        <a href="<?= BASE_URL ?>/chamadas/cadastrar.php"
                            class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-3">
                            <div><i class="bi bi-calendar-check text-info me-2"></i> Fazer chamada</div>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                        <a href="<?= BASE_URL ?>/avaliacoes/index.php"
                            class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-3">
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
                    <div class="dashboard-panel-header d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-1">Chamadas recentes</h5>
                            <small class="text-muted">Últimos diários preenchidos</small>
                        </div>
                        <a href="<?= BASE_URL ?>/chamadas/index.php" class="btn btn-sm btn-outline-primary">
                            Ver todas
                        </a>
                    </div>

                    <div class="table-responsive">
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
                                <?php if (empty($chamadasRecentes)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-5">
                                            <i class="bi bi-calendar-x fs-3 text-muted"></i>
                                            <p class="text-muted mt-2 mb-0">Nenhuma chamada registrada no sistema ainda.</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($chamadasRecentes as $chamada): ?>
                                        <tr>
                                            <td class="fw-semibold text-primary">
                                                <?= date('d/m/Y', strtotime($chamada['data_aula'])) ?>
                                            </td>
                                            <td><?= e($chamada['turma_nome']) ?></td>
                                            <td><?= e($chamada['disciplina_nome']) ?></td>
                                            <td class="text-secondary">
                                                <?= $chamada['professor_nome'] ? e($chamada['professor_nome']) : 'Não atribuído' ?>
                                            </td>
                                            <td class="text-center text-success fw-bold">
                                                <?= (int) $chamada['total_presentes'] ?>
                                            </td>
                                            <td class="text-center <?= (int) $chamada['total_faltas'] > 0 ? 'text-danger fw-bold' : 'text-secondary' ?>">
                                                <?= (int) $chamada['total_faltas'] ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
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
                    'rgba(25, 135, 84, 0.75)',   // Success (Verde)
                    'rgba(220, 53, 69, 0.75)',    // Danger (Vermelho)
                    'rgba(255, 193, 7, 0.75)',    // Warning (Amarelo)
                    'rgba(13, 110, 253, 0.75)'    // Primary (Azul)
                ],
                borderColor: [
                    'rgb(25, 135, 84)',
                    'rgb(220, 53, 69)',
                    'rgb(255, 193, 7)',
                    'rgb(13, 110, 253)'
                ],
                borderWidth: 1,
                borderRadius: 4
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