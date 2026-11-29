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

// Exige envio via POST e dados ativos da revisão na sessão
$importacao = $_SESSION['importacao_alunos'] ?? null;

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !$importacao ||
    empty($importacao['registros']) ||
    !is_array($importacao['registros'])
) {
    header('Location: ' . BASE_URL . '/alunos/importar.php?erro=sem_arquivo');
    exit;
}

$arquivoNome = $importacao['arquivo_nome'] ?? 'Planilha enviada';
$todosRegistros = $importacao['registros'];

$erro = null;
$resultados = [];
$totalImportados = 0;
$totalIgnorados = 0;
$turmaSelecionada = null;

$tokenEnviado = $_POST['csrf_token'] ?? '';

if (!is_string($tokenEnviado) || !hash_equals($_SESSION['csrf_token'], $tokenEnviado)) {
    $erro = 'Sessão inválida ou expirada. Volte à etapa de revisão e tente novamente.';
} else {
    $indicesEnviados = $_POST['alunos'] ?? [];

    if (!is_array($indicesEnviados) || empty($indicesEnviados)) {
        $erro = 'Nenhum aluno foi selecionado para importação.';
    } else {
        // Filtra índices válidos e únicos
        $indicesValidos = [];
        foreach ($indicesEnviados as $idxRaw) {
            $idx = filter_var($idxRaw, FILTER_VALIDATE_INT);
            if ($idx !== false && isset($todosRegistros[$idx])) {
                $indicesValidos[$idx] = true;
            }
        }

        if (empty($indicesValidos)) {
            $erro = 'Os registros selecionados não são válidos. Refaça a revisão da planilha.';
        } else {
            try {
                $database = new Database();
                $pdo = $database->connect();

                // Valida turma opcional selecionada na tela de revisão
                $turmaIdRaw = trim((string) ($_POST['turma_id'] ?? ''));
                if ($turmaIdRaw !== '') {
                    $turmaId = filter_var($turmaIdRaw, FILTER_VALIDATE_INT);
                    if (!$turmaId || $turmaId <= 0) {
                        throw new RuntimeException('A turma selecionada para vínculo em lote é inválida.');
                    }

                    $stmtTurma = $pdo->prepare("
                        SELECT id, nome, ano_letivo
                        FROM turmas
                        WHERE id = :id AND status = 'ativa' AND excluido_em IS NULL
                        LIMIT 1
                    ");
                    $stmtTurma->execute(['id' => $turmaId]);
                    $turmaSelecionada = $stmtTurma->fetch();

                    if (!$turmaSelecionada) {
                        throw new RuntimeException('A turma escolhida não existe mais ou está inativa.');
                    }
                }

                // Carrega CPFs ativos já existentes no banco para evitar violação de chave única
                $cpfsExistentes = [];
                $stmtCpfs = $pdo->query("
                    SELECT cpf
                    FROM alunos
                    WHERE cpf IS NOT NULL AND cpf <> '' AND excluido_em IS NULL
                ");
                while ($row = $stmtCpfs->fetch()) {
                    $digitos = preg_replace('/\D/', '', (string) $row['cpf']);
                    if ($digitos !== '') {
                        $cpfsExistentes[$digitos] = true;
                    }
                }

                $pdo->beginTransaction();

                $stmtInsertAluno = $pdo->prepare("
                    INSERT INTO alunos (
                        matricula,
                        nome_completo,
                        data_nascimento,
                        cpf,
                        rg,
                        sexo,
                        email,
                        telefone,
                        cep,
                        logradouro,
                        numero,
                        bairro,
                        cidade,
                        estado,
                        status
                    ) VALUES (
                        :matricula,
                        :nome_completo,
                        :data_nascimento,
                        :cpf,
                        :rg,
                        :sexo,
                        :email,
                        :telefone,
                        :cep,
                        :logradouro,
                        :numero,
                        :bairro,
                        :cidade,
                        :estado,
                        :status
                    )
                ");

                $stmtInsertMatricula = $pdo->prepare("
                    INSERT INTO matriculas (
                        aluno_id,
                        turma_id,
                        ano_letivo,
                        data_matricula,
                        status
                    ) VALUES (
                        :aluno_id,
                        :turma_id,
                        :ano_letivo,
                        :data_matricula,
                        :status
                    )
                ");

                $anoAtual = (int) date('Y');
                $hoje = date('Y-m-d');
                $hojeObj = new DateTime('today');

                foreach (array_keys($indicesValidos) as $idx) {
                    $reg = $todosRegistros[$idx];

                    $nome = mb_substr(trim((string) ($reg['nome'] ?? '')), 0, 150, 'UTF-8');
                    $dataNasc = trim((string) ($reg['data_nascimento'] ?? ''));
                    $cpf = mb_substr(trim((string) ($reg['cpf'] ?? '')), 0, 14, 'UTF-8');
                    $cpfDigitos = preg_replace('/\D/', '', $cpf);

                    // Validação de nome e data de nascimento (RN06)
                    $dt = DateTime::createFromFormat('!Y-m-d', $dataNasc);
                    $dataValida = ($dt && $dt->format('Y-m-d') === $dataNasc && $dt <= $hojeObj);

                    if ($nome === '' || !$dataValida || !empty($reg['motivo_invalido'])) {
                        $totalIgnorados++;
                        $resultados[] = [
                            'matricula' => '—',
                            'nome' => $nome !== '' ? $nome : '(Sem nome)',
                            'data_nascimento_exibicao' => $reg['data_nascimento_exibicao'] ?? 'Inválida',
                            'cpf' => $cpf,
                            'importado' => false,
                            'motivo' => $reg['motivo_invalido'] ?? 'Dados obrigatórios inválidos'
                        ];
                        continue;
                    }

                    // Verificação de CPF duplicado (RN04)
                    if ($cpfDigitos !== '' && isset($cpfsExistentes[$cpfDigitos])) {
                        $totalIgnorados++;
                        $resultados[] = [
                            'matricula' => '—',
                            'nome' => $nome,
                            'data_nascimento_exibicao' => $reg['data_nascimento_exibicao'] ?? date('d/m/Y', strtotime($dataNasc)),
                            'cpf' => $cpf,
                            'importado' => false,
                            'motivo' => 'CPF já cadastrado'
                        ];
                        continue;
                    }

                    // Sanitização dos demais campos conforme schema do banco
                    $rg = trim((string) ($reg['rg'] ?? ''));
                    $rg = $rg !== '' ? mb_substr($rg, 0, 20, 'UTF-8') : null;

                    $sexoRaw = strtoupper(trim((string) ($reg['sexo'] ?? '')));
                    $sexo = in_array($sexoRaw, ['M', 'F'], true) ? $sexoRaw : 'Nao informado';

                    $emailRaw = trim((string) ($reg['email'] ?? ''));
                    $email = ($emailRaw !== '' && filter_var($emailRaw, FILTER_VALIDATE_EMAIL) && mb_strlen($emailRaw, 'UTF-8') <= 150)
                        ? $emailRaw
                        : null;

                    $telefone = trim((string) ($reg['telefone'] ?? ''));
                    $telefone = $telefone !== '' ? mb_substr($telefone, 0, 25, 'UTF-8') : null;

                    $cep = trim((string) ($reg['cep'] ?? ''));
                    $cep = $cep !== '' ? mb_substr($cep, 0, 9, 'UTF-8') : null;

                    $logradouro = trim((string) ($reg['logradouro'] ?? ''));
                    $logradouro = $logradouro !== '' ? mb_substr($logradouro, 0, 150, 'UTF-8') : null;

                    $numero = trim((string) ($reg['numero'] ?? ''));
                    $numero = $numero !== '' ? mb_substr($numero, 0, 20, 'UTF-8') : null;

                    $bairro = trim((string) ($reg['bairro'] ?? ''));
                    $bairro = $bairro !== '' ? mb_substr($bairro, 0, 100, 'UTF-8') : null;

                    $cidade = trim((string) ($reg['cidade'] ?? ''));
                    $cidade = $cidade !== '' ? mb_substr($cidade, 0, 100, 'UTF-8') : null;

                    $estadoRaw = strtoupper(trim((string) ($reg['estado'] ?? '')));
                    $estado = preg_match('/^[A-Z]{2}$/', $estadoRaw) ? $estadoRaw : null;

                    $statusRaw = mb_strtolower(trim((string) ($reg['status'] ?? 'ativo')), 'UTF-8');
                    $status = in_array($statusRaw, ['ativo', 'inativo', 'transferido'], true) ? $statusRaw : 'ativo';

                    // Gera código único no padrão ALU-AAAA-XXXXXXXX (RN04)
                    $matricula = 'ALU-' . $anoAtual . '-' . strtoupper(bin2hex(random_bytes(4)));

                    $stmtInsertAluno->execute([
                        'matricula' => $matricula,
                        'nome_completo' => $nome,
                        'data_nascimento' => $dataNasc,
                        'cpf' => $cpf !== '' ? $cpf : null,
                        'rg' => $rg,
                        'sexo' => $sexo,
                        'email' => $email,
                        'telefone' => $telefone,
                        'cep' => $cep,
                        'logradouro' => $logradouro,
                        'numero' => $numero,
                        'bairro' => $bairro,
                        'cidade' => $cidade,
                        'estado' => $estado,
                        'status' => $status
                    ]);

                    $alunoId = (int) $pdo->lastInsertId();

                    // Cria matrícula escolar se uma turma foi escolhida na revisão (RN03)
                    if ($turmaSelecionada !== null) {
                        $statusMatricula = ($status === 'ativo') ? 'ativa' : 'cancelada';

                        $stmtInsertMatricula->execute([
                            'aluno_id' => $alunoId,
                            'turma_id' => (int) $turmaSelecionada['id'],
                            'ano_letivo' => $anoAtual,
                            'data_matricula' => $hoje,
                            'status' => $statusMatricula
                        ]);
                    }

                    if ($cpfDigitos !== '') {
                        $cpfsExistentes[$cpfDigitos] = true;
                    }

                    $totalImportados++;
                    $resultados[] = [
                        'matricula' => $matricula,
                        'nome' => $nome,
                        'data_nascimento_exibicao' => $reg['data_nascimento_exibicao'] ?? date('d/m/Y', strtotime($dataNasc)),
                        'cpf' => $cpf,
                        'importado' => true,
                        'motivo' => 'Cadastrado'
                    ];
                }

                $pdo->commit();

                // Limpa os dados temporários da sessão e renova o token CSRF
                unset($_SESSION['importacao_alunos']);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            } catch (PDOException $ex) {
                if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                if ($ex->getCode() === '23000') {
                    $erro = 'Não foi possível concluir a importação devido a um registro duplicado no banco de dados.';
                } else {
                    $erro = 'Ocorreu um erro ao gravar os alunos no banco de dados. Nenhuma alteração foi salva.';
                }
            } catch (Throwable $ex) {
                if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $erro = $ex->getMessage() ?: 'Ocorreu um erro inesperado ao confirmar a importação.';
            }
        }
    }
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<main class="content">
    <div class="container-fluid px-0">

        <!-- CABEÇALHO -->
        <div class="page-header mb-3 mb-md-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Confirmar importação</h1>
                <p class="text-muted small mb-0">
                    Resultado do processamento e gravação dos alunos no sistema.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/alunos/index.php" class="btn btn-outline-secondary">
                <i class="bi bi-people me-1"></i>
                Lista de alunos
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

            <div class="import-step completed">
                <div class="import-step-number flex-shrink-0">
                    <i class="bi bi-check-lg"></i>
                </div>
                <div>
                    <strong>Revisar dados</strong>
                    <small class="text-muted">Seleção conferida</small>
                </div>
            </div>

            <div class="import-step <?= $erro === null ? 'completed' : 'active' ?>">
                <div class="import-step-number flex-shrink-0">
                    <?php if ($erro === null): ?>
                        <i class="bi bi-check-lg"></i>
                    <?php else: ?>
                        3
                    <?php endif; ?>
                </div>
                <div>
                    <strong>Confirmar</strong>
                    <small class="text-muted">
                        <?= $erro === null ? 'Importação concluída' : 'Aguardando correção' ?>
                    </small>
                </div>
            </div>
        </div>

        <?php if ($erro !== null): ?>

            <!-- ALERTA DE FALHA -->
            <div class="alert alert-danger" role="alert">
                <div class="d-flex align-items-start gap-2">
                    <i class="bi bi-exclamation-triangle-fill fs-5 mt-1"></i>
                    <div>
                        <strong class="d-block mb-1">Não foi possível concluir a importação</strong>
                        <p class="mb-3 small"><?= e($erro) ?></p>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="<?= BASE_URL ?>/alunos/importar-revisar.php" class="btn btn-sm btn-danger">
                                <i class="bi bi-arrow-left me-1"></i> Voltar para revisão
                            </a>
                            <a href="<?= BASE_URL ?>/alunos/importar.php" class="btn btn-sm btn-outline-secondary">
                                Enviar outra planilha
                            </a>
                        </div>
                    </div>
                </div>
            </div>

        <?php else: ?>

            <!-- BANNER DE SUCESSO -->
            <div class="alert alert-success border-0 shadow-sm mb-3 mb-md-4" role="alert">
                <div class="d-flex align-items-start gap-3">
                    <i class="bi bi-check-circle-fill fs-4 text-success flex-shrink-0"></i>
                    <div>
                        <strong class="d-block">Importação processada com sucesso!</strong>
                        <span class="small">
                            <?= $totalImportados ?> <?= $totalImportados === 1 ? 'aluno foi cadastrado' : 'alunos foram cadastrados' ?> no banco de dados
                            <?php if ($turmaSelecionada !== null && $totalImportados > 0): ?>
                                e vinculado(s) à turma <strong><?= e($turmaSelecionada['nome']) ?> (<?= e($turmaSelecionada['ano_letivo']) ?>)</strong>.
                            <?php else: ?>
                                com matrícula gerada automaticamente.
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- RESUMO DO PROCESSAMENTO -->
            <div class="row g-3 mb-3 mb-md-4">
                <div class="col-6 col-md-4">
                    <div class="dashboard-card h-100 flex-column flex-sm-row align-items-start align-items-sm-center">
                        <div class="dashboard-card-icon bg-success text-white rounded-3 mb-2 mb-sm-0">
                            <i class="bi bi-person-check fs-5"></i>
                        </div>
                        <div class="ms-sm-3">
                            <span class="dashboard-card-title d-block text-secondary small">Importados</span>
                            <h3 class="dashboard-card-value mb-0"><?= $totalImportados ?></h3>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-4">
                    <div class="dashboard-card h-100 flex-column flex-sm-row align-items-start align-items-sm-center">
                        <div class="dashboard-card-icon bg-warning text-dark rounded-3 mb-2 mb-sm-0">
                            <i class="bi bi-skip-forward fs-5"></i>
                        </div>
                        <div class="ms-sm-3">
                            <span class="dashboard-card-title d-block text-secondary small">Ignorados</span>
                            <h3 class="dashboard-card-value mb-0"><?= $totalIgnorados ?></h3>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-md-4">
                    <div class="dashboard-card h-100 flex-row align-items-center">
                        <div class="dashboard-card-icon bg-primary text-white rounded-3">
                            <i class="bi bi-building fs-5"></i>
                        </div>
                        <div class="ms-3 overflow-hidden">
                            <span class="dashboard-card-title d-block text-secondary small">Turma vinculada</span>
                            <div class="fw-bold text-dark text-truncate">
                                <?php if ($turmaSelecionada !== null): ?>
                                    <?= e($turmaSelecionada['nome']) ?> (<?= e($turmaSelecionada['ano_letivo']) ?>)
                                <?php else: ?>
                                    <span class="text-muted fw-normal">Sem turma</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RELATÓRIO DETALHADO DOS REGISTROS -->
            <div class="dashboard-panel">
                <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-0">Resumo dos registros</h5>
                        <small class="text-muted">Matrículas geradas e status de cada linha selecionada</small>
                    </div>
                    <span class="badge text-bg-success flex-shrink-0">
                        <?= $totalImportados ?> <?= $totalImportados === 1 ? 'salvo' : 'salvos' ?>
                    </span>
                </div>

                <!-- VISUALIZAÇÃO MOBILE: Cartões empilhados (< 768px) -->
                <div class="d-md-none">
                    <?php foreach ($resultados as $item): ?>
                        <div class="p-3 border-bottom <?= !$item['importado'] ? 'bg-light' : '' ?>">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <div class="overflow-hidden">
                                    <div class="fw-semibold text-dark text-truncate">
                                        <?= e($item['nome']) ?>
                                    </div>
                                    <small class="font-monospace text-muted d-block">
                                        <?= $item['importado'] ? 'Matrícula: ' . e($item['matricula']) : 'CPF: ' . e($item['cpf'] ?: 'Não informado') ?>
                                    </small>
                                </div>

                                <?php if ($item['importado']): ?>
                                    <span class="badge text-bg-success flex-shrink-0">
                                        <i class="bi bi-check-circle me-1"></i> Cadastrado
                                    </span>
                                <?php else: ?>
                                    <span class="badge text-bg-warning flex-shrink-0">
                                        <i class="bi bi-exclamation-circle me-1"></i> <?= e($item['motivo']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex flex-wrap gap-2 small">
                                <span class="badge bg-light text-dark border fw-normal">
                                    <i class="bi bi-cake2 me-1 text-secondary"></i>
                                    <?= e($item['data_nascimento_exibicao']) ?>
                                </span>

                                <?php if (!empty($item['cpf'])): ?>
                                    <span class="badge bg-light text-dark border font-monospace fw-normal">
                                        CPF: <?= e($item['cpf']) ?>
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
                                <th>Matrícula gerada</th>
                                <th>Nome completo</th>
                                <th>Nascimento</th>
                                <th>CPF</th>
                                <th>Resultado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($resultados as $item): ?>
                                <tr class="<?= !$item['importado'] ? 'table-light text-muted' : '' ?>">
                                    <td>
                                        <span class="badge bg-light text-dark border font-monospace">
                                            <?= e($item['matricula']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-dark"><?= e($item['nome']) ?></span>
                                    </td>
                                    <td class="text-secondary"><?= e($item['data_nascimento_exibicao']) ?></td>
                                    <td>
                                        <span class="font-monospace text-secondary">
                                            <?= e($item['cpf'] ?: 'Não informado') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($item['importado']): ?>
                                            <span class="badge text-bg-success">
                                                <i class="bi bi-check-circle me-1"></i> Cadastrado
                                            </span>
                                        <?php else: ?>
                                            <span class="badge text-bg-warning">
                                                <i class="bi bi-exclamation-circle me-1"></i> <?= e($item['motivo']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- RODAPÉ COM AÇÕES FINAIS -->
                <div class="p-3 bg-light border-top form-actions d-flex justify-content-end gap-2">
                    <a href="<?= BASE_URL ?>/alunos/importar.php" class="btn btn-outline-secondary">
                        <i class="bi bi-file-earmark-plus me-1"></i>
                        Importar outra planilha
                    </a>

                    <a href="<?= BASE_URL ?>/alunos/index.php?sucesso=cadastrado" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>
                        Ir para lista de alunos
                    </a>
                </div>
            </div>

        <?php endif; ?>

    </div>
</main>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>