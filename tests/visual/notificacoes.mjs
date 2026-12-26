export default {
  nome: 'notificações: marcar como lida fica na lista e ver detalhes abre o registro',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    // Criar um inventário com o próprio admin como responsável gera a notificação dele.
    await page.goto('/inventory/create', { waitUntil: 'networkidle' });
    await page.selectOption('#responsible_user_id', { label: await page.locator('#responsible_user_id option', { hasText: 'Superadmin' }).first().innerText() });
    await page.getByRole('button', { name: 'Criar Inventário' }).click();
    await page.waitForURL(/\/inventory\/\d+$/);
    const registro = new URL(page.url()).pathname;

    await page.goto('/notifications', { waitUntil: 'networkidle' });
    const nova = page.locator('main tr[wire\\:key^="notification-"]').filter({ has: page.getByRole('button', { name: 'Marcar como lida' }) }).first();
    const chave = await nova.getAttribute('wire:key');
    const linha = page.locator(`tr[wire\\:key="${chave}"]`);
    await linha.getByRole('button', { name: 'Marcar como lida' }).click();
    await linha.getByRole('button', { name: 'Marcar como lida' }).waitFor({ state: 'detached' });
    await page.waitForLoadState('networkidle');
    confere(new URL(page.url()).pathname === '/notifications', 'marcar como lida saiu da lista');
    await foto('lida-na-lista');

    await linha.getByRole('button', { name: 'Ver Detalhes' }).click();
    await page.waitForURL(u => u.pathname === registro).catch(() => { throw new Error('"Ver Detalhes" não abriu o registro'); });
    await page.waitForLoadState('networkidle');
    await foto('registro-aberto');
  },
};
