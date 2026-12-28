// Busca do cabeçalho: achar um ativo pelo BMP e abrir a ficha, no computador e no celular.
export default {
  nome: 'busca geral: BMP exato primeiro, teclado, ficha no computador e em 360 px',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const bmp = `BG${Date.now()}`;
    const cadastra = async (nome, numero) => {
      await page.goto('/assets/create', { waitUntil: 'networkidle' });
      await page.fill('#name', nome);
      await page.fill('#patrimony_number', numero);
      await page.selectOption('#category_id', { index: 1 });
      await page.getByRole('button', { name: 'Salvar' }).click();
      await page.waitForURL(u => u.pathname === '/assets');
    };
    // O que só contém o BMP vem antes pelo nome: o exato tem de passar à frente.
    await cadastra('Busca A parecido', `${bmp}9`);
    await cadastra('Busca Z exato', bmp);

    const campo = page.getByRole('searchbox', { name: 'Buscar ativo, cautela ou militar' });
    const painel = page.locator('[data-busca-resultados]');
    const resultados = painel.locator('[data-resultado]');
    const focado = () => page.evaluate(() => document.activeElement.id || document.activeElement.innerText.split('\n')[0]);
    const ficha = async () => {
      await page.waitForURL(u => /^\/assets\/\d+\/edit$/.test(u.pathname));
      await page.waitForLoadState('networkidle');
      confere(await page.inputValue('#patrimony_number') === bmp, 'a busca abriu a ficha de outro ativo');
    };

    // Teclado, de uma tela qualquer
    await page.goto('/custody', { waitUntil: 'networkidle' });
    await campo.focus();
    await page.keyboard.type(bmp.toLowerCase());
    await resultados.nth(1).waitFor();
    confere((await resultados.first().innerText()).includes('Busca Z exato'), 'o BMP exato não veio primeiro');
    await page.locator('[data-anuncios="polite"]').filter({ hasText: 'resultado(s) na busca geral' }).waitFor({ state: 'attached' });
    await foto('resultados');

    await page.keyboard.press('ArrowDown');
    confere(await focado() === 'Busca Z exato', 'a seta para baixo não foi ao primeiro resultado');
    await page.keyboard.press('ArrowDown');
    confere(await focado() === 'Busca A parecido', 'a segunda seta não foi ao segundo resultado');
    await page.keyboard.press('ArrowUp');
    await page.keyboard.press('ArrowUp');
    confere(await focado() === 'busca-geral', 'a seta para cima não voltou ao campo');
    await page.keyboard.press('Tab');
    confere(await focado() === 'Busca Z exato', 'o Tab não foi do campo ao primeiro resultado');
    await page.keyboard.press('Escape');
    await painel.waitFor({ state: 'hidden' });
    confere(await focado() === 'busca-geral', 'o Esc não devolveu o foco ao campo');

    // Enter logo depois de digitar, sem esperar a lista
    await campo.fill('');
    await painel.waitFor({ state: 'detached' });
    await campo.fill(bmp);
    await campo.press('Enter');
    await ficha();
    await foto('ficha-pelo-teclado');

    // Celular: tocar no resultado
    await page.setViewportSize({ width: 360, height: 740 });
    await page.goto('/dashboard', { waitUntil: 'networkidle' });
    await campo.fill(bmp);
    await resultados.first().waitFor();
    const caixa = await painel.boundingBox();
    confere(caixa.x >= 0 && caixa.x + caixa.width <= 360, 'os resultados passam da largura do celular: ' + JSON.stringify(caixa));
    confere((await campo.boundingBox()).width >= 100, 'o campo de busca ficou estreito demais no celular');
    confere((await resultados.first().boundingBox()).height >= 44, 'o resultado é pequeno demais para o toque');
    confere(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'a tela rola para o lado');
    await foto('resultados-360');
    await resultados.first().click();
    await ficha();
    await foto('ficha-360');
  },
};
