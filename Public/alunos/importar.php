<?php

session_start();

// Protege a página exigindo login
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/config.php';

$currentPage = 'alunos';

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

$erro = null;
$sucesso = null;

// Preparação para quando o formulário for enviado
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_FILES['arquivo_pdf']) && $_FILES['arquivo_pdf']['error'] === UPLOAD_ERR_OK) {
        $extensao = strtolower(pathinfo($_FILES['arquivo_pdf']['name'], PATHINFO_EXTENSION));
        
        if ($extensao === 'pdf') {
            // AQUI ENTRARÁ A LÓGICA DE LEITURA DO PDF NO FUTURO (Ex: Smalot/pdfparser)
            // Como requer instalação via Composer, deixaremos um aviso temporário:
            $erro = "O arquivo '{$_FILES['arquivo_pdf']['name']}' foi recebido! A extração de dados do PDF será implementada na próxima etapa com o uso de uma biblioteca de leitura.";
        } else {
            $erro = "Por favor, selecione um arquivo com a extensão .pdf";
        }
    } else {
        $erro = "Ocorreu um erro no upload do arquivo. Tente novamente.";
    }
}

include __DIR__ . '/../../views/layouts/header.php';
include __DIR__ . '/../../views/layouts/sidebar.php';
?>

<main class="content">

    <div class="container-fluid">

        <!-- CABEÇALHO -->
        <div class="page-header d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="fw-bold mb-1">Importar alunos</h1>
                <p class="text-muted mb-0">Cadastre vários alunos através de um arquivo PDF.</p>
            </div>
            <a href="<?= BASE_URL ?>/alunos/index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-2"></i> Voltar
            </a>
        </div>

        <?php if ($erro): ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= e($erro) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
            </div>
        <?php endif; ?>

        <!-- ETAPAS -->
        <div class="import-steps mb-4 d-flex justify-content-between text-center text-md-start">
            <div class="import-step active">
                <div class="import-step-number">1</div>
                <div>
                    <strong class="d-block">Enviar PDF</strong>
                    <small class="text-muted">Selecione o arquivo</small>
                </div>
            </div>

            <div class="import-step opacity-50">
                <div class="import-step-number">2</div>
                <div>
                    <strong class="d-block">Revisar</strong>
                    <small class="text-muted">Conferir alunos</small>
                </div>
            </div>

            <div class="import-step opacity-50">
                <div class="import-step-number">3</div>
                <div>
                    <strong class="d-block">Confirmar</strong>
                    <small class="text-muted">Finalizar importação</small>
                </div>
            </div>
        </div>

        <!-- UPLOAD -->
        <div class="dashboard-panel border-0 shadow-sm">

            <div class="dashboard-panel-header bg-light border-bottom">
                <h5 class="mb-1">Enviar arquivo PDF</h5>
                <small class="text-muted">Selecione um documento contendo os dados dos alunos.</small>
            </div>

            <div class="p-4">
                <form method="POST" enctype="multipart/form-data">
                    
                    <!-- Área visual de Upload -->
                    <div class="pdf-upload-area text-center p-5 border rounded border-2 border-dashed bg-light mb-4">
                        
                        <div class="pdf-upload-icon mb-3 text-primary">
                            <i class="bi bi-file-earmark-pdf" style="font-size: 3rem;"></i>
                        </div>

                        <h5 class="fw-bold">Selecione o arquivo PDF</h5>
                        
                        <p class="text-muted mb-4">
                            Tamanho máximo permitido: 5MB
                        </p>

                        <label for="arquivo_pdf" class="btn btn-primary px-4 py-2">
                            <i class="bi bi-upload me-2"></i> Procurar no computador
                        </label>
                        
                        <input type="file" id="arquivo_pdf" name="arquivo_pdf" class="d-none" accept=".pdf,application/pdf">

                        <div id="arquivoSelecionado" class="text-success fw-semibold mt-3" style="display: none;">
                            <!-- Preenchido via JavaScript -->
                        </div>
                        
                    </div>

                    <!-- INFORMAÇÕES -->
                    <div class="alert alert-info border-0 bg-info bg-opacity-10 text-dark mt-4">
                        <div class="d-flex gap-3 align-items-start">
                            <i class="bi bi-info-circle fs-4 text-info"></i>
                            <div>
                                <strong class="d-block mb-1">Como funciona?</strong>
                                <p class="mb-0 small">
                                    O sistema irá analisar o PDF e identificar os possíveis alunos encontrados. Antes de
                                    cadastrar qualquer aluno, você poderá revisar e selecionar quais registros deseja
                                    importar para o banco de dados.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- BOTÕES -->
                    <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                        <a href="<?= BASE_URL ?>/alunos/index.php" class="btn btn-outline-secondary px-4">
                            Cancelar
                        </a>
                        <button type="submit" class="btn btn-primary px-4" id="btnContinuar" disabled>
                            Continuar <i class="bi bi-arrow-right ms-2"></i>
                        </button>
                    </div>

                </form>
            </div>
        </div>

    </div>

</main>

<script>
// Script para atualizar a interface quando o usuário escolhe um arquivo
document.addEventListener('DOMContentLoaded', function() {
    const inputFicheiro = document.getElementById('arquivo_pdf');
    const labelArquivo = document.getElementById('arquivoSelecionado');
    const btnContinuar = document.getElementById('btnContinuar');

    inputFicheiro.addEventListener('change', function(e) {
        if (e.target.files.length > 0) {
            // Pega o nome do arquivo selecionado
            const nomeArquivo = e.target.files[0].name;
            
            // Mostra o nome na tela
            labelArquivo.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i> Arquivo selecionado: <strong>${nomeArquivo}</strong>`;
            labelArquivo.style.display = 'block';
            
            // Habilita o botão de submit
            btnContinuar.removeAttribute('disabled');
        } else {
            // Se o usuário cancelar a seleção, esconde o texto e desabilita o botão
            labelArquivo.style.display = 'none';
            btnContinuar.setAttribute('disabled', 'disabled');
        }
    });
});
</script>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>