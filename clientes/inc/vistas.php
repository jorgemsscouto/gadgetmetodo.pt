<?php
// Área de clientes: estrutura das páginas, entrada e páginas de erro.

declare(strict_types=1);

// Separadores da Configuração (só administração)
const CONFIGURACAO = ['configuracao' => 'Visão geral', 'utilizadores' => 'Utilizadores', 'precos' => 'Preços', 'comunicacao' => 'Comunicação', 'certificados_config' => 'Certificados', 'migracoes' => 'Migrações'];

// Ícones do menu (traço simples, 24 x 24), como na barra lateral do portal de referência
const ICONES_MENU = [
    'painel' => '<rect width="7" height="9" x="3" y="3" rx="1.5"/><rect width="7" height="5" x="14" y="3" rx="1.5"/><rect width="7" height="9" x="14" y="12" rx="1.5"/><rect width="7" height="5" x="3" y="16" rx="1.5"/>',
    'turmas' => '<path d="m12 2 10 5-10 5L2 7z"/><path d="m2 17 10 5 10-5M2 12l10 5 10-5"/>',
    'calendario' => '<path d="M8 2v4M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/>',
    'cursos' => '<path d="M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2z"/><path d="M22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z"/>',
    'inscricoes' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    'formandos' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m16 11 2 2 4-4"/>',
    'diagnosticos' => '<rect width="8" height="4" x="8" y="2" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>',
    'clientes' => '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2M10 6h4M10 10h4M10 14h4M10 18h4"/>',
    'pedidos' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
    'documentos' => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="m9 15 2 2 4-4"/>',
    'configuracao' => '<path d="M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4"/>',
    'conta' => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
    'presencas' => '<path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c3 3 9 3 12 0v-5M22 10v6"/>',
];

function menu_area(string $atual): string
{
    $itens = eh_admin()
        ? ['painel' => 'Painel', 'cursos' => 'Cursos', 'turmas' => 'Turmas', 'calendario' => 'Calendário', 'formandos' => 'Formandos', 'clientes' => 'Clientes', 'documentos' => 'Documentos', 'pedidos' => 'Pedidos do site', 'configuracao' => 'Configuração', 'conta' => 'A minha conta']
        : (eh_formando() ? ['painel' => 'As minhas formações', 'conta' => 'A minha conta']
            : ['painel' => 'Painel', 'calendario' => 'Formações', 'inscricoes' => 'Inscrições'] + (tambem_formando() ? ['presencas' => 'As minhas formações'] : []) + ['conta' => 'A minha conta']);
    $atual = eh_admin() && isset(CONFIGURACAO[$atual]) ? 'configuracao' : $atual;
    $html = '';
    foreach ($itens as $p => $nome) {
        $icone = $p === 'painel' && eh_formando() ? ICONES_MENU['presencas'] : (ICONES_MENU[$p] ?? '');
        $html .= '<li><a href="' . h(url($p)) . '"' . ($p === $atual ? ' aria-current="page"' : '') . '>'
            . ($icone !== '' ? '<svg class="menu-icone" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icone . '</svg>' : '')
            . '<span>' . h($nome) . '</span></a></li>';
    }
    return '<nav id="area-navegacao" class="area-nav" aria-label="Área reservada"><div class="contentor"><ul>' . $html . '</ul></div></nav>';
}

function submenu_configuracao(string $atual): string
{
    if (!eh_admin() || !isset(CONFIGURACAO[$atual])) {
        return '';
    }
    $html = '';
    foreach (CONFIGURACAO as $p => $nome) {
        $html .= '<li><a href="' . h(url($p)) . '"' . ($p === $atual ? ' aria-current="page"' : '') . '>' . h($nome) . '</a></li>';
    }
    return '<nav class="area-subnav" aria-label="Configuração"><ul>' . $html . '</ul></nav>';
}

// Acrescenta ao endereço a data de alteração do ficheiro, para os navegadores não usarem cópias antigas
function versao_ficheiro(string $caminho): string
{
    $t = @filemtime(dirname(__DIR__, 2) . $caminho);
    return $caminho . ($t ? '?v=' . $t : '');
}

function documento(string $titulo, string $corpo): void
{
    echo '<!doctype html>
<html lang="pt-PT">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="google-site-verification" content="T-qA5H44j2vhQVk4bXzkT5a7o4SyuFCCZq0zogR4iLs">
  <meta name="robots" content="noindex, nofollow">
  <meta name="google" content="notranslate">
  <title>' . h($titulo) . ' | Área reservada | Gadgetmetodo, Lda.</title>
  <script src="' . h(versao_ficheiro('/assets/js/js-ativo.js')) . '"></script>
  <link rel="icon" href="/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="' . h(versao_ficheiro('/assets/css/site.css')) . '">
  <link rel="stylesheet" href="' . h(versao_ficheiro('/assets/css/area.css')) . '">
</head>
<body class="area">
' . $corpo . '
  <footer class="area-rodape"><div class="contentor">© 2026 Gadgetmetodo, Lda. · <a href="/">Website</a> · <a href="/privacidade/">Política de privacidade</a></div></footer>
  <script src="' . h(versao_ficheiro('/assets/js/copiar.js')) . '" defer></script>
  <script src="' . h(versao_ficheiro('/assets/js/area.js')) . '" defer></script>
</body>
</html>
';
    exit;
}

// Iniciais do utilizador para o círculo do cabeçalho ("Ana Martins" dá "AM")
function iniciais(string $nome): string
{
    $partes = preg_split('/\s+/u', trim($nome)) ?: [];
    $primeira = $partes[0] ?? '';
    $ultima = count($partes) > 1 ? $partes[count($partes) - 1] : '';
    return mb_strtoupper(mb_substr($primeira, 0, 1) . mb_substr($ultima, 0, 1));
}

// Página da área: barra lateral com a marca e o menu (em cima, nos ecrãs estreitos), cabeçalho com o utilizador e conteúdo
function pagina_area(string $atual, string $titulo, string $conteudo, string $sobretitulo = ''): void
{
    $u = utilizador();
    $perfil = $u['papel'] === 'cliente' ? (string) $u['cliente_nome'] : PAPEIS[$u['papel']];
    documento($titulo, '<div class="area-app">
  <aside class="area-lateral">
    <a class="marca" href="/"><img src="/assets/marca/logotipo.svg" alt="Gadgetmetodo, Lda." width="234" height="42"></a>
    <button class="area-menu-botao" type="button" aria-expanded="false" aria-controls="area-navegacao"><span class="visualmente-oculto">Menu</span><svg class="icone-menu" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 5h16M4 12h16M4 19h16"/></svg><svg class="icone-fechar" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
    ' . menu_area($atual) . '
  </aside>
  <div class="area-principal">
    <header class="area-topo"><div class="area-utilizador"><span class="area-quem"><strong translate="no">' . h($u['nome']) . '</strong><small>' . h($perfil) . '</small></span><span class="area-avatar" aria-hidden="true">' . h(iniciais((string) $u['nome'])) . '</span>' . seletor_idioma_area() . '<a class="botao botao-secundario" href="' . h(url('sair')) . '">Terminar sessão</a></div></header>
    <main class="secao area-conteudo"><div class="contentor">
      ' . submenu_configuracao($atual) . avisos() . '
      ' . ($sobretitulo ? '<span class="sobretitulo">' . h($sobretitulo) . '</span>' : '') . '
      <h1>' . h($titulo) . '</h1>
      ' . $conteudo . '
    </div></main>
  </div>
</div>');
}

function pagina_entrada(string $erro = ''): void
{
    $primeiro = (int) (linha_bd('SELECT COUNT(*) AS n FROM utilizadores')['n'] ?? 0) === 0;
    documento('Entrar', '<header class="cabecalho"><div class="contentor"><a class="marca" href="/"><img src="/assets/marca/logotipo.svg" alt="Gadgetmetodo, Lda." width="234" height="42"></a>' . seletor_idioma_area() . '</div></header>
  <main class="secao"><div class="contentor estreito">
    ' . avisos() . '
    <div class="entrada-cartao-marca">
      <span class="sobretitulo">Gadgetmetodo · Simplificar, organizar, fazer acontecer</span>
      <h1>Área reservada</h1>
      <p>Formações, inscrições, presenças e documentos dos clientes e formandos num só lugar.</p>
    </div>
    <div class="entrada-cartao">
      <span class="sobretitulo">Área reservada</span>
      <h2>Iniciar sessão</h2>
      ' . ($primeiro ? '<div class="aviso aviso-info">Primeiro acesso: entre com o email info@gadgetmetodo.pt e a palavra-passe da área reservada (<code>./configurar-formulario.sh --acesso</code>). Fica criada a conta de administração.</div>' : '') . '
      <form method="post" action="' . h(url('entrar')) . '" class="formulario">' . campo_csrf() . '
        <div class="campo"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" required></div>
        <div class="campo"><label for="senha">Palavra-passe</label><input id="senha" name="senha" type="password" autocomplete="current-password" required>
        ' . ($erro ? '<p class="erro-campo">' . h($erro) . '</p>' : '') . '</div>
        <div><button class="botao" type="submit">Entrar</button></div>
      </form>
      <p class="entrada-nota">Acesso reservado a clientes, formandos e à equipa da Gadgetmetodo. Os formandos recebem por email, quando a inscrição é confirmada, a ligação para definir a palavra-passe. Para obter acesso, contacte <a href="mailto:info@gadgetmetodo.pt">info@gadgetmetodo.pt</a>.</p>
    </div>
  </div></main>');
}

function pagina_erro(string $titulo, string $texto): void
{
    $voltar = utilizador() ? '<a class="botao" href="' . h(url('painel')) . '">Voltar ao painel</a>' : '<a class="botao" href="area.php">Entrar</a>';
    documento($titulo, '<main class="secao"><div class="contentor estreito"><span class="sobretitulo">Área reservada</span><h1>' . h($titulo) . '</h1><p class="lead">' . h($texto) . '</p><div class="acoes">' . $voltar . '</div></div></main>');
}

/* Componentes */

function opcoes_select(array $opcoes, $selecionado, string $vazio = ''): string
{
    $html = $vazio !== '' ? '<option value="">' . h($vazio) . '</option>' : '';
    foreach ($opcoes as $valor => $rotulo) {
        $html .= '<option value="' . h((string) $valor) . '"' . ((string) $valor === (string) $selecionado ? ' selected' : '') . '>' . h($rotulo) . '</option>';
    }
    return $html;
}

function campo(string $nome, string $rotulo, string $valor = '', string $tipo = 'text', string $extra = '', string $id = ''): string
{
    $id = $id ?: 'c-' . $nome;
    if ($tipo === 'textarea') {
        return '<div class="campo"><label for="' . $id . '">' . $rotulo . '</label><textarea id="' . $id . '" name="' . h($nome) . '" ' . (strpos($extra, 'rows=') === false ? 'rows="4" ' : '') . $extra . '>' . h($valor) . '</textarea></div>';
    }
    return '<div class="campo"><label for="' . $id . '">' . $rotulo . '</label><input id="' . $id . '" name="' . h($nome) . '" type="' . $tipo . '" value="' . h($valor) . '" ' . $extra . '></div>';
}

function campo_select(string $nome, string $rotulo, array $opcoes, $selecionado, string $vazio = '', string $extra = ''): string
{
    return '<div class="campo"><label for="c-' . $nome . '">' . $rotulo . '</label><select id="c-' . $nome . '" name="' . h($nome) . '" ' . $extra . '>' . opcoes_select($opcoes, $selecionado, $vazio) . '</select></div>';
}

function nivel_etiqueta(?string $nivel): string
{
    $tipos = ['Inicial' => 'nivel1', 'Exploratório' => 'nivel2', 'Em adoção' => 'nivel3', 'Avançado' => 'nivel4'];
    return $nivel ? etiqueta($nivel, $tipos[$nivel] ?? '') : '';
}

function estado_etiqueta(string $estado, array $nomes): string
{
    $tipos = ['aberta' => 'ok', 'fechada' => '', 'cancelada' => 'erro', 'encerrada' => '', 'inscrito' => 'info', 'em_formacao' => 'ok', 'concluido' => 'ok',
        'certificado' => 'ok', 'encerrado' => '', 'desistiu' => 'erro', 'nao_concluido' => 'erro'];
    return etiqueta($nomes[$estado] ?? $estado, $tipos[$estado] ?? '');
}

// Lista de formações agrupada por mês, em formato de calendário.
// Na versão pública mostra as vagas disponíveis em vez do número de inscritos.
function calendario(array $formacoes, callable $acoes, bool $publico = false): string
{
    if (!$formacoes) {
        return '<p class="texto-suave">Não há formações agendadas.</p>';
    }
    $meses = ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
    $abrev = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    $dias = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
    $html = '';
    $mes_atual = '';
    foreach ($formacoes as $f) {
        $t = strtotime($f['inicio']);
        $mes = $meses[(int) date('n', $t)] . ' de ' . date('Y', $t);
        if ($mes !== $mes_atual) {
            $html .= ($mes_atual ? '</div>' : '') . '<h2 class="calendario-mes">' . h($mes) . '</h2><div class="calendario">';
            $mes_atual = $mes;
        }
        $n = inscritos((int) $f['id']);
        $restantes = max(0, (int) $f['vagas'] - $n);
        $local = modalidade_e_local($f);
        $vagas = $publico
            ? ($f['estado'] !== 'aberta' ? '' : ($restantes === 0 ? ' · Esgotada' : ($restantes <= 3 ? ' · Últimas vagas' : ' · ' . $restantes . ' vagas disponíveis')))
            : ' · ' . $n . ' inscrito(s), ' . $restantes . ' vaga(s)';
        $html .= '<article class="evento">
          <div class="evento-data"><strong>' . date('j', $t) . '</strong><span>' . $abrev[(int) date('n', $t)] . '</span><small>' . $dias[(int) date('w', $t)] . '</small></div>
          <div class="evento-info">
            <h3>' . ($publico && !empty($f['curso_id']) ? '<a href="' . h(link_curso_publico(['id' => $f['curso_id']])) . '">' . h($f['titulo']) . '</a>' : h($f['titulo'])) . (formacao_nova($f) && $f['estado'] === 'aberta' ? ' ' . etiqueta('Nova', 'nova') : '') . '</h3>
            <p class="mb-0">' . h(nome_modulo($f)) . '</p>
            <p class="evento-meta mb-0">' . h(count(sessoes_formacao((int) $f['id'])) > 1 ? horario($f) : hora_sessao($f)) . ($local ? ' · ' . h($local) : '') . h($vagas) . '</p>
            ' . sessoes_html($f) . programa_html($f) . '
          </div>
          <div class="evento-acoes">' . ($publico && $f['estado'] === 'aberta' ? '' : estado_etiqueta($f['estado'], ESTADOS_FORMACAO)) . $acoes($f, $restantes) . '</div>
        </article>';
    }
    return $html . '</div>';
}
