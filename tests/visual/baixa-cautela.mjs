import { novoAtivo } from './apoio/ativo.mjs';

export default {
  nome: 'baixa de cautela aberta com justificativa',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const ativo = await novoAtivo(page, 'Notebook da baixa');
    const justificativa = 'Devolução ao fim da missão de teste';

    await page.goto('/custody/create', { waitUntil: 'networkidle' });
    await page.selectOption('#user_id', { index: 1 });
    await page.locator(`tr[wire\\:key="available-${ativo.id}"] input[type=checkbox]`).check();
    await page.getByText(/1 item\s+selecionado/).waitFor();
    await page.getByRole('button', { name: 'Criar Cautela' }).click();
    await page.waitForURL(u => u.pathname !== '/custody/create');

    await page.goto('/custody', { waitUntil: 'networkidle' });
    await page.locator('tr[wire\\:key^="custody-"]').filter({ hasText: ativo.nome }).getByRole('link', { name: 'Detalhes' }).click();
    await page.waitForURL(/\/custody\/\d+$/);
    await page.waitForLoadState('networkidle');
    confere(await page.getByText('Aberta', { exact: true }).isVisible(), 'a cautela nova não aparece como aberta');

    await page.getByRole('button', { name: 'Dar Baixa na Cautela' }).click();
    await page.fill('#checkinJustification', justificativa);
    await foto('justificativa');
    await page.getByRole('button', { name: 'Confirmar Baixa' }).click();

    await page.getByText('Cautela baixada com sucesso!').waitFor();
    await page.reload({ waitUntil: 'networkidle' });
    await foto('baixada');
    confere(await page.getByText('Baixada', { exact: true }).isVisible(), 'o status não mudou para "Baixada"');
    confere(await page.getByText(justificativa).first().isVisible(), 'a justificativa não aparece na cautela');
  },
};
