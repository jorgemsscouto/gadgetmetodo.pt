#!/usr/bin/env python3
# Gera o Manual de Normas Gráficas da Gadgetmetodo a partir do modelo (manual.html) e dos ficheiros da marca
# (assets/marca/*.svg e assets/fonts/*.woff2). Cada versão do logótipo é inserida no manual com ids próprios e as
# cores da versão (principal, negativo, monocromáticas). Saídas, em documentos/manual-de-normas/:
#   - manual-de-normas.html: documento completo (para abrir no navegador e gerar o PDF);
#   - manual-de-normas.artifact.html: o mesmo conteúdo sem <html>/<head>/<body>, para publicar como página.
# Utilização: python3 ferramentas/manual-de-normas/gerar-manual.py
# PDF: node ferramentas/manual-de-normas/gerar-pdf.mjs (precisa do Playwright)

import base64
import itertools
import pathlib
import re

RAIZ = pathlib.Path(__file__).resolve().parents[2]
MARCA = RAIZ / 'assets' / 'marca'
FONTES = RAIZ / 'assets' / 'fonts'
MODELO = pathlib.Path(__file__).with_name('manual.html')
SAIDA = RAIZ / 'documentos' / 'manual-de-normas'

MARINHO, PETROLEO, BRANCO, PRETO = '#0A0F26', '#00636A', '#FFFFFF', '#111111'

# Cores de cada versão: mapa da cor original para a cor da versão (as máscaras usam #fff e #000 e ficam como estão)
VERSOES = {
    'principal': {},
    'negativo': {MARINHO: BRANCO},
    'marinho': {PETROLEO: MARINHO},
    'branco': {MARINHO: BRANCO, PETROLEO: BRANCO},
    'preto': {MARINHO: PRETO, PETROLEO: PRETO},
    'petroleo': {MARINHO: PETROLEO},
}

contador = itertools.count(1)


def svg(nome: str, versao: str = 'principal', rotulo: str = 'Gadgetmetodo, Lda.', classe: str = '') -> str:
    s = (MARCA / f'{nome}.svg').read_text(encoding='utf-8')
    n = next(contador)
    # ids únicos por inserção (as máscaras repetem-se no mesmo documento)
    for i in sorted(set(re.findall(r'id="([^"]+)"', s)), key=len, reverse=True):
        s = s.replace(f'id="{i}"', f'id="{i}-{n}"').replace(f'url(#{i})', f'url(#{i}-{n})')
    s = re.sub(r'<title[^>]*>.*?</title>', '', s)
    s = re.sub(r'\saria-labelledby="[^"]*"', f' aria-label="{rotulo}"', s)
    s = re.sub(r'\s(width|height)="[\d.]+"', '', s, count=2)
    for antes, depois in VERSOES[versao].items():
        s = s.replace(f'fill="{antes}"', f'fill="{depois}"')
    if classe == 'aninhado':
        # dentro de outro SVG: posição na origem e tamanho do viewBox
        largura, altura = re.search(r'viewBox="0 0 ([\d.]+) ([\d.]+)"', s).groups()
        s = s.replace('<svg ', f'<svg x="0" y="0" width="{largura}" height="{altura}" ', 1)
    elif classe:
        s = s.replace('<svg ', f'<svg class="{classe}" ', 1)
    return s


def fonte(ficheiro: str) -> str:
    return base64.b64encode((FONTES / ficheiro).read_bytes()).decode('ascii')


def gerar() -> None:
    html = MODELO.read_text(encoding='utf-8')
    html = html.replace('{{FONTE_MONTSERRAT}}', fonte('montserrat-var-latin.woff2'))
    html = html.replace('{{FONTE_INTER}}', fonte('inter-var-latin.woff2'))

    # {{logo:ficheiro:versão}} ou {{logo:ficheiro:versão:classe}}
    def troca(m: re.Match) -> str:
        partes = m.group(1).split(':')
        return svg(partes[0], partes[1] if len(partes) > 1 else 'principal', classe=partes[2] if len(partes) > 2 else '')

    html = re.sub(r'\{\{logo:([^}]+)\}\}', troca, html)
    if '{{' in html:
        raise SystemExit('Marcadores por substituir no modelo: ' + ', '.join(sorted(set(re.findall(r'\{\{[^}]+\}\}', html)))))

    SAIDA.mkdir(parents=True, exist_ok=True)
    (SAIDA / 'manual-de-normas.artifact.html').write_text(html, encoding='utf-8')
    completo = '<!doctype html>\n<html lang="pt-PT">\n<head>\n<meta charset="utf-8">\n<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">\n' \
        + html.replace('<!--CORPO-->', '</head>\n<body>', 1) + '\n</body>\n</html>\n'
    (SAIDA / 'manual-de-normas.html').write_text(completo, encoding='utf-8')
    print('Manual gerado em', SAIDA)


if __name__ == '__main__':
    gerar()
