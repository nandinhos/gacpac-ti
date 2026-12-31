// O trabalho de campo na tela do celular, a 360 x 740.
import { novoAtivo } from './apoio/ativo.mjs';
import { anexa } from './apoio/arquivo.mjs';
import { imagem } from './apoio/imagem.mjs';

const TELA = { width: 360, height: 740 };

export default {
  nome: 'celular 360 x 740: telas, fluxos de campo, toque, modais e fotos',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    await page.setViewportSize(TELA);
    const rolam = [];
    const abre = caminho => page.goto(caminho, { waitUntil: 'networkidle' });
    const mede = async () => {
      const sobra = await page.evaluate(() => Math.max(...[document.documentElement, document.querySelector('main')]
        .filter(Boolean).map(e => e.scrollWidth - e.clientWidth)));
      if (sobra > 0) rolam.push(new URL(page.url()).pathname + ' (' + sobra + ' px)');
    };

    // Área de toque de botões e caixas: a caixa conta com o rótulo que a envolve
    const pequenos = new Set();
    let tocaveis = 0;
    const toque = async (onde = new URL(page.url()).pathname) => {
      const medidos = await page.evaluate(() => [...document.querySelectorAll('button, [role=button], a.inline-flex, input[type=checkbox], input[type=radio], input[type=submit], label:has(> input[type=file]), input[type=file]:not(.sr-only)')]
        .filter(e => e.checkVisibility({ visibilityProperty: true }))
        .map(e => {
          const caixa = (e.matches('input[type=checkbox], input[type=radio]') && e.closest('label') || e).getBoundingClientRect();
          const nome = (e.getAttribute('aria-label') || e.innerText || e.id || e.type || '').trim().slice(0, 30);
          return { nome, largura: Math.round(caixa.width), altura: Math.round(caixa.height) };
        }));
      tocaveis += medidos.length;
      medidos.filter(m => m.largura < 44 || m.altura < 44).forEach(m => pequenos.add(onde + ' "' + m.nome + '" ' + m.largura + 'x' + m.altura));
    };

    await abre('/dashboard');
    const menu = await page.getByRole('dialog', { name: 'Menu principal', includeHidden: true })
      .locator('a').evaluateAll(links => links.map(a => new URL(a.href).pathname));
    confere(menu.length >= 8, 'o menu do celular trouxe só ' + menu.length + ' telas');
    for (const tela of [...menu, '/assets/create', '/custody/create', '/inventory/create', '/notifications', '/profile']) {
      await abre(tela);
      await mede();
    }

    // Abre o menu, navega e faz o trabalho de campo
    const doMenu = async (nome, caminho) => {
      await page.getByRole('button', { name: 'Abrir menu' }).click();
      await page.getByRole('dialog', { name: 'Menu principal' }).getByRole('link', { name: nome, exact: true }).click();
      await page.waitForURL(u => u.pathname === caminho);
      await page.waitForLoadState('networkidle');
    };

    const ativo = await novoAtivo(page, 'Computador do celular');

    await abre('/dashboard');
    await doMenu('Cautelas', '/custody');
    await page.getByRole('link', { name: 'Nova Cautela' }).click();
    await page.waitForURL(u => u.pathname === '/custody/create');
    await page.waitForLoadState('networkidle');
    await page.selectOption('#user_id', { index: 1 });
    await page.getByPlaceholder('Buscar ativo por nome').fill(ativo.nome);
    const caixa = page.getByRole('checkbox', { name: 'Selecionar ' + ativo.nome });
    await caixa.check();
    await page.getByText('1 item selecionado(s)').waitFor();
    await mede();
    await toque();
    await foto('nova-cautela');
    await page.getByRole('button', { name: 'Criar Cautela' }).click();
    await page.waitForURL(u => u.pathname !== '/custody/create');
    await page.waitForLoadState('networkidle');
    await abre('/custody');
    await page.getByPlaceholder('Buscar por número').fill('');
    const cautela = new URL(await page.locator('tr[wire\\:key^="custody-"]').filter({ hasText: ativo.nome })
      .getByRole('link', { name: 'Detalhes' }).getAttribute('href'), page.url()).pathname;

    const doInventario = await novoAtivo(page, 'Computador contado no celular');
    await abre('/dashboard');
    await doMenu('Inventário', '/inventory');
    await page.getByRole('link', { name: 'Novo Inventário' }).click();
    await page.waitForURL(u => u.pathname === '/inventory/create');
    await page.waitForLoadState('networkidle');
    await page.selectOption('#responsible_user_id', { index: 1 });
    await page.getByRole('button', { name: 'Criar Inventário' }).click();
    await page.waitForURL(/\/inventory\/\d+$/);
    await page.waitForLoadState('networkidle');
    const inventario = new URL(page.url()).pathname;
    await page.getByLabel('Código do ativo').fill(doInventario.codigo);
    await page.getByRole('button', { name: 'Encontrar' }).click();
    await page.locator(`tr[wire\\:key="found-${doInventario.id}"]`).waitFor();
    await mede();
    await toque();
    await foto('item-do-inventario');

    for (const tela of [cautela, cautela + '/edit', inventario, `/assets/${doInventario.id}/edit`, `/assets/${doInventario.id}/maintenance`, `/assets/${doInventario.id}/maintenance/create`]) {
      await abre(tela);
      await mede();
      // A edição do ativo não é tela de campo: dela só se mede a aba de manutenção, abaixo
      if (tela !== `/assets/${doInventario.id}/edit`) await toque();
    }
    for (const lista of ['/custody', '/custody/create', '/inventory', '/inventory/create', `/assets/${doInventario.id}/edit?tab=manutencao`]) {
      await abre(lista);
      await toque(lista);
    }
    // Comissão, upgrade e a devolução pedida na manutenção só aparecem depois do clique
    await abre('/inventory/create');
    await page.getByText('Realizar Inventário em Comissão').click();
    await page.locator('#selected_members').waitFor();
    await toque('/inventory/create em comissão');
    await abre(`/assets/${ativo.id}/maintenance/create`);
    await toque('manutenção de item em cautela');
    await page.getByRole('button', { name: 'Registrar devolução' }).click();
    await page.getByRole('dialog').waitFor();
    await toque('confirmação de devolução');
    await abre(cautela + '/print');   // folha A4: só o toque nos botões
    await toque();
    // Modais: cabem na tela, rolam por dentro e os botões continuam ao alcance.
    // A altura de 420 é a do celular com o teclado aberto, para o conteúdo não caber.
    const modal = async (rotulo, abrir, altura) => {
      await page.setViewportSize({ width: TELA.width, height: altura });
      await abrir();
      const dialogo = page.getByRole('dialog');
      await dialogo.waitFor();
      // A transição de abertura encolhe o painel: medir só depois que ela termina
      const aberto = await dialogo.locator('.shadow-xl').elementHandle();
      await page.waitForFunction(e => getComputedStyle(e).opacity === '1' && ! e.getAnimations().length, aberto);
      const painel = await dialogo.locator('.shadow-xl').boundingBox();
      confere(painel.x >= 0 && painel.y >= 0 && painel.x + painel.width <= TELA.width && painel.y + painel.height <= altura,
        rotulo + ' @' + altura + ' não cabe na tela: ' + JSON.stringify(painel));
      await foto(rotulo + '-' + altura);
      await toque(rotulo);
      const botoes = await dialogo.locator('button:visible').all();
      confere(botoes.length, rotulo + ' sem botões');
      for (const botao of botoes) {
        await botao.scrollIntoViewIfNeeded();
        confere(await botao.evaluate(b => {
          const c = b.getBoundingClientRect();
          return c.top >= 0 && c.bottom <= innerHeight && b.contains(document.elementFromPoint(c.x + c.width / 2, c.y + c.height / 2));
        }), rotulo + ' @' + altura + ': botão fora de alcance, ' + await botao.innerText());
      }
      await page.keyboard.press('Escape');
      await dialogo.waitFor({ state: 'hidden' });
    };
    const clica = nome => () => page.getByRole('button', { name: nome, exact: true }).click();
    for (const altura of [TELA.height, 420]) {
      await page.setViewportSize(TELA);
      await abre(cautela);
      await modal('baixa-da-cautela', clica('Dar Baixa na Cautela'), altura);
      await modal('envio-do-documento', clica('Enviar Documento'), altura);
      await abre(cautela + '/edit');
      await modal('devolucao-de-item', clica('Devolver'), altura);
      await abre(inventario);
      await modal('leitor-de-codigo', async () => {
        await clica('Câmera')();
        await page.getByRole('button', { name: 'Permitir câmera' }).waitFor();
      }, altura);
      await modal('finalizar-inventario', clica('Finalizar Inventário'), altura);
      await abre(`/assets/${ativo.id}/maintenance/create`);
      await modal('devolucao-na-manutencao', clica('Registrar devolução'), altura);
    }
    await page.setViewportSize(TELA);
    // Envio de foto: um campo abre a câmera (capture), o outro a galeria. A câmera em si
    // só o aparelho abre: aqui o arquivo entra pelo mesmo campo que ela preencheria.
    const oferece = async (galeria) => {
      confere(await page.locator(galeria + '_camera').getAttribute('capture') === 'environment', galeria + ': não oferece a câmera');
      confere(await page.locator(galeria).getAttribute('capture') === null, galeria + ': a galeria abriria a câmera');
      for (const nome of ['Tirar foto', 'Escolher da galeria']) {
        confere(await page.getByText(nome, { exact: true }).first().isVisible(), galeria + ': falta "' + nome + '"');
      }
    };
    await abre(`/assets/${doInventario.id}/edit?tab=fotos`);
    await oferece('#uploadPhotos');
    await page.setInputFiles('#uploadPhotos_camera', [await imagem(page, 'camera.png', '#002776')]);
    await page.getByText('1 foto selecionada').waitFor();
    await page.getByRole('button', { name: 'Salvar Fotos' }).click();
    await page.getByText('Foto(s) enviada(s) com sucesso.').waitFor();
    await mede();
    await foto('foto-da-camera');

    await abre(`/assets/${doInventario.id}/maintenance/create`);
    await page.check('#is_upgrade');
    await page.locator('#fotos_photosAfter').waitFor({ state: 'attached' });
    await oferece('#fotos_photosBefore');
    await oferece('#fotos_photosAfter');
    await page.setInputFiles('#fotos_photosAfter_camera', [await imagem(page, 'camera.png', '#1f6b3a')]);
    await page.locator('[data-previa="photosAfter"] img').waitFor();
    await page.setInputFiles('#fotos_photosAfter', [await imagem(page, 'galeria.png', '#7a1f1f')]);
    await page.waitForFunction(() => document.querySelectorAll('[data-previa="photosAfter"] img').length === 2)
      .catch(() => { throw new Error('a foto da galeria não se somou à da câmera'); });
    await toque('upgrade com fotos');
    await mede();
    await foto('fotos-do-upgrade');
    // Estados que só existem com histórico: termo trocado, item incluído, devolução,
    // inventário com extras e concluído, manutenção com registros e fotos de evidência
    const rede = () => page.waitForLoadState('networkidle');
    const tela = async rotulo => {
      await rede();
      await mede();
      await toque(rotulo);
      await foto(rotulo.replaceAll(' ', '-'));
    };
    const envia = async botao => {
      await clica(botao)();
      await anexa(page, '#signedDocument', [await imagem(page, 'assinado.png', '#1f3a6b')]);
      await page.fill('#uploadJustification', 'Assinado em papel pelo militar');
      await rede();
      await clica('Enviar')();
      await page.locator('#signedDocument').waitFor({ state: 'hidden' });
      await rede();
    };

    const incluido = await novoAtivo(page, 'Monitor incluído no celular');
    await abre(cautela);
    await envia('Enviar Documento');
    await tela('cautela com termo');
    await abre(cautela + '/edit');
    await page.getByPlaceholder('Buscar para adicionar').fill(incluido.nome);
    const resultado = page.getByRole('button', { name: incluido.nome });
    await resultado.waitFor();
    await tela('busca de item');
    await resultado.click();
    await modal('inclusao-de-item', async () => {}, TELA.height);
    await page.setViewportSize(TELA);
    await resultado.click();
    await page.fill('#add_reason', 'Item entregue depois');
    await clica('Incluir item')();
    await page.locator(`tr[wire\\:key="asset-${incluido.id}"]`).waitFor();
    await abre(cautela);
    await envia('Enviar termo novo');
    await modal('remocao-do-termo', clica('Remover'), 420);
    await page.setViewportSize(TELA);

    await abre(`/assets/${ativo.id}/maintenance/create`);
    await clica('Registrar devolução')();
    await page.getByRole('dialog').waitFor();
    await toque('devolução de um entre vários');
    await clica('Devolver este item e continuar')();
    await page.getByRole('link', { name: 'Imprimir comprovante de devolução' }).waitFor();
    await tela('manutenção depois da devolução');
    const comprovante = await page.getByRole('link', { name: 'Imprimir comprovante de devolução' }).getAttribute('href');
    await abre(cautela);
    await envia('Enviar assinado');
    await envia('Trocar assinado');
    await tela('cautela com devolução');
    await abre(cautela + '/edit');
    await tela('edição com devolvido');
    await page.goto(comprovante, { waitUntil: 'networkidle' });
    await toque('comprovante de devolução');

    await abre(inventario);
    await page.getByPlaceholder('Descrever item extra').fill('Teclado sem plaqueta');
    await clica('Adicionar')();
    await page.getByRole('button', { name: 'Editar item' }).waitFor();
    await page.locator('input[wire\\:model\\.live="selectedPending"]').first().check();
    await page.locator('input[wire\\:model\\.live="selectedFound"]').first().check();
    await page.getByRole('button', { name: 'Remover Selecionados' }).waitFor();
    await tela('inventário com seleção e extra');
    await modal('exclusao-de-item-extra', clica('Excluir item'), 420);
    await page.setViewportSize(TELA);
    await clica('Editar item')();
    await page.getByRole('button', { name: 'Salvar', exact: true }).waitFor();
    await tela('edição de item extra');
    await clica('Finalizar Inventário')();
    await clica('Sim, Finalizar Agora')();
    await page.waitForURL(u => u.pathname === '/inventory');
    await abre(inventario);
    await tela('inventário concluído');
    await modal('reabertura', clica('Reabrir Inventário'), 420);
    await page.setViewportSize(TELA);
    await abre('/inventory');
    await tela('lista de inventários concluídos');

    // O formulário de upgrade com as fotos já foi medido acima: agora ele é gravado
    const registra = async (descricao, upgrade) => {
      await abre(`/assets/${doInventario.id}/maintenance/create`);
      await page.fill('#description', descricao);
      await page.fill('#performed_by', 'Seção Técnica');
      if (upgrade) {
        await page.check('#is_upgrade');
        await page.fill('#upgrade_MEMORIA', '16 GB DDR4');
        // Fotos bastantes para a fila de miniaturas do visualizador não caber na largura
        const fotos = [];
        for (let i = 1; i <= 8; i++) fotos.push(await imagem(page, `foto-${i}.png`, '#1f6b3a'));
        await page.setInputFiles('#fotos_photosAfter', fotos);
        await page.waitForFunction(() => document.querySelectorAll('[data-previa="photosAfter"] img').length === 8);
        await rede();
      }
      await clica('Registrar Manutenção')();
      await page.waitForURL(u => u.pathname === `/assets/${doInventario.id}/edit`);
      await rede();
    };
    await registra('Troca de memória no celular', true);
    await registra('Limpeza no celular', false);

    for (const [rotulo, caminho] of [['aba de manutenção com registros', `/assets/${doInventario.id}/edit?tab=manutencao`], ['manutenção com registros', `/assets/${doInventario.id}/maintenance`]]) {
      await abre(caminho);
      for (const nome of ['Anular', 'Excluir', 'Concluir manutenção']) {
        confere(await page.getByRole('button', { name: nome, exact: true }).first().isVisible(), rotulo + ': falta "' + nome + '"');
      }
      await tela(rotulo);
      await page.getByRole('button', { name: 'Ampliar foto' }).first().click();
      const visor = page.getByRole('dialog', { name: 'Fotos ampliadas' });
      await visor.waitFor();
      await page.waitForTimeout(500); // fim da animação de abertura
      await tela('visualizador em ' + rotulo);
      // Todo botão do visualizador, inclusive a última miniatura, fica ao alcance
      for (const botao of await visor.locator('button:visible').all()) {
        await botao.scrollIntoViewIfNeeded();
        confere(await botao.evaluate(b => {
          const c = b.getBoundingClientRect();
          return c.left >= 0 && c.right <= innerWidth && b.contains(document.elementFromPoint(c.x + c.width / 2, c.y + c.height / 2));
        }), 'visualizador: botão fora de alcance, ' + await botao.getAttribute('aria-label'));
      }
      await visor.getByRole('button', { name: 'Fechar' }).click();
      await visor.waitFor({ state: 'hidden' });
    }
    for (const altura of [TELA.height, 420]) {
      await page.setViewportSize(TELA);
      await abre(`/assets/${doInventario.id}/maintenance`);
      await modal('conclusao-da-manutencao', clica('Concluir manutenção'), altura);
      await modal('exclusao-de-manutencao', clica('Excluir'), altura);
      await modal('anulacao-de-upgrade', clica('Anular'), altura);
    }
    await page.setViewportSize(TELA);

    console.log('  celular: ' + tocaveis + ' áreas de toque medidas');
    confere(! rolam.length, 'telas que rolam para o lado: ' + rolam.join(', '));
    pequenos.forEach(p => console.log('  toque ✗ ' + p));
    confere(! pequenos.size, pequenos.size + ' área(s) de toque menor(es) que 44 px: ' + [...pequenos].slice(0, 6).join(' | '));
  },
};
