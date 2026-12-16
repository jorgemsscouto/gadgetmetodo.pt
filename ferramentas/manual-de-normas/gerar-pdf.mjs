// Gera o PDF do Manual de Normas (A4 deitado, uma prancha por página) a partir de documentos/manual-de-normas/manual-de-normas.html.
// Utilização: python3 ferramentas/manual-de-normas/gerar-manual.py && node ferramentas/manual-de-normas/gerar-pdf.mjs
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const raiz = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const origem = path.join(raiz, 'documentos', 'manual-de-normas', 'manual-de-normas.html');
const destino = path.join(raiz, 'documentos', 'manual-de-normas', 'Gadgetmetodo-Manual-de-Normas-2026.pdf');

const browser = await chromium.launch();
const page = await browser.newPage();
await page.goto(pathToFileURL(origem).href, { waitUntil: 'load' });
await page.evaluate(() => document.fonts.ready);
await page.pdf({ path: destino, preferCSSPageSize: true, printBackground: true });
await browser.close();
console.log('PDF gerado em', destino);
