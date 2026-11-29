<?php

$currentPage = $currentPage ?? 'inicio';

if (!function_exists('e')) {
    function e($valor): string
    {
        return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

// Dados do usuário logado na sessão
$nomeUsuario = $_SESSION['usuario_nome'] ?? 'Usuário';
$perfilUsuario = $_SESSION['usuario_perfil'] ?? 'Convidado';
$perfilTexto = ($perfilUsuario === 'admin') ? 'Administrador' : 'Professor';
$isAdmin = ($perfilUsuario === 'admin');

// Pega a inicial do nome para o avatar dinâmico
$inicialUsuario = mb_strtoupper(mb_substr($nomeUsuario, 0, 1, 'UTF-8'), 'UTF-8');

?>

<!-- Barra superior para Tablets e Celulares (< 992px) -->
<header class="mobile-topbar d-lg-none">
    <button
        type="button"
        class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1"
        data-bs-toggle="offcanvas"
        data-bs-target="#sidebarMenu"
        aria-controls="sidebarMenu"
        aria-label="Abrir menu"
    >
        <i class="bi bi-list fs-5"></i>
        <span class="d-none d-sm-inline">Menu</span>
    </button>

    <a href="<?= BASE_URL ?>/index.php" class="d-flex align-items-center gap-2 text-decoration-none text-dark">
        <span class="sidebar-logo mobile-logo">
            <i class="bi bi-mortarboard-fill"></i>
        </span>
        <strong class="mb-0">SIGE</strong>
    </a>

    <a
        href="<?= BASE_URL ?>/logout.php"
        class="btn btn-sm btn-outline-danger border-0"
        title="Sair do sistema"
    >
        <i class="bi bi-box-arrow-right fs-5"></i>
    </a>
</header>

<!-- Sidebar fixa no Desktop (>= 992px) e Gaveta Offcanvas em Tablets/Celulares (< 992px) -->
<aside
    class="sidebar offcanvas-lg offcanvas-start"
    data-bs-theme="dark"
    tabindex="-1"
    id="sidebarMenu"
    aria-labelledby="sidebarMenuLabel"
>

    <!-- Logo -->
    <div class="sidebar-header d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center gap-2">
            <div class="sidebar-logo">
                <i class="bi bi-mortarboard-fill"></i>
            </div>
            <div>
                <h5 id="sidebarMenuLabel" class="mb-0">SIGE</h5>
                <small>Gestão acadêmica</small>
            </div>
        </div>

        <button
            type="button"
            class="btn-close btn-close-white d-lg-none"
            data-bs-dismiss="offcanvas"
            data-bs-target="#sidebarMenu"
            aria-label="Fechar menu"
        ></button>
    </div>

    <!-- Menu -->
    <nav class="sidebar-menu flex-grow-1 overflow-auto">

        <span class="menu-title">
            PRINCIPAL
        </span>

        <a
            href="<?= BASE_URL ?>/index.php"
            class="menu-item <?= $currentPage === 'inicio' ? 'active' : '' ?>"
        >
            <i class="bi bi-house"></i>
            <span>Início</span>
        </a>

        <!-- GESTÃO: Exclusivo para Administradores -->
        <?php if ($isAdmin): ?>
            <span class="menu-title">
                GESTÃO
            </span>

            <a
                href="<?= BASE_URL ?>/alunos/index.php"
                class="menu-item <?= $currentPage === 'alunos' ? 'active' : '' ?>"
            >
                <i class="bi bi-people"></i>
                <span>Alunos</span>
            </a>

            <a
                href="<?= BASE_URL ?>/professores/index.php"
                class="menu-item <?= $currentPage === 'professores' ? 'active' : '' ?>"
            >
                <i class="bi bi-person-badge"></i>
                <span>Professores</span>
            </a>

            <a
                href="<?= BASE_URL ?>/turmas/index.php"
                class="menu-item <?= $currentPage === 'turmas' ? 'active' : '' ?>"
            >
                <i class="bi bi-building"></i>
                <span>Turmas</span>
            </a>

            <a
                href="<?= BASE_URL ?>/disciplinas/index.php"
                class="menu-item <?= $currentPage === 'disciplinas' ? 'active' : '' ?>"
            >
                <i class="bi bi-book"></i>
                <span>Disciplinas</span>
            </a>
        <?php endif; ?>

        <!-- ACADÊMICO: Visível para Admin e Professores -->
        <span class="menu-title">
            ACADÊMICO
        </span>

        <a
            href="<?= BASE_URL ?>/chamadas/index.php"
            class="menu-item <?= $currentPage === 'chamadas' ? 'active' : '' ?>"
        >
            <i class="bi bi-calendar-check"></i>
            <span>Chamadas</span>
        </a>

        <a
            href="<?= BASE_URL ?>/presencas/index.php"
            class="menu-item <?= $currentPage === 'presencas' ? 'active' : '' ?>"
        >
            <i class="bi bi-check2-square"></i>
            <span>Presenças / Faltas</span>
        </a>

        <a
            href="<?= BASE_URL ?>/avaliacoes/index.php"
            class="menu-item <?= $currentPage === 'avaliacoes' ? 'active' : '' ?>"
        >
            <i class="bi bi-journal-text"></i>
            <span>Avaliações / Notas</span>
        </a>

        <a
            href="<?= BASE_URL ?>/matriculas/index.php"
            class="menu-item <?= $currentPage === 'matriculas' ? 'active' : '' ?>"
        >
            <i class="bi bi-mortarboard"></i>
            <span>Matrículas</span>
        </a>

        <!-- SISTEMA: Relatórios para ambos, Configurações só para Admin -->
        <span class="menu-title">
            SISTEMA
        </span>

        <a
            href="<?= BASE_URL ?>/relatorios/index.php"
            class="menu-item <?= $currentPage === 'relatorios' ? 'active' : '' ?>"
        >
            <i class="bi bi-bar-chart"></i>
            <span>Relatórios</span>
        </a>

        <?php if ($isAdmin): ?>
            <a
                href="<?= BASE_URL ?>/configuracoes/index.php"
                class="menu-item <?= $currentPage === 'configuracoes' ? 'active' : '' ?>"
            >
                <i class="bi bi-gear"></i>
                <span>Configurações</span>
            </a>
        <?php endif; ?>

    </nav>

    <!-- Usuário e Logout -->
    <div class="sidebar-user d-flex justify-content-between align-items-center mt-auto">
        <div class="d-flex align-items-center gap-2 overflow-hidden">
            <div class="user-avatar flex-shrink-0">
                <?= e($inicialUsuario) ?>
            </div>
            <div class="user-info text-truncate">
                <strong class="d-block text-truncate" title="<?= e($nomeUsuario) ?>"><?= e($nomeUsuario) ?></strong>
                <small class="text-white-50"><?= e($perfilTexto) ?></small>
            </div>
        </div>

        <a
            href="<?= BASE_URL ?>/logout.php"
            class="btn btn-sm btn-outline-danger border-0 flex-shrink-0"
            title="Sair do sistema"
        >
            <i class="bi bi-box-arrow-right fs-5"></i>
        </a>
    </div>

</aside>    