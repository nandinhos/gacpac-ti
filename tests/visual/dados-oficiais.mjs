const oficiais = ['name', 'qr_code', 'brand', 'model', 'serial_number', 'patrimony_number'];

export default {
  nome: 'dados oficiais só leitura e localização salva',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    // Cadastra com os seis campos preenchidos, para todos aparecerem travados.
    const marca = Date.now();
    const nome = `Computador oficial ${marca}`;
    await page.goto('/assets/create', { waitUntil: 'networkidle' });
    await page.fill('#name', nome);
    await page.fill('#brand', 'Dell');
    await page.fill('#model', 'Vostro 3888');
    await page.fill('#serial_number', `SN-${marca}`);
    await page.fill('#patrimony_number', `${marca}`);
    await page.selectOption('#category_id', { index: 1 });
    await page.getByRole('button', { name: 'Salvar' }).click();
    await page.waitForURL(u => u.pathname === '/assets');

    await page.getByPlaceholder('Buscar ativos...').fill(nome);
    const linha = page.locator('tr[wire\\:key^="asset-"]').filter({ hasText: nome });
    await linha.waitFor();
    const id = (await linha.getAttribute('wire:key')).replace('asset-', '');

    await page.goto(`/assets/${id}/edit`, { waitUntil: 'networkidle' });
    await page.getByText('Dados do sistema oficial').waitFor();
    for (const campo of oficiais) {
      confere(!(await page.locator(`#${campo}`).isEditable()), `o campo oficial ${campo} está editável`);
    }
    await foto('dados-oficiais');

    const local = 'Sala 310, bancada 1';
    await page.fill('#location', local);
    await page.getByRole('button', { name: 'Salvar', exact: true }).click();
    await page.getByText('Ativo atualizado com sucesso.').waitFor();

    await page.reload({ waitUntil: 'networkidle' });
    await foto('localizacao-salva');
    const valor = await page.inputValue('#location');
    confere(valor === local, `a localização voltou como "${valor}" depois de recarregar`);
  },
};
