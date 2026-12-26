export default {
  nome: 'usuário criado pelo admin aparece na busca',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    const nome = 'Carlos Cenário de Teste';

    await page.goto('/admin/users/create', { waitUntil: 'networkidle' });
    await page.fill('#name', nome);
    await page.fill('#email', 'carlos.cenario@exemplo.invalid');
    await page.fill('#rank', 'Sargento');
    await page.fill('#military_id', '9900001');
    await page.getByLabel('Operador', { exact: false }).first().check();
    await page.getByRole('button', { name: 'Criar Usuário' }).click();
    await page.waitForURL(u => u.pathname === '/admin/users');
    await page.waitForLoadState('networkidle');

    await page.getByPlaceholder('Buscar por nome, email, ID militar ou posto...').fill(nome);
    const linhas = page.locator('main tbody tr');
    await page.waitForFunction(() => document.querySelectorAll('main tbody tr').length === 1);
    confere((await linhas.innerText()).includes(nome), 'o usuário criado não aparece na busca');
    await foto('usuario-na-busca');
  },
};
