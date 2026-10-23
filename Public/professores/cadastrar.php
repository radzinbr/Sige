<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
// require_once __DIR__ . '/../../config/auth.php'; // Descomente caso use controle de login

$currentPage = "professores";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$valores = [
    'nome_completo' => '',
    'cpf' => '',
    'email' => '',
    'telefone' => '',
    'especialidade' => '',
    'status' => 'ativo',
    'disciplina_id' => '', // Opcional para associação automática
    'turma_id' => ''      // Opcional para associação automática
];

$disciplinasAtivas = [];
$turmasAtivas = [];
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Carregar disciplinas ativas
    $stmtDisciplinas = $pdo->query("SELECT id, nome FROM disciplinas WHERE status = 'ativa' ORDER BY nome ASC");
    $disciplinasAtivas = $stmtDisciplinas->fetchAll();

    // Carregar turmas ativas
    $stmtTurmas = $pdo->query("SELECT id, nome, ano_letivo FROM turmas WHERE status = 'ativa' AND excluido_em IS NULL ORDER BY ano_letivo DESC, nome ASC");
    $turmasAtivas = $stmtTurmas->fetchAll();

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar as disciplinas e turmas para associação.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $valorPadrao) {
        $valores[$campo] = trim((string) ($_POST[$campo] ?? $valorPadrao));
    }

    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if ($valores['nome_completo'] === '') {
        $erros[] = 'O nome completo do professor é obrigatório.';
    }

    $disciplinaId = !empty($valores['disciplina_id']) ? (int)$valores['disciplina_id'] : null;
    $turmaId = !empty($valores['turma_id']) ? (int)$valores['turma_id'] : null;

    // Regra lógica: Se preencher turma, precisa preencher disciplina (e vice-versa, para fazer sentido na tabela ponte)
    if (($disciplinaId && !$turmaId) || (!$disciplinaId && $turmaId)) {
        $erros[] = 'Para realizar a atribuição automática, selecione tanto a disciplina quanto a turma, ou deixe ambas em branco.';
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $pdo->beginTransaction();

            // 1. Inserir Professor
            $sqlProfessor = "INSERT INTO professores (
                                nome_completo, cpf, email, telefone, especialidade, status
                             ) VALUES (
                                :nome_completo, :cpf, :email, :telefone, :especialidade, :status
                             )";
            
            $stmtProf = $pdo->prepare($sqlProfessor);
            $stmtProf->execute([
                'nome_completo' => $valores['nome_completo'],
                'cpf' => $valores['cpf'] !== '' ? $valores['cpf'] : null,
                'email' => $valores['email'] !== '' ? $valores['email'] : null,
                'telefone' => $valores['telefone'] !== '' ? $valores['telefone'] : null,
                'especialidade' => $valores['especialidade'] !== '' ? $valores['especialidade'] : null,
                'status' => $valores['status']
            ]);

            $professorId = $pdo->lastInsertId();

            // 2. Se disciplina e turma foram escolhidas, criar o vínculo em disciplinas_turmas
            if ($disciplinaId && $turmaId) {
                // Preenche o campo textual "especialidade" com o nome da disciplina se estiver vazio
                if ($valores['especialidade'] === '') {
                    foreach ($disciplinasAtivas as $d) {
                        if ((int)$d['id'] === $disciplinaId) {
                            $pdo->prepare("UPDATE professores SET especialidade = :esp WHERE id = :id")
                                ->execute(['esp' => $d['nome'], 'id' => $professorId]);
                            break;
                        }
                    }
                }

                $sqlDt = "INSERT INTO disciplinas_turmas (turma_id, disciplina_id, professor_id) 
                          VALUES (:turma_id, :disciplina_id, :professor_id)";
                
                $stmtDt = $pdo->prepare($sqlDt);
                $stmtDt->execute([
                    'turma_id' => $turmaId,
                    'disciplina_id' => $disciplinaId,
                    'professor_id' => $professorId
                ]);
            }

            $pdo->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/professores/index.php?sucesso=cadastrado');
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                $erros[] = 'Já existe um professor cadastrado com este CPF ou esta atribuição de turma/disciplina já possui um professor fixo.';
            } else {
                $erros[] = 'Erro no banco de dados ao salvar o professor.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Ocorreu um erro inesperado ao processar o cadastro.';
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Cadastrar Professor</h1>
            <p class="text-secondary mb-0">Insira os dados profissionais e atribua opcionalmente a uma turma e disciplina.</p>
        </div>

        <a href="<?= BASE_URL ?>/professores/index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Voltar
        </a>
    </div>

    <?php if (!empty($erros)): ?>
        <div class="alert alert-danger" role="alert">
            <strong>Ocorreram problemas:</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($erros as $erro): ?>
                    <li><?= e($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="dashboard-panel">
        <div class="dashboard-panel-header">
            <h2 class="h5 mb-0">Formulário de Cadastro</h2>
        </div>

        <div class="p-4">
            <form method="POST" action="<?= BASE_URL ?>/professores/cadastrar.php">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <div class="form-section-title mb-3">Informações Pessoais e Profissionais</div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="nome_completo" class="form-label">Nome Completo *</label>
                        <input type="text" class="form-control" id="nome_completo" name="nome_completo" 
                               value="<?= e($valores['nome_completo']) ?>" required maxlength="150">
                    </div>

                    <div class="col-md-3">
                        <label for="cpf" class="form-label">CPF</label>
                        <input type="text" class="form-control" id="cpf" name="cpf" 
                               value="<?= e($valores['cpf']) ?>" placeholder="000.000.000-00" maxlength="14">
                    </div>

                    <div class="col-md-3">
                        <label for="status" class="form-label">Situação Inicial *</label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="ativo" <?= $valores['status'] === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                            <option value="inativo" <?= $valores['status'] === 'inativo' ? 'selected' : '' ?>>Inativo</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label for="telefone" class="form-label">Telefone</label>
                        <input type="text" class="form-control" id="telefone" name="telefone" 
                               value="<?= e($valores['telefone']) ?>" placeholder="(00) 00000-0000" maxlength="25">
                    </div>

                    <div class="col-md-4">
                        <label for="email" class="form-label">E-mail</label>
                        <input type="email" class="form-control" id="email" name="email" 
                               value="<?= e($valores['email']) ?>" placeholder="professor@email.com" maxlength="150">
                    </div>

                    <div class="col-md-4">
                        <label for="especialidade" class="form-label">Especialidade (Texto)</label>
                        <input type="text" class="form-control" id="especialidade" name="especialidade" 
                               value="<?= e($valores['especialidade']) ?>" placeholder="Ex: Matemática" maxlength="120">
                    </div>
                </div>

                <div class="form-section-title mb-3 text-primary">Atribuição Automática de Aula (Opcional)</div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="disciplina_id" class="form-label">Disciplina</label>
                        <select class="form-select" id="disciplina_id" name="disciplina_id">
                            <option value="">Nenhuma disciplina por enquanto</option>
                            <?php foreach ($disciplinasAtivas as $d): ?>
                                <option value="<?= (int)$d['id'] ?>" <?= $valores['disciplina_id'] == $d['id'] ? 'selected' : '' ?>>
                                    <?= e($d['nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="turma_id" class="form-label">Turma</label>
                        <select class="form-select" id="turma_id" name="turma_id">
                            <option value="">Nenhuma turma por enquanto</option>
                            <?php foreach ($turmasAtivas as $t): ?>
                                <option value="<?= (int)$t['id'] ?>" <?= $valores['turma_id'] == $t['id'] ? 'selected' : '' ?>>
                                    <?= e($t['nome']) ?> (<?= e($t['ano_letivo']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    
                    </div>
                </div>

                <div class="form-actions d-flex justify-content-end gap-2 mt-4">
                    <a href="<?= BASE_URL ?>/professores/index.php" class="btn btn-outline-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save me-1"></i> Salvar Professor e Atribuição
                    </button>
                </div>

            </form>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>