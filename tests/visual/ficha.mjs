import { imagem } from './apoio/imagem.mjs';
import { novoAtivo } from './apoio/ativo.mjs';

export default {
  nome: 'ficha: filtro de modificados e ficha em PDF',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const marca = `Ficha ${Date.now()}`;
    const parado = await novoAtivo(page, `${marca} sem mudança`);
    const { id } = await novoAtivo(page, `${marca} modificado`);

    await page.goto(`/assets/${id}/maintenance/create`, { waitUntil: 'networkidle' });
    await page.fill('#description', 'Ampliação de memória');
    await page.fill('#performed_by', 'Seção Técnica');
    await page.fill('#cost', '350.50');
    await page.check('#is_upgrade');
    await page.fill('#upgrade_MEMORIA', '32 GB DDR4');
    await page.setInputFiles('#fotos_photosAfter', [await imagem(page, 'depois.png', '#1f6b3a')]);
    await page.locator('[data-previa="photosAfter"] img').waitFor();
    await page.getByRole('button', { name: 'Registrar Manutenção' }).click();
    await page.waitForURL(u => u.pathname === `/assets/${id}/edit`);

    await page.goto('/assets', { waitUntil: 'networkidle' });
    await page.getByPlaceholder('Buscar ativos...').fill(marca);
    const linha = ativo => page.locator(`tr[wire\\:key="asset-${ativo}"]`);
    await linha(parado.id).waitFor();
    await page.selectOption('#modified', '1');
    await linha(parado.id).waitFor({ state: 'detached' });
    confere((await linha(id).innerText()).includes('Custo de upgrades: R$ 350,50'), 'a lista não mostra o custo dos upgrades');
    await foto('somente-modificados');

    const endereco = await linha(id).getByRole('link', { name: 'Ficha em PDF' }).getAttribute('href');
    const ficha = await page.request.get(endereco);
    confere(ficha.status() === 200 && (await ficha.body()).subarray(0, 5).toString() === '%PDF-', 'a ficha não veio em PDF');
  },
};
