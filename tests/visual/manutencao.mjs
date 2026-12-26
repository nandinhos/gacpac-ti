import { novoAtivo } from './apoio/ativo.mjs';

export default {
  nome: 'manutenção corretiva: registro na lista e status do ativo',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const ativo = await novoAtivo(page, 'Computador da manutenção');
    const servico = 'Troca da fonte que não ligava';

    await page.goto(`/assets/${ativo.id}/maintenance/create`, { waitUntil: 'networkidle' });
    await page.selectOption('#type', 'corretiva');
    await page.fill('#description', servico);
    await page.fill('#performed_by', 'Seção Técnica');
    await page.getByRole('button', { name: 'Registrar Manutenção' }).click();
    await page.waitForURL(u => u.pathname === `/assets/${ativo.id}/edit`);
    await page.waitForLoadState('networkidle');

    await page.goto(`/assets/${ativo.id}/maintenance`, { waitUntil: 'networkidle' });
    const registro = page.locator('tr[wire\\:key^="record-"]').filter({ hasText: servico });
    confere(await registro.count() === 1, 'o registro não aparece na lista de manutenções');
    confere((await registro.innerText()).includes('Corretiva'), 'o registro não aparece como corretiva');
    await foto('registro-na-lista');

    await page.goto('/assets', { waitUntil: 'networkidle' });
    await page.getByPlaceholder('Buscar ativos...').fill(ativo.nome);
    const linha = page.locator(`tr[wire\\:key="asset-${ativo.id}"]`);
    await page.waitForLoadState('networkidle');
    await linha.getByText('Manutenção', { exact: true }).waitFor().catch(() => { throw new Error('o ativo não aparece em manutenção na lista'); });
    await foto('status-do-ativo');
  },
};
