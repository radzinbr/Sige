<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'professores';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$valores = [
    'nome_completo' => '',
    'cpf'           => '',
    'email'         => '',
    'telefone'      => '',
    'especialidade' => '',
    'status'        => 'ativo',
    'senha'         => '',
    'disciplina_id' => '',
    'turma_id'      => ''
];

$disciplinasAtivas = [];
$turmasAtivas = [];
$erros = [];
$pdo = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    // Carregar disciplinas ativas
    $stmtDisciplinas = $pdo->query("
        SELECT id, nome
        FROM disciplinas
        WHERE status = 'ativa' AND excluido_em IS NULL
        ORDER BY nome ASC
    ");
    $disciplinasAtivas = $stmtDisciplinas->fetchAll();

    // Carregar turmas ativas
    $stmtTurmas = $pdo->query("
        SELECT id, nome, ano_letivo
        FROM turmas
        WHERE status = 'ativa' AND excluido_em IS NULL
        ORDER BY ano_letivo DESC, nome ASC
    ");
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
    } elseif (mb_strlen($valores['nome_completo']) > 150) {
        $erros[] = 'O nome completo deve ter no máximo 150 caracteres.';
    }

    $cpfNumeros = preg_replace('/\D/', '', $valores['cpf']);
    if ($cpfNumeros !== '' && strlen($cpfNumeros) !== 11) {
        $erros[] = 'O CPF deve conter 11 números.';
    }

    if (mb_strlen($valores['telefone']) > 25) {
        $erros[] = 'O telefone deve ter no máximo 25 caracteres.';
    }

    if (mb_strlen($valores['especialidade']) > 120) {
        $erros[] = 'A especialidade deve ter no máximo 120 caracteres.';
    }

    if ($valores['email'] === '') {
        $erros[] = 'O e-mail é obrigatório, pois será usado como login do professor.';
    } elseif (!filter_var($valores['email'], FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Informe um endereço de e-mail válido.';
    } elseif (mb_strlen($valores['email']) > 150) {
        $erros[] = 'O e-mail deve ter no máximo 150 caracteres.';
    }

    if ($valores['senha'] === '') {
        $erros[] = 'Informe ou gere uma senha inicial para o acesso do professor.';
    } elseif (mb_strlen($valores['senha']) < 6) {
        $erros[] = 'A senha inicial deve ter pelo menos 6 caracteres.';
    }

    if (!in_array($valores['status'], ['ativo', 'inativo'], true)) {
        $erros[] = 'Selecione uma situação inicial válida.';
    }

    $disciplinaId = $valores['disciplina_id'] !== '' ? filter_var($valores['disciplina_id'], FILTER_VALIDATE_INT) : null;
    $turmaId = $valores['turma_id'] !== '' ? filter_var($valores['turma_id'], FILTER_VALIDATE_INT) : null;

    if (($disciplinaId && !$turmaId) || (!$disciplinaId && $turmaId)) {
        $erros[] = 'Para realizar a atribuição automática, selecione tanto a disciplina quanto a turma, ou deixe ambas em branco.';
    }

    // Verifica se o e-mail já está em uso na tabela usuarios
    if (empty($erros) && $pdo !== null) {
        $stmtEmail = $pdo->prepare('SELECT id FROM usuarios WHERE email = :email LIMIT 1');
        $stmtEmail->execute(['email' => $valores['email']]);
        if ($stmtEmail->fetch()) {
            $erros[] = 'Já existe um usuário cadastrado com este e-mail de login.';
        }
    }

    // Verifica se a combinação turma + disciplina já está ocupada por outro professor
    $regDtExistente = null;
    if (empty($erros) && $pdo !== null && $disciplinaId && $turmaId) {
        $stmtCheckDt = $pdo->prepare('
            SELECT id, professor_id
            FROM disciplinas_turmas
            WHERE turma_id = :turma_id AND disciplina_id = :disc_id
            LIMIT 1
        ');
        $stmtCheckDt->execute([
            'turma_id' => $turmaId,
            'disc_id'  => $disciplinaId
        ]);
        $regDtExistente = $stmtCheckDt->fetch();

        if ($regDtExistente && !empty($regDtExistente['professor_id'])) {
            $erros[] = 'Esta turma e disciplina já possuem outro professor atribuído.';
        }
    }

    if (empty($erros) && $pdo !== null) {
        try {
            $pdo->beginTransaction();

            $cpfFormatado = $cpfNumeros !== ''
                ? substr($cpfNumeros, 0, 3) . '.' . substr($cpfNumeros, 3, 3) . '.' . substr($cpfNumeros, 6, 3) . '-' . substr($cpfNumeros, 9, 2)
                : null;

            $especialidadeFinal = $valores['especialidade'];
            if ($especialidadeFinal === '' && $disciplinaId) {
                foreach ($disciplinasAtivas as $d) {
                    if ((int) $d['id'] === (int) $disciplinaId) {
                        $especialidadeFinal = $d['nome'];
                        break;
                    }
                }
            }

            // 1. Inserir Professor
            $sqlProfessor = "INSERT INTO professores (
                                nome_completo, cpf, email, telefone, especialidade, status
                             ) VALUES (
                                :nome_completo, :cpf, :email, :telefone, :especialidade, :status
                             )";

            $stmtProf = $pdo->prepare($sqlProfessor);
            $stmtProf->execute([
                'nome_completo' => $valores['nome_completo'],
                'cpf'           => $cpfFormatado,
                'email'         => $valores['email'],
                'telefone'      => $valores['telefone'] !== '' ? $valores['telefone'] : null,
                'especialidade' => $especialidadeFinal !== '' ? $especialidadeFinal : null,
                'status'        => $valores['status']
            ]);

            $professorId = (int) $pdo->lastInsertId();

            // 2. Criar Usuário vinculado ao Professor
            $senhaHash = password_hash($valores['senha'], PASSWORD_DEFAULT);

            $sqlUsuario = "INSERT INTO usuarios (
                                nome, email, senha, perfil, professor_id, trocar_senha
                           ) VALUES (
                                :nome, :email, :senha, 'professor', :professor_id, 1
                           )";

            $stmtUser = $pdo->prepare($sqlUsuario);
            $stmtUser->execute([
                'nome'         => $valores['nome_completo'],
                'email'        => $valores['email'],
                'senha'        => $senhaHash,
                'professor_id' => $professorId
            ]);

            // 3. Vincular disciplina e turma em disciplinas_turmas (se selecionadas)
            if ($disciplinaId && $turmaId) {
                if ($regDtExistente) {
                    $stmtUpDt = $pdo->prepare('
                        UPDATE disciplinas_turmas
                        SET professor_id = :professor_id
                        WHERE id = :dt_id
                    ');
                    $stmtUpDt->execute([
                        'professor_id' => $professorId,
                        'dt_id'        => (int) $regDtExistente['id']
                    ]);
                } else {
                    $stmtDt = $pdo->prepare('
                        INSERT INTO disciplinas_turmas (turma_id, disciplina_id, professor_id)
                        VALUES (:turma_id, :disciplina_id, :professor_id)
                    ');
                    $stmtDt->execute([
                        'turma_id'      => $turmaId,
                        'disciplina_id' => $disciplinaId,
                        'professor_id'  => $professorId
                    ]);
                }
            }

            $pdo->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            // Guarda os dados de acesso na sessão para exibir uma única vez na listagem
            $_SESSION['credenciais_professor'] = [
                'nome'  => $valores['nome_completo'],
                'email' => $valores['email'],
                'senha' => $valores['senha']
            ];

            header('Location: ' . BASE_URL . '/professores/index.php?sucesso=cadastrado');
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                $erros[] = 'Já existe um professor cadastrado com este CPF ou e-mail.';
            } else {
                $erros[] = 'Erro no banco de dados ao salvar o professor e seu usuário.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Ocorreu um erro inesperado ao processar o cadastro.';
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
                <h1 class="h3 fw-bold mb-1">Cadastrar professor</h1>
                <p class="text-muted small mb-0">
                    Insira os dados profissionais, crie o acesso ao sistema e atribua opcionalmente uma turma.
                </p>
            </div>

            <a href="<?= BASE_URL ?>/professores/index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Voltar
            </a>
        </div>

        <!-- MENSAGENS DE ERRO -->
        <?php if (!empty($erros)): ?>
            <div class="alert alert-danger" role="alert">
                <strong>Ocorreram problemas:</strong>
                <ul class="mb-0 mt-2 ps-3">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= e($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- FORMULÁRIO DE CADASTRO -->
        <div class="dashboard-panel">
            <div class="dashboard-panel-header">
                <h2 class="h5 mb-0">Formulário de Cadastro</h2>
            </div>

            <div class="p-3 p-md-4">
                <form method="POST" action="<?= BASE_URL ?>/professores/cadastrar.php">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="form-section-title mb-3">Informações Pessoais e Profissionais</div>
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6">
                            <label for="nome_completo" class="form-label">Nome completo *</label>
                            <input
                                type="text"
                                class="form-control"
                                id="nome_completo"
                                name="nome_completo"
                                value="<?= e($valores['nome_completo']) ?>"
                                maxlength="150"
                                required
                            >
                        </div>

                        <div class="col-12 col-sm-6 col-md-3">
                            <label for="cpf" class="form-label">CPF</label>
                            <input
                                type="text"
                                class="form-control"
                                id="cpf"
                                name="cpf"
                                inputmode="numeric"
                                value="<?= e($valores['cpf']) ?>"
                                placeholder="000.000.000-00"
                                maxlength="14"
                            >
                        </div>

                        <div class="col-12 col-sm-6 col-md-3">
                            <label for="status" class="form-label">Situação inicial *</label>
                            <select class="form-select" id="status" name="status" required>
                                <option value="ativo" <?= $valores['status'] === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                                <option value="inativo" <?= $valores['status'] === 'inativo' ? 'selected' : '' ?>>Inativo</option>
                            </select>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="telefone" class="form-label">Telefone</label>
                            <input
                                type="text"
                                class="form-control"
                                id="telefone"
                                name="telefone"
                                inputmode="tel"
                                value="<?= e($valores['telefone']) ?>"
                                placeholder="(00) 00000-0000"
                                maxlength="25"
                            >
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="especialidade" class="form-label">Especialidade</label>
                            <input
                                type="text"
                                class="form-control"
                                id="especialidade"
                                name="especialidade"
                                list="listaEspecialidades"
                                value="<?= e($valores['especialidade']) ?>"
                                placeholder="Ex: Matemática"
                                maxlength="120"
                            >
                            <datalist id="listaEspecialidades">
                                <?php foreach ($disciplinasAtivas as $d): ?>
                                    <option value="<?= e($d['nome']) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>

                    <div class="form-section-title mb-3 text-primary">
                        <i class="bi bi-person-lock me-1"></i> Acesso ao Sistema (Usuário)
                    </div>
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6">
                            <label for="email" class="form-label">E-mail (Login de acesso) *</label>
                            <input
                                type="email"
                                class="form-control"
                                id="email"
                                name="email"
                                value="<?= e($valores['email']) ?>"
                                placeholder="professor@sige.edu.br"
                                maxlength="150"
                                required
                            >
                            <small class="text-muted d-block mt-1">
                                Este e-mail será utilizado para entrar no sistema.
                            </small>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="senha" class="form-label">Senha inicial *</label>
                            <div class="input-group">
                                <input
                                    type="text"
                                    class="form-control"
                                    id="senha"
                                    name="senha"
                                    value="<?= e($valores['senha']) ?>"
                                    placeholder="Mínimo 6 caracteres"
                                    minlength="6"
                                    autocomplete="new-password"
                                    required
                                >
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary"
                                    id="btnGerarSenha"
                                    title="Gerar senha aleatória"
                                >
                                    <i class="bi bi-shuffle"></i>
                                    <span class="d-none d-sm-inline ms-1">Gerar</span>
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary"
                                    id="btnToggleSenha"
                                    title="Mostrar ou ocultar senha"
                                    aria-label="Mostrar ou ocultar senha"
                                >
                                    <i class="bi bi-eye-slash" id="iconToggleSenha"></i>
                                </button>
                            </div>
                            <small class="text-muted d-block mt-1">
                                Clique em <strong>Gerar</strong> para criar uma senha automática.
                            </small>
                        </div>
                    </div>

                    <div class="form-section-title mb-3 text-primary">
                        <i class="bi bi-journal-bookmark me-1"></i> Atribuição Automática de Aula (Opcional)
                    </div>
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6">
                            <label for="disciplina_id" class="form-label">Disciplina</label>
                            <select class="form-select" id="disciplina_id" name="disciplina_id">
                                <option value="">Nenhuma disciplina por enquanto</option>
                                <?php foreach ($disciplinasAtivas as $d): ?>
                                    <option value="<?= (int) $d['id'] ?>" <?= (string) $valores['disciplina_id'] === (string) $d['id'] ? 'selected' : '' ?>>
                                        <?= e($d['nome']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="turma_id" class="form-label">Turma</label>
                            <select class="form-select" id="turma_id" name="turma_id">
                                <option value="">Nenhuma turma por enquanto</option>
                                <?php foreach ($turmasAtivas as $t): ?>
                                    <option value="<?= (int) $t['id'] ?>" <?= (string) $valores['turma_id'] === (string) $t['id'] ? 'selected' : '' ?>>
                                        <?= e($t['nome']) ?> (<?= e($t['ano_letivo']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-actions d-flex justify-content-end gap-2 pt-3 border-top">
                        <a href="<?= BASE_URL ?>/professores/index.php" class="btn btn-outline-secondary">
                            Cancelar
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-1"></i> Salvar professor
                        </button>
                    </div>

                </form>
            </div>
        </div>

    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const inputSenha = document.getElementById('senha');
    const btnGerar = document.getElementById('btnGerarSenha');
    const btnToggle = document.getElementById('btnToggleSenha');
    const iconToggle = document.getElementById('iconToggleSenha');

    function gerarSenhaAleatoria(tamanho = 8) {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789@#';
        let senha = '';
        const array = new Uint32Array(tamanho);
        window.crypto.getRandomValues(array);
        for (let i = 0; i < tamanho; i++) {
            senha += chars[array[i] % chars.length];
        }
        return senha;
    }

    if (inputSenha && btnGerar && btnToggle && iconToggle) {
        if (inputSenha.value === '') {
            inputSenha.value = gerarSenhaAleatoria(8);
        }

        btnGerar.addEventListener('click', () => {
            inputSenha.value = gerarSenhaAleatoria(8);
            inputSenha.type = 'text';
            iconToggle.className = 'bi bi-eye-slash';
        });

        btnToggle.addEventListener('click', () => {
            const oculto = inputSenha.type === 'password';
            inputSenha.type = oculto ? 'text' : 'password';
            iconToggle.className = oculto ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    }

    // Máscara de CPF
    const inputCpf = document.getElementById('cpf');
    if (inputCpf) {
        inputCpf.addEventListener('input', (e) => {
            let v = e.target.value.replace(/\D/g, '').slice(0, 11);
            if (v.length > 9) {
                v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/, '$1.$2.$3-$4');
            } else if (v.length > 6) {
                v = v.replace(/(\d{3})(\d{3})(\d{1,3})/, '$1.$2.$3');
            } else if (v.length > 3) {
                v = v.replace(/(\d{3})(\d{1,3})/, '$1.$2');
            }
            e.target.value = v;
        });
    }

    // Máscara de Telefone (fixo e celular)
    const inputTel = document.getElementById('telefone');
    if (inputTel) {
        inputTel.addEventListener('input', (e) => {
            let v = e.target.value.replace(/\D/g, '').slice(0, 11);
            if (v.length > 10) {
                v = v.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
            } else if (v.length > 6) {
                v = v.replace(/(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
            } else if (v.length > 2) {
                v = v.replace(/(\d{2})(\d{0,5})/, '($1) $2');
            }
            e.target.value = v;
        });
    }
});
</script>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>