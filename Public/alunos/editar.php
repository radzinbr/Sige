<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'alunos';

function e($valor): string
{
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
}

if (!$id || $id <= 0) {
    header('Location: ' . BASE_URL . '/alunos/index.php?erro=id_invalido');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$erros = [];
$aluno = null;
$turmas = [];
$pdo = null;

$campos = [
    'nome',
    'data_nascimento',
    'cpf',
    'rg',
    'sexo',
    'email',
    'telefone',
    'cep',
    'logradouro',
    'numero',
    'bairro',
    'cidade',
    'estado',
    'turma',
    'status'
];

try {
    $database = new Database();
    $pdo = $database->connect();

    // Busca os dados do aluno ativo e a turma vinculada.
    $stmt = $pdo->prepare("
        SELECT
            a.*,
            m.turma_id AS turma_atual
        FROM alunos a
        LEFT JOIN matriculas m
            ON m.aluno_id = a.id
            AND m.status = 'ativa'
        WHERE a.id = :id
          AND a.excluido_em IS NULL
        LIMIT 1
    ");

    $stmt->execute(['id' => $id]);
    $registro = $stmt->fetch();

    if (!$registro) {
        header('Location: ' . BASE_URL . '/alunos/index.php?erro=nao_encontrado');
        exit;
    }

    $aluno = [
        'id' => (int) $registro['id'],
        'matricula' => $registro['matricula'],
        'nome' => $registro['nome_completo'],
        'data_nascimento' => $registro['data_nascimento'] ?? '',
        'cpf' => $registro['cpf'] ?? '',
        'rg' => $registro['rg'] ?? '',
        'sexo' => $registro['sexo'] === 'Nao informado' ? '' : $registro['sexo'],
        'email' => $registro['email'] ?? '',
        'telefone' => $registro['telefone'] ?? '',
        'cep' => $registro['cep'] ?? '',
        'logradouro' => $registro['logradouro'] ?? '',
        'numero' => $registro['numero'] ?? '',
        'bairro' => $registro['bairro'] ?? '',
        'cidade' => $registro['cidade'] ?? '',
        'estado' => $registro['estado'] ?? '',
        'turma' => $registro['turma_atual'] !== null ? (string) $registro['turma_atual'] : '',
        'status' => $registro['status']
    ];

    // Carrega as turmas ativas e mantém a turma atual disponível.
    $stmtTurmas = $pdo->prepare("
        SELECT id, nome, ano_letivo
        FROM turmas
        WHERE (status = 'ativa' OR id = :turma_atual)
          AND excluido_em IS NULL
        ORDER BY ano_letivo DESC, nome ASC
    ");

    $stmtTurmas->execute([
        'turma_atual' => $aluno['turma'] !== '' ? (int) $aluno['turma'] : 0
    ]);

    $turmas = $stmtTurmas->fetchAll();

} catch (Throwable $ex) {
    $erros[] = 'Não foi possível carregar os dados do aluno. Verifique a conexão com o banco de dados.';
}

// Processa as alterações enviadas pelo formulário.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aluno !== null && $pdo !== null) {

    $tokenEnviado = $_POST['csrf_token'] ?? '';

    if (!is_string($tokenEnviado) || !hash_equals($_SESSION['csrf_token'], $tokenEnviado)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    // Recupera os campos enviados sem perder os dados em caso de erro.
    foreach ($campos as $campo) {
        if (isset($_POST[$campo]) && is_string($_POST[$campo])) {
            $aluno[$campo] = trim($_POST[$campo]);
        }
    }

    // Validações básicas
    if ($aluno['nome'] === '') {
        $erros[] = 'O nome completo é obrigatório.';
    } elseif (mb_strlen($aluno['nome']) > 150) {
        $erros[] = 'O nome deve ter no máximo 150 caracteres.';
    }

    if ($aluno['data_nascimento'] === '') {
        $erros[] = 'A data de nascimento é obrigatória.';
    } else {
        $data = DateTime::createFromFormat('!Y-m-d', $aluno['data_nascimento']);
        if (!$data || $data->format('Y-m-d') !== $aluno['data_nascimento'] || $data > new DateTime('today')) {
            $erros[] = 'Informe uma data de nascimento válida.';
        }
    }

    if ($aluno['sexo'] !== '' && !in_array($aluno['sexo'], ['M', 'F'], true)) {
        $erros[] = 'Selecione uma opção válida para sexo.';
    }

    if ($aluno['email'] !== '' && !filter_var($aluno['email'], FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Informe um e-mail válido.';
    }

    if (!in_array($aluno['status'], ['ativo', 'inativo', 'transferido', 'concluido'], true)) {
        $erros[] = 'Selecione um status válido.';
    }

    $limites = [
        'cpf' => 14,
        'rg' => 20,
        'email' => 150,
        'telefone' => 25,
        'cep' => 9,
        'logradouro' => 150,
        'numero' => 20,
        'bairro' => 100,
        'cidade' => 100
    ];

    foreach ($limites as $campo => $limite) {
        if (mb_strlen($aluno[$campo]) > $limite) {
            $erros[] = ucfirst($campo) . " deve ter no máximo {$limite} caracteres.";
        }
    }

    if ($aluno['estado'] !== '' && !preg_match('/^[A-Z]{2}$/', $aluno['estado'])) {
        $erros[] = 'Selecione uma UF válida.';
    }

    $turmaId = null;

    if ($aluno['turma'] !== '') {
        $turmaId = filter_var($aluno['turma'], FILTER_VALIDATE_INT);

        if (!$turmaId || $turmaId <= 0) {
            $erros[] = 'Selecione uma turma válida.';
        } else {
            $stmtTurma = $pdo->prepare("
                SELECT id
                FROM turmas
                WHERE id = :id AND status = 'ativa' AND excluido_em IS NULL
            ");
            $stmtTurma->execute(['id' => $turmaId]);

            // Permite manter uma turma já vinculada mesmo que tenha sido inativada depois.
            if (!$stmtTurma->fetch()) {
                $stmtAtual = $pdo->prepare("
                    SELECT id
                    FROM matriculas
                    WHERE aluno_id = :aluno_id AND turma_id = :turma_id AND status = 'ativa'
                ");
                $stmtAtual->execute(['aluno_id' => $id, 'turma_id' => $turmaId]);

                if (!$stmtAtual->fetch()) {
                    $erros[] = 'A turma selecionada não existe ou está inativa.';
                }
            }
        }
    }

    if (empty($erros)) {
        try {
            $pdo->beginTransaction();

            // 1. Atualiza os dados pessoais do aluno.
            $stmtUpdate = $pdo->prepare("
                UPDATE alunos
                SET
                    nome_completo = :nome,
                    data_nascimento = :data_nascimento,
                    cpf = :cpf,
                    rg = :rg,
                    sexo = :sexo,
                    email = :email,
                    telefone = :telefone,
                    cep = :cep,
                    logradouro = :logradouro,
                    numero = :numero,
                    bairro = :bairro,
                    cidade = :cidade,
                    estado = :estado,
                    status = :status
                WHERE id = :id
                  AND excluido_em IS NULL
            ");

            $stmtUpdate->execute([
                'nome' => $aluno['nome'],
                'data_nascimento' => $aluno['data_nascimento'],
                'cpf' => $aluno['cpf'] !== '' ? $aluno['cpf'] : null,
                'rg' => $aluno['rg'] !== '' ? $aluno['rg'] : null,
                'sexo' => $aluno['sexo'] !== '' ? $aluno['sexo'] : 'Nao informado',
                'email' => $aluno['email'] !== '' ? $aluno['email'] : null,
                'telefone' => $aluno['telefone'] !== '' ? $aluno['telefone'] : null,
                'cep' => $aluno['cep'] !== '' ? $aluno['cep'] : null,
                'logradouro' => $aluno['logradouro'] !== '' ? $aluno['logradouro'] : null,
                'numero' => $aluno['numero'] !== '' ? $aluno['numero'] : null,
                'bairro' => $aluno['bairro'] !== '' ? $aluno['bairro'] : null,
                'cidade' => $aluno['cidade'] !== '' ? $aluno['cidade'] : null,
                'estado' => $aluno['estado'] !== '' ? $aluno['estado'] : null,
                'status' => $aluno['status'],
                'id' => $id
            ]);

            // 2. Gerencia a matrícula no ano letivo atual.
            $anoAtual = (int) date('Y');

            $stmtVerificaMatricula = $pdo->prepare("
                SELECT id, turma_id
                FROM matriculas
                WHERE aluno_id = :aluno_id AND ano_letivo = :ano_letivo
                FOR UPDATE
            ");
            $stmtVerificaMatricula->execute([
                'aluno_id' => $id,
                'ano_letivo' => $anoAtual
            ]);
            $matriculaExistente = $stmtVerificaMatricula->fetch();

            if ($turmaId !== null) {
                $statusMatricula = match ($aluno['status']) {
                    'ativo'     => 'ativa',
                    'concluido' => 'concluida',
                    default     => 'cancelada',
                };

                if ($matriculaExistente) {
                    $stmtUpdateMatricula = $pdo->prepare("
                        UPDATE matriculas
                        SET turma_id = :turma_id, status = :status
                        WHERE id = :id
                    ");
                    $stmtUpdateMatricula->execute([
                        'turma_id' => $turmaId,
                        'status' => $statusMatricula,
                        'id' => $matriculaExistente['id']
                    ]);
                } else {
                    $stmtInsertMatricula = $pdo->prepare("
                        INSERT INTO matriculas (aluno_id, turma_id, ano_letivo, data_matricula, status)
                        VALUES (:aluno_id, :turma_id, :ano, :data_matricula, :status)
                    ");
                    $stmtInsertMatricula->execute([
                        'aluno_id' => $id,
                        'turma_id' => $turmaId,
                        'ano' => $anoAtual,
                        'data_matricula' => date('Y-m-d'),
                        'status' => $statusMatricula
                    ]);
                }
            } else {
                if ($matriculaExistente) {
                    $stmtCancelar = $pdo->prepare("
                        UPDATE matriculas
                        SET status = 'cancelada'
                        WHERE id = :id
                    ");
                    $stmtCancelar->execute(['id' => $matriculaExistente['id']]);
                }
            }

            $pdo->commit();

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/alunos/index.php?sucesso=atualizado');
            exit;

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($ex->getCode() === '23000') {
                $erros[] = 'Não foi possível salvar. O CPF ou e-mail informado pode pertencer a outro aluno.';
            } else {
                $erros[] = 'Ocorreu um erro ao atualizar o banco de dados. Confira os dados e tente novamente.';
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Ocorreu um erro inesperado ao atualizar o aluno.';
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
                <h1 class="h3 fw-bold mb-1">Editar aluno</h1>
                <p class="text-muted small mb-0">
                    Atualize as informações cadastrais e acadêmicas.
                </p>
            </div>

            <a
                href="<?= BASE_URL ?>/alunos/index.php"
                class="btn btn-outline-secondary"
            >
                <i class="bi bi-arrow-left me-1"></i>
                Voltar
            </a>
        </div>

        <!-- ALERTAS DE VALIDAÇÃO -->
        <?php if (!empty($erros)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <strong>Não foi possível salvar as alterações:</strong>
                <ul class="mb-0 mt-2 ps-3">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
            </div>
        <?php endif; ?>

        <?php if ($aluno !== null): ?>

            <!-- FORMULÁRIO -->
            <div class="dashboard-panel">

                <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-0">Dados do aluno</h5>
                        <small class="text-muted">
                            Campos com <span class="text-danger">*</span> são obrigatórios
                        </small>
                    </div>

                    <span class="badge bg-light text-secondary border font-monospace flex-shrink-0">
                        <?= e($aluno['matricula']) ?>
                    </span>
                </div>

                <div class="p-3 p-md-4">

                    <form method="POST" action="">

                        <input type="hidden" name="id" value="<?= (int) $id ?>">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <!-- SEÇÃO: DADOS PESSOAIS -->
                        <h6 class="form-section-title fw-semibold text-primary border-bottom pb-2 mb-3">
                            <i class="bi bi-person me-2"></i>
                            Dados pessoais
                        </h6>

                        <div class="row g-3 mb-4">

                            <div class="col-12 col-md-8">
                                <label for="nome" class="form-label small fw-semibold">
                                    Nome completo <span class="text-danger">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="nome"
                                    name="nome"
                                    class="form-control"
                                    maxlength="150"
                                    value="<?= e($aluno['nome']) ?>"
                                    required
                                >
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="data_nascimento" class="form-label small fw-semibold">
                                    Data de nascimento <span class="text-danger">*</span>
                                </label>
                                <input
                                    type="date"
                                    id="data_nascimento"
                                    name="data_nascimento"
                                    class="form-control"
                                    max="<?= date('Y-m-d') ?>"
                                    value="<?= e($aluno['data_nascimento']) ?>"
                                    required
                                >
                            </div>

                            <div class="col-12 col-sm-6 col-md-4">
                                <label for="cpf" class="form-label small fw-semibold">CPF</label>
                                <input
                                    type="text"
                                    id="cpf"
                                    name="cpf"
                                    class="form-control"
                                    inputmode="numeric"
                                    maxlength="14"
                                    placeholder="000.000.000-00"
                                    value="<?= e($aluno['cpf']) ?>"
                                >
                            </div>

                            <div class="col-6 col-sm-6 col-md-4">
                                <label for="rg" class="form-label small fw-semibold">RG</label>
                                <input
                                    type="text"
                                    id="rg"
                                    name="rg"
                                    class="form-control"
                                    maxlength="20"
                                    placeholder="Digite o RG"
                                    value="<?= e($aluno['rg']) ?>"
                                >
                            </div>

                            <div class="col-6 col-sm-12 col-md-4">
                                <label for="sexo" class="form-label small fw-semibold">Sexo</label>
                                <select id="sexo" name="sexo" class="form-select">
                                    <option value="">Não informado</option>
                                    <option value="M" <?= $aluno['sexo'] === 'M' ? 'selected' : '' ?>>
                                        Masculino
                                    </option>
                                    <option value="F" <?= $aluno['sexo'] === 'F' ? 'selected' : '' ?>>
                                        Feminino
                                    </option>
                                </select>
                            </div>

                        </div>

                        <!-- SEÇÃO: CONTATO -->
                        <h6 class="form-section-title fw-semibold text-primary border-bottom pb-2 mb-3">
                            <i class="bi bi-telephone me-2"></i>
                            Contato
                        </h6>

                        <div class="row g-3 mb-4">

                            <div class="col-12 col-md-7">
                                <label for="email" class="form-label small fw-semibold">E-mail</label>
                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    class="form-control"
                                    maxlength="150"
                                    placeholder="aluno@email.com"
                                    value="<?= e($aluno['email']) ?>"
                                >
                            </div>

                            <div class="col-12 col-md-5">
                                <label for="telefone" class="form-label small fw-semibold">
                                    Telefone / WhatsApp
                                </label>
                                <input
                                    type="tel"
                                    id="telefone"
                                    name="telefone"
                                    class="form-control"
                                    inputmode="tel"
                                    maxlength="25"
                                    placeholder="(00) 00000-0000"
                                    value="<?= e($aluno['telefone']) ?>"
                                >
                            </div>

                        </div>

                        <!-- SEÇÃO: ENDEREÇO -->
                        <h6 class="form-section-title fw-semibold text-primary border-bottom pb-2 mb-3">
                            <i class="bi bi-geo-alt me-2"></i>
                            Endereço
                        </h6>

                        <div class="row g-3 mb-4">

                            <div class="col-12 col-sm-4 col-md-3">
                                <label for="cep" class="form-label small fw-semibold">CEP</label>
                                <input
                                    type="text"
                                    id="cep"
                                    name="cep"
                                    class="form-control"
                                    inputmode="numeric"
                                    maxlength="9"
                                    placeholder="00000-000"
                                    value="<?= e($aluno['cep']) ?>"
                                >
                            </div>

                            <div class="col-8 col-sm-8 col-md-7">
                                <label for="logradouro" class="form-label small fw-semibold">
                                    Logradouro
                                </label>
                                <input
                                    type="text"
                                    id="logradouro"
                                    name="logradouro"
                                    class="form-control"
                                    maxlength="150"
                                    placeholder="Rua, Avenida..."
                                    value="<?= e($aluno['logradouro']) ?>"
                                >
                            </div>

                            <div class="col-4 col-sm-4 col-md-2">
                                <label for="numero" class="form-label small fw-semibold">Número</label>
                                <input
                                    type="text"
                                    id="numero"
                                    name="numero"
                                    class="form-control"
                                    maxlength="20"
                                    placeholder="Nº"
                                    value="<?= e($aluno['numero']) ?>"
                                >
                            </div>

                            <div class="col-12 col-sm-8 col-md-5">
                                <label for="bairro" class="form-label small fw-semibold">Bairro</label>
                                <input
                                    type="text"
                                    id="bairro"
                                    name="bairro"
                                    class="form-control"
                                    maxlength="100"
                                    value="<?= e($aluno['bairro']) ?>"
                                >
                            </div>

                            <div class="col-8 col-sm-8 col-md-5">
                                <label for="cidade" class="form-label small fw-semibold">Cidade</label>
                                <input
                                    type="text"
                                    id="cidade"
                                    name="cidade"
                                    class="form-control"
                                    maxlength="100"
                                    value="<?= e($aluno['cidade']) ?>"
                                >
                            </div>

                            <div class="col-4 col-sm-4 col-md-2">
                                <label for="estado" class="form-label small fw-semibold">UF</label>
                                <select id="estado" name="estado" class="form-select">
                                    <option value="">UF</option>

                                    <?php
                                    $estados = [
                                        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF',
                                        'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA',
                                        'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS',
                                        'RO', 'RR', 'SC', 'SP', 'SE', 'TO'
                                    ];
                                    ?>

                                    <?php foreach ($estados as $uf): ?>
                                        <option
                                            value="<?= $uf ?>"
                                            <?= $aluno['estado'] === $uf ? 'selected' : '' ?>
                                        >
                                            <?= $uf ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                        </div>

                        <!-- SEÇÃO: DADOS ACADÊMICOS -->
                        <h6 class="form-section-title fw-semibold text-primary border-bottom pb-2 mb-3">
                            <i class="bi bi-mortarboard me-2"></i>
                            Dados acadêmicos
                        </h6>

                        <div class="row g-3 mb-4">

                            <div class="col-12 col-md-6">
                                <label for="turma" class="form-label small fw-semibold">Turma</label>

                                <select id="turma" name="turma" class="form-select">
                                    <option value="">Sem turma</option>

                                    <?php foreach ($turmas as $turma): ?>
                                        <option
                                            value="<?= (int) $turma['id'] ?>"
                                            <?= $aluno['turma'] === (string) $turma['id'] ? 'selected' : '' ?>
                                        >
                                            <?= e($turma['nome']) ?> (<?= e($turma['ano_letivo']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="status" class="form-label small fw-semibold">Status</label>

                                <select id="status" name="status" class="form-select">
                                    <option value="ativo" <?= $aluno['status'] === 'ativo' ? 'selected' : '' ?>>
                                        Ativo
                                    </option>
                                    <option value="inativo" <?= $aluno['status'] === 'inativo' ? 'selected' : '' ?>>
                                        Inativo
                                    </option>
                                    <option value="transferido" <?= $aluno['status'] === 'transferido' ? 'selected' : '' ?>>
                                        Transferido
                                    </option>
                                    <option value="concluido" <?= $aluno['status'] === 'concluido' ? 'selected' : '' ?>>
                                        Concluído
                                    </option>
                                </select>
                            </div>

                        </div>

                        <!-- AÇÕES DO FORMULÁRIO -->
                        <div class="form-actions d-flex justify-content-end gap-2 pt-3 border-top">
                            <a
                                href="<?= BASE_URL ?>/alunos/index.php"
                                class="btn btn-outline-secondary"
                            >
                                Cancelar
                            </a>

                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg me-1"></i>
                                Salvar alterações
                            </button>
                        </div>

                    </form>

                </div>
            </div>

        <?php endif; ?>

    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const cpfInput = document.getElementById('cpf');
    const telInput = document.getElementById('telefone');
    const cepInput = document.getElementById('cep');

    if (cpfInput) {
        cpfInput.addEventListener('input', function () {
            let v = this.value.replace(/\D/g, '').slice(0, 11);
            v = v.replace(/(\d{3})(\d)/, '$1.$2');
            v = v.replace(/(\d{3})(\d)/, '$1.$2');
            v = v.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
            this.value = v;
        });
    }

    if (telInput) {
        telInput.addEventListener('input', function () {
            let v = this.value.replace(/\D/g, '').slice(0, 11);
            if (v.length > 10) {
                v = v.replace(/^(\d{2})(\d{5})(\d{4}).*/, '($1) $2-$3');
            } else if (v.length > 6) {
                v = v.replace(/^(\d{2})(\d{4})(\d{0,4}).*/, '($1) $2-$3');
            } else if (v.length > 2) {
                v = v.replace(/^(\d{2})(\d{0,5})/, '($1) $2');
            } else if (v.length > 0) {
                v = v.replace(/^(\d*)/, '($1');
            }
            this.value = v;
        });
    }

    if (cepInput) {
        cepInput.addEventListener('input', function () {
            let v = this.value.replace(/\D/g, '').slice(0, 8);
            v = v.replace(/^(\d{5})(\d)/, '$1-$2');
            this.value = v;
        });
    }
});
</script>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>