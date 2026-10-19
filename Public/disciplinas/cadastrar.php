
<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$currentPage = "disciplinas";
function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$valores = [
    'nome' => '',
    'descricao' => '',
    'carga_horaria' => '',
    'status' => 'ativa'
];

$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach ($valores as $campo => $valor) {
            $valores[$campo] = trim((string) ($_POST[$campo] ?? ''));
        }

        $token = (string) ($_POST['csrf_token'] ?? '');

        if (!hash_equals($_SESSION['csrf_token'], $token)) {
            $erros[] = 'A sessão do formulário expirou. Atualize a página e tente novamente.';
        }

        // Validar nome
        if ($valores['nome'] === '') {
            $erros[] = 'O nome da disciplina é obrigatório.';
        } elseif (strlen($valores['nome']) > 100) {
            $erros[] = 'O nome deve ter no máximo 100 caracteres.';
        }

        // Validar descrição
        if (strlen($valores['descricao']) > 65535) {
            $erros[] = 'A descrição é muito longa.';
        }

        // Validar carga horária
        if ($valores['carga_horaria'] !== '') {
            $cargaHoraria = filter_var(
                $valores['carga_horaria'],
                FILTER_VALIDATE_INT
            );

            if (
                $cargaHoraria === false ||
                $cargaHoraria < 1 ||
                $cargaHoraria > 65535
            ) {
                $erros[] = 'A carga horária deve ser um número inteiro entre 1 e 65535.';
            }
        }

        // Validar status
        if (!in_array($valores['status'], ['ativa', 'inativa'], true)) {
            $erros[] = 'Selecione um status válido.';
        }

        if (empty($erros)) {
            // Verificar se já existe uma disciplina com esse nome.
            // A comparação segue a collation configurada no banco.
            $stmt = $pdo->prepare(
                'SELECT id
                 FROM disciplinas
                 WHERE nome = :nome
                 LIMIT 1'
            );

            $stmt->execute([
                'nome' => $valores['nome']
            ]);

            if ($stmt->fetch()) {
                $erros[] = 'Já existe uma disciplina com esse nome.';
            } else {
                $sql = 'INSERT INTO disciplinas
                            (nome, descricao, carga_horaria, status)
                        VALUES
                            (:nome, :descricao, :carga_horaria, :status)';

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    'nome' => $valores['nome'],
                    'descricao' => $valores['descricao'] !== ''
                        ? $valores['descricao']
                        : null,
                    'carga_horaria' => $valores['carga_horaria'] !== ''
                        ? (int) $valores['carga_horaria']
                        : null,
                    'status' => $valores['status']
                ]);

                header(
                    'Location: ' . BASE_URL .
                    '/disciplinas/index.php?sucesso=cadastrada'
                );
                exit;
            }
        }
    }
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        $erros[] = 'Já existe uma disciplina com esse nome.';
    } else {
        $erros[] = 'Não foi possível salvar a disciplina. Verifique o banco de dados.';
    }
} catch (Exception $e) {
    $erros[] = 'Não foi possível conectar ao banco de dados.';
}
require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';

?>

<div class="content">

    <div class="page-header">
        <div>
            <h1>Nova disciplina</h1>
            <p>Preencha os dados para cadastrar uma disciplina.</p>
        </div>

        <a
            href="<?= BASE_URL ?>/disciplinas/index.php"
            class="btn btn-outline-secondary"
        >
            <i class="bi bi-arrow-left"></i>
            Voltar
        </a>
    </div>

    <?php if (!empty($erros)): ?>
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                <?php foreach ($erros as $erro): ?>
                    <li><?= e($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="dashboard-panel">

        <div class="dashboard-panel-header">
            <h2 class="h5 mb-0">Informações da disciplina</h2>
        </div>

        <div class="p-4">
            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <div class="form-section-title">
                    Dados gerais
                </div>

                <div class="row g-3">

                    <div class="col-md-8">
                        <label for="nome" class="form-label">
                            Nome da disciplina *
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="nome"
                            name="nome"
                            maxlength="100"
                            value="<?= e($valores['nome']) ?>"
                            placeholder="Ex.: Matemática"
                            required
                        >
                    </div>

                    <div class="col-md-4">
                        <label for="carga_horaria" class="form-label">
                            Carga horária (horas)
                        </label>

                        <input
                            type="number"
                            class="form-control"
                            id="carga_horaria"
                            name="carga_horaria"
                            min="1"
                            max="65535"
                            step="1"
                            value="<?= e($valores['carga_horaria']) ?>"
                            placeholder="Ex.: 80"
                        >

                        <div class="form-text">
                            Campo opcional.
                        </div>
                    </div>

                    <div class="col-12">
                        <label for="descricao" class="form-label">
                            Descrição
                        </label>

                        <textarea
                            class="form-control"
                            id="descricao"
                            name="descricao"
                            rows="4"
                            placeholder="Descreva os conteúdos ou objetivos da disciplina..."
                        ><?= e($valores['descricao']) ?></textarea>

                        <div class="form-text">
                            Campo opcional.
                        </div>
                    </div>

                    <div class="col-md-4">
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
                                value="ativa"
                                <?= $valores['status'] === 'ativa' ? 'selected' : '' ?>
                            >
                                Ativa
                            </option>

                            <option
                                value="inativa"
                                <?= $valores['status'] === 'inativa' ? 'selected' : '' ?>
                            >
                                Inativa
                            </option>
                        </select>
                    </div>

                </div>

                <div class="form-actions mt-4">
                    <a
                        href="<?= BASE_URL ?>/disciplinas/index.php"
                        class="btn btn-outline-secondary"
                    >
                        Cancelar
                    </a>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg"></i>
                        Salvar disciplina
                    </button>
                </div>

            </form>
        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>
