<?php

session_start();

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

// Compatível com diferentes nomes de chave de sessão de login
$usuarioId = $_SESSION['usuario_id']
    ?? ($_SESSION['user_id']
    ?? ($_SESSION['usuario']['id'] ?? null));

if (!$usuarioId) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// Se não precisa trocar a senha, manda para a página inicial
if (empty($_SESSION['trocar_senha'])) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $novaSenha = (string) ($_POST['nova_senha'] ?? '');
    $confirmarSenha = (string) ($_POST['confirmar_senha'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erros[] = 'Sessão inválida. Atualize a página e tente novamente.';
    }

    if (mb_strlen($novaSenha) < 6) {
        $erros[] = 'A nova senha deve ter pelo menos 6 caracteres.';
    }

    if ($novaSenha !== $confirmarSenha) {
        $erros[] = 'A confirmação de senha não confere com a nova senha.';
    }

    if (empty($erros)) {
        try {
            $database = new Database();
            $pdo = $database->connect();

            $stmt = $pdo->prepare('SELECT id, senha FROM usuarios WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $usuarioId]);
            $usuario = $stmt->fetch();

            if (!$usuario) {
                session_destroy();
                header('Location: ' . BASE_URL . '/login.php');
                exit;
            }

            // Impede reutilizar a mesma senha temporária
            if (password_verify($novaSenha, $usuario['senha'])) {
                $erros[] = 'A nova senha não pode ser igual à senha temporária.';
            } else {
                $novoHash = password_hash($novaSenha, PASSWORD_DEFAULT);

                $stmtUpdate = $pdo->prepare('
                    UPDATE usuarios
                    SET senha = :senha, trocar_senha = 0
                    WHERE id = :id
                ');
                $stmtUpdate->execute([
                    'senha' => $novoHash,
                    'id'    => $usuarioId
                ]);

                session_regenerate_id(true);
                $_SESSION['trocar_senha'] = 0;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: ' . BASE_URL . '/index.php?sucesso=senha_redefinida');
                exit;
            }
        } catch (Throwable $ex) {
            $erros[] = 'Não foi possível atualizar a senha. Tente novamente.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Redefinir Senha - SIGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5 col-lg-4">
            <div class="card shadow-sm border-0">
                <div class="card-body p-4">
                    <div class="text-center mb-4">
                        <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 56px; height: 56px;">
                            <i class="bi bi-shield-lock fs-3"></i>
                        </div>
                        <h1 class="h4 fw-bold mb-1">Redefinir Senha</h1>
                        <p class="text-muted small mb-0">
                            Você entrou com uma senha temporária. Crie uma nova senha pessoal para continuar.
                        </p>
                    </div>

                    <?php if (!empty($erros)): ?>
                        <div class="alert alert-danger py-2 small" role="alert">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($erros as $erro): ?>
                                    <li><?= e($erro) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                        <div class="mb-3">
                            <label for="nova_senha" class="form-label">Nova senha *</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="nova_senha" name="nova_senha"
                                       placeholder="Mínimo 6 caracteres" required minlength="6" autofocus>
                                <button class="btn btn-outline-secondary" type="button" data-toggle-senha="nova_senha">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="confirmar_senha" class="form-label">Confirmar nova senha *</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="confirmar_senha" name="confirmar_senha"
                                       placeholder="Repita a nova senha" required minlength="6">
                                <button class="btn btn-outline-secondary" type="button" data-toggle-senha="confirmar_senha">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 mb-3">
                            <i class="bi bi-check-lg me-1"></i> Salvar nova senha
                        </button>

                        <div class="text-center">
                            <a href="<?= BASE_URL ?>/logout.php" class="text-decoration-none small text-secondary">
                                <i class="bi bi-box-arrow-left me-1"></i> Sair da conta
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('[data-toggle-senha]').forEach((btn) => {
    btn.addEventListener('click', () => {
        const input = document.getElementById(btn.getAttribute('data-toggle-senha'));
        const icon = btn.querySelector('i');
        const oculto = input.type === 'password';
        input.type = oculto ? 'text' : 'password';
        icon.className = oculto ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
});
</script>

</body>
</html>