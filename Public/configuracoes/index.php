<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

$currentPage = "configuracoes";

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$usuarioId = (int)($_SESSION['usuario_id'] ?? 1);
$erros = [];
$pdo = null;
$usuario = null;

try {
    $database = new Database();
    $pdo = $database->connect();

    $stmt = $pdo->prepare("SELECT id, nome, email, perfil FROM usuarios WHERE id = :id");
    $stmt->execute(['id' => $usuarioId]);
    $usuario = $stmt->fetch();

    if (!$usuario) {
        $erros[] = "Usuário não encontrado. O banco de dados foi atualizado com a tabela de usuários?";
    }

} catch (Throwable $e) {
    $erros[] = 'Não foi possível carregar os dados do usuário. Verifique se a tabela `usuarios` foi criada.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $usuario) {
    
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    $nome = trim((string) ($_POST['nome'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    
    $senhaAtual = trim((string) ($_POST['senha_atual'] ?? ''));
    $novaSenha = trim((string) ($_POST['nova_senha'] ?? ''));
    $confirmaSenha = trim((string) ($_POST['confirma_senha'] ?? ''));

    if ($nome === '') {
        $erros[] = 'O nome não pode ficar em branco.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Informe um e-mail válido.';
    }

    // Se o usuário preencheu o campo de nova senha, validamos a troca
    $alterarSenha = false;
    if ($novaSenha !== '') {
        $alterarSenha = true;
        
        if ($senhaAtual === '') {
            $erros[] = 'Para trocar a senha, você deve informar sua senha atual.';
        }
        
        if (strlen($novaSenha) < 6) {
            $erros[] = 'A nova senha deve ter pelo menos 6 caracteres.';
        }

        if ($novaSenha !== $confirmaSenha) {
            $erros[] = 'A nova senha e a confirmação não conferem.';
        }
    }

    if (empty($erros) && $pdo !== null) {
        try {
            // Verificar se o email já está em uso por OUTRO usuário
            $stmtEmail = $pdo->prepare("SELECT id FROM usuarios WHERE email = :email AND id != :id");
            $stmtEmail->execute(['email' => $email, 'id' => $usuarioId]);
            if ($stmtEmail->fetch()) {
                $erros[] = 'Este e-mail já está sendo utilizado por outro usuário no sistema.';
            }

            // Se for trocar senha, verificar se a senha atual está correta
            if (empty($erros) && $alterarSenha) {
                $stmtSenha = $pdo->prepare("SELECT senha FROM usuarios WHERE id = :id");
                $stmtSenha->execute(['id' => $usuarioId]);
                $hashBanco = $stmtSenha->fetchColumn();

                if (!password_verify($senhaAtual, $hashBanco)) {
                    $erros[] = 'A senha atual informada está incorreta.';
                }
            }

            if (empty($erros)) {
                $pdo->beginTransaction();

                // Atualiza Dados Básicos
                $stmtUpdate = $pdo->prepare("UPDATE usuarios SET nome = :nome, email = :email WHERE id = :id");
                $stmtUpdate->execute([
                    'nome' => $nome,
                    'email' => $email,
                    'id' => $usuarioId
                ]);

                // Atualiza Senha (se solicitada)
                if ($alterarSenha) {
                    $hashNovaSenha = password_hash($novaSenha, PASSWORD_DEFAULT);
                    $stmtUpdateSenha = $pdo->prepare("UPDATE usuarios SET senha = :senha WHERE id = :id");
                    $stmtUpdateSenha->execute([
                        'senha' => $hashNovaSenha,
                        'id' => $usuarioId
                    ]);
                }

                $pdo->commit();
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header('Location: ' . BASE_URL . '/configuracoes/index.php?sucesso=1');
                exit;
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erros[] = 'Ocorreu um erro interno ao salvar as configurações.';
        }
    } else {
        // Preservar os dados digitados se houver erro
        if ($usuario) {
            $usuario['nome'] = $nome;
            $usuario['email'] = $email;
        }
    }
}

require_once __DIR__ . '/../../views/layouts/header.php';
require_once __DIR__ . '/../../views/layouts/sidebar.php';
?>

<div class="content">

    <div class="page-header">
        <div>
            <h1 class="h3 mb-1">Meu Perfil</h1>
            <p class="text-secondary mb-0">Atualize suas informações de acesso e credenciais de segurança.</p>
        </div>
    </div>

    <?php if (isset($_GET['sucesso'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            Perfil e configurações atualizados com sucesso!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php endif; ?>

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

    <?php if ($usuario): ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <form method="POST" action="<?= BASE_URL ?>/configuracoes/index.php">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="dashboard-panel mb-4">
                        <div class="dashboard-panel-header d-flex justify-content-between align-items-center">
                            <h2 class="h5 mb-0">Dados Pessoais</h2>
                            <span class="badge text-bg-<?= $usuario['perfil'] === 'admin' ? 'primary' : 'success' ?>">
                                Perfil: <?= ucfirst(e($usuario['perfil'])) ?>
                            </span>
                        </div>
                        <div class="p-4">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label for="nome" class="form-label">Nome Completo *</label>
                                    <input type="text" class="form-control" id="nome" name="nome" 
                                           value="<?= e($usuario['nome']) ?>" required>
                                </div>
                                <div class="col-md-12">
                                    <label for="email" class="form-label">E-mail de Acesso *</label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           value="<?= e($usuario['email']) ?>" required>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="dashboard-panel">
                        <div class="dashboard-panel-header">
                            <h2 class="h5 mb-0">Alterar Senha</h2>
                        </div>
                        <div class="p-4">
                            <p class="text-secondary small mb-4">
                                Deixe os campos de senha em branco se não desejar alterá-la.
                            </p>

                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label for="senha_atual" class="form-label">Senha Atual</label>
                                    <input type="password" class="form-control" id="senha_atual" name="senha_atual" 
                                           placeholder="Necessário apenas para trocar a senha">
                                </div>
                                <div class="col-md-6">
                                    <label for="nova_senha" class="form-label">Nova Senha</label>
                                    <input type="password" class="form-control" id="nova_senha" name="nova_senha">
                                    <div class="form-text">Mínimo de 6 caracteres.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="confirma_senha" class="form-label">Confirme a Nova Senha</label>
                                    <input type="password" class="form-control" id="confirma_senha" name="confirma_senha">
                                </div>
                            </div>

                            <div class="form-actions d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-save me-1"></i> Salvar Configurações
                                </button>
                            </div>
                        </div>
                    </div>

                </form>
            </div>
            
            <div class="col-lg-4">
                <div class="dashboard-panel bg-light mb-4">
                    <div class="p-4">
                        <h3 class="h6 fw-bold mb-3"><i class="bi bi-shield-check text-primary me-2"></i>Segurança e Acesso</h3>
                        <p class="text-secondary small">
                            Seu acesso atual define o que você pode visualizar no sistema.
                        </p>
                        <ul class="text-secondary small ps-3 mb-0">
                            <?php if ($usuario['perfil'] === 'admin'): ?>
                                <li class="mb-2">Você possui acesso de <strong>Administrador</strong>. Pode gerenciar alunos, turmas, professores e configurações gerais.</li>
                            <?php else: ?>
                                <li class="mb-2">You have <strong>Professor</strong> access. Your role is restricted to grade and attendance management.</li>
                            <?php endif; ?>
                            <li>Não compartilhe sua senha.</li>
                        </ul>
                    </div>
                </div>

                <?php if ($usuario['perfil'] === 'admin'): ?>
                    <!-- Painel de Atalho para a Virada de Ano Letivo -->
                    <div class="dashboard-panel border-warning">
                        <div class="dashboard-panel-header bg-warning bg-opacity-10 text-warning-emphasis">
                            <h3 class="h6 mb-0"><i class="bi bi-calendar-event me-2"></i>Gerenciamento Anual</h3>
                        </div>
                        <div class="p-4">
                            <p class="text-secondary small mb-3">
                                Encerre o ciclo atual, promova os alunos para as turmas seguintes e prepare o sistema para o próximo ano letivo.
                            </p>
                            <a href="<?= BASE_URL ?>/configuracoes/virada_ano.php" class="btn btn-warning text-dark fw-semibold w-100">
                                <i class="bi bi-arrow-repeat me-1"></i> Ir para Virada de Ano
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../../views/layouts/footer.php'; ?>