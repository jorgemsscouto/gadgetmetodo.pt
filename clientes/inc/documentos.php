<?php
// Documentos (só administração): envio de documentos em PDF por ligação pessoal, com o registo das aberturas.
// - Carregar o PDF e indicar um ou mais destinatários, o assunto e o corpo do email; cada destinatário recebe uma
//   ligação própria (área.php?p=doc&t=…), nunca o PDF em anexo. O email tem o grafismo e a assinatura dos outros emails
//   a clientes (cabeçalho, assinatura e rodapé de Configuração > Comunicação).
// - A ligação abre uma página com "Ver o documento" e "Descarregar"; cada abertura da página, visualização e descarga
//   fica registada (data e navegador em termos gerais, sem o endereço IP). Na primeira visualização ou descarga, quem
//   enviou pode ser avisado por email.
// - A lista de monitorização mostra cada envio, o estado e as contagens; cada envio pode ser reenviado (ligação nova,
//   a anterior deixa de funcionar), desativado ou apagado.
// Nota: alguns programas de email (filtros de segurança) abrem as ligações antes do destinatário. Por isso a abertura
// da página conta à parte da visualização e da descarga, que exigem um clique no botão.

declare(strict_types=1);

const DOCUMENTO_TAMANHO_MAX = 20 * 1024 * 1024;
const DOCUMENTO_VALIDADES = [7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 365 => '1 ano'];
const DOCUMENTO_CORPO_PT = "Bom dia,\n\nPartilhamos consigo o documento indicado abaixo. Pode abri-lo e descarregá-lo através da ligação desta mensagem.\n\nFicamos ao dispor para qualquer esclarecimento.";
const DOCUMENTO_CORPO_EN = "Good morning,\n\nPlease find the document below. You can open and download it using the link in this message.\n\nPlease let us know if you have any questions.";
const DOCUMENTO_ESTADOS = ['enviado' => 'Enviado', 'falhou' => 'Envio falhou', 'desativado' => 'Ligação desativada'];

function pasta_documentos(): string
{
    $pasta = pasta_dados(cfg());
    if (!$pasta) {
        throw new RuntimeException('Sem pasta de dados para os documentos.');
    }
    $dir = $pasta . '/documentos';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir;
}

/* Envio */

function ligacao_documento(string $token): string
{
    return endereco_site() . '/clientes/area.php?p=doc&t=' . $token;
}

// Envia (ou reenvia) o email de um envio com uma ligação nova; devolve true se o servidor de email o aceitou
function enviar_email_documento(int $envio_id, bool $copia = false): bool
{
    $e = linha_bd('SELECT e.*, d.titulo, d.ficheiro_nome, d.tamanho FROM documentos_envios e JOIN documentos d ON d.id = e.documento_id WHERE e.id = ?', [$envio_id]);
    if (!$e) {
        return false;
    }
    $token = bin2hex(random_bytes(24));
    executar('UPDATE documentos_envios SET token = ? WHERE id = ?', [hash('sha256', $token), $envio_id]);
    $ok = com_idioma((string) $e['idioma'], function () use ($e, $token, $copia) {
        $ing = em_ingles();
        $url = ligacao_documento($token);
        $validade = $e['expira'] ? ($ing ? 'Personal link, valid until ' : 'Ligação pessoal, válida até ') . date('d/m/Y', strtotime((string) $e['expira'])) . '.' : ($ing ? 'Personal link.' : 'Ligação pessoal.');
        $botao = $ing ? 'Open the document' : 'Abrir o documento';
        $aviso = $ing ? 'Please do not forward this message: the link is for you only and each opening is recorded.' : 'Por favor, não reencaminhe esta mensagem: a ligação é pessoal e cada abertura fica registada.';
        $tamanho = tamanho_legivel((int) $e['tamanho']);
        $f = "'Segoe UI', Helvetica, Arial, sans-serif";
        $cartao = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:22px 0;border:1px solid #E5E0D8;border-radius:16px;background:#FFFFFF;"><tr><td style="padding:20px 22px;font-family:' . $f . ';">'
            . '<p style="margin:0 0 4px;font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#00636A;font-weight:700;">' . ($ing ? 'Document' : 'Documento') . ' · PDF · ' . h($tamanho) . '</p>'
            . '<p style="margin:0 0 16px;font-size:17px;line-height:1.35;color:#0A0F26;font-weight:600;" translate="no">' . h((string) $e['titulo']) . '</p>'
            . '<a href="' . h($url) . '" style="display:inline-block;padding:12px 26px;border-radius:999px;background:#00636A;color:#FFFFFF;font-size:15px;font-weight:600;text-decoration:none;">' . $botao . '</a>'
            . '<p style="margin:14px 0 0;font-size:12px;line-height:1.5;color:#687280;">' . h($validade) . ' ' . h($aviso) . '</p>'
            . '</td></tr></table>';
        // Assinatura igual à dos outros emails a clientes (Configuração > Comunicação)
        $assinatura = (string) comunicacao()['geral']['assinatura'];
        if ($ing) {
            $assinatura = tr_paragrafos($assinatura)[0];
        }
        $html = html_paragrafos((string) $e['corpo']) . $cartao . html_paragrafos($assinatura, 'margin:22px 0 0;');
        $txt = implode("\n\n", array_filter([texto_paragrafos((string) $e['corpo']), (string) $e['titulo'] . ' (PDF, ' . $tamanho . ")\n" . $botao . ': ' . $url . "\n" . $validade . ' ' . $aviso, texto_paragrafos($assinatura)], 'strlen'));
        $bcc = $copia ? (string) (utilizador()['email'] ?? '') : '';
        return enviar_aviso((string) $e['email'], (string) $e['assunto'], (string) $e['assunto'], $html, $txt, email_admin(), $bcc);
    });
    executar('UPDATE documentos_envios SET estado = ?, enviado_em = ? WHERE id = ?', [$ok ? 'enviado' : 'falhou', $ok ? agora() : $e['enviado_em'], $envio_id]);
    return $ok;
}

/* Página pública da ligação (sem sessão iniciada) */

// Navegador e sistema em termos gerais ("Chrome · Windows"), sem guardar o identificador completo
function navegador_geral(): string
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '') {
        return 'Desconhecido';
    }
    if (preg_match('/bot|crawl|spider|preview|scan|safelinks|proofpoint|mimecast|barracuda|python|curl|wget|java\//i', $ua)) {
        return 'Filtro automático';
    }
    $n = preg_match('/Edg\//', $ua) ? 'Edge' : (preg_match('/OPR\//', $ua) ? 'Opera' : (preg_match('/Firefox\//', $ua) ? 'Firefox' : (preg_match('/Chrome\//', $ua) ? 'Chrome' : (preg_match('/Safari\//', $ua) ? 'Safari' : 'Outro'))));
    $s = preg_match('/iPhone|iPad/', $ua) ? 'iOS' : (preg_match('/Android/', $ua) ? 'Android' : (preg_match('/Windows/', $ua) ? 'Windows' : (preg_match('/Mac OS X/', $ua) ? 'macOS' : (preg_match('/Linux/', $ua) ? 'Linux' : 'outro sistema'))));
    return $n . ' · ' . $s;
}

function registar_acesso_documento(array $e, string $tipo): void
{
    $colunas = ['pagina' => ['aberturas', 'primeira_abertura', 'ultima_abertura'], 'ver' => ['visualizacoes', 'primeira_visualizacao', 'ultima_visualizacao'], 'descarregar' => ['downloads', 'primeiro_download', 'ultimo_download']][$tipo];
    $agora = agora();
    executar('INSERT INTO documentos_acessos (envio_id, tipo, registado, navegador) VALUES (?, ?, ?, ?)', [$e['id'], $tipo, $agora, navegador_geral()]);
    executar('UPDATE documentos_envios SET ' . $colunas[0] . ' = ' . $colunas[0] . ' + 1, ' . $colunas[1] . ' = COALESCE(' . $colunas[1] . ', ?), ' . $colunas[2] . ' = ? WHERE id = ?', [$agora, $agora, $e['id']]);
    // Primeira visualização ou descarga: aviso a quem enviou (em português)
    if ($tipo !== 'pagina' && !empty($e['avisar']) && (int) $e['visualizacoes'] === 0 && (int) $e['downloads'] === 0) {
        $quem = $e['por'] ? linha_bd('SELECT email FROM utilizadores WHERE id = ?', [$e['por']]) : null;
        $para = (string) ($quem['email'] ?? '') ?: email_admin();
        com_idioma('pt', function () use ($e, $tipo, $para) {
            $acao = $tipo === 'ver' ? 'abriu' : 'descarregou';
            $html = '<p style="margin:0 0 14px;">' . h((string) ($e['nome'] ?: $e['email'])) . ' ' . $acao . ' o documento <strong>' . h((string) $e['titulo']) . '</strong>, enviado a ' . h(data_hora((string) $e['enviado_em'])) . ' com o assunto "' . h((string) $e['assunto']) . '".</p>'
                . '<p style="margin:0;"><a href="' . h(endereco_site() . '/clientes/' . url('documentos', ['envio' => $e['id']])) . '" style="color:#00636A;">Ver o registo do envio</a></p>';
            $txt = ($e['nome'] ?: $e['email']) . ' ' . $acao . ' o documento ' . $e['titulo'] . ".\n" . endereco_site() . '/clientes/' . url('documentos', ['envio' => $e['id']]);
            enviar_aviso($para, 'Documento ' . ($tipo === 'ver' ? 'aberto' : 'descarregado') . ': ' . $e['titulo'], 'Documento ' . ($tipo === 'ver' ? 'aberto' : 'descarregado'), $html, $txt);
        });
    }
}

// As tabelas dos Documentos existem (migrações 009 e 010 aplicadas)? Sem elas, as páginas avisam em vez de falharem
function documentos_prontos(): bool
{
    static $ok = null;
    if ($ok === null) {
        $pdo = bd();
        $ok = $pdo && tabela_existe($pdo, 'documentos_sessoes') && coluna_existe($pdo, 'documentos_envios', 'permitir_download') && coluna_existe($pdo, 'documentos', 'paginas');
    }
    return $ok;
}

// Resposta JSON da página pública (leitor) e fim do pedido
function resposta_json_documento(array $dados, int $codigo = 200): void
{
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($dados);
    exit;
}

function dispositivo_documento(string $d): string
{
    return in_array($d, ['computador', 'tablet', 'telemovel'], true) ? $d : '';
}

// Início de uma sessão do leitor: o documento abre logo, com o registo da leitura (o destinatário pode desligá-lo)
function documento_iniciar_sessao(array $e): void
{
    $dados = json_decode((string) file_get_contents('php://input', false, null, 0, 2000), true);
    $dados = is_array($dados) ? $dados : [];
    $paginas = (int) ($dados['paginas'] ?? 0);
    if ($paginas > 0 && $paginas <= 5000 && empty($e['paginas'])) {
        executar('UPDATE documentos SET paginas = ? WHERE id = ?', [$paginas, $e['documento_id']]);
    }
    $navegador = navegador_geral();
    if ($navegador === 'Filtro automático') {
        resposta_json_documento(['sessao' => '']);
    }
    $chave = bin2hex(random_bytes(16));
    $agora = agora();
    executar('INSERT INTO documentos_sessoes (envio_id, chave, registo, inicio, ultimo, navegador, dispositivo) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$e['id'], hash('sha256', $chave), !empty($dados['registo']) ? 1 : 0, $agora, $agora, $navegador, dispositivo_documento((string) ($dados['dispositivo'] ?? ''))]);
    registar_acesso_documento($e, 'ver');
    resposta_json_documento(['sessao' => $chave]);
}

// Registo da leitura enviado pelo leitor (a cada 15 segundos e ao fechar a página): valores acumulados desde o último envio
function documento_registar_leitura(array $e): void
{
    $dados = json_decode((string) file_get_contents('php://input', false, null, 0, 200000), true);
    if (!is_array($dados) || !is_string($dados['sessao'] ?? null) || !preg_match('/^[a-f0-9]{32}$/', $dados['sessao'])) {
        resposta_json_documento(['ok' => false], 400);
    }
    $s = linha_bd('SELECT * FROM documentos_sessoes WHERE chave = ? AND envio_id = ?', [hash('sha256', $dados['sessao']), $e['id']]);
    if (!$s) {
        resposta_json_documento(['ok' => false], 404);
    }
    // O destinatário desligou o registo: a sessão deixa de registar e o detalhe já guardado é apagado
    if (!empty($dados['parar'])) {
        $pdo = bd();
        $pdo->beginTransaction();
        executar('DELETE FROM documentos_zonas WHERE sessao_id = ?', [$s['id']]);
        executar('DELETE FROM documentos_paginas WHERE sessao_id = ?', [$s['id']]);
        executar('UPDATE documentos_sessoes SET registo = 0, segundos = 0, ultima_pagina = NULL, ultimo = ? WHERE id = ?', [agora(), $s['id']]);
        $vistas = (int) (linha_bd('SELECT COUNT(DISTINCT p.pagina) AS n FROM documentos_paginas p JOIN documentos_sessoes s ON s.id = p.sessao_id WHERE s.envio_id = ?', [$e['id']])['n'] ?? 0);
        executar('UPDATE documentos_envios SET segundos_leitura = MAX(0, segundos_leitura - ?), paginas_vistas = ? WHERE id = ?', [$s['registo'] ? (int) $s['segundos'] : 0, $vistas, $e['id']]);
        $pdo->commit();
        resposta_json_documento(['ok' => true]);
    }
    $agora = time();
    // Limite de plausibilidade: o tempo enviado não pode passar o tempo decorrido desde o último envio (com folga)
    $max = min(600, max(20, $agora - (int) strtotime((string) $s['ultimo']) + 20));
    $total = (int) ($e['paginas'] ?: 5000);
    $segundos = max(0, min($max, (int) ($dados['segundos'] ?? 0)));
    $ultima = (int) ($dados['ultima'] ?? 0);
    $pdo = bd();
    $pdo->beginTransaction();
    executar('UPDATE documentos_sessoes SET ultimo = ?, segundos = segundos + ?, ultima_pagina = COALESCE(?, ultima_pagina), descarregou = MAX(descarregou, ?) WHERE id = ?',
        [agora(), $s['registo'] ? $segundos : 0, $ultima >= 1 && $ultima <= $total ? $ultima : null, !empty($dados['descarregou']) ? 1 : 0, $s['id']]);
    if ($s['registo']) {
        $soma = 0;
        foreach (is_array($dados['paginas'] ?? null) ? array_slice($dados['paginas'], 0, 500, true) : [] as $p => $v) {
            $p = (int) $p;
            if ($p < 1 || $p > $total || !is_array($v)) {
                continue;
            }
            $seg = max(0, min($max - $soma, (int) ($v[0] ?? 0)));
            $soma += $seg;
            $visitas = max(0, min(100, (int) ($v[1] ?? 0)));
            if (!$seg && !$visitas) {
                continue;
            }
            $existe = linha_bd('SELECT pagina FROM documentos_paginas WHERE sessao_id = ? AND pagina = ?', [$s['id'], $p]);
            if ($existe) {
                executar('UPDATE documentos_paginas SET segundos = segundos + ?, visitas = visitas + ? WHERE sessao_id = ? AND pagina = ?', [$seg, $visitas, $s['id'], $p]);
            } else {
                $ordem = (int) (linha_bd('SELECT COUNT(*) AS n FROM documentos_paginas WHERE sessao_id = ?', [$s['id']])['n'] ?? 0) + 1;
                executar('INSERT INTO documentos_paginas (sessao_id, pagina, segundos, visitas, ordem) VALUES (?, ?, ?, ?, ?)', [$s['id'], $p, $seg, max(1, $visitas), $ordem]);
            }
        }
        foreach (is_array($dados['zonas'] ?? null) ? array_slice($dados['zonas'], 0, 3000, true) : [] as $k => $v) {
            if (!preg_match('/^(\d{1,4}):(\d{1,2})$/', (string) $k, $m) || !is_array($v)) {
                continue;
            }
            [$p, $z] = [(int) $m[1], (int) $m[2]];
            if ($p < 1 || $p > $total || $z < 0 || $z > 11) {
                continue;
            }
            $ecra = max(0, min($max, (int) ($v[0] ?? 0)));
            $cursor = max(0, min($max, (int) ($v[1] ?? 0)));
            $cliques = max(0, min(200, (int) ($v[2] ?? 0)));
            if (!$ecra && !$cursor && !$cliques) {
                continue;
            }
            // Sem ON CONFLICT (precisa do SQLite 3.24 ou mais recente, que o alojamento pode não ter)
            if (linha_bd('SELECT zona FROM documentos_zonas WHERE sessao_id = ? AND pagina = ? AND zona = ?', [$s['id'], $p, $z])) {
                executar('UPDATE documentos_zonas SET segundos_ecra = segundos_ecra + ?, segundos_cursor = segundos_cursor + ?, cliques = cliques + ? WHERE sessao_id = ? AND pagina = ? AND zona = ?',
                    [$ecra, $cursor, $cliques, $s['id'], $p, $z]);
            } else {
                executar('INSERT INTO documentos_zonas (sessao_id, pagina, zona, segundos_ecra, segundos_cursor, cliques) VALUES (?, ?, ?, ?, ?, ?)', [$s['id'], $p, $z, $ecra, $cursor, $cliques]);
            }
        }
        $vistas = (int) (linha_bd('SELECT COUNT(DISTINCT p.pagina) AS n FROM documentos_paginas p JOIN documentos_sessoes s ON s.id = p.sessao_id WHERE s.envio_id = ?', [$e['id']])['n'] ?? 0);
        executar('UPDATE documentos_envios SET segundos_leitura = segundos_leitura + ?, paginas_vistas = ? WHERE id = ?', [$segundos, $vistas, $e['id']]);
    }
    $pdo->commit();
    resposta_json_documento(['ok' => true]);
}

function pagina_documento_publico(): void
{
    if (!documentos_prontos()) {
        while (ob_get_level()) {
            ob_end_clean();
        }
        http_response_code(503);
        header('Retry-After: 600');
        documento('Documento temporariamente indisponível', '<main class="secao"><div class="contentor estreito"><span class="sobretitulo">Documento</span><h1>Documento temporariamente indisponível</h1><p class="lead">Estamos a atualizar este serviço. Tente de novo dentro de alguns minutos ou contacte <a href="mailto:info@gadgetmetodo.pt">info@gadgetmetodo.pt</a>.</p></div></main>');
    }
    $t = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
    $e = preg_match('/^[a-f0-9]{48}$/', $t) && !limite_excedido('documento', 40, 900, false)
        ? linha_bd('SELECT e.*, d.titulo, d.ficheiro, d.ficheiro_nome, d.tamanho, d.paginas FROM documentos_envios e JOIN documentos d ON d.id = e.documento_id WHERE e.token = ?', [hash('sha256', $t)]) : null;
    // A página segue na língua do envio
    while (ob_get_level()) {
        ob_end_clean();
    }
    definir_idioma($e ? (string) $e['idioma'] : idioma());
    $v = (string) ($_GET['v'] ?? '');
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $expirado = $e && $e['expira'] && strtotime((string) $e['expira']) < time();
    $ficheiro = $e ? pasta_documentos() . '/' . basename((string) $e['ficheiro']) : '';
    $disponivel = $e && $e['estado'] !== 'desativado' && !$expirado && is_file($ficheiro);
    if (!$e) {
        limite_excedido('documento', 40, 900, true);
    }
    // Pedidos do leitor (sessão e registo da leitura)
    if ($metodo === 'POST' && ($v === 'sessao' || $v === 'registo')) {
        if (!$disponivel) {
            resposta_json_documento(['ok' => false], $e ? 410 : 404);
        }
        if (limite_excedido('documento-leitura', 400, 900, true)) {
            resposta_json_documento(['ok' => false], 429);
        }
        $v === 'sessao' ? documento_iniciar_sessao($e) : documento_registar_leitura($e);
    }
    iniciar_traducao();
    $cabecalho = '<header class="cabecalho"><div class="contentor"><a class="marca" href="/"><img src="/assets/marca/logotipo.svg" alt="Gadgetmetodo, Lda." width="234" height="42"></a></div></header>';
    if (!$disponivel) {
        http_response_code($e ? 410 : 404);
        documento('Documento indisponível', $cabecalho . '<main class="secao"><div class="contentor estreito"><span class="sobretitulo">Documento</span>
          <h1>' . ($e ? 'Esta ligação já não está disponível' : 'Ligação inválida') . '</h1>
          <p class="lead">' . ($expirado ? 'O prazo desta ligação terminou.' : ($e ? 'Esta ligação foi desativada.' : 'Esta ligação não é válida.')) . ' Se precisa do documento, peça um novo envio a <a href="mailto:info@gadgetmetodo.pt">info@gadgetmetodo.pt</a>.</p></div></main>');
    }
    $base = 'area.php?p=doc&t=' . $t;
    $download = true; // o PDF pode sempre ser descarregado (decisão de 17/12/2026; a coluna permitir_download fica, sem uso)
    // PDF: "dados" para o leitor (sem registo aqui: a abertura conta ao iniciar a sessão), "descarregar" e "ver" (ligações antigas)
    if ($v === 'dados' || (($v === 'descarregar' || $v === 'ver') && $download)) {
        $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
        if ($v !== 'dados' && $metodo !== 'HEAD' && ($range === '' || preg_match('/^bytes=0-/', $range))) {
            registar_acesso_documento($e, $v);
        }
        $nome = (string) $e['ficheiro_nome'];
        $ascii = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT', $nome) ?: 'documento.pdf'), '_');
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($v === 'descarregar' ? 'attachment' : 'inline') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
        header('Content-Length: ' . filesize($ficheiro));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        if ($metodo !== 'HEAD') {
            readfile($ficheiro);
        }
        exit;
    }
    if ($v !== '') {
        header('Location: ' . $base);
        exit;
    }
    if ($metodo !== 'HEAD') {
        registar_acesso_documento($e, 'pagina');
    }
    $botao_download = $download ? '<a class="botao botao-secundario botao-pequeno" href="' . h($base . '&v=descarregar') . '" data-leitor-descarregar>Descarregar PDF</a>' : '';
    documento((string) $e['titulo'], str_replace('class="cabecalho"', 'class="cabecalho cabecalho-leitor"', $cabecalho) . '<main class="leitor-doc" data-base="' . h($base) . '" data-pdfjs="' . h(versao_ficheiro('/assets/vendor/pdfjs/pdf.min.js')) . '" data-worker="' . h(versao_ficheiro('/assets/vendor/pdfjs/pdf.worker.min.js')) . '">
      <div class="leitor-barra"><div class="contentor">
        <div class="leitor-titulo"><span class="sobretitulo">Documento enviado pela Gadgetmetodo</span><strong translate="no">' . h((string) $e['titulo']) . '</strong></div>
        <div class="leitor-controlos">
          <span class="leitor-pagina" hidden>Página <span data-leitor-atual>1</span> de <span data-leitor-total>-</span></span>
          <button type="button" class="botao botao-secundario botao-pequeno" data-leitor-ir="-1" aria-label="Página anterior" title="Página anterior" hidden>‹</button>
          <button type="button" class="botao botao-secundario botao-pequeno" data-leitor-ir="1" aria-label="Página seguinte" title="Página seguinte" hidden>›</button>
          ' . $botao_download . '
        </div>
      </div></div>
      <noscript><div class="contentor estreito"><p class="aviso aviso-erro">Para ver o documento nesta página, ative o JavaScript.</p>' . ($download ? '<p><a href="' . h($base . '&v=descarregar') . '">Descarregar PDF</a></p>' : '') . '</div></noscript>
      <p class="contentor estreito texto-suave leitor-estado" data-leitor-estado>A abrir o documento…</p>
      <div class="contentor estreito aviso aviso-erro" data-leitor-erro hidden><p>Não foi possível mostrar o documento neste navegador. Tente noutro navegador ou peça ajuda a <a href="mailto:info@gadgetmetodo.pt">info@gadgetmetodo.pt</a>.</p>' . ($download ? '<p><a href="' . h($base . '&v=descarregar') . '">Descarregar PDF</a></p>' : '') . '</div>
      <div class="leitor-paginas" data-leitor-paginas></div>
      <p class="contentor leitor-rodape texto-suave"><a href="/privacidade/" target="_blank" rel="noopener">Privacidade</a></p>
      <span hidden data-leitor-t-pagina>Página</span>
    </main>
    <script type="module" src="' . h(versao_ficheiro('/assets/js/documento-leitor.js')) . '"></script>');
}

/* Administração: enviar, monitorizar, reenviar, desativar e apagar */

function estado_envio_documento(array $e): array
{
    if ($e['estado'] === 'enviado' && $e['expira'] && strtotime((string) $e['expira']) < time()) {
        return ['Ligação expirada', ''];
    }
    $tipo = ['enviado' => 'ok', 'falhou' => 'erro', 'desativado' => ''][$e['estado']] ?? '';
    return [DOCUMENTO_ESTADOS[$e['estado']] ?? $e['estado'], $tipo];
}

/* Leitura registada pelo leitor: resumos, relatório e conservação */

const LEITURA_CONSERVACAO_DIAS = 365;

function duracao_leitura(int $s): string
{
    if ($s < 60) {
        return $s . ' s';
    }
    if ($s < 3600) {
        return intdiv($s, 60) . ' min' . ($s % 60 ? ' ' . ($s % 60) . ' s' : '');
    }
    return intdiv($s, 3600) . ' h ' . intdiv($s % 3600, 60) . ' min';
}

// Coluna "Leitura registada" da lista: tempo de leitura ativa e páginas vistas
function resumo_leitura(array $e): string
{
    if (!(int) $e['segundos_leitura'] && !(int) $e['paginas_vistas']) {
        return '<span class="texto-suave">-</span>';
    }
    $total = (int) ($e['paginas'] ?? 0);
    return '<span>' . h(duracao_leitura((int) $e['segundos_leitura'])) . '</span><br><span class="texto-suave">' . (int) $e['paginas_vistas'] . ($total ? ' de ' . $total : '') . ' páginas</span>';
}

// O PDF de um envio, para as miniaturas do relatório (só administração)
function documento_pdf_admin(int $envio_id): void
{
    $e = linha_bd('SELECT d.ficheiro, d.ficheiro_nome FROM documentos_envios e JOIN documentos d ON d.id = e.documento_id WHERE e.id = ?', [$envio_id]);
    $ficheiro = $e ? pasta_documentos() . '/' . basename((string) $e['ficheiro']) : '';
    if (!$e || !is_file($ficheiro)) {
        http_response_code(404);
        exit;
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="documento.pdf"');
    header('Content-Length: ' . filesize($ficheiro));
    header('Cache-Control: private, no-store');
    readfile($ficheiro);
    exit;
}

// O detalhe da leitura (sessões, páginas e zonas) é apagado 12 meses depois da sessão; os totais do envio ficam
function apagar_leituras_antigas(): void
{
    $limite = date('Y-m-d H:i:s', time() - LEITURA_CONSERVACAO_DIAS * 86400);
    if (!linha_bd('SELECT id FROM documentos_sessoes WHERE ultimo < ? LIMIT 1', [$limite])) {
        return;
    }
    executar('DELETE FROM documentos_zonas WHERE sessao_id IN (SELECT id FROM documentos_sessoes WHERE ultimo < ?)', [$limite]);
    executar('DELETE FROM documentos_paginas WHERE sessao_id IN (SELECT id FROM documentos_sessoes WHERE ultimo < ?)', [$limite]);
    executar('DELETE FROM documentos_sessoes WHERE ultimo < ?', [$limite]);
}

// Secção "Leitura do documento" do registo de um envio
function relatorio_leitura(array $e): string
{
    $id = (int) $e['id'];
    $total = (int) ($e['paginas'] ?? 0);
    $sessoes = consulta('SELECT * FROM documentos_sessoes WHERE envio_id = ? ORDER BY id DESC LIMIT 200', [$id]);
    if (!$sessoes) {
        return '<h2 class="espaco-topo">Leitura do documento</h2><p class="texto-suave">O destinatário ainda não abriu o documento no leitor.</p>';
    }
    $com = array_filter($sessoes, function ($s) { return (int) $s['registo'] === 1; });
    $paginas = consulta('SELECT p.pagina, SUM(p.segundos) AS segundos, SUM(p.visitas) AS visitas FROM documentos_paginas p JOIN documentos_sessoes s ON s.id = p.sessao_id WHERE s.envio_id = ? GROUP BY p.pagina ORDER BY p.pagina', [$id]);
    $zonas = consulta('SELECT z.pagina, z.zona, SUM(z.segundos_ecra) AS ecra, SUM(z.segundos_cursor) AS cursor, SUM(z.cliques) AS cliques FROM documentos_zonas z JOIN documentos_sessoes s ON s.id = z.sessao_id WHERE s.envio_id = ? GROUP BY z.pagina, z.zona', [$id]);
    $por_pagina = [];
    foreach ($paginas as $p) {
        $por_pagina[(int) $p['pagina']] = $p;
    }
    $total = max($total, $por_pagina ? max(array_keys($por_pagina)) : 0);
    $nao_vistas = [];
    for ($n = 1; $n <= $total; $n++) {
        if (!isset($por_pagina[$n])) {
            $nao_vistas[] = $n;
        }
    }
    // Percurso da primeira sessão com registo (ordem da primeira visita a cada página)
    $primeira = $com ? end($com) : null;
    $percurso = $primeira ? array_column(consulta('SELECT pagina FROM documentos_paginas WHERE sessao_id = ? ORDER BY ordem LIMIT 60', [$primeira['id']]), 'pagina') : [];
    $ultima = null;
    foreach ($com as $s) {
        if ($s['ultima_pagina']) {
            $ultima = (int) $s['ultima_pagina'];
            break;
        }
    }
    $html = '<h2 class="espaco-topo">Leitura do documento</h2>';
    if (!$com) {
        $html .= '<p class="texto-suave">O destinatário abriu o documento, mas a leitura não foi registada (por exemplo, fechou a página logo a seguir). Só ficam as aberturas, na cronologia.</p>';
    } else {
        $vistas = count($por_pagina);
        $html .= '<div class="numeros">
          <div><strong>' . h(duracao_leitura((int) $e['segundos_leitura'])) . '</strong>leitura ativa</div>
          <div><strong>' . $vistas . ($total ? ' de ' . $total : '') . '</strong>páginas vistas' . ($total ? ' (' . (int) round(100 * $vistas / $total) . ' %)' : '') . '</div>
          <div><strong>' . count($com) . '</strong>sessões com registo</div>
          <div><strong>' . ($ultima ?? '-') . '</strong>última página vista</div>
        </div>';
        $max = max(1, ...array_map(function ($p) { return (int) $p['segundos']; }, $paginas ?: [['segundos' => 1]]));
        $linhas = '';
        for ($n = 1; $n <= $total; $n++) {
            $p = $por_pagina[$n] ?? null;
            $seg = (int) ($p['segundos'] ?? 0);
            $linhas .= '<tr' . ($p ? '' : ' class="texto-suave"') . '><td data-valor="' . $n . '">' . $n . '</td><td data-valor="' . $seg . '">' . ($p ? h(duracao_leitura($seg)) : 'Não vista') . '</td><td>' . (int) ($p['visitas'] ?? 0) . '</td>'
                . '<td class="leitura-barra-celula">' . ($seg ? '<span class="leitura-barra" style="width:' . round(100 * $seg / $max, 1) . '%"></span>' : '') . '</td></tr>';
        }
        $html .= ($percurso ? '<p class="texto-suave"><strong>Percurso da primeira leitura (páginas, pela ordem da primeira visita):</strong> <span translate="no">' . h(implode(' › ', $percurso)) . '</span></p>' : '')
            . ($nao_vistas ? '<p class="texto-suave"><strong>Páginas não vistas:</strong> <span translate="no">' . h(implode(', ', $nao_vistas)) . '</span></p>' : ($total ? '<p class="texto-suave">Todas as páginas foram vistas.</p>' : ''))
            . '<div class="conteudo tabela-rolante"><table class="sem-filtro"><thead><tr><th scope="col">Página</th><th scope="col">Tempo</th><th scope="col">Visitas</th><th scope="col">Tempo relativo</th></tr></thead><tbody>' . $linhas . '</tbody></table></div>';
        // Mapas por zona: desenhados no navegador sobre as miniaturas das páginas (documento-relatorio.js)
        $mapa = [];
        foreach ($zonas as $z) {
            $mapa[(int) $z['pagina']][(int) $z['zona']] = [(int) $z['ecra'], (int) $z['cursor'], (int) $z['cliques']];
        }
        $dados = ['pdf' => url('documentos', ['pdf' => $id]), 'paginas' => $total, 'zonas' => $mapa,
            'pdfjs' => versao_ficheiro('/assets/vendor/pdfjs/pdf.min.js'), 'worker' => versao_ficheiro('/assets/vendor/pdfjs/pdf.worker.min.js')];
        $html .= '<h3 class="espaco-topo">Zonas de cada página</h3>
          <p class="ajuda">Cada página está dividida em 3 colunas e 4 linhas; quanto mais escura a zona, maior o valor. "Tempo no ecrã" mede a zona visível durante a leitura (também no telemóvel); "Cursor" o tempo com o rato por cima (só em computador); "Cliques e toques" cada clique ou toque na zona. Passe o cursor numa zona para ver os valores.</p>
          <div class="leitura-mapas" data-leitura-mapas data-leitura-dados="' . h((string) json_encode($dados)) . '">
            <label class="texto-suave">Mostrar <select data-leitura-medida><option value="0">Tempo no ecrã</option><option value="1">Cursor</option><option value="2">Cliques e toques</option></select></label>
            <div class="leitura-miniaturas" data-leitura-miniaturas><p class="texto-suave">A preparar as miniaturas…</p></div>
            <span hidden data-t="pagina">Página</span><span hidden data-t="zona">Zona</span><span hidden data-t="ecra">s no ecrã</span><span hidden data-t="cursor">s com o cursor</span><span hidden data-t="cliques">cliques ou toques</span><span hidden data-t="erro">Não foi possível mostrar as miniaturas do documento.</span>
          </div>
          <script type="module" src="' . h(versao_ficheiro('/assets/js/documento-relatorio.js')) . '"></script>';
    }
    $dispositivos = ['computador' => 'Computador', 'tablet' => 'Tablet', 'telemovel' => 'Telemóvel', '' => '-'];
    $linhas = '';
    foreach ($sessoes as $s) {
        $n = (int) (linha_bd('SELECT COUNT(*) AS n FROM documentos_paginas WHERE sessao_id = ?', [$s['id']])['n'] ?? 0);
        $linhas .= '<tr><td data-valor="' . h((string) $s['inicio']) . '">' . h(data_hora((string) $s['inicio'])) . '</td>'
            . '<td>' . ($s['registo'] ? h(duracao_leitura((int) $s['segundos'])) : '<span class="texto-suave">Sem registo</span>') . '</td>'
            . '<td>' . ($s['registo'] ? $n . ($total ? ' de ' . $total : '') : '-') . '</td>'
            . '<td>' . ($s['registo'] && $s['ultima_pagina'] ? (int) $s['ultima_pagina'] : '-') . '</td>'
            . '<td>' . ($s['descarregou'] ? 'Sim' : 'Não') . '</td>'
            . '<td>' . h($dispositivos[$s['dispositivo']] ?? '-') . '</td><td translate="no">' . h((string) $s['navegador']) . '</td></tr>';
    }
    return $html . '<h3 class="espaco-topo">Sessões de leitura</h3><div class="conteudo tabela-rolante"><table data-filtros="documento-sessoes"><thead><tr><th scope="col">Início</th><th scope="col">Leitura ativa</th><th scope="col">Páginas vistas</th><th scope="col">Última página</th><th scope="col">Descarregou</th><th scope="col" data-filtro="lista">Dispositivo</th><th scope="col" data-filtro="lista">Navegador</th></tr></thead><tbody>' . $linhas . '</tbody></table></div>
      <p class="ajuda">A leitura ativa conta só o tempo com o documento à frente e alguma atividade (deslocar, mexer o rato, tocar) no último minuto; não garante que o texto foi lido. A leitura de uma cópia descarregada não é registada. O detalhe é apagado 12 meses depois de cada sessão.</p>';
}

function admin_documentos(): void
{
    if (!documentos_prontos()) {
        pagina_area('documentos', 'Documentos', '<div class="aviso aviso-erro" role="alert">A base de dados ainda não tem as tabelas dos Documentos: a atualização (migração) não foi aplicada.'
            . (!empty($GLOBALS['erro_migracao']) ? ' Motivo: ' . h((string) $GLOBALS['erro_migracao']) : '') . '</div>
          <p>Abra <a href="' . h(url('migracoes')) . '">Configuração, Migrações</a> para ver o estado e aplicar as migrações em falta (é feita uma cópia de segurança antes).</p>', 'Gadgetmetodo');
    }
    $erros = [];
    $env = [];
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $acao = (string) ($_POST['acao'] ?? '');
        $envio = linha_bd('SELECT * FROM documentos_envios WHERE id = ?', [(int) ($_POST['envio'] ?? 0)]);
        if ($acao === 'enviar') {
            [$erros, $env] = documentos_receber_envio();
        } elseif ($envio && $acao === 'reenviar') {
            $dias = (int) ($_POST['validade'] ?? 30);
            $dias = isset(DOCUMENTO_VALIDADES[$dias]) ? $dias : 30;
            executar("UPDATE documentos_envios SET expira = ?, estado = 'enviado' WHERE id = ?", [date('Y-m-d H:i:s', time() + $dias * 86400), $envio['id']]);
            $ok = enviar_email_documento((int) $envio['id']);
            aviso($ok ? 'Email reenviado com uma ligação nova (a anterior deixou de funcionar).' : 'Não foi possível enviar o email. Confirme a configuração do email e tente de novo.', $ok ? 'ok' : 'erro');
            redirecionar('documentos', ['envio' => $envio['id']]);
        } elseif ($envio && $acao === 'desativar') {
            executar("UPDATE documentos_envios SET estado = 'desativado' WHERE id = ?", [$envio['id']]);
            aviso('Ligação desativada: o destinatário já não consegue abrir o documento.');
            redirecionar('documentos', ['envio' => $envio['id']]);
        } elseif ($envio && $acao === 'reativar') {
            executar("UPDATE documentos_envios SET estado = 'enviado' WHERE id = ?", [$envio['id']]);
            aviso('Ligação reativada.');
            redirecionar('documentos', ['envio' => $envio['id']]);
        } elseif ($envio && $acao === 'apagar') {
            $doc = linha_bd('SELECT * FROM documentos WHERE id = ?', [$envio['documento_id']]);
            $pdo = bd();
            $pdo->beginTransaction();
            executar('DELETE FROM documentos_zonas WHERE sessao_id IN (SELECT id FROM documentos_sessoes WHERE envio_id = ?)', [$envio['id']]);
            executar('DELETE FROM documentos_paginas WHERE sessao_id IN (SELECT id FROM documentos_sessoes WHERE envio_id = ?)', [$envio['id']]);
            executar('DELETE FROM documentos_sessoes WHERE envio_id = ?', [$envio['id']]);
            executar('DELETE FROM documentos_acessos WHERE envio_id = ?', [$envio['id']]);
            executar('DELETE FROM documentos_envios WHERE id = ?', [$envio['id']]);
            $ultimo = !linha_bd('SELECT id FROM documentos_envios WHERE documento_id = ? LIMIT 1', [$envio['documento_id']]);
            if ($ultimo) {
                executar('DELETE FROM documentos WHERE id = ?', [$envio['documento_id']]);
            }
            $pdo->commit();
            if ($ultimo && $doc) {
                @unlink(pasta_documentos() . '/' . basename((string) $doc['ficheiro']));
            }
            aviso('Envio apagado' . ($ultimo ? ', com o documento (não tinha outros envios)' : '') . '.');
            redirecionar('documentos');
        } else {
            negar();
        }
    }
    if (!empty($_GET['pdf'])) {
        documento_pdf_admin((int) $_GET['pdf']);
    }
    apagar_leituras_antigas();
    if (!empty($_GET['envio'])) {
        admin_documento_envio((int) $_GET['envio']);
    }

    $envios = consulta('SELECT e.*, d.titulo, d.ficheiro_nome, d.tamanho, d.paginas FROM documentos_envios e JOIN documentos d ON d.id = e.documento_id ORDER BY e.id DESC');
    $n = ['total' => count($envios), 'abertos' => 0, 'descarregados' => 0, 'por_abrir' => 0];
    $linhas = '';
    $data = function (?string $d, int $quantas) {
        return $quantas ? '<span data-valor="' . h((string) $d) . '">' . h(data_hora($d)) . ($quantas > 1 ? ' <span class="texto-suave">(' . $quantas . ' vezes)</span>' : '') . '</span>' : '<span class="texto-suave">Não</span>';
    };
    foreach ($envios as $e) {
        $visto = (int) $e['visualizacoes'] + (int) $e['downloads'] > 0;
        $n['abertos'] += $visto ? 1 : 0;
        $n['descarregados'] += (int) $e['downloads'] > 0 ? 1 : 0;
        $n['por_abrir'] += !$visto && $e['estado'] === 'enviado' ? 1 : 0;
        [$estado, $tipo] = estado_envio_documento($e);
        $linhas .= '<tr><td data-valor="' . h((string) ($e['enviado_em'] ?: $e['criado'])) . '">' . h(data_hora((string) ($e['enviado_em'] ?: $e['criado']))) . '</td>'
            . '<td translate="no">' . h((string) ($e['nome'] ?: $e['email'])) . ($e['nome'] ? '<br><span class="texto-suave">' . h((string) $e['email']) . '</span>' : '') . '</td>'
            . '<td><span translate="no">' . h((string) $e['titulo']) . '</span><br><span class="texto-suave" translate="no">' . h((string) $e['assunto']) . '</span></td>'
            . '<td>' . etiqueta($estado, $tipo) . '</td>'
            . '<td>' . $data($e['primeira_abertura'], (int) $e['aberturas']) . '</td>'
            . '<td>' . $data($e['primeira_visualizacao'], (int) $e['visualizacoes']) . '</td>'
            . '<td>' . $data($e['primeiro_download'], (int) $e['downloads']) . '</td>'
            . '<td data-valor="' . (int) $e['segundos_leitura'] . '">' . resumo_leitura($e) . '</td>'
            . '<td><a href="' . h(url('documentos', ['envio' => $e['id']])) . '">Detalhe</a></td></tr>';
    }
    $v = function (string $k, string $padrao = '') use ($env) { return (string) ($env[$k] ?? $padrao); };
    $validade = (int) ($env['validade'] ?? 30);

    pagina_area('documentos', 'Documentos', '
      <p class="texto-suave">Envie documentos em PDF por ligação pessoal, sem anexos: cada destinatário recebe um email com a ligação, com o grafismo e a assinatura dos outros emails. O documento abre logo no leitor do site, que regista as páginas vistas, o tempo em cada página e as zonas onde clicou ou passou o cursor. A lista abaixo mostra o que aconteceu com cada envio.</p>
      <div class="numeros">
        <div><strong>' . $n['total'] . '</strong>envios</div>
        <div><strong>' . $n['abertos'] . '</strong>vistos ou descarregados</div>
        <div><strong>' . $n['descarregados'] . '</strong>descarregados</div>
        <div><strong>' . $n['por_abrir'] . '</strong>por abrir</div>
      </div>

      <h2 class="espaco-topo" id="enviar">Enviar um documento</h2>
      ' . ($erros ? '<div class="aviso aviso-erro" role="alert">' . h(implode(' ', $erros)) . '</div>' : '') . '
      <form method="post" action="' . h(url('documentos')) . '#enviar" enctype="multipart/form-data" class="formulario">' . campo_csrf() . '<input type="hidden" name="acao" value="enviar">
        <div class="campo"><label for="c-ficheiro">Documento em PDF (até ' . (DOCUMENTO_TAMANHO_MAX / 1048576) . ' MB)</label><input id="c-ficheiro" name="ficheiro" type="file" accept="application/pdf,.pdf" required></div>
        ' . campo('titulo', 'Nome do documento (em branco: o nome do ficheiro)', $v('titulo'), 'text', 'maxlength="160"') . '
        <div class="campos-2">' . campo('destinatarios', 'Destinatário(s): um ou mais emails, separados por vírgula', $v('destinatarios'), 'text', 'required maxlength="1000" autocomplete="off"')
          . campo('nome', 'Nome do destinatário (opcional, só com um destinatário)', $v('nome'), 'text', 'maxlength="120"') . '</div>
        ' . campo('assunto', 'Assunto do email', $v('assunto'), 'text', 'required maxlength="200"') . '
        ' . campo('corpo', 'Corpo do email (a ligação para o documento e a assinatura dos emails são acrescentadas no fim)', $v('corpo', DOCUMENTO_CORPO_PT), 'textarea', 'required maxlength="5000" rows="8"') . '
        <div class="campos-2">' . campo_select('idioma', 'Língua da página do documento e dos textos do email', IDIOMAS, $v('idioma', 'pt'))
          . campo_select('validade', 'A ligação funciona durante', DOCUMENTO_VALIDADES, $validade) . '</div>
        <p class="ajuda">Em inglês, se o corpo ficar com o texto sugerido em português, é usado o texto sugerido em inglês.</p>
        <label class="opcao consentimento"><input type="checkbox" name="avisar" value="1"' . (!$env || !empty($env['avisar']) ? ' checked' : '') . '> Avisar-me por email quando o destinatário vir ou descarregar o documento pela primeira vez</label>
        <label class="opcao consentimento"><input type="checkbox" name="copia" value="1"' . (!empty($env['copia']) ? ' checked' : '') . '> Enviar-me uma cópia oculta do email</label>
        <div><button class="botao" type="submit">Enviar</button></div>
      </form>

      <h2 class="espaco-topo" id="envios">Monitorização dos envios</h2>
      ' . ($linhas ? '<div class="conteudo tabela-rolante"><table data-filtros="documentos"><thead><tr><th scope="col">Enviado</th><th scope="col">Destinatário</th><th scope="col">Documento e assunto</th><th scope="col" data-filtro="lista">Estado</th><th scope="col">Ligação aberta</th><th scope="col">Documento visto</th><th scope="col">Descarregado</th><th scope="col">Leitura registada</th><th scope="col">Registo</th></tr></thead><tbody>' . $linhas . '</tbody></table></div>
      <p class="ajuda">"Ligação aberta" conta as aberturas da página do documento; alguns programas de email abrem as ligações sozinhos, para as verificar, antes do destinatário. "Documento visto" e "Descarregado" exigem um clique do destinatário e são os sinais fiáveis de leitura. "Leitura registada" é o tempo de leitura ativa e as páginas vistas, no leitor; o detalhe por página e por zona está no registo de cada envio.</p>' : '<p class="texto-suave">Ainda não foram enviados documentos.</p>'), 'Gadgetmetodo');
}

// Valida o formulário, guarda o PDF e cria e envia um envio por destinatário; devolve [erros, valores enviados]
function documentos_receber_envio(): array
{
    $env = ['titulo' => texto('titulo', 160), 'destinatarios' => texto('destinatarios', 1000), 'nome' => texto('nome', 120), 'assunto' => texto('assunto', 200),
        'corpo' => texto('corpo', 5000, true), 'idioma' => isset(IDIOMAS[$_POST['idioma'] ?? '']) ? (string) $_POST['idioma'] : 'pt',
        'validade' => isset(DOCUMENTO_VALIDADES[(int) ($_POST['validade'] ?? 0)]) ? (int) $_POST['validade'] : 30, 'avisar' => !empty($_POST['avisar']), 'copia' => !empty($_POST['copia'])];
    $erros = [];
    $emails = lista_emails($env['destinatarios']);
    if ($emails === false || !$emails) {
        $erros[] = 'Indique um ou mais emails válidos, separados por vírgula.';
    } elseif (count($emails) > 20) {
        $erros[] = 'No máximo 20 destinatários por envio.';
    }
    if ($env['assunto'] === '') {
        $erros[] = 'Indique o assunto do email.';
    }
    if ($env['corpo'] === '') {
        $erros[] = 'Escreva o corpo do email.';
    }
    $up = $_FILES['ficheiro'] ?? null;
    $codigo = (int) ($up['error'] ?? UPLOAD_ERR_NO_FILE);
    if (!$up || $codigo !== UPLOAD_ERR_OK || !is_uploaded_file((string) $up['tmp_name'])) {
        $erros[] = in_array($codigo, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'O ficheiro é maior do que o servidor aceita.' : 'Escolha o documento em PDF.';
    } elseif ((int) $up['size'] > DOCUMENTO_TAMANHO_MAX) {
        $erros[] = 'O documento tem mais de ' . (DOCUMENTO_TAMANHO_MAX / 1048576) . ' MB.';
    } elseif ((string) file_get_contents((string) $up['tmp_name'], false, null, 0, 5) !== '%PDF-') {
        $erros[] = 'O ficheiro escolhido não é um PDF.';
    }
    if ($erros) {
        return [$erros, $env];
    }
    if ($env['idioma'] === 'en' && str_replace("\r", '', $env['corpo']) === DOCUMENTO_CORPO_PT) {
        $env['corpo'] = DOCUMENTO_CORPO_EN;
    }
    $nome_original = mb_substr(str_replace(['/', '\\', "\0"], '_', (string) $up['name']), 0, 200);
    if (strtolower(pathinfo($nome_original, PATHINFO_EXTENSION)) !== 'pdf') {
        $nome_original .= '.pdf';
    }
    $destino = bin2hex(random_bytes(12)) . '.pdf';
    if (!move_uploaded_file((string) $up['tmp_name'], pasta_documentos() . '/' . $destino)) {
        return [['Não foi possível guardar o documento.'], $env];
    }
    $titulo = $env['titulo'] !== '' ? $env['titulo'] : pathinfo($nome_original, PATHINFO_FILENAME);
    $por = (int) (utilizador()['id'] ?? 0) ?: null;
    $doc = executar('INSERT INTO documentos (titulo, ficheiro, ficheiro_nome, tamanho, criado, por) VALUES (?, ?, ?, ?, ?, ?)', [$titulo, $destino, $nome_original, (int) $up['size'], agora(), $por]);
    $enviados = 0;
    $falhas = [];
    $ultimo = 0;
    foreach ($emails as $email) {
        $ultimo = executar('INSERT INTO documentos_envios (documento_id, email, nome, assunto, corpo, idioma, token, expira, avisar, estado, criado, por, permitir_download) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$doc, $email, count($emails) === 1 ? $env['nome'] : '', $env['assunto'], $env['corpo'], $env['idioma'], hash('sha256', bin2hex(random_bytes(24))),
             date('Y-m-d H:i:s', time() + $env['validade'] * 86400), $env['avisar'] ? 1 : 0, 'falhou', agora(), $por, 1]);
        if (enviar_email_documento((int) $ultimo, $env['copia'])) {
            $enviados++;
        } else {
            $falhas[] = $email;
        }
    }
    if ($falhas) {
        aviso('Documento guardado. Enviado a ' . $enviados . ' de ' . count($emails) . ' destinatário(s); falhou o envio para: ' . h(implode(', ', $falhas)) . '. Confirme a configuração do email e use "Reenviar" no registo do envio.', 'erro');
    } else {
        aviso('Documento enviado a ' . $enviados . ' destinatário(s).');
    }
    count($emails) === 1 ? redirecionar('documentos', ['envio' => $ultimo]) : redirecionar('documentos', [], 'envios');
    return [[], $env];
}

function admin_documento_envio(int $id): void
{
    $e = linha_bd('SELECT e.*, d.titulo, d.ficheiro_nome, d.tamanho, d.paginas, d.criado AS documento_criado FROM documentos_envios e JOIN documentos d ON d.id = e.documento_id WHERE e.id = ?', [$id]);
    if (!$e) {
        http_response_code(404);
        pagina_erro('Envio não encontrado', 'O envio pedido não existe ou foi apagado.');
    }
    [$estado, $tipo] = estado_envio_documento($e);
    $tipos = ['pagina' => 'Abriu a ligação', 'ver' => 'Viu o documento', 'descarregar' => 'Descarregou o documento'];
    $acessos = consulta('SELECT * FROM documentos_acessos WHERE envio_id = ? ORDER BY id DESC LIMIT 500', [$id]);
    $quem = $e['por'] ? linha_bd('SELECT nome FROM utilizadores WHERE id = ?', [$e['por']]) : null;
    $outros = consulta('SELECT id, email, nome FROM documentos_envios WHERE documento_id = ? AND id <> ? ORDER BY id', [$e['documento_id'], $id]);
    $botao = function (string $acao, string $texto, string $confirmar = '', string $classe = 'botao-secundario', string $extra = '') use ($id) {
        return '<form method="post" action="' . h(url('documentos')) . '" class="form-inline">' . campo_csrf() . '<input type="hidden" name="acao" value="' . $acao . '"><input type="hidden" name="envio" value="' . $id . '">'
            . $extra . '<button class="botao ' . $classe . ' botao-pequeno" type="submit"' . ($confirmar !== '' ? ' data-confirmar="' . h($confirmar) . '"' : '') . '>' . h($texto) . '</button></form>';
    };
    // Prazo da ligação
    $prazo = '-';
    if ($e['expira']) {
        $dias = (int) ceil((strtotime((string) $e['expira']) - time()) / 86400);
        $prazo = '<div>' . h(data_hora((string) $e['expira'])) . '</div>' . ($e['estado'] === 'enviado' && $dias > 0 ? '<div class="texto-suave">' . ($dias === 1 ? 'Falta 1 dia' : 'Faltam ' . $dias . ' dias') . '</div>' : '');
    }
    // Números do envio: cada um com a primeira e a última vez
    $cartao = function (int $n, string $rotulo, ?string $primeira, ?string $ultima) {
        if (!$n) {
            return '<div class="envio-num vazio"><strong>0</strong><div>' . $rotulo . '</div><div class="envio-num-data">Ainda não</div></div>';
        }
        return '<div class="envio-num"><strong>' . $n . '</strong><div>' . $rotulo . '</div>' . ($n > 1 ? '<div class="envio-num-data">Primeira: ' . h(data_hora((string) $primeira)) . '</div><div class="envio-num-data">Última: ' . h(data_hora((string) $ultima)) . '</div>' : '<div class="envio-num-data">' . h(data_hora((string) $primeira)) . '</div>') . '</div>';
    };
    $primeiro = $e['primeira_visualizacao'] ?: $e['primeiro_download'];
    $reacao = $primeiro && $e['enviado_em'] ? duracao_leitura(max(0, strtotime((string) $primeiro) - strtotime((string) $e['enviado_em']))) : '';
    // Cronologia: envio e acessos, do mais recente para o mais antigo
    $icones = ['pagina' => 'abriu', 'ver' => 'viu', 'descarregar' => 'descarregou'];
    $eventos = '';
    $resto = '';
    foreach ($acessos as $i => $a) {
        $filtro = in_array($a['navegador'], ['Filtro automático', 'Desconhecido'], true);
        $item = '<li class="cronologia-' . h($icones[$a['tipo']] ?? 'abriu') . '"><time>' . h(data_hora((string) $a['registado'])) . '</time><span>' . h($tipos[$a['tipo']] ?? $a['tipo']) . '</span><span class="texto-suave"' . ($filtro ? '' : ' translate="no"') . '>' . h((string) $a['navegador']) . '</span></li>';
        $i < 12 ? $eventos .= $item : $resto .= $item;
    }
    if ($e['enviado_em']) {
        $item = '<li class="cronologia-enviado"><time>' . h(data_hora((string) $e['enviado_em'])) . '</time><span>Email enviado</span><span class="texto-suave" translate="no">' . ($quem ? h((string) $quem['nome']) : '') . '</span></li>';
        count($acessos) < 12 ? $eventos .= $item : $resto .= $item;
    }
    pagina_area('documentos', 'Registo do envio', '
      <p><a href="' . h(url('documentos')) . '#envios">Voltar à monitorização dos envios</a></p>
      <section class="conteudo envio-cabecalho">
        <div class="envio-topo">
          <div>
            <span class="sobretitulo">Documento enviado</span>
            <h2 translate="no">' . h((string) $e['titulo']) . '</h2>
            <ul class="envio-meta texto-suave"><li translate="no">' . h((string) $e['ficheiro_nome']) . '</li><li>' . h(tamanho_legivel((int) $e['tamanho'])) . '</li>' . ($e['paginas'] ? '<li>' . (int) $e['paginas'] . ' páginas</li>' : '') . '<li><a href="' . h(url('documentos', ['pdf' => $id])) . '" target="_blank" rel="noopener">Abrir o PDF</a></li></ul>
          </div>
          <div class="envio-estado">' . etiqueta($estado, $tipo) . '</div>
        </div>
        <dl class="envio-dados">
          <div><dt>Destinatário</dt><dd translate="no"><div>' . h((string) ($e['nome'] ?: $e['email'])) . '</div>' . ($e['nome'] ? '<div class="texto-suave">' . h((string) $e['email']) . '</div>' : '') . '</dd></div>
          <div><dt>Assunto</dt><dd translate="no">' . h((string) $e['assunto']) . '</dd></div>
          <div><dt>Enviado</dt><dd><div>' . (h(data_hora((string) $e['enviado_em'])) ?: '-') . '</div>' . ($quem ? '<div class="texto-suave" translate="no">' . h((string) $quem['nome']) . '</div>' : '') . '</dd></div>
          <div><dt>Ligação válida até</dt><dd>' . $prazo . '</dd></div>
          <div><dt>Língua</dt><dd>' . h(IDIOMAS[$e['idioma']] ?? $e['idioma']) . '</dd></div>
          <div><dt>Aviso por email</dt><dd>' . (!empty($e['avisar']) ? 'Na primeira abertura ou descarga' : 'Não') . '</dd></div>
        </dl>
        <div class="acoes envio-acoes">
          ' . $botao('reenviar', 'Reenviar com uma ligação nova', 'Reenviar o email a ' . $e['email'] . '? A ligação anterior deixa de funcionar.', 'botao-secundario',
            '<label class="texto-suave">Válida durante <select name="validade">' . opcoes_select(DOCUMENTO_VALIDADES, 30) . '</select></label> ') . '
          ' . ($e['estado'] === 'desativado' ? $botao('reativar', 'Reativar a ligação') : $botao('desativar', 'Desativar a ligação', 'Desativar a ligação? O destinatário deixa de conseguir abrir o documento.')) . '
          ' . $botao('apagar', 'Apagar o envio', 'Apagar este envio e o seu registo de aberturas? Não pode ser desfeito.') . '
        </div>
        <details class="programa"><summary>Corpo do email</summary><div class="programa-corpo" translate="no">' . html_paragrafos((string) $e['corpo']) . '</div></details>
        ' . ($outros ? '<p class="texto-suave">O mesmo documento foi enviado também a: ' . implode(', ', array_map(function ($o) { return '<a href="' . h(url('documentos', ['envio' => $o['id']])) . '" translate="no">' . h((string) ($o['nome'] ?: $o['email'])) . '</a>'; }, $outros)) . '.</p>' : '') . '
      </section>

      <h2 class="espaco-topo">Resumo</h2>
      <div class="envio-numeros">
        ' . $cartao((int) $e['aberturas'], 'ligação aberta', $e['primeira_abertura'], $e['ultima_abertura']) . '
        ' . $cartao((int) $e['visualizacoes'], 'documento visto', $e['primeira_visualizacao'], $e['ultima_visualizacao']) . '
        ' . $cartao((int) $e['downloads'], 'descarregado', $e['primeiro_download'], $e['ultimo_download']) . '
        <div class="envio-num' . ($reacao ? '' : ' vazio') . '"><strong translate="no">' . ($reacao ? h($reacao) : '-') . '</strong><div>até ao primeiro acesso</div><div class="envio-num-data">' . ($reacao ? 'Desde o envio do email' : 'Ainda não viu nem descarregou') . '</div></div>
      </div>
      <p class="ajuda">"Ligação aberta" pode incluir verificações automáticas de programas de email ou de segurança. "Documento visto" e "Descarregado" exigem um clique do destinatário.</p>

      ' . relatorio_leitura($e) . '

      <h2 class="espaco-topo">Cronologia</h2>
      ' . ($eventos ? '<ol class="cronologia">' . $eventos . '</ol>'
        . ($resto ? '<details class="cronologia-resto"><summary>Ver os registos anteriores</summary><ol class="cronologia">' . $resto . '</ol></details>' : '')
        . '<p class="ajuda">"Filtro automático" é um programa de email ou de segurança que abriu a ligação para a verificar, não o destinatário.</p>' : '<p class="texto-suave">Ainda sem registos.</p>'), 'Documentos');
}
