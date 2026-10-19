```php
<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = 'professores';   
function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// Token CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Valores iniciais do formulário
$valores = [
    'nome_completo' => '',
    'cpf' => '',
    'especialidade' => '',
    'email' => '',
    'telefone' => '',
    'status' => 'ativo'
];

$erros = [];
$disciplinas = [];
$pdo = null;

// Conectar ao banco e carregar disciplinas ativas
try {
    $database = new Database();
    $pdo = $database->connect();

    $stmtDisciplinas = $pdo->query(
        "SELECT nome
         FROM disciplinas
         WHERE status = 'ativa'
           AND excluido_em IS NULL
         ORDER BY nome ASC"
    );

    $disciplinas = $stmtDisciplinas->fetchAll(PDO::FETCH_COLUMN);

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados do banco de dados.';
}

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($valores as $campo => $valorPadrao) {
        $valores[$campo] = trim(
            (string) ($_POST[$campo] ?? $valorPadrao)
        );
    }

    // Validar token CSRF
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    // Validar nome
    if ($valores['nome_completo'] === '') {
        $erros[] = 'O nome completo é obrigatório.';
    } elseif (strlen($valores['nome_completo']) > 150) {
        $erros[] = 'O nome deve ter no máximo 150 caracteres.';
    }

    // Validar CPF
    $cpf = preg_replace('/\D/', '', $valores['cpf']);

    if ($valores['cpf'] !== '' && strlen($cpf) !== 11) {
        $erros[] = 'O CPF deve conter 11 números.';
    }

    // Validar especialidade
    if (
        $valores['especialidade'] !== ''
        && !in_array($valores['especialidade'], $disciplinas, true)
    ) {
        $erros[] = 'Selecione uma disciplina ativa válida.';
    }

    // Validar e-mail
    if ($valores['email'] !== '') {
        if (strlen($valores['email']) > 150) {
            $erros[] = 'O e-mail deve ter no máximo 150 caracteres.';
        } elseif (!filter_var($valores['email'], FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'Informe um endereço de e-mail válido.';
        }
    }

    // Validar telefone
    if (strlen($valores['telefone']) > 25) {
        $erros[] = 'O telefone deve ter no máximo 25 caracteres.';
    }

    // Validar status
    if (!in_array($valores['status'], ['ativo', 'inativo'], true)) {
        $erros[] = 'Selecione um status válido.';
    }

    // Inserir professor somente se não houver erros
    if (empty($erros) && $pdo !== null) {
        try {
            // Formatar CPF para armazenamento
            $cpfBanco = null;

            if ($cpf !== '') {
                $cpfBanco = substr($cpf, 0, 3) . '.'
                    . substr($cpf, 3, 3) . '.'
                    . substr($cpf, 6, 3) . '-'
                    . substr($cpf, 9, 2);
            }

            $sql = "INSERT INTO professores (
                        nome_completo,
                        cpf,
                        especialidade,
                        email,
                        telefone,
                        status
                    ) VALUES (
                        :nome_completo,
                        :cpf,
                        :especialidade,
                        :email,
                        :telefone,
                        :status
                    )";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                'nome_completo' => $valores['nome_completo'],
                'cpf' => $cpfBanco,
                'especialidade' => $valores['especialidade'] !== ''
                    ? $valores['especialidade']
                    : null,
                'email' => $valores['email'] !== ''
                    ? $valores['email']
                    : null,
                'telefone' => $valores['telefone'] !== ''
                    ? $valores['telefone']
                    : null,
                'status' => $valores['status']
            ]);

            // Renovar token após o cadastro
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header(
                'Location: ' . BASE_URL
                . '/professores/index.php?sucesso=cadastrado'
            );
            exit;

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $erros[] = 'Já existe um professor cadastrado com esse CPF ou outro dado único.';
            } else {
                $erros[] = 'Não foi possível cadastrar o professor. Verifique os dados e tente novamente.';
            }
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php'; 

?>

<div class="d-flex">
    
    <main class="content flex-grow-1 p-4">

        <div class="page-header d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-1">Cadastrar professor</h1>
                <p class="text-muted mb-0">
                    Preencha os dados para cadastrar um novo professor.
                </p>
            </div>

            <a
                href="<?= BASE_URL ?>/professores/index.php"
                class="btn btn-outline-secondary"
            >
                <i class="bi bi-arrow-left"></i>
                Voltar
            </a>
        </div>

        <?php if (!empty($erros)): ?>
            <div class="alert alert-danger" role="alert">
                <strong>Não foi possível concluir o cadastro:</strong>

                <ul class="mb-0 mt-2">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="dashboard-panel">
            <div class="dashboard-panel-header">
                <h2 class="h5 mb-0">Dados do professor</h2>
            </div>

            <div class="p-4">

                <form method="POST" action="" autocomplete="on">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <h3 class="form-section-title mb-3">
                        Informações pessoais
                    </h3>

                    <div class="row g-3">

                        <div class="col-md-8">
                            <label for="nome_completo" class="form-label">
                                Nome completo *
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                id="nome_completo"
                                name="nome_completo"
                                maxlength="150"
                                placeholder="Nome do professor"
                                value="<?= e($valores['nome_completo']) ?>"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label for="cpf" class="form-label">
                                CPF
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                id="cpf"
                                name="cpf"
                                maxlength="14"
                                placeholder="000.000.000-00"
                                value="<?= e($valores['cpf']) ?>"
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="especialidade" class="form-label">
                                Materia atribuida
                            </label>

                            <select
                                class="form-select"
                                id="especialidade"
                                name="especialidade"
                            >
                                <option value="">
                                    Selecione uma disciplina
                                </option>

                                <?php foreach ($disciplinas as $disciplina): ?>
                                    <option
                                        value="<?= e($disciplina) ?>"
                                        <?= $valores['especialidade'] === $disciplina
                                            ? 'selected'
                                            : '' ?>
                                    >
                                        <?= e($disciplina) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <?php if (empty($disciplinas)): ?>
                                <div class="form-text text-warning">
                                    Nenhuma disciplina ativa cadastrada.
                                    Cadastre uma disciplina antes de selecionar
                                    uma especialidade.
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label for="status" class="form-label">
                                Status *
                            </label>

                            <select
                                class="form-select"
                                id="status"
                                name="status"
                                required
                            >
                                <option
                                    value="ativo"
                                    <?= $valores['status'] === 'ativo'
                                        ? 'selected'
                                        : '' ?>
                                >
                                    Ativo
                                </option>

                                <option
                                    value="inativo"
                                    <?= $valores['status'] === 'inativo'
                                        ? 'selected'
                                        : '' ?>
                                >
                                    Inativo
                                </option>
                            </select>
                        </div>

                    </div>

                    <hr class="my-4">

                    <h3 class="form-section-title mb-3">
                        Informações de contato
                    </h3>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label for="email" class="form-label">
                                E-mail
                            </label>

                            <input
                                type="email"
                                class="form-control"
                                id="email"
                                name="email"
                                maxlength="150"
                                value="<?= e($valores['email']) ?>"
                                placeholder="professor@escola.com"
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="telefone" class="form-label">
                                Telefone
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                id="telefone"
                                name="telefone"
                                maxlength="25"
                                value="<?= e($valores['telefone']) ?>"
                                placeholder="(00) 00000-0000"
                            >
                        </div>

                    </div>

                    <p class="text-muted small mt-3 mb-0">
                        * Campos obrigatórios. CPF, especialidade, e-mail e
                        telefone são opcionais.
                    </p>

                    <div class="form-actions d-flex justify-content-end gap-2 mt-4">

                        <a
                            href="<?= BASE_URL ?>/professores/index.php"
                            class="btn btn-outline-secondary"
                        >
                            Cancelar
                        </a>

                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-person-plus"></i>
                            Cadastrar professor
                        </button>

                    </div>

                </form>

            </div>
        </div>

    </main>
</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>
```