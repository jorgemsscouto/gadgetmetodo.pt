<?php
// Área de clientes: entrada, sessão e encaminhamento para as páginas de cada perfil.
// Perfil Gadgetmetodo (admin): vê e gere tudo. Perfil Cliente: vê apenas os dados do seu cliente e, se tiver inscrições
// confirmadas com o seu email, também "As minhas formações" (as do perfil Formando). Perfil Formando: as suas formações.

declare(strict_types=1);

require __DIR__ . '/inc/nucleo.php';
require __DIR__ . '/inc/diagnostico.php';
require __DIR__ . '/inc/vistas.php';
require __DIR__ . '/inc/paginas-admin.php';
require __DIR__ . '/inc/paginas-cliente.php';
require __DIR__ . '/inc/lembretes.php';
require __DIR__ . '/inc/apagar.php';
require __DIR__ . '/inc/precos.php';
require __DIR__ . '/inc/configuracao.php';
require __DIR__ . '/inc/formandos.php';
require __DIR__ . '/inc/inscritos.php';
require __DIR__ . '/inc/agenda.php';
require __DIR__ . '/inc/diagnosticos.php';
require __DIR__ . '/inc/certificados.php';
require __DIR__ . '/inc/agenda-ics.php';
require __DIR__ . '/inc/gestao-formandos.php';
require __DIR__ . '/inc/documentos.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");

iniciar_sessao();

if (!bd()) {
    http_response_code(503);
    pagina_erro('Área indisponível', 'A área reservada está temporariamente indisponível. Contacte info@gadgetmetodo.pt.');
}
verificar_lembretes_na_saida();
// Língua da área (português ou inglês) e tradução da página à saída, em inglês
idioma_da_area();
iniciar_traducao();

$p = (string) ($_GET['p'] ?? 'painel');
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

if ($p === 'sair') {
    $_SESSION = [];
    session_regenerate_id(true);
    aviso('Sessão terminada.', 'info');
    header('Location: area.php', true, 303);
    exit;
}

if ($p === 'entrar' && $post) {
    verificar_csrf();
    $erro = entrar(texto('email', 160), is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '');
    if ($erro === null) {
        redirecionar('painel');
    }
    http_response_code(401);
    pagina_entrada($erro);
}

// Ligação enviada por email ao formando para definir a palavra-passe (não precisa de sessão iniciada)
if ($p === 'senha') {
    pagina_definir_senha();
}

// Ligação enviada por email para responder ao diagnóstico (não precisa de sessão iniciada)
if ($p === 'responder') {
    pagina_responder_diagnostico();
}

// Ligação pessoal para um documento enviado em Documentos (não precisa de sessão iniciada)
if ($p === 'doc') {
    pagina_documento_publico();
}

if (!utilizador()) {
    pagina_entrada();
}

if ($post) {
    verificar_csrf();
}


$comuns = ['inscrever' => 'pagina_inscrever', 'inscricao' => 'pagina_inscricao', 'conta' => 'pagina_conta'];
$rotas = eh_admin()
    ? ['painel' => 'admin_painel', 'calendario' => 'admin_calendario', 'turmas' => 'admin_turmas', 'formacao' => 'admin_formacao', 'cursos' => 'admin_cursos', 'curso' => 'admin_curso', 'inscricoes' => 'redirecionar_inscricoes',
       'clientes' => 'admin_clientes', 'cliente' => 'admin_cliente', 'utilizadores' => 'admin_utilizadores', 'utilizador' => 'admin_utilizador',
       'pedidos' => 'admin_pedidos', 'configuracao' => 'admin_configuracao', 'precos' => 'admin_precos', 'comunicacao' => 'admin_comunicacao', 'apagar' => 'admin_apagar', 'formando' => 'admin_ficha_formando', 'diagnosticos' => 'redirecionar_diagnosticos', 'diagnostico' => 'admin_diagnostico', 'certificado' => 'pagina_certificado', 'formandos' => 'admin_gestao_formandos', 'material' => 'pagina_material', 'migracoes' => 'admin_migracoes', 'certificados_config' => 'admin_config_certificados', 'documentos' => 'admin_documentos'] + $comuns
    : (eh_formando()
        ? ['painel' => 'formando_painel', 'certificado' => 'pagina_certificado', 'material' => 'pagina_material', 'conta' => 'pagina_conta']
        : ['painel' => 'cliente_painel', 'calendario' => 'cliente_formacoes', 'inscricoes' => 'cliente_inscricoes'] + (tambem_formando() ? ['presencas' => 'formando_painel', 'certificado' => 'pagina_certificado', 'material' => 'pagina_material'] : []) + $comuns);

if (!isset($rotas[$p])) {
    negar();
}
$rotas[$p]();
