import { novoAtivo } from './apoio/ativo.mjs';

export default {
  nome: 'manutenção: custo no histórico e conclusão pela aba do ativo',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const ativo = await novoAtivo(page, 'Computador a concluir');

    await page.goto(`/assets/${ativo.id}/maintenance/create`, { waitUntil: 'networkidle' });
    await page.fill('#description', 'Limpeza interna');
    await page.fill('#performed_by', 'Seção Técnica');
    await page.fill('#cost', '1234.56');
    await foto('formulario-com-custo');
    await page.getByRole('button', { name: 'Registrar Manutenção' }).click();
    await page.waitForURL(u => u.pathname === `/assets/${ativo.id}/edit`);
    await page.waitForLoadState('networkidle');
    const registro = page.locator('tr[wire\\:key^="record-"]').filter({ hasText: 'Limpeza interna' });
    confere((await registro.innerText()).includes('1.234,56'), 'o custo não aparece no histórico');

    await page.getByRole('button', { name: 'Concluir manutenção' }).click();
    await page.getByRole('button', { name: 'Sim, concluir' }).waitFor();
    await page.waitForTimeout(500); // fim da animação de abertura
    await foto('confirmacao');
    await page.getByRole('button', { name: 'Sim, concluir' }).click();
    await page.getByText('Manutenção concluída. O ativo está disponível.').waitFor();
    await page.waitForLoadState('networkidle');
    await foto('concluida');
    confere(await page.getByRole('button', { name: 'Concluir manutenção' }).count() === 0, 'a ação continua na tela depois de concluir');
    await page.getByRole('button', { name: 'Dados do Ativo' }).click();
    await page.locator('#status').waitFor();
    await foto('status-nos-dados');
    confere(await page.locator('#status').inputValue() === 'DISPONIVEL', 'o formulário do ativo continua com o status antigo');
  },
};
