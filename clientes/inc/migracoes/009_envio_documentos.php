<?php
// 009: envio de documentos em PDF por ligação pessoal (Documentos, só administração), com o registo das aberturas.
// - documentos: o PDF carregado (pasta de dados documentos/, fora da parte pública), com o nome original e o tamanho;
// - documentos_envios: um envio por destinatário (email, assunto, corpo, língua, validade, hash da ligação, contagens);
// - documentos_acessos: cada abertura da ligação, visualização ou descarga, com a data e o navegador em termos gerais.
// Reversão: apaga as três tabelas (os ficheiros ficam na pasta, sem uso).

declare(strict_types=1);

return [
    'descricao' => 'Envio de documentos em PDF por ligação, com o registo das aberturas e descargas.',
    'subir' => function (PDO $pdo): void {
        $pdo->exec('CREATE TABLE IF NOT EXISTS documentos (
            id INTEGER PRIMARY KEY AUTOINCREMENT, titulo TEXT NOT NULL, ficheiro TEXT NOT NULL, ficheiro_nome TEXT NOT NULL,
            tamanho INTEGER NOT NULL, criado TEXT NOT NULL, por INTEGER)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS documentos_envios (
            id INTEGER PRIMARY KEY AUTOINCREMENT, documento_id INTEGER NOT NULL REFERENCES documentos(id) ON DELETE CASCADE,
            email TEXT NOT NULL, nome TEXT NOT NULL DEFAULT '', assunto TEXT NOT NULL, corpo TEXT NOT NULL, idioma TEXT NOT NULL DEFAULT 'pt',
            token TEXT NOT NULL UNIQUE, expira TEXT, avisar INTEGER NOT NULL DEFAULT 1, estado TEXT NOT NULL DEFAULT 'enviado',
            enviado_em TEXT, criado TEXT NOT NULL, por INTEGER,
            aberturas INTEGER NOT NULL DEFAULT 0, primeira_abertura TEXT, ultima_abertura TEXT,
            visualizacoes INTEGER NOT NULL DEFAULT 0, primeira_visualizacao TEXT, ultima_visualizacao TEXT,
            downloads INTEGER NOT NULL DEFAULT 0, primeiro_download TEXT, ultimo_download TEXT)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_documentos_envios_documento ON documentos_envios(documento_id)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS documentos_acessos (
            id INTEGER PRIMARY KEY AUTOINCREMENT, envio_id INTEGER NOT NULL REFERENCES documentos_envios(id) ON DELETE CASCADE,
            tipo TEXT NOT NULL, registado TEXT NOT NULL, navegador TEXT)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_documentos_acessos_envio ON documentos_acessos(envio_id)');
    },
    'descer' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS documentos_acessos');
        $pdo->exec('DROP TABLE IF EXISTS documentos_envios');
        $pdo->exec('DROP TABLE IF EXISTS documentos');
    },
];
