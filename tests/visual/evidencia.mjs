import { novoAtivo } from './apoio/ativo.mjs';
import { imagem } from './apoio/imagem.mjs';

export default {
  nome: 'evidência: upgrade exige foto de depois, par antes e depois e anulação com troca',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    // O anel do foco tem de mudar a imagem nos quatro lados do botão: fora dele ou por dentro, sem corte
    const focoInteiro = async (botao, lugar) => {
      await botao.evaluate(e => e.scrollIntoView({ block: 'center' }));
      await page.mouse.move(0, 0);
      await page.locator('img').evaluateAll(lista => Promise.all(lista.map(img => img.decode().catch(() => {}))));
      const lados = async () => {
        await page.waitForTimeout(400); // fim da transição do anel
        const { x, y, width, height } = await botao.boundingBox();
        const faixas = {
          'em cima': { x: x + width / 4, y: y - 5, width: width / 2, height: 10 },
          'embaixo': { x: x + width / 4, y: y + height - 5, width: width / 2, height: 10 },
          'à esquerda': { x: x - 5, y: y + height / 4, width: 10, height: height / 2 },
          'à direita': { x: x + width - 5, y: y + height / 4, width: 10, height: height / 2 },
        };
        const imagens = {};
        for (const [lado, clip] of Object.entries(faixas)) imagens[lado] = await page.screenshot({ clip });
        return imagens;
      };
      await botao.evaluate(e => e.blur());
      const sem = await lados();
      await botao.focus();
      await page.keyboard.press('Shift+Tab');
      await page.keyboard.press('Tab');
      confere(await botao.evaluate(e => e === document.activeElement), lugar + ': o Tab não chegou ao botão');
      const com = await lados();
      await foto('foco-' + lugar);
      const cortados = Object.keys(sem).filter(lado => sem[lado].equals(com[lado]));
      confere(cortados.length === 0, lugar + ': o foco não aparece ' + cortados.join(', '));
      await botao.evaluate(e => e.blur());
    };

    const ativo = await novoAtivo(page, `Computador com evidência ${Date.now()}`);

    await page.goto(`/assets/${ativo.id}/maintenance/create`, { waitUntil: 'networkidle' });
    await page.fill('#description', 'Troca de memória com foto');
    await page.fill('#performed_by', 'Seção Técnica');
    await page.check('#is_upgrade');
    await page.fill('#upgrade_MEMORIA', '16 GB DDR4');
    await page.getByRole('button', { name: 'Registrar Manutenção' }).click();
    await page.getByText('Envie ao menos uma foto de depois do upgrade.').waitFor();
    await foto('sem-foto-recusado');

    await page.setInputFiles('#fotos_photosBefore', [await imagem(page, 'antes.png', '#7a1f1f')]);
    await page.locator('[data-previa="photosBefore"] img').waitFor();
    await page.setInputFiles('#fotos_photosAfter', [await imagem(page, 'depois.png', '#1f6b3a')]);
    await page.locator('[data-previa="photosAfter"] img').waitFor();
    await foto('com-as-fotos');
    await page.getByRole('button', { name: 'Registrar Manutenção' }).click();
    await page.waitForURL(u => u.pathname === `/assets/${ativo.id}/edit`);
    await page.waitForLoadState('networkidle');

    const par = page.locator('tr[data-fotos]');
    const antes = par.locator('[data-momento="ANTES"] [data-evidencia]');
    const depois = par.locator('[data-momento="DEPOIS"] [data-evidencia]');
    await par.waitFor();
    confere(await antes.count() === 1 && await depois.count() === 1, 'o histórico não mostra o par antes e depois');
    const [a, d] = [await antes.boundingBox(), await depois.boundingBox()];
    confere(Math.abs(a.y - d.y) < 4 && d.x > a.x, 'antes e depois não estão lado a lado');
    confere(/\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}/.test(await depois.innerText()), 'a foto não mostra a data');
    confere((await depois.innerText()).split('\n').length >= 2, 'a foto não mostra o autor');
    const miniatura = depois.locator('img');
    await miniatura.scrollIntoViewIfNeeded();
    await miniatura.evaluate(img => img.decode().catch(() => {}));
    confere(await miniatura.evaluate(img => img.naturalWidth) === 480, 'a miniatura não abre como imagem');
    await foto('par-no-historico');
    await focoInteiro(depois.getByRole('button', { name: 'Ampliar foto' }), 'manutenção');

    await depois.getByRole('button', { name: 'Ampliar foto' }).click();
    const ampliada = page.locator('.fixed.inset-0 img.max-h-\\[75vh\\]').filter({ visible: true });
    await ampliada.waitFor();
    confere(await ampliada.getAttribute('src') === await miniatura.getAttribute('src'), 'ampliou outra foto');
    await page.waitForTimeout(500); // fim da animação de abertura
    await foto('ampliada');
    await page.keyboard.press('Escape');
    await ampliada.waitFor({ state: 'hidden' });

    await page.goto(`/assets/${ativo.id}/edit?tab=fotos`, { waitUntil: 'networkidle' });
    const cartao = page.locator('[data-foto]').filter({ has: page.getByText('Depois', { exact: true }) });
    await focoInteiro(cartao.getByRole('button', { name: 'Ampliar foto' }), 'galeria');
    confere(await cartao.getByRole('button', { name: 'Excluir' }).count() === 0, 'a foto de evidência oferece exclusão');
    await cartao.getByRole('button', { name: 'Anular' }).click();
    await page.fill('#photo_annulment_reason', 'Foto desfocada');
    await page.getByRole('button', { name: 'Anular foto' }).click();
    await page.getByText('Esta é a única foto "depois" do upgrade.', { exact: false }).waitFor();
    await foto('pede-outra');
    await page.setInputFiles('#fotos_replacement', await imagem(page, 'nova.png', '#002776'));
    await page.locator('[data-previa="replacement"] img').waitFor();
    await page.getByRole('button', { name: 'Anular foto' }).click();
    await page.getByText('Foto anulada.', { exact: false }).waitFor();
    await page.getByRole('button', { name: 'Anular foto' }).waitFor({ state: 'hidden' });
    confere(await cartao.count() === 2, 'a anulada ou a substituta não está na galeria');
    confere(await cartao.filter({ hasText: 'Foto desfocada' }).getByText('Anulada', { exact: true }).count() === 1, 'a foto não aparece marcada como anulada');
    await foto('anulada-marcada');

    // Levantamento aceita a foto do que foi encontrado.
    await page.goto(`/assets/${ativo.id}/edit?tab=configuracao`, { waitUntil: 'networkidle' });
    await page.fill('#value_PROCESSADOR', 'Core i5');
    await page.setInputFiles('#fotos_photos', [await imagem(page, 'achado.png', '#444444')]);
    await page.locator('[data-previa="photos"] img').waitFor();
    await page.getByRole('button', { name: 'Registrar', exact: true }).click();
    await page.getByText('Configuração registrada com sucesso.').waitFor();
    const achada = page.locator('tr[wire\\:key^="configuracao-"] [data-evidencia]');
    await achada.waitFor();
    await foto('levantamento-com-foto');
    await focoInteiro(achada.getByRole('button', { name: 'Ampliar foto' }), 'configuração');

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`/assets/${ativo.id}/edit?tab=manutencao`, { waitUntil: 'networkidle' });
    const sobra = await page.evaluate(() => document.querySelector('main').scrollWidth - document.querySelector('main').clientWidth);
    confere(sobra <= 4, `o histórico passa ${sobra} px da largura do celular`);
    await foto('par-no-celular');
  },
};
