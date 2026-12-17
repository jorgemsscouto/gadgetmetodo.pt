// Leitor dos documentos enviados pela área reservada (página da ligação pessoal, area.php?p=doc&t=…).
// Mostra o PDF com o PDF.js (alojado no site) logo ao abrir e regista:
// - o tempo em cada página (página com mais área visível, com o separador ativo e alguma interação no último minuto);
// - as visitas a cada página e a última página vista;
// - por zona (cada página dividida em 3 colunas x 4 linhas): o tempo no ecrã, o tempo com o cursor e os cliques ou toques.
// O registo é enviado a cada 15 segundos e ao fechar ou esconder a página (valores acumulados desde o último envio).

const main = document.querySelector('.leitor-doc');
if (main) {
  const base = main.dataset.base;
  const $ = (s) => main.querySelector(s);
  const contentor = $('[data-leitor-paginas]');
  const estado = $('[data-leitor-estado]');
  const COLUNAS = 3;
  const LINHAS = 4;
  const INATIVO_MS = 60000;
  const ZOOMS = [0.6, 0.8, 1, 1.25, 1.5, 2];
  let zoom = 2;
  let doc = null;
  let folhas = [];
  let sessao = '';
  let registo = false;
  let atual = 1;
  let anterior = 0;
  let ultimaInteracao = Date.now();
  let rato = null; // última posição do rato no ecrã (clientX, clientY), só com rato
  let pendente = { segundos: 0, paginas: {}, zonas: {}, descarregou: false };
  const visiveis = new Set();

  const dispositivo = () => (matchMedia('(pointer: coarse)').matches ? (Math.min(screen.width, screen.height) < 600 ? 'telemovel' : 'tablet') : 'computador');
  const erro = () => { estado.hidden = true; $('[data-leitor-erro]').hidden = false; };

  main.addEventListener('click', (ev) => {
    const ir = ev.target.closest('[data-leitor-ir]');
    if (ir) {
      irPara((alvo || principal()) + Number(ir.dataset.leitorIr));
      return;
    }
    if (ev.target.closest('[data-leitor-descarregar]')) {
      pendente.descarregou = true;
      enviar(false);
    }
  });

  async function iniciar(comRegisto) {
    registo = comRegisto;
    estado.hidden = false;
    let pdfjs;
    try {
      pdfjs = await import(main.dataset.pdfjs);
      pdfjs.GlobalWorkerOptions.workerSrc = main.dataset.worker;
      doc = await pdfjs.getDocument({
        url: base + '&v=dados', disableRange: true, disableStream: true, isEvalSupported: false, enableXfa: false,
        cMapUrl: '/assets/vendor/pdfjs/cmaps/', cMapPacked: true, standardFontDataUrl: '/assets/vendor/pdfjs/standard_fonts/',
      }).promise;
    } catch (e) {
      erro();
      return;
    }
    try {
      const r = await fetch(base + '&v=sessao', { method: 'POST', headers: { 'Content-Type': 'text/plain' }, body: JSON.stringify({ registo, paginas: doc.numPages, dispositivo: dispositivo() }) });
      sessao = r.ok ? ((await r.json()).sessao || '') : '';
    } catch (e) {
      sessao = '';
    }
    await montar();
    estado.hidden = true;
    main.querySelectorAll('.leitor-pagina, [data-leitor-ir]').forEach((el) => { el.hidden = false; });
    $('[data-leitor-total]').textContent = doc.numPages;
    indicar(1);
    if (registo && sessao) {
      seguir();
    }
  }

  // Altura ocupada no topo pela barra fixa do leitor
  function alturaBarra() {
    const barra = main.querySelector('.leitor-barra');
    return barra ? Math.max(0, barra.getBoundingClientRect().bottom) : 0;
  }

  // Página indicada na barra: a que está numa linha logo abaixo da barra fixa (a página que se está a ler)
  function principal() {
    const linha = alturaBarra() + Math.min(120, window.innerHeight / 4);
    let melhor = 1;
    for (const folha of folhas) {
      const r = folha.getBoundingClientRect();
      if (r.top <= linha) {
        melhor = Number(folha.dataset.p);
      } else {
        break;
      }
    }
    return melhor;
  }

  function indicar(n) {
    $('[data-leitor-atual]').textContent = n;
    const ant = $('[data-leitor-ir="-1"]');
    const seg = $('[data-leitor-ir="1"]');
    if (ant && seg && doc) {
      ant.disabled = n <= 1;
      seg.disabled = n >= doc.numPages;
    }
  }

  // Botões ‹ ›: vai para o início da página anterior ou seguinte, por baixo da barra fixa
  function irPara(n) {
    if (!doc) {
      return;
    }
    n = Math.max(1, Math.min(doc.numPages, n));
    const folha = folhas[n - 1];
    const barra = main.querySelector('.leitor-barra');
    const topo = folha.getBoundingClientRect().top + window.scrollY - (barra ? barra.offsetHeight : 0) - 12;
    alvo = n;
    window.scrollTo({ top: Math.max(0, topo), behavior: 'smooth' });
    indicar(n);
    ultimaInteracao = Date.now();
  }

  // Durante o deslize dos botões vale a página pedida; depois, a que está à vista
  let alvo = 0;
  let aguardar = 0;
  window.addEventListener('scroll', () => {
    clearTimeout(aguardar);
    aguardar = setTimeout(() => {
      indicar(alvo || principal());
      alvo = 0;
    }, 200);
  }, { passive: true });

  iniciar(true);

  // Folhas com o tamanho de cada página; o desenho é feito só perto do ecrã (e libertado longe dele)
  async function montar() {
    const perto = new IntersectionObserver((entradas) => {
      entradas.forEach((en) => (en.isIntersecting ? desenhar(en.target) : libertar(en.target)));
    }, { rootMargin: '1200px 0px' });
    const vista = new IntersectionObserver((entradas) => {
      entradas.forEach((en) => (en.isIntersecting ? visiveis.add(en.target) : visiveis.delete(en.target)));
    });
    for (let n = 1; n <= doc.numPages; n++) {
      const pagina = await doc.getPage(n);
      const vp = pagina.getViewport({ scale: 1 });
      const folha = document.createElement('div');
      folha.className = 'leitor-folha';
      folha.dataset.p = String(n);
      folha.style.aspectRatio = vp.width + ' / ' + vp.height;
      folha.setAttribute('aria-label', ($('[data-leitor-t-pagina]') || {}).textContent + ' ' + n);
      folha._pagina = pagina;
      contentor.appendChild(folha);
      folhas.push(folha);
      perto.observe(folha);
      vista.observe(folha);
    }
    aplicarZoom();
    let largura = window.innerWidth;
    window.addEventListener('resize', () => {
      if (Math.abs(window.innerWidth - largura) > 40) {
        largura = window.innerWidth;
        aplicarZoom();
      }
    });
  }

  function aplicarZoom() {
    // Largura base: a do ecrã (até 860 px); a ampliação parte dela e, se passar o ecrã, a página desliza na horizontal
    const disponivel = Math.max(200, contentor.clientWidth - 24);
    const largura = Math.round(Math.min(860, disponivel) * ZOOMS[zoom]);
    contentor.style.setProperty('--leitor-largura', largura + 'px');
    contentor.classList.toggle('leitor-ampliado', largura > disponivel);
    folhas.forEach((f) => { if (f._desenhada) { f._desenhada = false; desenhar(f); } });
  }

  async function desenhar(folha) {
    if (folha._desenhada || !folha.isConnected) {
      return;
    }
    folha._desenhada = true;
    const pagina = folha._pagina;
    const largura = folha.clientWidth || 800;
    const escala = (largura / pagina.getViewport({ scale: 1 }).width) * Math.min(window.devicePixelRatio || 1, 2);
    const vp = pagina.getViewport({ scale: escala });
    const canvas = document.createElement('canvas');
    canvas.width = Math.floor(vp.width);
    canvas.height = Math.floor(vp.height);
    try {
      if (folha._tarefa) {
        folha._tarefa.cancel();
      }
      folha._tarefa = pagina.render({ canvasContext: canvas.getContext('2d'), viewport: vp });
      await folha._tarefa.promise;
      folha.replaceChildren(canvas);
    } catch (e) {
      // desenho cancelado (zoom ou página afastada)
    }
  }

  function libertar(folha) {
    if (folha._tarefa) {
      folha._tarefa.cancel();
    }
    folha._desenhada = false;
    folha.replaceChildren();
  }

  // Registo da leitura
  function seguir() {
    const interacao = () => { ultimaInteracao = Date.now(); };
    ['scroll', 'wheel', 'keydown', 'touchstart', 'pointerdown'].forEach((t) => window.addEventListener(t, interacao, { passive: true }));
    window.addEventListener('pointermove', (ev) => {
      interacao();
      rato = ev.pointerType === 'mouse' ? { clientX: ev.clientX, clientY: ev.clientY } : null;
    }, { passive: true });
    contentor.addEventListener('pointerdown', (ev) => {
      const folha = ev.target.closest('.leitor-folha');
      if (folha) {
        const c = posicao(folha, ev);
        somarZona(folha.dataset.p, zona(c.x, c.y), 2, 1);
      }
    });
    document.documentElement.addEventListener('mouseleave', () => { rato = null; });
    setInterval(contar, 1000);
    setInterval(() => enviar(false), 15000);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') { enviar(true); } });
    window.addEventListener('pagehide', () => enviar(true));
  }

  function posicao(folha, ev) {
    const r = folha.getBoundingClientRect();
    return { folha, x: (ev.clientX - r.left) / r.width, y: (ev.clientY - r.top) / r.height };
  }

  function zona(x, y) {
    const c = Math.min(COLUNAS - 1, Math.max(0, Math.floor(x * COLUNAS)));
    const l = Math.min(LINHAS - 1, Math.max(0, Math.floor(y * LINHAS)));
    return l * COLUNAS + c;
  }

  function somarZona(p, z, i, n) {
    const k = p + ':' + z;
    const v = pendente.zonas[k] || (pendente.zonas[k] = [0, 0, 0]);
    v[i] += n;
  }

  // A cada segundo ativo: a página principal ganha um segundo; cada zona com pelo menos metade no ecrã também
  function contar() {
    if (!registo || document.visibilityState !== 'visible' || Date.now() - ultimaInteracao > INATIVO_MS) {
      return;
    }
    const altura = window.innerHeight;
    const largura = window.innerWidth;
    let melhor = null;
    let melhorArea = 0;
    visiveis.forEach((folha) => {
      const r = folha.getBoundingClientRect();
      const vh = Math.max(0, Math.min(r.bottom, altura) - Math.max(r.top, 0));
      const vw = Math.max(0, Math.min(r.right, largura) - Math.max(r.left, 0));
      if (vh * vw > melhorArea) {
        melhorArea = vh * vw;
        melhor = folha;
      }
      const ch = r.height / LINHAS;
      const cw = r.width / COLUNAS;
      for (let l = 0; l < LINHAS; l++) {
        for (let c = 0; c < COLUNAS; c++) {
          const top = r.top + l * ch;
          const left = r.left + c * cw;
          const ih = Math.max(0, Math.min(top + ch, altura) - Math.max(top, 0));
          const iw = Math.max(0, Math.min(left + cw, largura) - Math.max(left, 0));
          if (ih * iw >= 0.5 * ch * cw) {
            somarZona(folha.dataset.p, l * COLUNAS + c, 0, 1);
          }
        }
      }
    });
    if (!melhor) {
      return;
    }
    const p = melhor.dataset.p;
    atual = Number(p);
    const v = pendente.paginas[p] || (pendente.paginas[p] = [0, 0]);
    v[0] += 1;
    if (atual !== anterior) {
      v[1] += 1;
      anterior = atual;
    }
    pendente.segundos += 1;
    // Zona debaixo do rato, procurada a cada segundo (a página pode ter deslizado sem o rato se mexer)
    const sob = rato ? document.elementFromPoint(rato.clientX, rato.clientY) : null;
    const folhaRato = sob ? sob.closest('.leitor-folha') : null;
    if (folhaRato) {
      const c = posicao(folhaRato, rato);
      somarZona(folhaRato.dataset.p, zona(c.x, c.y), 1, 1);
    }
  }

  function enviar(aoFechar) {
    if (!registo || !sessao) {
      return;
    }
    const vazio = !pendente.segundos && !pendente.descarregou && !Object.keys(pendente.zonas).length;
    if (vazio) {
      return;
    }
    const corpo = JSON.stringify({ sessao, segundos: pendente.segundos, ultima: atual, paginas: pendente.paginas, zonas: pendente.zonas, descarregou: pendente.descarregou });
    const enviado = pendente;
    pendente = { segundos: 0, paginas: {}, zonas: {}, descarregou: false };
    const url = base + '&v=registo';
    if (aoFechar && navigator.sendBeacon && navigator.sendBeacon(url, new Blob([corpo], { type: 'text/plain' }))) {
      return;
    }
    fetch(url, { method: 'POST', headers: { 'Content-Type': 'text/plain' }, body: corpo, keepalive: true }).then((r) => {
      if (!r.ok && r.status >= 500) {
        juntar(enviado);
      }
    }).catch(() => juntar(enviado));
  }

  // Envio falhado: os valores voltam a ser somados aos do próximo envio
  function juntar(v) {
    pendente.segundos += v.segundos;
    pendente.descarregou = pendente.descarregou || v.descarregou;
    Object.entries(v.paginas).forEach(([p, a]) => {
      const d = pendente.paginas[p] || (pendente.paginas[p] = [0, 0]);
      d[0] += a[0];
      d[1] += a[1];
    });
    Object.entries(v.zonas).forEach(([k, a]) => {
      const d = pendente.zonas[k] || (pendente.zonas[k] = [0, 0, 0]);
      a.forEach((n, i) => { d[i] += n; });
    });
  }
}
