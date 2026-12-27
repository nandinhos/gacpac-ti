export default {
  nome: 'configuração de fábrica e levantamento diferente, lado a lado',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const nome = `Computador configurado ${Date.now()}`;
    await page.goto('/assets/create', { waitUntil: 'networkidle' });
    await page.fill('#name', nome);
    await page.selectOption('#category_id', { index: 1 });
    await page.selectOption('#type', 'NOTEBOOK');
    await page.fill('#factory_MEMORIA', '8 GB DDR4');
    await page.fill('#factory_PROCESSADOR', 'Core i5');
    await foto('cadastro-com-fabrica');
    await page.getByRole('button', { name: 'Salvar' }).click();
    await page.waitForURL(u => u.pathname === '/assets');

    await page.getByPlaceholder('Buscar ativos...').fill(nome);
    const linha = page.locator('tr[wire\\:key^="asset-"]').filter({ hasText: nome });
    await linha.waitFor();
    const id = (await linha.getAttribute('wire:key')).replace('asset-', '');

    await page.goto(`/assets/${id}/edit`, { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: 'Configuração' }).click();
    const memoria = page.locator('tr[data-componente="MEMORIA"]');
    await memoria.waitFor();

    await page.fill('#value_MEMORIA', '16 GB DDR4');
    await page.getByRole('button', { name: 'Registrar', exact: true }).click();
    await page.getByText('Configuração registrada com sucesso.').waitFor();

    confere((await memoria.locator('[data-coluna="fabrica"]').innerText()).includes('8 GB DDR4'), 'a coluna de fábrica não mostra 8 GB');
    confere((await memoria.locator('[data-coluna="atual"]').innerText()).includes('16 GB DDR4'), 'a coluna atual não mostra 16 GB');
    confere((await memoria.locator('[data-coluna="atual"]').innerText()).includes('Alterado'), 'a mudança não está destacada por texto');
    const fundo = seletor => page.locator(seletor).evaluate(e => getComputedStyle(e).backgroundColor);
    confere(await fundo('tr[data-componente="MEMORIA"]') !== await fundo('tr[data-componente="PROCESSADOR"]'), 'a mudança não está destacada por cor');
    await page.getByText('Modificado', { exact: true }).waitFor();
    await foto('fabrica-e-atual');

    await page.setViewportSize({ width: 390, height: 844 });
    const sobra = await page.evaluate(() => document.querySelector('main').scrollWidth - document.querySelector('main').clientWidth);
    confere(sobra <= 4, `a aba passa ${sobra} px da largura do celular`);
    await foto('configuracao-celular');
    await page.setViewportSize({ width: 1366, height: 900 });

    await page.locator('tr[wire\\:key^="configuracao-"]').filter({ hasText: '16 GB DDR4' }).getByRole('button', { name: 'Anular' }).click();
    await page.fill('#annulment_reason', 'Peça conferida em outra máquina.');
    await foto('confirmar-anulacao');
    await page.getByRole('button', { name: 'Anular registro' }).click();
    await page.getByText('Registro anulado.').waitFor();
    confere(!(await memoria.innerText()).includes('Alterado'), 'o destaque continuou depois de anular');
    await page.getByText('Modificado', { exact: true }).waitFor({ state: 'detached' });
    await foto('anulado');
  },
};
