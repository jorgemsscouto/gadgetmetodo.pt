// Relatório da leitura de um envio (Documentos, registo do envio): miniaturas das páginas com o mapa das zonas
// (3 colunas x 4 linhas) por cima, para a medida escolhida (tempo no ecrã, cursor, cliques e toques).

const caixa = document.querySelector('[data-leitura-mapas]');
if (caixa && caixa.dataset.leituraDados) {
  const dados = JSON.parse(caixa.dataset.leituraDados);
  const lista = caixa.querySelector('[data-leitura-miniaturas]');
  const medida = caixa.querySelector('[data-leitura-medida]');
  const grelhas = [];
  const T = (k) => (caixa.querySelector('[data-t="' + k + '"]') || {}).textContent || k;

  const valor = (p, z, m) => ((dados.zonas[p] || {})[z] || [0, 0, 0])[m];

  function pintar() {
    const m = Number(medida.value);
    let max = 0;
    Object.keys(dados.zonas).forEach((p) => { for (let z = 0; z < 12; z++) { max = Math.max(max, valor(p, z, m)); } });
    grelhas.forEach(({ p, celulas }) => {
      celulas.forEach((c, z) => {
        const v = valor(p, z, m);
        const a = max ? v / max : 0;
        c.style.backgroundColor = v ? 'rgba(0, 99, 106, ' + (0.12 + 0.68 * a).toFixed(2) + ')' : 'transparent';
        c.textContent = v ? String(v) : '';
        const t = valor(p, z, 0) + ' ' + T('ecra') + ' · ' + valor(p, z, 1) + ' ' + T('cursor') + ' · ' + valor(p, z, 2) + ' ' + T('cliques');
        c.title = t;
        c.setAttribute('aria-label', T('zona') + ' ' + (z + 1) + ': ' + t);
      });
    });
  }

  async function montar() {
    let pdfjs;
    let doc;
    try {
      pdfjs = await import(dados.pdfjs);
      pdfjs.GlobalWorkerOptions.workerSrc = dados.worker;
      doc = await pdfjs.getDocument({
        url: dados.pdf, disableRange: true, disableStream: true, isEvalSupported: false, enableXfa: false,
        cMapUrl: '/assets/vendor/pdfjs/cmaps/', cMapPacked: true, standardFontDataUrl: '/assets/vendor/pdfjs/standard_fonts/',
      }).promise;
    } catch (e) {
      lista.innerHTML = '';
      const p = document.createElement('p');
      p.className = 'texto-suave';
      p.textContent = T('erro');
      lista.appendChild(p);
      return;
    }
    lista.innerHTML = '';
    // Até 80 páginas; além disso, só as páginas com registo
    const paginas = [];
    for (let n = 1; n <= doc.numPages; n++) {
      if (doc.numPages <= 80 || dados.zonas[n]) {
        paginas.push(n);
      }
    }
    for (const n of paginas) {
      const pagina = await doc.getPage(n);
      const vp1 = pagina.getViewport({ scale: 1 });
      const vp = pagina.getViewport({ scale: (220 / vp1.width) * Math.min(window.devicePixelRatio || 1, 2) });
      const figura = document.createElement('figure');
      figura.className = 'leitura-folha';
      const canvas = document.createElement('canvas');
      canvas.width = Math.floor(vp.width);
      canvas.height = Math.floor(vp.height);
      const grelha = document.createElement('div');
      grelha.className = 'leitura-grelha';
      const celulas = [];
      for (let z = 0; z < 12; z++) {
        const c = document.createElement('span');
        grelha.appendChild(c);
        celulas.push(c);
      }
      const legenda = document.createElement('figcaption');
      legenda.textContent = T('pagina') + ' ' + n;
      const quadro = document.createElement('div');
      quadro.className = 'leitura-quadro';
      quadro.append(canvas, grelha);
      figura.append(quadro, legenda);
      lista.appendChild(figura);
      grelhas.push({ p: String(n), celulas });
      pintar();
      await pagina.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
    }
    pintar();
  }

  medida.addEventListener('change', pintar);
  montar();
}
