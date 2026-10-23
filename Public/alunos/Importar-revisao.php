<?php

session_start();

// Protege a página exigindo login
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/config.php';

$currentPage = 'alunos';

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';

// Dados temporários para testar a interface.
// Posteriormente serão substituídos pelos dados extraídos do PDF.
$alunosEncontrados = [
    [
        'nome' => 'João da Silva',
        'data_nascimento' => '15/05/2008',
        'cpf' => '000.000.000-00',
        'turma' => '1º Ano A'
    ],
    [
        'nome' => 'Maria Oliveira',
        'data_nascimento' => '22/08/2008',
        'cpf' => '111.111.111-11',
        'turma' => '1º Ano A'
    ],
    [
        'nome' => 'Pedro Santos',
        'data_nascimento' => '03/02/2009',
        'cpf' => '222.222.222-22',
        'turma' => '1º Ano B'
    ]
];

?>

<main class="content">

    <div class="container-fluid">

        <!-- CABEÇALHO -->
        <div class="page-header mb-4 d-flex justify-content-between align-items-center">
            <div>
                <h1 class="fw-bold mb-1">Revisar alunos</h1>
                <p class="text-muted mb-0">Confira os dados identificados no arquivo antes de continuar.</p>
            </div>
            <a href="<?= BASE_URL ?>/alunos/importar.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-2"></i> Voltar
            </a>
        </div>

        <!-- ETAPAS -->
        <div class="import-steps mb-4 d-flex justify-content-between text-center text-md-start">
            <div class="import-step completed">
                <div class="import-step-number bg-success text-white border-success">
                    <i class="bi bi-check fs-4"></i>
                </div>
                <div>
                    <strong class="d-block">Enviar PDF</strong>
                    <small class="text-muted">Arquivo enviado</small>
                </div>
            </div>

            <div class="import-step active">
                <div class="import-step-number">2</div>
                <div>
                    <strong class="d-block">Revisar</strong>
                    <small class="text-muted">Conferir alunos encontrados</small>
                </div>
            </div>

            <div class="import-step opacity-50">
                <div class="import-step-number">3</div>
                <div>
                    <strong class="d-block">Confirmar</strong>
                    <small class="text-muted">Finalizar importação</small>
                </div>
            </div>
        </div>

        <!-- RESUMO -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="dashboard-card border-0 shadow-sm">
                    <div class="dashboard-card-icon bg-primary text-white p-3 rounded">
                        <i class="bi bi-people fs-4"></i>
                    </div>
                    <div class="ms-3">
                        <span class="d-block text-secondary small">Alunos encontrados</span>
                        <h4 class="mb-0 fw-bold"><?= count($alunosEncontrados) ?></h4>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="dashboard-card border-0 shadow-sm">
                    <div class="dashboard-card-icon bg-success text-white p-3 rounded">
                        <i class="bi bi-check-circle fs-4"></i>
                    </div>
                    <div class="ms-3">
                        <span class="d-block text-secondary small">Prontos para importar</span>
                        <h4 class="mb-0 fw-bold"><?= count($alunosEncontrados) ?></h4>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="dashboard-card border-0 shadow-sm">
                    <div class="dashboard-card-icon bg-warning text-dark p-3 rounded">
                        <i class="bi bi-exclamation-triangle fs-4"></i>
                    </div>
                    <div class="ms-3">
                        <span class="d-block text-secondary small">Possíveis duplicados</span>
                        <h4 class="mb-0 fw-bold">0</h4>
                    </div>
                </div>
            </div>
        </div>

        <!-- LISTA -->
        <div class="dashboard-panel border-0 shadow-sm">
            <div class="dashboard-panel-header bg-light border-bottom d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-1">Alunos identificados</h5>
                    <small class="text-muted">Revise os dados antes de continuar.</small>
                </div>
                <span class="badge text-bg-primary fs-6">
                    <?= count($alunosEncontrados) ?> encontrados
                </span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 50px;" class="text-center">
                                <input type="checkbox" class="form-check-input shadow-none" id="selecionarTodos" checked>
                            </th>
                            <th>Nome</th>
                            <th>Data de nascimento</th>
                            <th>CPF</th>
                            <th>Turma</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($alunosEncontrados as $index =>$aluno): ?>
                            <tr>
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input shadow-none aluno-checkbox" name="alunos[]" value="<?= $index ?>" checked>
                                </td>
                                <td>
                                    <strong class="text-dark"><?= e($aluno['nome']) ?></strong>
                                </td>
                                <td><?= e($aluno['data_nascimento']) ?></td>
                                <td><?= e($aluno['cpf']) ?></td>
                                <td>
                                    <span class="badge text-bg-light border text-dark">
                                        <?= e($aluno['turma']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge text-bg-success">
                                        <i class="bi bi-check-circle me-1"></i> Pronto
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- RODAPÉ -->
            <div class="p-3 bg-light border-top d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <strong id="contadorSelecionados" class="fs-5 text-primary"><?= count($alunosEncontrados) ?></strong>
                    <span class="text-muted">aluno(s) selecionado(s)</span>
                </div>

                <div class="d-flex gap-2">
                    <a href="<?= BASE_URL ?>/alunos/importar.php" class="btn btn-outline-secondary px-4">
                        Cancelar
                    </a>
                    <a href="<?= BASE_URL ?>/alunos/importar-confirmar.php" id="btnContinuar" class="btn btn-primary px-4">
                        Continuar <i class="bi bi-arrow-right ms-2"></i>
                    </a>
                </div>
            </div>
        </div>

    </div>

</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const checkTodos = document.getElementById('selecionarTodos');
    const checkboxes = document.querySelectorAll('.aluno-checkbox');
    const contador = document.getElementById('contadorSelecionados');
    const btnContinuar = document.getElementById('btnContinuar');

    // Função para atualizar o contador e o botão
    function atualizarInterface() {
        const selecionados = document.querySelectorAll('.aluno-checkbox:checked').length;
        contador.textContent = selecionados;
        
        if (selecionados === 0) {
            btnContinuar.classList.add('disabled');
            btnContinuar.style.pointerEvents = 'none'; // Impede o clique
        } else {
            btnContinuar.classList.remove('disabled');
            btnContinuar.style.pointerEvents = 'auto'; // Restaura o clique
        }
    }

    // Evento no "Selecionar Todos"
    checkTodos.addEventListener('change', function() {
        checkboxes.forEach(cb => cb.checked = checkTodos.checked);
        atualizarInterface();
    });

    // Evento em cada checkbox individual
    checkboxes.forEach(cb => {
        cb.addEventListener('change', function() {
            // Se desmarcar um, desmarca o "Selecionar Todos"
            if (!this.checked) {
                checkTodos.checked = false;
            }
            
            // Se todos estiverem marcados, marca o "Selecionar Todos"
            if (document.querySelectorAll('.aluno-checkbox:checked').length === checkboxes.length) {
                checkTodos.checked = true;
            }
            
            atualizarInterface();
        });
    });
});
</script>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>