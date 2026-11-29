<?php

session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

exigirAdmin();

$currentPage = 'alunos';

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Gera e envia para download a planilha modelo (.xlsx) pré-configurada.
 */
function baixarModeloExcelAlunos(): void
{
    $cabecalhos = [
        'nome_completo',
        'data_nascimento',
        'cpf',
        'rg',
        'sexo',
        'email',
        'telefone',
        'cep',
        'logradouro',
        'numero',
        'bairro',
        'cidade',
        'estado',
        'status'
    ];

    $linhasExemplo = [
        [
            'Ana Clara Souza',
            '2010-04-18',
            '123.456.789-01',
            '12.345.678-9',
            'F',
            'ana.souza@email.com',
            '(12) 99123-4567',
            '11660-000',
            'Rua das Flores',
            '120',
            'Centro',
            'Caraguatatuba',
            'SP',
            'ativo'
        ]
    ];

    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (class_exists('ZipArchive')) {
        $arquivoTemp = tempnam(sys_get_temp_dir(), 'sige_xlsx_');
        $zip = new ZipArchive();

        if ($zip->open($arquivoTemp, ZipArchive::OVERWRITE) === true) {
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>');

            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="Alunos_SIGE" sheetId="1" r:id="rId1"/>
  </sheets>
</workbook>');

            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>');

            $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="2">
    <font><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
  </fonts>
  <fills count="3">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF1D4ED8"/></patternFill></fill>
  </fills>
  <borders count="1">
    <border><left/><right/><top/><bottom/><diagonal/></border>
  </borders>
  <cellStyleXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
  </cellStyleXfs>
  <cellXfs count="2">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
  </cellXfs>
</styleSheet>');

            $todasLinhas = array_merge([$cabecalhos], $linhasExemplo);
            $xmlLinhas = '';

            foreach ($todasLinhas as $indiceLinha => $colunas) {
                $numeroLinha = $indiceLinha + 1;
                $estilo = ($indiceLinha === 0) ? ' s="1"' : '';
                $xmlLinhas .= '<row r="' . $numeroLinha . '">';

                foreach ($colunas as $indiceCol => $valor) {
                    $letraCol = chr(65 + $indiceCol);
                    $valorEscapado = htmlspecialchars((string) $valor, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xmlLinhas .= '<c r="' . $letraCol . $numeroLinha . '" t="inlineStr"' . $estilo . '><is><t>' . $valorEscapado . '</t></is></c>';
                }

                $xmlLinhas .= '</row>';
            }

            $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <cols>
    <col min="1" max="1" width="28" customWidth="1"/>
    <col min="2" max="5" width="18" customWidth="1"/>
    <col min="6" max="6" width="28" customWidth="1"/>
    <col min="7" max="9" width="22" customWidth="1"/>
    <col min="10" max="14" width="16" customWidth="1"/>
  </cols>
  <sheetData>' . $xmlLinhas . '</sheetData>
</worksheet>';

            $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
            $zip->close();

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="modelo_importacao_alunos_sige.xlsx"');
            header('Content-Length: ' . filesize($arquivoTemp));
            header('Cache-Control: max-age=0');

            readfile($arquivoTemp);
            @unlink($arquivoTemp);
            exit;
        }
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="modelo_importacao_alunos_sige.csv"');
    $saida = fopen('php://output', 'w');
    fwrite($saida, "\xEF\xBB\xBF");
    fputcsv($saida, $cabecalhos, ';');
    foreach ($linhasExemplo as $linha) {
        fputcsv($saida, $linha, ';');
    }
    fclose($saida);
    exit;
}

/**
 * Converte referência de coluna Excel (ex.: "C5") para índice numérico baseado em 0.
 */
function referenciaColunaParaIndice(string $referencia): int
{
    $letras = preg_replace('/[^A-Z]/', '', strtoupper($referencia));
    $indice = 0;
    $tamanho = strlen($letras);

    for ($i = 0; $i < $tamanho; $i++) {
        $indice = ($indice * 26) + (ord($letras[$i]) - 64);
    }

    return max(0, $indice - 1);
}

/**
 * Lê todas as linhas de um arquivo .xlsx usando ZipArchive + SimpleXML.
 */
function lerLinhasXlsx(string $caminhoArquivo): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('A extensão ZipArchive do PHP não está habilitada no servidor. Utilize um arquivo .csv.');
    }

    $zip = new ZipArchive();
    if ($zip->open($caminhoArquivo) !== true) {
        throw new RuntimeException('Não foi possível abrir o arquivo .xlsx enviado.');
    }

    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $sharedStrings = [];

    $sharedXmlRaw = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXmlRaw !== false) {
        $sharedXml = simplexml_load_string($sharedXmlRaw);
        if ($sharedXml !== false) {
            foreach ($sharedXml->children($ns)->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string) $si->t;
                } else {
                    $textoConcatenado = '';
                    foreach ($si->r as $run) {
                        $textoConcatenado .= (string) $run->t;
                    }
                    $sharedStrings[] = $textoConcatenado;
                }
            }
        }
    }

    $sheetXmlRaw = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();

    if ($sheetXmlRaw === false) {
        throw new RuntimeException('A planilha não contém a aba principal (sheet1).');
    }

    $sheetXml = simplexml_load_string($sheetXmlRaw);
    if ($sheetXml === false) {
        throw new RuntimeException('Erro ao interpretar o conteúdo XML da planilha.');
    }

    $linhas = [];
    foreach ($sheetXml->children($ns)->sheetData->row as $row) {
        $linhaAtual = [];
        $maiorColuna = -1;

        foreach ($row->c as $celula) {
            $ref = (string) ($celula['r'] ?? '');
            $colIdx = $ref !== '' ? referenciaColunaParaIndice($ref) : ($maiorColuna + 1);
            $tipo = (string) ($celula['t'] ?? '');
            $valor = '';

            if ($tipo === 's') {
                $idxString = (int) ($celula->v ?? 0);
                $valor = $sharedStrings[$idxString] ?? '';
            } elseif ($tipo === 'inlineStr') {
                $valor = (string) ($celula->is->t ?? '');
            } elseif ($tipo === 'b') {
                $valor = ((string) ($celula->v ?? '0') === '1') ? '1' : '0';
            } else {
                $valor = (string) ($celula->v ?? '');
            }

            $linhaAtual[$colIdx] = trim($valor);
            if ($colIdx > $maiorColuna) {
                $maiorColuna = $colIdx;
            }
        }

        if ($maiorColuna >= 0) {
            $linhaNormalizada = [];
            for ($i = 0; $i <= $maiorColuna; $i++) {
                $linhaNormalizada[] = $linhaAtual[$i] ?? '';
            }
            $linhas[] = $linhaNormalizada;
        }
    }

    return $linhas;
}

/**
 * Lê todas as linhas de um arquivo .csv detectando delimitador (; ou ,).
 */
function lerLinhasCsv(string $caminhoArquivo): array
{
    $conteudo = file_get_contents($caminhoArquivo);
    if ($conteudo === false) {
        throw new RuntimeException('Não foi possível ler o arquivo CSV.');
    }

    $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);
    $primeiraLinha = strtok($conteudo, "\r\n") ?: '';
    $delimitador = (substr_count($primeiraLinha, ';') >= substr_count($primeiraLinha, ',')) ? ';' : ',';

    $linhas = [];
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $conteudo);
    rewind($handle);

    while (($dados = fgetcsv($handle, 0, $delimitador)) !== false) {
        $linhas[] = array_map(fn($v) => trim((string) $v), $dados);
    }

    fclose($handle);
    return $linhas;
}

/**
 * Normaliza datas vindas como YYYY-MM-DD, DD/MM/YYYY ou número serial do Excel.
 */
function normalizarDataPlanilha(string $valor): ?string
{
    $valor = trim($valor);
    if ($valor === '') {
        return null;
    }

    // Número serial de data do Excel (ex.: 40286 -> 2010-04-18)
    if (is_numeric($valor)) {
        $serial = (int) floor((float) $valor);
        if ($serial > 15000 && $serial < 70000) {
            $timestamp = ($serial - 25569) * 86400;
            $dataIso = gmdate('Y-m-d', $timestamp);
            $dt = DateTime::createFromFormat('!Y-m-d', $dataIso);
            if ($dt && $dt <= new DateTime('today')) {
                return $dataIso;
            }
        }
        return null;
    }

    // Formato ISO: YYYY-MM-DD
    $dtIso = DateTime::createFromFormat('!Y-m-d', $valor);
    if ($dtIso && $dtIso->format('Y-m-d') === $valor && $dtIso <= new DateTime('today')) {
        return $valor;
    }

    // Formato brasileiro: DD/MM/YYYY
    $dtBr = DateTime::createFromFormat('!d/m/Y', $valor);
    if ($dtBr && $dtBr->format('d/m/Y') === $valor && $dtBr <= new DateTime('today')) {
        return $dtBr->format('Y-m-d');
    }

    return null;
}

// Dispara o download do modelo antes de renderizar o HTML
if (isset($_GET['baixar_modelo']) && $_GET['baixar_modelo'] === '1') {
    baixarModeloExcelAlunos();
}

$erro = null;

if (isset($_GET['erro']) && $_GET['erro'] === 'sem_arquivo') {
    $erro = 'Envie uma planilha primeiro antes de acessar a etapa de revisão.';
}

// Processa o upload, extrai os registros e redireciona para importar-revisar.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenEnviado = $_POST['csrf_token'] ?? '';

    if (!is_string($tokenEnviado) || !hash_equals($_SESSION['csrf_token'], $tokenEnviado)) {
        $erro = 'Sessão inválida. Atualize a página e tente novamente.';
    } elseif (!isset($_FILES['arquivo_excel']) || $_FILES['arquivo_excel']['error'] === UPLOAD_ERR_NO_FILE) {
        $erro = 'Selecione uma planilha Excel (.xlsx ou .csv) antes de continuar.';
    } elseif ($_FILES['arquivo_excel']['error'] !== UPLOAD_ERR_OK) {
        $erro = 'Ocorreu um erro durante o envio do arquivo. Tente novamente.';
    } else {
        $nomeOriginal = $_FILES['arquivo_excel']['name'];
        $caminhoTemp = $_FILES['arquivo_excel']['tmp_name'];
        $tamanhoBytes = (int) $_FILES['arquivo_excel']['size'];
        $extensao = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));

        if (!in_array($extensao, ['xlsx', 'csv'], true)) {
            $erro = 'Formato inválido. Envie a planilha no formato .xlsx (modelo padrão) ou .csv.';
        } elseif ($tamanhoBytes > 5 * 1024 * 1024) {
            $erro = 'O arquivo ultrapassa o limite máximo permitido de 5 MB.';
        } else {
            try {
                $linhasBrutas = ($extensao === 'xlsx')
                    ? lerLinhasXlsx($caminhoTemp)
                    : lerLinhasCsv($caminhoTemp);

                if (count($linhasBrutas) < 2) {
                    throw new RuntimeException('A planilha está vazia ou contém apenas o cabeçalho.');
                }

                // Mapeia os nomes das colunas da primeira linha
                $cabecalhos = array_map(
                    fn($col) => mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $col)), 'UTF-8'),
                    $linhasBrutas[0]
                );

                if (!in_array('nome_completo', $cabecalhos, true) || !in_array('data_nascimento', $cabecalhos, true)) {
                    throw new RuntimeException('Cabeçalho inválido. Baixe o modelo padrão e mantenha as colunas nome_completo e data_nascimento.');
                }

                // Carrega CPFs já cadastrados no banco para detectar duplicidades
                $database = new Database();
                $pdo = $database->connect();

                $cpfsBanco = [];
                $stmtCpfs = $pdo->query("SELECT cpf FROM alunos WHERE cpf IS NOT NULL AND cpf <> '' AND excluido_em IS NULL");
                while ($rowCpf = $stmtCpfs->fetch()) {
                    $digitos = preg_replace('/\D/', '', (string) $rowCpf['cpf']);
                    if ($digitos !== '') {
                        $cpfsBanco[$digitos] = true;
                    }
                }

                $cpfsNaPlanilha = [];
                $registrosExtraidos = [];

                for ($i = 1; $i < count($linhasBrutas); $i++) {
                    $linha = $linhasBrutas[$i];

                    // Ignora linhas completamente em branco
                    if (implode('', $linha) === '') {
                        continue;
                    }

                    $dadosLinha = [];
                    foreach ($cabecalhos as $idxCol => $nomeCol) {
                        if ($nomeCol !== '') {
                            $dadosLinha[$nomeCol] = trim((string) ($linha[$idxCol] ?? ''));
                        }
                    }

                    $nome = $dadosLinha['nome_completo'] ?? '';
                    $dataBruta = $dadosLinha['data_nascimento'] ?? '';
                    $dataIso = normalizarDataPlanilha($dataBruta);
                    $cpf = $dadosLinha['cpf'] ?? '';
                    $cpfDigitos = preg_replace('/\D/', '', $cpf);

                    $sexo = strtoupper($dadosLinha['sexo'] ?? '');
                    if (!in_array($sexo, ['M', 'F'], true)) {
                        $sexo = '';
                    }

                    $status = mb_strtolower($dadosLinha['status'] ?? 'ativo', 'UTF-8');
                    if (!in_array($status, ['ativo', 'inativo', 'transferido'], true)) {
                        $status = 'ativo';
                    }

                    $estado = strtoupper($dadosLinha['estado'] ?? '');
                    if (!preg_match('/^[A-Z]{2}$/', $estado)) {
                        $estado = '';
                    }

                    $motivoInvalido = null;
                    $duplicado = false;

                    if ($nome === '') {
                        $motivoInvalido = 'Nome obrigatório ausente';
                    } elseif ($dataIso === null) {
                        $motivoInvalido = 'Data de nascimento inválida';
                    } elseif ($cpfDigitos !== '' && (isset($cpfsBanco[$cpfDigitos]) || isset($cpfsNaPlanilha[$cpfDigitos]))) {
                        $duplicado = true;
                    }

                    if ($cpfDigitos !== '') {
                        $cpfsNaPlanilha[$cpfDigitos] = true;
                    }

                    $registrosExtraidos[] = [
                        'linha_planilha' => $i + 1,
                        'nome' => $nome,
                        'data_nascimento' => $dataIso ?? '',
                        'data_nascimento_exibicao' => $dataIso ? date('d/m/Y', strtotime($dataIso)) : ($dataBruta ?: 'Não informada'),
                        'cpf' => $cpf,
                        'rg' => $dadosLinha['rg'] ?? '',
                        'sexo' => $sexo,
                        'email' => $dadosLinha['email'] ?? '',
                        'telefone' => $dadosLinha['telefone'] ?? '',
                        'cep' => $dadosLinha['cep'] ?? '',
                        'logradouro' => $dadosLinha['logradouro'] ?? '',
                        'numero' => $dadosLinha['numero'] ?? '',
                        'bairro' => $dadosLinha['bairro'] ?? '',
                        'cidade' => $dadosLinha['cidade'] ?? '',
                        'estado' => $estado,
                        'status' => $status,
                        'duplicado' => $duplicado,
                        'motivo_invalido' => $motivoInvalido
                    ];
                }

                if (empty($registrosExtraidos)) {
                    throw new RuntimeException('Nenhuma linha preenchida com dados de alunos foi encontrada na planilha.');
                }

                $_SESSION['importacao_alunos'] = [
                    'arquivo_nome' => $nomeOriginal,
                    'registros' => $registrosExtraidos,
                    'criado_em' => time()
                ];

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: ' . BASE_URL . '/alunos/importar-revisar.php');
                exit;

            } catch (Throwable $ex) {
                $erro = $ex->getMessage();
            }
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
                <h1 class="h3 fw-bold mb-1">Importar alunos</h1>
                <p class="text-muted small mb-0">
                    Cadastre vários alunos em lote a partir de uma planilha Excel.
                </p>
            </div>

            <div class="d-flex gap-2">
                <a
                    href="<?= BASE_URL ?>/alunos/importar.php?baixar_modelo=1"
                    class="btn btn-outline-success"
                >
                    <i class="bi bi-file-earmark-excel me-1"></i>
                    Baixar modelo
                </a>

                <a
                    href="<?= BASE_URL ?>/alunos/index.php"
                    class="btn btn-outline-secondary"
                >
                    <i class="bi bi-arrow-left me-1"></i>
                    Voltar
                </a>
            </div>
        </div>

        <!-- ALERTA DE ERRO -->
        <?php if ($erro !== null): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <?= e($erro) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
            </div>
        <?php endif; ?>

        <!-- ETAPAS DA IMPORTAÇÃO -->
        <div class="import-steps flex-column flex-md-row align-items-stretch align-items-md-center justify-content-between gap-3 mb-3 mb-md-4">
            <div class="import-step active">
                <div class="import-step-number flex-shrink-0">1</div>
                <div>
                    <strong>Enviar planilha</strong>
                    <small class="text-muted">Preencha o modelo Excel e envie</small>
                </div>
            </div>

            <div class="import-step opacity-50">
                <div class="import-step-number flex-shrink-0">2</div>
                <div>
                    <strong>Revisar dados</strong>
                    <small class="text-muted">Conferir linhas e validações</small>
                </div>
            </div>

            <div class="import-step opacity-50">
                <div class="import-step-number flex-shrink-0">3</div>
                <div>
                    <strong>Confirmar</strong>
                    <small class="text-muted">Gravar alunos no sistema</small>
                </div>
            </div>
        </div>

        <!-- CARTÃO DO MODELO PRÉ-ESTABELECIDO -->
        <div class="dashboard-panel mb-3 mb-md-4">
            <div class="p-3 p-md-4 d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3">
                <div class="d-flex align-items-start gap-3">
                    <div
                        class="rounded-3 bg-success-subtle text-success d-flex align-items-center justify-content-center flex-shrink-0"
                        style="width: 46px; height: 46px; font-size: 1.4rem;"
                    >
                        <i class="bi bi-file-earmark-spreadsheet-fill"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold mb-1">Modelo padrão de importação (.xlsx)</h6>
                        <p class="text-muted small mb-0">
                            Baixe a planilha exemplo com as colunas obrigatórias e uma linha de exemplo já preenchida para evitar erros de formatação.
                        </p>
                    </div>
                </div>

                <a
                    href="<?= BASE_URL ?>/alunos/importar.php?baixar_modelo=1"
                    class="btn btn-success flex-shrink-0 w-100 w-md-auto"
                    style="max-width: 240px;"
                >
                    <i class="bi bi-download me-2"></i>
                    Baixar planilha exemplo
                </a>
            </div>
        </div>

        <!-- ÁREA DE UPLOAD -->
        <div class="dashboard-panel">

            <div class="dashboard-panel-header d-flex flex-row justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0">Enviar planilha preenchida</h5>
                    <small class="text-muted">
                        Formatos aceitos: .xlsx ou .csv (máx. 5 MB)
                    </small>
                </div>
            </div>

            <div class="p-3 p-md-4">
                <form method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="pdf-upload-area p-4 p-md-5 mb-4">
                        <div
                            class="pdf-upload-icon mb-3"
                            style="background-color: #dcfce7; color: #16a34a;"
                        >
                            <i class="bi bi-file-earmark-excel"></i>
                        </div>

                        <h5 class="fw-bold mb-1">Selecione a planilha Excel</h5>

                        <p class="text-muted small mb-3">
                            Use o modelo padrão com os cabeçalhos originais na primeira linha.
                        </p>

                        <label for="arquivo_excel" class="btn btn-primary px-4 py-2">
                            <i class="bi bi-upload me-2"></i>
                            Escolher arquivo
                        </label>

                        <input
                            type="file"
                            id="arquivo_excel"
                            name="arquivo_excel"
                            class="d-none"
                            accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                        >

                        <div id="arquivoSelecionado" class="mt-3 small" style="display: none;"></div>
                    </div>

                    <!-- GUIA RÁPIDO DE COLUNAS -->
                    <div class="alert alert-light border small mb-4">
                        <div class="fw-semibold text-dark mb-2">
                            <i class="bi bi-table text-primary me-1"></i>
                            Estrutura das colunas do modelo:
                        </div>
                        <div class="d-flex flex-wrap gap-1 mb-2">
                            <span class="badge text-bg-primary">nome_completo *</span>
                            <span class="badge text-bg-primary">data_nascimento * (AAAA-MM-DD ou DD/MM/AAAA)</span>
                            <span class="badge bg-white text-secondary border">cpf</span>
                            <span class="badge bg-white text-secondary border">rg</span>
                            <span class="badge bg-white text-secondary border">sexo (M/F)</span>
                            <span class="badge bg-white text-secondary border">email</span>
                            <span class="badge bg-white text-secondary border">telefone</span>
                            <span class="badge bg-white text-secondary border">cep</span>
                            <span class="badge bg-white text-secondary border">logradouro</span>
                            <span class="badge bg-white text-secondary border">numero</span>
                            <span class="badge bg-white text-secondary border">bairro</span>
                            <span class="badge bg-white text-secondary border">cidade</span>
                            <span class="badge bg-white text-secondary border">estado (UF)</span>
                            <span class="badge bg-white text-secondary border">status (ativo/inativo/transferido)</span>
                        </div>
                        <span class="text-muted">
                            * Apenas <strong>nome_completo</strong> e <strong>data_nascimento</strong> são obrigatórios. O código de matrícula (<code>ALU-AAAA-XXXXXXXX</code>) é gerado automaticamente pelo sistema.
                        </span>
                    </div>

                    <!-- BOTÕES DE AÇÃO -->
                    <div class="form-actions d-flex justify-content-end gap-2 pt-3 border-top">
                        <a href="<?= BASE_URL ?>/alunos/index.php" class="btn btn-outline-secondary">
                            Cancelar
                        </a>
                        <button type="submit" class="btn btn-primary" id="btnContinuar" disabled>
                            Continuar para revisão <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                    </div>

                </form>
            </div>
        </div>

    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputArquivo = document.getElementById('arquivo_excel');
    const labelArquivo = document.getElementById('arquivoSelecionado');
    const btnContinuar = document.getElementById('btnContinuar');

    if (!inputArquivo) return;

    inputArquivo.addEventListener('change', function (e) {
        if (e.target.files.length > 0) {
            const arquivo = e.target.files[0];
            const tamanhoMB = (arquivo.size / (1024 * 1024)).toFixed(2);

            labelArquivo.innerHTML =
                `<span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">` +
                `<i class="bi bi-check-circle-fill me-1"></i> ${arquivo.name} (${tamanhoMB} MB)` +
                `</span>`;
            labelArquivo.style.display = 'block';
            btnContinuar.removeAttribute('disabled');
        } else {
            labelArquivo.style.display = 'none';
            btnContinuar.setAttribute('disabled', 'disabled');
        }
    });
});
</script>

<?php include __DIR__ . '/../../views/layouts/footer.php'; ?>