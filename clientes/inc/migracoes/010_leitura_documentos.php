<?php
// 010: registo da leitura dos documentos enviados (Documentos), feito pelo leitor próprio da página da ligação.
// - documentos.paginas: número de páginas do PDF (indicado pelo leitor na primeira abertura);
// - documentos_envios.permitir_download, segundos_leitura, paginas_vistas: opção do envio e totais da leitura;
// - documentos_sessoes: cada abertura do leitor (com ou sem registo da leitura, conforme a escolha do destinatário);
// - documentos_paginas: tempo e visitas de cada página, por sessão, e a ordem da primeira visita;
// - documentos_zonas: cada página dividida em 3 colunas x 4 linhas: tempo no ecrã, tempo com o cursor e cliques ou toques.
// Reversão: apaga as tabelas novas (as colunas acrescentadas ficam, sem uso).

declare(strict_types=1);

return [
    'descricao' => 'Registo da leitura dos documentos enviados: páginas, tempo e zonas, por sessão.',
    'subir' => function (PDO $pdo): void {
        // Idempotente: pode correr sobre uma base de dados onde parte destas alterações já exista
        foreach ([['documentos', 'paginas', 'INTEGER'], ['documentos_envios', 'permitir_download', 'INTEGER NOT NULL DEFAULT 1'],
            ['documentos_envios', 'segundos_leitura', 'INTEGER NOT NULL DEFAULT 0'], ['documentos_envios', 'paginas_vistas', 'INTEGER NOT NULL DEFAULT 0']] as [$t, $c, $tipo]) {
            if (!coluna_existe($pdo, $t, $c)) {
                $pdo->exec('ALTER TABLE ' . $t . ' ADD COLUMN ' . $c . ' ' . $tipo);
            }
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS documentos_sessoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT, envio_id INTEGER NOT NULL REFERENCES documentos_envios(id) ON DELETE CASCADE,
            chave TEXT NOT NULL UNIQUE, registo INTEGER NOT NULL DEFAULT 0, inicio TEXT NOT NULL, ultimo TEXT NOT NULL,
            segundos INTEGER NOT NULL DEFAULT 0, navegador TEXT, dispositivo TEXT NOT NULL DEFAULT '', ultima_pagina INTEGER,
            descarregou INTEGER NOT NULL DEFAULT 0)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_documentos_sessoes_envio ON documentos_sessoes(envio_id)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS documentos_paginas (
            sessao_id INTEGER NOT NULL REFERENCES documentos_sessoes(id) ON DELETE CASCADE, pagina INTEGER NOT NULL,
            segundos INTEGER NOT NULL DEFAULT 0, visitas INTEGER NOT NULL DEFAULT 0, ordem INTEGER NOT NULL,
            PRIMARY KEY (sessao_id, pagina))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS documentos_zonas (
            sessao_id INTEGER NOT NULL REFERENCES documentos_sessoes(id) ON DELETE CASCADE, pagina INTEGER NOT NULL, zona INTEGER NOT NULL,
            segundos_ecra INTEGER NOT NULL DEFAULT 0, segundos_cursor INTEGER NOT NULL DEFAULT 0, cliques INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (sessao_id, pagina, zona))');
    },
    'descer' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS documentos_zonas');
        $pdo->exec('DROP TABLE IF EXISTS documentos_paginas');
        $pdo->exec('DROP TABLE IF EXISTS documentos_sessoes');
    },
];
