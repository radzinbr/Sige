<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
// require_once __DIR__ . '/../../config/auth.php'; // Descomente caso use controle de login

$currentPage = 'professores';

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
}

if (!$id || $id < 1) {
    header('Location: ' . BASE_URL . '/professores/index.php?erro=id_invalido');
    exit;
}

$valores = [
    'nome_completo' => '',
    'cpf' => '',
    'especialidade' => '',
    'email' => '',
    'telefone' => '',
    'status' => 'ativo'
];

$erros = [];
$pdo = null;
$professor = null;
$temUsuario = false;
$disciplinasTextos = [];
$disciplinasAtivas = [];
$turmasAtivas = [];
$atribuicoesAtuais = [];

try {
    $database = new Database();
    $pdo = $database->connect();

    // 1. Carregar professor
    $stmt = $pdo->prepare('SELECT id, nome_completo, cpf, especialidade, email, telefone, status FROM professores WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $professor = $stmt->fetch();

    if (!$professor) {
        header('Location: ' . BASE_URL . '/professores/index.php?erro=nao_encontrado');
        exit;
    }

    foreach ($valores as $campo => $valor) {
        $valores[$campo] = (string) ($professor[$campo] ?? $valor);
    }

    // Verifica se o professor já possui usuário na tabela usuarios
    $stmtCheckUser = $pdo->prepare('SELECT id FROM usuarios WHERE professor_id = :id LIMIT 1');
    $stmtCheckUser->execute(['id' => $id]);
    $temUsuario = (bool) $stmtCheckUser->fetch();

    // 2. Carregar lista de disciplinas textuais para o select de especialidade
    $stmtDiscText = $pdo->query("SELECT nome FROM disciplinas WHERE status = 'ativa' AND excluido_em IS NULL ORDER BY nome ASC");
    $disciplinasTextos = $stmtDiscText->fetchAll(PDO::FETCH_COLUMN);

    // 3. Carregar disciplinas com ID para atribuição de turmas
    $stmtDisc = $pdo->query("SELECT id, nome FROM disciplinas WHERE status = 'ativa' ORDER BY nome ASC");
    $disciplinasAtivas = $stmtDisc->fetchAll();

    // 4. Carregar turmas ativas
    $stmtTurmas = $pdo->query("SELECT id, nome, ano_letivo FROM turmas WHERE status = 'ativa' AND excluido_em IS NULL ORDER BY ano_letivo DESC, nome ASC");
    $turmasAtivas = $stmtTurmas->fetchAll();

    // 5. Carregar atribuições atuais do professor na tabela disciplinas_turmas
    $stmtAtrib = $pdo->prepare("
        SELECT dt.id AS dt_id, t.id AS turma_id, t.nome AS turma_nome, t.ano_letivo, d.id AS disciplina_id, d.nome AS disciplina_nome
        FROM disciplinas_turmas dt
        INNER JOIN turmas t ON t.id = dt.turma_id
        INNER JOIN disciplinas d ON d.id = dt.disciplina_id
        WHERE dt.professor_id = :id
        ORDER BY t.ano_letivo DESC, t.nome ASC, d.nome ASC
    ");
    $stmtAtrib->execute(['id' => $id]);
    $atribuicoesAtuais = $stmtAtrib->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = (string) ($_POST['csrf_token'] ?? '');
        if (!hash_equals($_SESSION['csrf_token'], $token)) {
            $erros[] = 'A sessão do formulário expirou. Atualize a página e tente novamente.';
        }

        // Ações de Atribuição (Adicionar ou Remover)
        $acao = $_POST['acao'] ?? 'atualizar_dados';

        if ($acao === 'remover_atribuicao') {
            $dtIdRemover = filter_input(INPUT_POST, 'dt_id', FILTER_VALIDATE_INT);
            if ($dtIdRemover && empty($erros)) {
                $stmtDel = $pdo->prepare("UPDATE disciplinas_turmas SET professor_id = NULL WHERE id = :dt_id AND professor_id = :prof_id");
                $stmtDel->execute(['dt_id' => $dtIdRemover, 'prof_id' => $id]);

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header('Location: ' . BASE_URL . '/professores/editar.php?id=' . $id . '&sucesso=atribuicao_removida');
                exit;
            }
        } elseif ($acao === 'adicionar_atribuicao') {
            $novaDiscId = filter_input(INPUT_POST, 'nova_disciplina_id', FILTER_VALIDATE_INT);
            $novaTurmaId = filter_input(INPUT_POST, 'nova_turma_id', FILTER_VALIDATE_INT);

            if (!$novaDiscId || !$novaTurmaId) {
                $erros[] = 'Selecione tanto a disciplina quanto a turma para adicionar a atribuição.';
            } else {
                $stmtCheckDt = $pdo->prepare("SELECT id, professor_id FROM disciplinas_turmas WHERE turma_id = :turma_id AND disciplina_id = :disc_id");
                $stmtCheckDt->execute(['turma_id' => $novaTurmaId, 'disc_id' => $novaDiscId]);
                $regDt = $stmtCheckDt->fetch();

                if ($regDt) {
                    if ($regDt['professor_id'] && (int) $regDt['professor_id'] !== (int) $id) {
                        $erros[] = 'Esta turma e disciplina já possuem outro professor atribuído.';
                    } else {
                        $stmtUpDt = $pdo->prepare("UPDATE disciplinas_turmas SET professor_id = :prof_id WHERE id = :dt_id");
                        $stmtUpDt->execute(['prof_id' => $id, 'dt_id' => $regDt['id']]);
                    }
                } else {
                    $stmtInsDt = $pdo->prepare("INSERT INTO disciplinas_turmas (turma_id, disciplina_id, professor_id) VALUES (:turma_id, :disc_id, :prof_id)");
                    $stmtInsDt->execute(['turma_id' => $novaTurmaId, 'disc_id' => $novaDiscId, 'prof_id' => $id]);
                }

                if (empty($erros)) {
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    header('Location: ' . BASE_URL . '/professores/editar.php?id=' . $id . '&sucesso=atribuicao_adicionada');
                    exit;
                }
            }
        } else {
            // Atualização dos dados cadastrais do professor e acesso
            foreach ($valores as $campo => $valor) {
                $valores[$campo] = trim((string) ($_POST[$campo] ?? ''));
            }

            $novaSenha = trim((string) ($_POST['nova_senha'] ?? ''));

            if ($valores['nome_completo'] === '') {
                $erros[] = 'O nome do professor é obrigatório.';
            } elseif (mb_strlen($valores['nome_completo']) > 150) {
                $erros[] = 'O nome deve ter no máximo 150 caracteres.';
            }

            $cpfNumeros = preg_replace('/\D/', '', $valores['cpf']);
            if ($cpfNumeros !== '' && strlen($cpfNumeros) !== 11) {
                $erros[] = 'O CPF deve conter 11 números.';
            }

            if (mb_strlen($valores['especialidade']) > 120) {
                $erros[] = 'A especialidade deve ter no máximo 120 caracteres.';
            }

            if ($valores['email'] !== '' && (!filter_var($valores['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($valores['email']) > 150)) {
                $erros[] = 'Informe um e-mail válido com até 150 caracteres.';
            }

            if (mb_strlen($valores['telefone']) > 25) {
                $erros[] = 'O telefone deve ter no máximo 25 caracteres.';
            }

            if (!in_array($valores['status'], ['ativo', 'inativo'], true)) {
                $erros[] = 'Selecione um status válido.';
            }

            if ($novaSenha !== '' && mb_strlen($novaSenha) < 6) {
                $erros[] = 'A nova senha provisória deve ter pelo menos 6 caracteres.';
            }

            if (($temUsuario || $novaSenha !== '') && $valores['email'] === '') {
                $erros[] = 'O e-mail é obrigatório para professores que possuem ou estão recebendo acesso ao sistema.';
            }

            // Verifica se o e-mail já está em uso por outro usuário
            if (empty($erros) && $valores['email'] !== '') {
                $stmtEmailUser = $pdo->prepare("
                    SELECT id FROM usuarios 
                    WHERE email = :email 
                      AND (professor_id IS NULL OR professor_id != :prof_id) 
                    LIMIT 1
                ");
                $stmtEmailUser->execute([
                    'email'   => $valores['email'],
                    'prof_id' => $id
                ]);
                if ($stmtEmailUser->fetch()) {
                    $erros[] = 'Este e-mail já está sendo utilizado como login por outro usuário.';
                }
            }

            if (empty($erros)) {
                $pdo->beginTransaction();

                $cpfFormatado = $cpfNumeros !== ''
                    ? substr($cpfNumeros, 0, 3) . '.' . substr($cpfNumeros, 3, 3) . '.' . substr($cpfNumeros, 6, 3) . '-' . substr($cpfNumeros, 9, 2)
                    : null;

                // 1. Atualiza os dados na tabela professores
                $sql = 'UPDATE professores SET
                            nome_completo = :nome_completo,
                            cpf = :cpf,
                            especialidade = :especialidade,
                            email = :email,
                            telefone = :telefone,
                            status = :status,
                            atualizado_em = CURRENT_TIMESTAMP
                        WHERE id = :id';

                $stmtUpdate = $pdo->prepare($sql);
                $stmtUpdate->execute([
                    'nome_completo' => $valores['nome_completo'],
                    'cpf'           => $cpfFormatado,
                    'especialidade' => $valores['especialidade'] !== '' ? $valores['especialidade'] : null,
                    'email'         => $valores['email'] !== '' ? $valores['email'] : null,
                    'telefone'      => $valores['telefone'] !== '' ? $valores['telefone'] : null,
                    'status'        => $valores['status'],
                    'id'            => $id
                ]);

                // 2. Sincroniza ou cria o acesso na tabela usuarios
                $stmtBuscaUser = $pdo->prepare("SELECT id FROM usuarios WHERE professor_id = :professor_id LIMIT 1");
                $stmtBuscaUser->execute(['professor_id' => $id]);
                $usuarioExistente = $stmtBuscaUser->fetch();

                if ($usuarioExistente) {
                    if ($novaSenha !== '') {
                        $senhaHash = password_hash($novaSenha, PASSWORD_DEFAULT);
                       $stmtUpdUser = $pdo->prepare("
                            UPDATE usuarios 
                            SET nome = :nome, email = :email, senha = :senha, trocar_senha = 1 
                            WHERE id = :id
                        ");
                        $stmtUpdUser->execute([
                            'nome'  => $valores['nome_completo'],
                            'email' => $valores['email'],
                            'senha' => $senhaHash,
                            'id'    => $usuarioExistente['id']
                        ]);
                    } else {
                        $stmtUpdUser = $pdo->prepare("
                            UPDATE usuarios 
                            SET nome = :nome, email = :email 
                            WHERE id = :id
                        ");
                        $stmtUpdUser->execute([
                            'nome'  => $valores['nome_completo'],
                            'email' => $valores['email'],
                            'id'    => $usuarioExistente['id']
                        ]);
                    }
                } elseif ($novaSenha !== '' && $valores['email'] !== '') {
                    $senhaHash = password_hash($novaSenha, PASSWORD_DEFAULT);
                   $stmtInsUser = $pdo->prepare("
                        INSERT INTO usuarios (nome, email, senha, perfil, professor_id, trocar_senha)
                        VALUES (:nome, :email, :senha, 'professor', :professor_id, 1)
                    ");
                    $stmtInsUser->execute([
                        'nome'         => $valores['nome_completo'],
                        'email'        => $valores['email'],
                        'senha'        => $senhaHash,
                        'professor_id' => $id
                    ]);
                }

                $pdo->commit();

                if ($novaSenha !== '') {
                    $_SESSION['credenciais_professor'] = [
                        'nome'  => $valores['nome_completo'],
                        'email' => $valores['email'],
                        'senha' => $novaSenha
                    ];
                }

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header('Location: ' . BASE_URL . '/professores/index.php?sucesso=atualizado');
                exit;
            }
        }
    }
} catch (PDOException $e) {
    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000') {
        $erros[] = 'Este CPF ou e-mail já está cadastrado para outro registro.';
    } else {
        $erros[] = 'Não foi possível salvar as alterações. Verifique o banco de dados.';
    }
} catch (Exception $e) {
    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $erros[] = 'Não foi possível conectar ao banco de dados.';
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">
    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Editar professor</h1>
            <p class="text-secondary mb-0">Atualize as informações cadastrais, acesso ao sistema e atribuições de turmas.</p>
        </div>

        <a href="<?= BASE_URL ?>/professores/index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Voltar
        </a>
    </div>

    <?php if (isset($_GET['sucesso'])): ?>
        <?php
        $msgSucesso = match ($_GET['sucesso']) {
            'atribuicao_adicionada' => 'Atribuição de turma adicionada com sucesso!',
            'atribuicao_removida' => 'Atribuição de turma removida com sucesso!',
            default => null
        };
        ?>
        <?php if ($msgSucesso): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= e($msgSucesso) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (!empty($erros)): ?>
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                <?php foreach ($erros as $erro): ?>
                    <li><?= e($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($professor): ?>

        <!-- FORMULÁRIO DE DADOS CADASTRAIS E ACESSO -->
        <div class="dashboard-panel mb-4">
            <div class="dashboard-panel-header d-flex justify-content-between align-items-center">
                <h2 class="h5 mb-0">Dados cadastrais</h2>
                <?php if ($temUsuario): ?>
                    <span class="badge text-bg-success"><i class="bi bi-person-check me-1"></i> Possui login ativo</span>
                <?php else: ?>
                    <span class="badge text-bg-warning"><i class="bi bi-person-x me-1"></i> Sem login cadastrado</span>
                <?php endif; ?>
            </div>

            <div class="p-4">
                <form method="POST" action="<?= BASE_URL ?>/professores/editar.php?id=<?= (int) $id ?>">
                    <input type="hidden" name="id" value="<?= (int) $id ?>">
                    <input type="hidden" name="acao" value="atualizar_dados">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="row g-3 mb-4">
                        <div class="col-md-8">
                            <label for="nome_completo" class="form-label">Nome completo *</label>
                            <input type="text" class="form-control" id="nome_completo" name="nome_completo" 
                                   maxlength="150" value="<?= e($valores['nome_completo']) ?>" required>
                        </div>

                        <div class="col-md-4">
                            <label for="cpf" class="form-label">CPF</label>
                            <input type="text" class="form-control" id="cpf" name="cpf" 
                                   maxlength="14" value="<?= e($valores['cpf']) ?>" placeholder="000.000.000-00">
                        </div>

                        <div class="col-md-6">
                            <label for="especialidade" class="form-label">Matéria principal (Especialidade)</label>
                            <select class="form-select" id="especialidade" name="especialidade">
                                <option value="">Selecione uma disciplina</option>
                                <?php foreach ($disciplinasTextos as $disc): ?>
                                    <option value="<?= e($disc) ?>" <?= $valores['especialidade'] === $disc ? 'selected' : '' ?>>
                                        <?= e($disc) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label">E-mail (Login) <?= $temUsuario ? '*' : '' ?></label>
                            <input type="email" class="form-control" id="email" name="email" 
                                   maxlength="150" value="<?= e($valores['email']) ?>" placeholder="professor@sige.edu.br"
                                   <?= $temUsuario ? 'required' : '' ?>>
                        </div>

                        <div class="col-md-6">
                            <label for="telefone" class="form-label">Telefone</label>
                            <input type="text" class="form-control" id="telefone" name="telefone" 
                                   maxlength="25" value="<?= e($valores['telefone']) ?>" placeholder="(00) 00000-0000">
                        </div>

                        <div class="col-md-6">
                            <label for="status" class="form-label">Status *</label>
                            <select class="form-select" id="status" name="status" required>
                                <option value="ativo" <?= $valores['status'] === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                                <option value="inativo" <?= $valores['status'] === 'inativo' ? 'selected' : '' ?>>Inativo</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-section-title mb-3 text-primary">
                        <i class="bi bi-key me-1"></i> Acesso ao Sistema (Redefinir Senha)
                    </div>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label for="nova_senha" class="form-label">
                                <?= $temUsuario ? 'Nova Senha Provisória (Opcional)' : 'Criar Senha de Acesso (Opcional)' ?>
                            </label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="nova_senha" name="nova_senha" 
                                       placeholder="<?= $temUsuario ? 'Deixe em branco para manter a senha atual' : 'Preencha para criar um login para este professor' ?>" 
                                       minlength="6">
                                <button type="button" class="btn btn-outline-secondary" id="btnGerarNovaSenha" title="Gerar senha aleatória">
                                    <i class="bi bi-shuffle me-1"></i> Gerar
                                </button>
                                <button type="button" class="btn btn-outline-secondary" id="btnToggleNovaSenha" title="Mostrar/Ocultar senha">
                                    <i class="bi bi-eye-slash" id="iconToggleNovaSenha"></i>
                                </button>
                            </div>
                            <small class="text-muted">
                                <?= $temUsuario 
                                    ? 'Preencha apenas se o professor esqueceu a senha (mínimo 6 caracteres).' 
                                    : 'Como este professor ainda não possui usuário, preencher este campo criará o login dele.' ?>
                            </small>
                        </div>
                    </div>

                    <div class="form-actions d-flex justify-content-end gap-2 mt-4">
                        <a href="<?= BASE_URL ?>/professores/index.php" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i> Salvar alterações
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- GERENCIAMENTO DE ATRIBUIÇÕES (TURMAS E DISCIPLINAS) -->
        <div class="dashboard-panel">
            <div class="dashboard-panel-header d-flex justify-content-between align-items-center">
                <h2 class="h5 mb-0">Turmas e Disciplinas Atribuídas</h2>
                <span class="badge text-bg-secondary"><?= count($atribuicoesAtuais) ?> ativas</span>
            </div>

            <div class="p-4">
                <div class="table-responsive mb-4">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Turma</th>
                                <th>Ano Letivo</th>
                                <th>Disciplina</th>
                                <th class="text-end">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($atribuicoesAtuais)): ?>
                                <tr>
                                    <td colspan="4" class="text-center py-4 text-secondary">
                                        Este professor ainda não possui turmas ou disciplinas atribuídas.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($atribuicoesAtuais as $atrib): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($atrib['turma_nome']) ?></td>
                                        <td><?= e($atrib['ano_letivo']) ?></td>
                                        <td><?= e($atrib['disciplina_nome']) ?></td>
                                        <td class="text-end">
                                            <form method="POST" action="<?= BASE_URL ?>/professores/editar.php?id=<?= (int) $id ?>" class="d-inline" onsubmit="return confirm('Deseja remover esta atribuição do professor?');">
                                                <input type="hidden" name="id" value="<?= (int) $id ?>">
                                                <input type="hidden" name="acao" value="remover_atribuicao">
                                                <input type="hidden" name="dt_id" value="<?= (int) $atrib['dt_id'] ?>">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Remover atribuição">
                                                    <i class="bi bi-trash"></i> Remover
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Formulário para Adicionar Nova Atribuição -->
                <div class="card bg-light border-0 p-3">
                    <h3 class="h6 fw-bold mb-3 text-primary"><i class="bi bi-plus-circle me-1"></i> Adicionar Nova Atribuição</h3>
                    <form method="POST" action="<?= BASE_URL ?>/professores/editar.php?id=<?= (int) $id ?>">
                        <input type="hidden" name="id" value="<?= (int) $id ?>">
                        <input type="hidden" name="acao" value="adicionar_atribuicao">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label for="nova_disciplina_id" class="form-label">Disciplina *</label>
                                <select class="form-select" id="nova_disciplina_id" name="nova_disciplina_id" required>
                                    <option value="">Selecione a disciplina...</option>
                                    <?php foreach ($disciplinasAtivas as $disc): ?>
                                        <option value="<?= (int) $disc['id'] ?>"><?= e($disc['nome']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-5">
                                <label for="nova_turma_id" class="form-label">Turma *</label>
                                <select class="form-select" id="nova_turma_id" name="nova_turma_id" required>
                                    <option value="">Selecione a turma...</option>
                                    <?php foreach ($turmasAtivas as $turma): ?>
                                        <option value="<?= (int) $turma['id'] ?>">
                                            <?= e($turma['nome']) ?> (<?= e($turma['ano_letivo']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-2">
                                <button type="submit" class="btn btn-success w-100">
                                    <i class="bi bi-check-lg me-1"></i> Atribuir
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

            </div>
        </div>

    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const inputSenha = document.getElementById('nova_senha');
    const btnGerar = document.getElementById('btnGerarNovaSenha');
    const btnToggle = document.getElementById('btnToggleNovaSenha');
    const iconToggle = document.getElementById('iconToggleNovaSenha');

    if (!inputSenha || !btnGerar || !btnToggle) return;

    btnGerar.addEventListener('click', () => {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789@#';
        const array = new Uint32Array(8);
        window.crypto.getRandomValues(array);
        let senha = '';
        for (let i = 0; i < 8; i++) {
            senha += chars[array[i] % chars.length];
        }
        inputSenha.value = senha;
        inputSenha.type = 'text';
        iconToggle.className = 'bi bi-eye-slash';
    });

    btnToggle.addEventListener('click', () => {
        const oculto = inputSenha.type === 'password';
        inputSenha.type = oculto ? 'text' : 'password';
        iconToggle.className = oculto ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
});
</script>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>