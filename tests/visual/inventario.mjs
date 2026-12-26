import { novoAtivo } from './apoio/ativo.mjs';

export default {
  nome: 'inventário: criar, registrar pelo código e concluir',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    const ativo = await novoAtivo(page, 'Computador do inventário');

    await page.goto('/inventory/create', { waitUntil: 'networkidle' });
    await page.selectOption('#responsible_user_id', { index: 1 });
    await page.getByRole('button', { name: 'Criar Inventário' }).click();
    await page.waitForURL(/\/inventory\/\d+$/);
    await page.waitForLoadState('networkidle');
    const endereco = new URL(page.url()).pathname;

    const codigo = page.getByPlaceholder('Escanear ou digitar QR Code / Serial Number...');
    const conferido = page.locator(`tr[wire\\:key="found-${ativo.id}"]`);
    await codigo.fill(ativo.codigo);
    await page.getByRole('button', { name: 'Encontrar' }).click();
    await conferido.waitFor();
    await foto('registrado');

    const observacao = 'Sala trancada: conferir o restante amanhã';
    await page.fill('#notes', observacao);
    await page.getByRole('button', { name: 'Salvar Observações' }).click();
    await page.getByText('Observações salvas.').waitFor();
    await page.reload({ waitUntil: 'networkidle' });
    confere(await page.inputValue('#notes') === observacao, 'a observação sumiu depois de recarregar');
    confere(await page.getByRole('button', { name: 'Finalizar Inventário' }).isVisible(), 'salvar a observação finalizou o inventário');
    await foto('observacao-salva');

    await page.getByRole('button', { name: 'Finalizar Inventário' }).click();
    await page.getByRole('button', { name: 'Sim, Finalizar Agora' }).click();
    await page.waitForURL(u => u.pathname === '/inventory');

    await page.goto(endereco, { waitUntil: 'networkidle' });
    await foto('concluido');
    confere(await page.getByText('Concluído', { exact: true }).first().isVisible(), 'o inventário não aparece como concluído');
    confere(await conferido.isVisible(), 'o ativo registrado sumiu dos conferidos');
    confere(await codigo.count() === 0, 'o campo de novo registro continua na tela');
    confere(await page.getByRole('button', { name: 'Encontrar' }).count() === 0, 'o botão "Encontrar" continua na tela');
    confere(await page.locator('input[type=checkbox]').count() === 0, 'ainda dá para marcar ativos pendentes');
    confere(await page.getByPlaceholder('Descrever item extra...').count() === 0, 'ainda dá para adicionar item extra');
  },
};
