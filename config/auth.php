<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';


if (!defined('BASE_URL')) {
    define('BASE_URL', '/SIGE/Public');
}

// 1. Garante que o usuário está logado
if (empty($_SESSION['usuario_id'])) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

/**
 * Restringe o acesso apenas para administradores
 */
function exigirAdmin(): void {
    if (empty($_SESSION['usuario_perfil']) || $_SESSION['usuario_perfil'] !== 'admin') {
        // Redireciona para o dashboard comum ou exibe erro de acesso negado
        header('Location: ' . BASE_URL . '/index.php?erro=acesso_negado');
        exit;
    }
}