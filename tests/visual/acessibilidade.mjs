// Verificação automática WCAG 2.1 AA (axe-core) e ordem dos títulos em todas as telas.
// Leitor de tela continua sendo teste humano: a máquina não cobre tudo.
//
// Exclusões de regra ou de elemento: NENHUMA. Quem precisar de uma, escreve aqui o motivo.
import { fileURLToPath } from 'node:url';

const AXE = fileURLToPath(new URL('../../node_modules/axe-core/axe.min.js', import.meta.url));
const REGRAS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
const LARGURAS = [{ width: 1366, height: 900 }, { width: 390, height: 844 }];

export default {
  nome: 'acessibilidade: axe WCAG 2.1 AA e títulos em todas as telas',
  papel: 'admin',
  async executar({ page, confere }) {
    const problemas = [];
    let medidas = 0;

    const mede = async (tela) => {
      // Transição pela metade mede cor esmaecida
      await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect?.getTiming().iterations !== Infinity).map(a => a.finished.catch(() => {}))));
      await page.addScriptTag({ path: AXE });
      const violacoes = await page.evaluate(async regras => (await window.axe.run(document, { runOnly: { type: 'tag', values: regras } }))
        .violations.filter(v => ['serious', 'critical'].includes(v.impact))
        .flatMap(v => v.nodes.map(n => v.id + ' em ' + n.target.join(' ') + (n.any[0]?.data?.contrastRatio ? ' (' + n.any[0].data.fgColor + ' sobre ' + n.any[0].data.bgColor + ', ' + n.any[0].data.contrastRatio + ':1)' : ''))), REGRAS);
      violacoes.forEach(v => problemas.push(tela + ': ' + v));

      // Um h1, que vem primeiro, e nenhum nível pulado. Título escondido da tela não conta.
      const niveis = await page.evaluate(() => [...document.querySelectorAll('h1,h2,h3,h4,h5,h6')]
        .filter(e => e.checkVisibility({ visibilityProperty: true }))
        .map(e => ({ nivel: Number(e.tagName[1]), texto: e.innerText.trim().slice(0, 40) })));
      const h1 = niveis.filter(t => t.nivel === 1).length;
      if (h1 !== 1) problemas.push(tela + ': ' + h1 + ' título(s) h1, esperado 1');
      niveis.forEach((t, i) => {
        const anterior = i ? niveis[i - 1].nivel : 0;
        if (t.nivel > anterior + 1) problemas.push(tela + ': título fora de ordem, h' + t.nivel + ' "' + t.texto + '" depois de ' + (anterior ? 'h' + anterior : 'nenhum'));
      });
      medidas++;
    };

    // O que o axe não mede: o texto de exemplo do campo e a cor com o ponteiro em cima.
    // Os fundos translúcidos são somados sobre `base`, o tom mais claro do degradê de acesso.
    const contraste = async (alvo, pseudo, tela, base = [255, 255, 255]) => {
      const razao = await alvo.evaluate((el, [pseudo, base]) => {
        const rgba = cor => { const [r, g, b, a = 1] = cor.match(/[\d.]+/g).map(Number); return [r, g, b, a]; };
        const sobre = ([r, g, b, a], fundo) => [r, g, b].map((c, i) => c * a + fundo[i] * (1 - a));
        const fundos = [];
        for (let no = el; no; no = no.parentElement) fundos.unshift(rgba(getComputedStyle(no).backgroundColor));
        const fundo = fundos.reduce((abaixo, camada) => sobre(camada, abaixo), base);
        const luz = cor => cor.map(c => c / 255).map(c => c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4)
          .reduce((soma, c, i) => soma + c * [0.2126, 0.7152, 0.0722][i], 0);
        const [claro, escuro] = [luz(sobre(rgba(getComputedStyle(el, pseudo).color), fundo)), luz(fundo)].sort((a, b) => b - a);
        return (claro + 0.05) / (escuro + 0.05);
      }, [pseudo, base]);
      if (razao < 4.5) problemas.push(tela + ': contraste ' + razao.toFixed(2) + ':1');
      medidas++;
    };

    const abre = async (caminho) => {
      const resposta = await page.goto(caminho, { waitUntil: 'networkidle' });
      const { pathname, search } = new URL(page.url());
      confere(resposta.status() === 200 && pathname + search === caminho, caminho + ' não abriu (' + resposta.status() + ' em ' + pathname + search + ')');
      // Aba que a tela ignora ou o papel não vê cairia na aba padrão, ou em nenhuma, sem ser medida
      if (search.startsWith('?tab=')) confere(await page.locator(`nav button[aria-current="page"][wire\\:click*="'${search.slice(5)}'"]`).count(), caminho + ' não mostrou a aba pedida');
    };
    const analisa = async (caminho) => {
      for (const tamanho of LARGURAS) {
        await page.setViewportSize(tamanho);
        await abre(caminho);
        await mede(caminho + ' @' + tamanho.width);
      }
    };
    // Endereços que a própria listagem oferece, sem repetir
    const enderecos = async (lista, padrao) => {
      await page.setViewportSize(LARGURAS[0]);
      await abre(lista);
      return page.locator('a[href]').evaluateAll((links, fonte) => [...new Set(links.map(a => new URL(a.href).pathname).filter(p => new RegExp(fonte).test(p)))], padrao.source);
    };
    const primeiro = async (lista, padrao) => {
      const achados = await enderecos(lista, padrao);
      confere(achados.length, 'nenhum link ' + padrao.source + ' em ' + lista);
      return achados[0];
    };

    const telas = ['/dashboard', '/profile', '/notifications', '/reports', '/admin/audit-logs'];
    for (const lista of ['/assets', '/custody', '/inventory', '/sectors', '/categories', '/admin/users']) telas.push(lista, lista + '/create');

    const setor = await primeiro('/sectors', /^\/sectors\/\d+(\/edit)?$/);
    const idSetor = setor.split('/')[2];
    telas.push('/sectors/' + idSetor, '/sectors/' + idSetor + '/edit');
    telas.push(await primeiro('/categories', /^\/categories\/\d+\/edit$/));
    const usuario = (await primeiro('/admin/users', /^\/admin\/users\/\d+(\/edit)?$/)).split('/')[3];
    telas.push('/admin/users/' + usuario, '/admin/users/' + usuario + '/edit');
    telas.push(await primeiro('/inventory', /^\/inventory\/\d+$/));

    // Um ativo qualquer para as telas próprias dele; as abas vêm logo abaixo
    await abre('/assets');
    await page.getByPlaceholder('Buscar ativos...').fill('');
    const ativo = (await primeiro('/assets', /^\/assets\/\d+\/edit$/)).split('/')[2];
    telas.push(...['edit', 'maintenance', 'maintenance/create', 'correction', 'discharge'].map(t => '/assets/' + ativo + '/' + t));

    // Cada aba só existe no HTML quando está ativa. As do computador com upgrade trazem
    // configuração, histórico e evidências; as do militar com cautela, ativos e itens.
    const doExemplo = async (lista, busca, linha, texto) => {
      await abre(lista);
      await page.getByPlaceholder(busca).fill(texto);
      const achada = page.locator('tr[wire\\:key^="' + linha + '-"]').filter({ hasText: texto }).first();
      await achada.waitFor();
      return (await achada.getAttribute('wire:key')).slice(linha.length + 1);
    };
    await page.setViewportSize(LARGURAS[0]);
    const computador = await doExemplo('/assets', 'Buscar ativos...', 'asset', 'Desktop HP ProDesk 400');
    telas.push(...['configuracao', 'fotos', 'manutencao'].map(aba => '/assets/' + computador + '/edit?tab=' + aba));
    const militar = await doExemplo('/admin/users', 'Buscar por nome, email, ID militar ou posto...', 'user', 'Fernando Oliveira');
    telas.push(...['assets', 'custody'].map(aba => '/admin/users/' + militar + '?tab=' + aba));

    // Uma cautela aberta e uma baixada: cada situação mostra blocos diferentes
    const cautelas = await enderecos('/custody', /^\/custody\/\d+$/);
    confere(cautelas.length >= 2, 'os dados de exemplo precisam de duas cautelas');
    let devolucao = null;
    for (const cautela of cautelas.slice(0, 2)) {
      telas.push(cautela, cautela + '/edit', cautela + '/print');
      devolucao ??= (await enderecos(cautela, /^\/custody-returns\/\d+\/print$/))[0] ?? null;
    }
    confere(devolucao, 'nenhuma devolução de exemplo com comprovante para conferir');
    telas.push(devolucao);

    for (const tela of telas) await analisa(tela);

    // Asterisco de obrigatório: o axe não mede texto de um caractere. Os dois da senha só
    // existem com a caixa marcada (edição) ou desmarcada (cadastro).
    await page.setViewportSize(LARGURAS[0]);
    for (const [tela, caixa] of [['/admin/users/create', '#generatePassword'], ['/admin/users/' + usuario + '/edit', '#resetPassword']]) {
      await abre(tela);
      const senha = page.locator('input[type="password"]').first();
      if (! await senha.count()) await page.locator(caixa).click();
      await senha.waitFor();
      const asteriscos = await page.locator('main span').filter({ hasText: /^\*$/ }).all();
      confere(asteriscos.length === 9, tela + ': ' + asteriscos.length + ' asteriscos de obrigatório, esperado 9');
      for (const [i, asterisco] of asteriscos.entries()) await contraste(asterisco, null, tela + ', asterisco ' + (i + 1));
    }

    // Botão vermelho com o ponteiro em cima, o mesmo de todas as confirmações de exclusão
    await abre('/sectors');
    await page.evaluate(() => window.dispatchEvent(new CustomEvent('open-confirm-delete-modal')));
    const excluir = page.getByRole('dialog').getByRole('button', { name: 'Excluir', exact: true });
    await excluir.hover();
    await excluir.evaluate(el => Promise.all(el.getAnimations().map(a => a.finished)));
    await contraste(excluir, null, '/sectors, botão vermelho com o ponteiro em cima');

    // Telas de acesso, sem sessão
    await page.context().clearCookies();
    for (const tela of ['/login', '/forgot-password', '/reset-password/exemplo']) await analisa(tela);
    await abre('/login');
    for (const campo of await page.locator('input[placeholder]').all()) {
      await contraste(campo, '::placeholder', '/login, texto de exemplo de #' + await campo.getAttribute('id'), [0, 39, 118]);
    }

    problemas.forEach(p => console.log('  acessibilidade ✗ ' + p));
    console.log('  acessibilidade: ' + telas.length + ' telas com sessão, ' + medidas + ' medições');
    confere(! problemas.length, problemas.length + ' problema(s) de acessibilidade: ' + problemas.slice(0, 6).join(' | '));
  },
};
