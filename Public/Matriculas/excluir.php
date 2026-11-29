    <?php

    session_start();

    require_once __DIR__ . '/../../config/config.php';
    require_once __DIR__ . '/../../config/database.php';
    require_once __DIR__ . '/../../config/auth.php';

    exigirAdmin();

    $currentPage = 'matriculas';

    function e($valor): string
    {
        return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
    }

    function nomeTurnoExcluir(string $turno): string
    {
        return match ($turno) {
            'manha'    => 'Manhã',
            'tarde'    => 'Tarde',
            'noite'    => 'Noite',
            'integral' => 'Integral',
            default    => $turno
        };
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    if (!$id || $id <= 0) {
        header('Location: ' . BASE_URL . '/matriculas/index.php?erro=nao_encontrada');
        exit;
    }

    $matricula = null;
    $erro = null;
    $pdo = null;

    try {
        $database = new Database();
        $pdo = $database->connect();

        $sql = "
            SELECT
                m.id,
                m.ano_letivo,
                m.data_matricula,
                m.status,
                a.nome_completo AS aluno_nome,
                a.matricula AS codigo_aluno,
                t.nome AS turma_nome,
                t.turno
            FROM matriculas m
            INNER JOIN alunos a ON a.id = m.aluno_id
            INNER JOIN turmas t ON t.id = m.turma_id
            WHERE m.id = :id
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $matricula = $stmt->fetch();

        if (!$matricula) {
            header('Location: ' . BASE_URL . '/matriculas/index.php?erro=nao_encontrada');
            exit;
        }

    } catch (Throwable $e) {
        $erro = 'Não foi possível carregar os dados da matrícula.';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $matricula !== null) {
        $token = (string) ($_POST['csrf_token'] ?? '');

        if (!hash_equals($_SESSION['csrf_token'], $token)) {
            $erro = 'Sessão inválida. Atualize a página e tente novamente.';
        } elseif ($matricula['status'] === 'cancelada') {
            $erro = 'Esta matrícula já se encontra cancelada.';
        }

        if ($erro === null && $pdo !== null) {
            try {
                $sql = "
                    UPDATE matriculas
                    SET status = 'cancelada'
                    WHERE id = :id
                ";

                $stmt = $pdo->prepare($sql);
                $stmt->execute(['id' => $id]);

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: ' . BASE_URL . '/matriculas/index.php?sucesso=cancelada');
                exit;

            } catch (Throwable $e) {
                $erro = 'Ocorreu um erro ao tentar cancelar a matrícula. Tente novamente.';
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
                    <h1 class="h3 fw-bold mb-1">Cancelar matrícula</h1>
                    <p class="text-muted small mb-0">
                        Encerre o vínculo acadêmico preservando o histórico do aluno.
                    </p>
                </div>

                <a href="<?= BASE_URL ?>/matriculas/index.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>
                    Voltar
                </a>
            </div>

            <!-- MENSAGEM DE ERRO -->
            <?php if ($erro !== null): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    <?= e($erro) ?>
                </div>
            <?php endif; ?>

            <!-- CONFIRMAÇÃO DE CANCELAMENTO -->
            <?php if ($matricula): ?>
                <div class="row justify-content-center g-0">
                    <div class="col-12 col-lg-8">
                        <div class="dashboard-panel border-danger border-opacity-25">
                            <div class="dashboard-panel-header text-danger bg-danger bg-opacity-10">
                                <h2 class="h5 mb-0">
                                    <i class="bi bi-exclamation-octagon me-2"></i>
                                    Confirmação de Cancelamento
                                </h2>
                            </div>

                            <div class="p-3 p-md-4">
                                <p class="mb-3 mb-md-4">
                                    Você está prestes a <strong>cancelar</strong> a seguinte matrícula. Os dados de frequência e avaliações permanecerão no sistema para fins de histórico, mas a vaga na turma será liberada.
                                </p>

                                <div class="border rounded-3 bg-light p-3 mb-3 mb-md-4">
                                    <dl class="row g-2 mb-0 small">
                                        <dt class="col-4 col-sm-4 text-secondary">Aluno</dt>
                                        <dd class="col-8 col-sm-8 fw-semibold mb-1">
                                            <?= e($matricula['aluno_nome']) ?>
                                            <small class="text-muted fw-normal d-block font-monospace">
                                                <?= e($matricula['codigo_aluno']) ?>
                                            </small>
                                        </dd>

                                        <dt class="col-4 col-sm-4 text-secondary">Turma</dt>
                                        <dd class="col-8 col-sm-8 fw-semibold mb-1">
                                            <?= e($matricula['turma_nome']) ?>
                                            <small class="text-muted fw-normal d-block">
                                                <?= e(nomeTurnoExcluir($matricula['turno'])) ?>
                                            </small>
                                        </dd>

                                        <dt class="col-4 col-sm-4 text-secondary">Ano Letivo</dt>
                                        <dd class="col-8 col-sm-8 font-monospace mb-1">
                                            <?= e($matricula['ano_letivo']) ?>
                                        </dd>

                                        <dt class="col-4 col-sm-4 text-secondary">Data do Cadastro</dt>
                                        <dd class="col-8 col-sm-8 font-monospace mb-1">
                                            <?= !empty($matricula['data_matricula'])
                                                ? e(date('d/m/Y', strtotime($matricula['data_matricula'])))
                                                : '—' ?>
                                        </dd>

                                        <dt class="col-4 col-sm-4 text-secondary">Situação Atual</dt>
                                        <dd class="col-8 col-sm-8 mb-0">
                                            <span class="badge text-bg-<?= $matricula['status'] === 'ativa' ? 'success' : 'secondary' ?>">
                                                <?= e(ucfirst($matricula['status'])) ?>
                                            </span>
                                        </dd>
                                    </dl>
                                </div>

                                <?php if ($matricula['status'] === 'cancelada'): ?>
                                    <div class="alert alert-info mb-0">
                                        Esta matrícula já foi cancelada anteriormente. Nenhuma ação adicional é necessária.
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-warning small mb-3 mb-md-4">
                                        <i class="bi bi-info-circle-fill me-2"></i>
                                        Devido às regras do sistema, ao cancelar, este aluno não poderá ser matriculado novamente no <strong>mesmo ano letivo (<?= e($matricula['ano_letivo']) ?>)</strong>.
                                    </div>

                                    <form method="POST" action="<?= BASE_URL ?>/matriculas/excluir.php?id=<?= (int) $id ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                                        <div class="form-actions d-flex justify-content-end gap-2 mt-3 pt-3 border-top">
                                            <a href="<?= BASE_URL ?>/matriculas/index.php" class="btn btn-outline-secondary">
                                                Manter Matrícula
                                            </a>
                                            <button type="submit" class="btn btn-danger">
                                                <i class="bi bi-x-circle me-1"></i>
                                                Confirmar Cancelamento
                                            </button>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </main>

    <?php include __DIR__ . '/../../views/layouts/footer.php'; ?>