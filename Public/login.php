<?php

session_start();

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Se já estiver logado, verifica se precisa trocar a senha antes de ir para a home
if (!empty($_SESSION['usuario_id'])) {
    if (!empty($_SESSION['trocar_senha']) && (int) $_SESSION['trocar_senha'] === 1) {
        header('Location: ' . BASE_URL . '/redefinir_senha.php');
        exit;
    }

    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$erro = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $senha = trim((string) ($_POST['senha'] ?? ''));
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $erro = 'Sessão inválida. Atualize a página e tente novamente.';
    } elseif ($email === '' || $senha === '') {
        $erro = 'Preencha o e-mail e a senha para continuar.';
    } else {
        try {
            $database = new Database();
            $pdo = $database->connect();

            // Incluído trocar_senha na consulta
            $stmt = $pdo->prepare("SELECT id, nome, email, senha, perfil, professor_id, trocar_senha FROM usuarios WHERE email = :email LIMIT 1");
            $stmt->execute(['email' => $email]);
            $usuario = $stmt->fetch();

            if ($usuario && password_verify($senha, $usuario['senha'])) {
                // Previne ataques de Session Fixation
                session_regenerate_id(true);

                // Atribui as credenciais e o perfil à sessão
                $_SESSION['usuario_id'] = (int) $usuario['id'];
                $_SESSION['usuario_nome'] = $usuario['nome'];
                $_SESSION['usuario_perfil'] = $usuario['perfil'];
                $_SESSION['professor_id'] = $usuario['professor_id'] ? (int) $usuario['professor_id'] : null;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $_SESSION['trocar_senha'] = (int) ($usuario['trocar_senha'] ?? 0);

                if ($_SESSION['trocar_senha'] === 1) {
                    header('Location: ' . BASE_URL . '/redefinir_senha.php');
                    exit;
                }

                header('Location: ' . BASE_URL . '/index.php');
                exit;
            } else {
                $erro = 'E-mail ou senha incorretos.';
            }

        } catch (Throwable $e) {
            $erro = $e->getMessage();
        }
    }
    
}
include __DIR__ . '/../views/layouts/header.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>

<body class="bg-light d-flex align-items-center justify-content-center vh-100">

    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5 col-lg-4">

                <div class="text-center mb-4">
                    <h1 class="h3 fw-bold text-primary mb-1">
                        <i class="bi bi-mortarboard-fill me-2"></i><?= e(APP_NAME) ?>
                    </h1>
                    <p class="text-secondary small">Acesse o painel de gerenciamento escolar</p>
                </div>

                <?php if ($erro): ?>
                    <div class="alert alert-danger py-2 text-center small" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($erro) ?>
                    </div>
                <?php endif; ?>

                <div class="dashboard-panel shadow-sm border-0">
                    <div class="p-4">
                        <form method="POST" action="<?= BASE_URL ?>/login.php">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                            <div class="mb-3">
                                <label for="email" class="form-label small fw-semibold">E-mail</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light"><i class="bi bi-envelope"></i></span>
                                    <input type="email" class="form-control" id="email" name="email"
                                        value="<?= e($email) ?>" placeholder="seu.email@escola.com" required autofocus>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="senha" class="form-label small fw-semibold">Senha</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                                    <input type="password" class="form-control" id="senha" name="senha"
                                        placeholder="Sua senha" required>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                                <i class="bi bi-box-arrow-in-right me-1"></i> Entrar no Sistema
                            </button>
                        </form>
                    </div>
                </div>

                <div class="text-center mt-4 text-secondary small">
                    <?= e(APP_NAME) ?> &copy; <?= date('Y') ?> — Versão <?= e(APP_VERSION) ?>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>