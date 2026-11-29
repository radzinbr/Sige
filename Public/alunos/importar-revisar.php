<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'alunos';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Lê os registros extraídos da planilha Excel salvos na sessão pelo importar.php
$importacao = $_SESSION['importacao_alunos'] ?? null;

if (!$importacao || empty($importacao['registros']) || !is_array($importacao['registros'])) {
    header('Location: ' . BASE_URL . '/alunos/importar.php?erro=sem_arquivo');
    exit;
}

$arquivoNome = $importacao['arquivo_nome'] ?? 'Planilha enviada';
$alunosEncontrados = $importacao['registros'];

// Carrega as turmas ativas do banco para permitir matricular o lote opcionalmente
$turmas = [];
try {
    $database = new Database();
    $pdo = $database->connect();

    $stmtTurmas = $pdo->query("
        SELECT id, nome, ano_letivo
        FROM turmas
        WHERE status = 'ativa' AND excluido_em IS NULL
        ORDER BY ano_letivo DESC, nome ASC
    ");
    $turmas = $stmtTurmas->fetchAll();
} catch (Throwable $ex) {
    $turmas = [];
}

$totalEncontrados = count($alunosEncontrados);
$totalComAlerta = count(array_filter(
    $alunosEncontrados,
    fn($a) => !empty($a['duplicado']) || !empty($a['motivo_invalido'])
));
$totalProntos = $totalEncontrados - $totalComAlerta;

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Revisar alunos</h1>
                <p class="text-muted small mb-0">
                    Confira os registros lidos da planilha antes de confirmar a importação.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/alunos/importar.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>
                Voltar
            </a>
        </div>

        <!-- ETAPAS DA IMPORTAÇÃO -->
        <div class="import-steps flex-column flex-md-row align-items-stretch align-items-md-center justify-content-between gap-3 mb-3 mb-md-4">
            <div class="import-step completed">
                <div class="import-step-number flex-shrink-0">
                    <i class="bi bi-check-lg"></i>
                </div>
                <div class="overflow-hidden">
                    <strong>Enviar planilha</strong>
                    <small class="text-muted text-truncate"><?= e($arquivoNome) ?></small>
                </div>
            </div>

            <div class="import-step active">
                <div class="import-step-number flex-shrink-0">2</div>
                <div>
                    <strong>Revisar dados</strong>
                    <small class="text-muted">Conferir alunos encontrados</small>
                </div>
            </div>

            <div class="import-step opacity-50">
                <div class="import-step-number flex-shrink-0">3</div>
                <div>
                    <strong>Confirmar</strong>
                    <small class="text-muted">Gravar alunos no sistema</small>
                </div>
            </div>
        </div>

        <!-- RESUMO DA LEITURA -->
        <div class="row g-3 mb-3 mb-md-4">
            <div class="col-6 col-md-4">
                <div class="dashboard-card h-100 flex-column flex-sm-row align-items-start align-items-sm-center">
                    <div class="dashboard-card-icon bg-primary text-white rounded-3 mb-2 mb-sm-0">
                        <i class="bi bi-people fs-5"></i>
                    </div>
                    <div class="ms-sm-3">
                        <span class="dashboard-card-title d-block text-secondary small">Encontrados</span>
                        <h3 class="dashboard-card-value mb-0"><?= $totalEncontrados ?></h3>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="dashboard-card h-100 flex-column flex-sm-row align-items-start align-items-sm-center">
                    <div class="dashboard-card-icon bg-success text-white rounded-3 mb-2 mb-sm-0">
                        <i class="bi bi-check-circle fs-5"></i>
                    </div>
                    <div class="ms-sm-3">
                        <span class="dashboard-card-title d-block text-secondary small">Prontos</span>
                        <h3 class="dashboard-card-value mb-0"><?= $totalProntos ?></h3>
                    </div>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="dashboard-card h-100 flex-row align-items-center">
                    <div class="dashboard-card-icon bg-warning text-dark rounded-3">
                        <i class="bi bi-exclamation-triangle fs-5"></i>
                    </div>
                    <div class="ms-3">
                        <span class="dashboard-card-title d-block text-secondary small">Duplicados / Inválidos</span>
                        <h3 class="dashboard-card-value mb-0"><?= $totalComAlerta ?></h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- FORMULÁRIO DE REVISÃO -->
        <form method="POST" action="<?= BASE_URL ?>/alunos/importar-confirmar.php" id="formRevisaoImportacao">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <div id="inputsSelecionadosContainer"></div>

            <!-- Turma opcional para matricular os alunos importados -->
            <div class="dashboard-panel mb-3 mb-md-4">
                <div class="p-3 p-md-4">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-md-7">
                            <label for="turma_lote" class="form-label fw-semibold mb-1">
                                <i class="bi bi-building text-primary me-1"></i>
                                Vincular alunos importados a uma turma (opcional)
                            </label>
                            <small class="text-muted d-block">
                                Se selecionada, os alunos ativos serão matriculados nesta turma no ano letivo atual.
                            </small>
                        </div>

                        <div class="col-12 col-md-5">
                            <select id="turma_lote" name="turma_id" class="form-select">
                                <option value="">Sem turma por enquanto</option>
                                <?php foreach ($turmas as $turma): ?>
                                    <option value="<?= (int) $turma['id'] ?>">
                                        <?= e($turma['nome']) ?> (<?= e($turma['ano_letivo']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- LISTA DE ALUNOS IDENTIFICADOS -->
            <div class="dashboard-panel">
                <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-0">Alunos identificados</h5>
                        <small class="text-muted">Desmarque quem você não deseja importar</small>
                    </div>
                    <span class="badge text-bg-primary flex-shrink-0">
                        <?= $totalEncontrados ?> <?= $totalEncontrados === 1 ? 'registro' : 'registros' ?>
                    </span>
                </div>

                <!-- VISUALIZAÇÃO MOBILE: Cartões empilhados (< 768px) -->
                <div class="d-md-none">
                    <div class="px-3 py-2 bg-light border-bottom d-flex align-items-center justify-content-between">
                        <div class="form-check mb-0">
                            <input
                                type="checkbox"
                                class="form-check-input check-selecionar-todos"
                                id="selecionarTodosMobile"
                                <?= $totalProntos > 0 ? 'checked' : '' ?>
                            >
                            <label class="form-check-label small fw-semibold" for="selecionarTodosMobile">
                                Selecionar válidos
                            </label>
                        </div>
                        <small class="text-muted">Toque para marcar</small>
                    </div>

                    <?php foreach ($alunosEncontrados as $index => $aluno): ?>
                        <?php
                        $bloqueado = !empty($aluno['motivo_invalido']);
                        $duplicado = !empty($aluno['duplicado']);
                        $marcadoPorPadrao = (!$bloqueado && !$duplicado);
                        $linhaPlanilha = $aluno['linha_planilha'] ?? ($index + 2);
                        $dataExibicao = $aluno['data_nascimento_exibicao']
                            ?? (!empty($aluno['data_nascimento']) ? date('d/m/Y', strtotime($aluno['data_nascimento'])) : 'Não informada');
                        ?>
                        <div class="p-3 border-bottom <?= $bloqueado ? 'bg-light opacity-75' : '' ?>">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <div class="form-check d-flex align-items-start gap-2 mb-0 overflow-hidden">
                                    <input
                                        type="checkbox"
                                        class="form-check-input aluno-checkbox mt-1 flex-shrink-0"
                                        id="alunoMobile_<?= (int) $index ?>"
                                        data-index="<?= (int) $index ?>"
                                        <?= $marcadoPorPadrao ? 'checked' : '' ?>
                                        <?= $bloqueado ? 'disabled' : '' ?>
                                    >
                                    <label class="form-check-label overflow-hidden" for="alunoMobile_<?= (int) $index ?>">
                                        <span class="fw-semibold text-dark d-block text-truncate">
                                            <?= e($aluno['nome'] ?: '(Sem nome — Linha ' . $linhaPlanilha . ')') ?>
                                        </span>
                                        <small class="font-monospace text-muted d-block">
                                            CPF: <?= e($aluno['cpf'] ?: 'Não informado') ?>
                                        </small>
                                    </label>
                                </div>

                                <?php if ($bloqueado): ?>
                                    <span class="badge text-bg-danger flex-shrink-0">
                                        <i class="bi bi-x-circle me-1"></i> <?= e($aluno['motivo_invalido']) ?>
                                    </span>
                                <?php elseif ($duplicado): ?>
                                    <span class="badge text-bg-warning flex-shrink-0">
                                        <i class="bi bi-exclamation-circle me-1"></i> CPF já existe
                                    </span>
                                <?php else: ?>
                                    <span class="badge text-bg-success flex-shrink-0">
                                        <i class="bi bi-check-circle me-1"></i> Pronto
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex flex-wrap gap-2 ps-4 small">
                                <span class="badge bg-light text-dark border fw-normal">
                                    <i class="bi bi-cake2 me-1 text-secondary"></i>
                                    <?= e($dataExibicao) ?>
                                </span>

                                <?php if (!empty($aluno['cidade'])): ?>
                                    <span class="badge bg-light text-dark border fw-normal">
                                        <i class="bi bi-geo-alt me-1 text-secondary"></i>
                                        <?= e($aluno['cidade']) ?><?= !empty($aluno['estado']) ? '/' . e($aluno['estado']) : '' ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- VISUALIZAÇÃO TABLET E DESKTOP: Tabela completa (>= 768px) -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;" class="text-center">
                                    <input
                                        type="checkbox"
                                        class="form-check-input shadow-none check-selecionar-todos"
                                        id="selecionarTodosDesktop"
                                        <?= $totalProntos > 0 ? 'checked' : '' ?>
                                        title="Selecionar válidos"
                                    >
                                </th>
                                <th>Nome completo</th>
                                <th>Nascimento</th>
                                <th>CPF</th>
                                <th>Cidade / UF</th>
                                <th>Situação</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($alunosEncontrados as $index => $aluno): ?>
                                <?php
                                $bloqueado = !empty($aluno['motivo_invalido']);
                                $duplicado = !empty($aluno['duplicado']);
                                $marcadoPorPadrao = (!$bloqueado && !$duplicado);
                                $linhaPlanilha = $aluno['linha_planilha'] ?? ($index + 2);
                                $dataExibicao = $aluno['data_nascimento_exibicao']
                                    ?? (!empty($aluno['data_nascimento']) ? date('d/m/Y', strtotime($aluno['data_nascimento'])) : 'Não informada');
                                ?>
                                <tr class="<?= $bloqueado ? 'table-secondary text-muted' : '' ?>">
                                    <td class="text-center">
                                        <input
                                            type="checkbox"
                                            class="form-check-input shadow-none aluno-checkbox"
                                            data-index="<?= (int) $index ?>"
                                            <?= $marcadoPorPadrao ? 'checked' : '' ?>
                                            <?= $bloqueado ? 'disabled' : '' ?>
                                        >
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-dark">
                                            <?= e($aluno['nome'] ?: '(Sem nome — Linha ' . $linhaPlanilha . ')') ?>
                                        </span>
                                    </td>
                                    <td class="text-secondary"><?= e($dataExibicao) ?></td>
                                    <td>
                                        <span class="font-monospace text-secondary">
                                            <?= e($aluno['cpf'] ?: 'Não informado') ?>
                                        </span>
                                    </td>
                                    <td class="text-secondary">
                                        <?php if (!empty($aluno['cidade'])): ?>
                                            <?= e($aluno['cidade']) ?><?= !empty($aluno['estado']) ? '/' . e($aluno['estado']) : '' ?>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($bloqueado): ?>
                                            <span class="badge text-bg-danger">
                                                <i class="bi bi-x-circle me-1"></i> <?= e($aluno['motivo_invalido']) ?>
                                            </span>
                                        <?php elseif ($duplicado): ?>
                                            <span class="badge text-bg-warning">
                                                <i class="bi bi-exclamation-circle me-1"></i> CPF já cadastrado
                                            </span>
                                        <?php else: ?>
                                            <span class="badge text-bg-success">
                                                <i class="bi bi-check-circle me-1"></i> Pronto
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- RODAPÉ COM CONTADOR E AÇÕES -->
                <div class="p-3 bg-light border-top d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-3">
                    <div class="text-center text-md-start">
                        <strong id="contadorSelecionados" class="fs-5 text-primary"><?= $totalProntos ?></strong>
                        <span class="text-muted small">aluno(s) selecionado(s) para importação</span>
                    </div>

                    <div class="form-actions d-flex justify-content-end gap-2">
                        <a href="<?= BASE_URL ?>/alunos/importar.php" class="btn btn-outline-secondary">
                            Cancelar
                        </a>
                        <button type="submit" id="btnContinuar" class="btn btn-primary" <?= $totalProntos === 0 ? 'disabled' : '' ?>>
                            Confirmar importação <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                    </div>
                </div>

            </div>
        </form>

    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const checksTodos = document.querySelectorAll('.check-selecionar-todos');
    const checkboxesHabilitados = document.querySelectorAll('.aluno-checkbox:not(:disabled)');
    const contador = document.getElementById('contadorSelecionados');
    const btnContinuar = document.getElementById('btnContinuar');
    const hiddenContainer = document.getElementById('inputsSelecionadosContainer');

    const indicesDisponiveis = new Set();
    checkboxesHabilitados.forEach(cb => indicesDisponiveis.add(cb.dataset.index));
    const totalHabilitados = indicesDisponiveis.size;

    function sincronizarEstado() {
        const indicesSelecionados = new Set();

        checkboxesHabilitados.forEach(cb => {
            if (cb.checked) {
                indicesSelecionados.add(cb.dataset.index);
            }
        });

        const qtd = indicesSelecionados.size;
        if (contador) contador.textContent = qtd;

        // Mantém os checkboxes "Selecionar válidos" (mobile e desktop) sincronizados
        const todosMarcados = (qtd === totalHabilitados && totalHabilitados > 0);
        checksTodos.forEach(ct => {
            ct.checked = todosMarcados;
            ct.indeterminate = (qtd > 0 && qtd < totalHabilitados);
        });

        // Gera um único input hidden por índice selecionado para evitar duplicidade no POST
        if (hiddenContainer) {
            hiddenContainer.innerHTML = '';
            indicesSelecionados.forEach(idx => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'alunos[]';
                input.value = idx;
                hiddenContainer.appendChild(input);
            });
        }

        if (btnContinuar) {
            btnContinuar.disabled = (qtd === 0);
        }
    }

    checksTodos.forEach(ct => {
        ct.addEventListener('change', function () {
            const marcado = this.checked;
            checkboxesHabilitados.forEach(cb => {
                cb.checked = marcado;
            });
            sincronizarEstado();
        });
    });

    checkboxesHabilitados.forEach(cb => {
        cb.addEventListener('change', function () {
            const idx = this.dataset.index;
            const marcado = this.checked;

            // Espelha a seleção entre o cartão mobile e a linha da tabela desktop
            document.querySelectorAll(`.aluno-checkbox[data-index="${idx}"]`).forEach(el => {
                el.checked = marcado;
            });

            sincronizarEstado();
        });
    });

    sincronizarEstado();
});
</script>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>