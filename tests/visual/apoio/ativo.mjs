// Cadastra um ativo pela tela, para o cenário não depender dos ativos que outro cenário usa.
// Fica em subpasta: o gate só executa os .mjs soltos em tests/visual/.
export async function novoAtivo(page, nome) {
  await page.goto('/assets/create', { waitUntil: 'networkidle' });
  await page.fill('#name', nome);
  await page.selectOption('#category_id', { index: 1 });
  await page.getByRole('button', { name: 'Salvar' }).click();
  await page.waitForURL(u => u.pathname === '/assets');

  await page.getByPlaceholder('Buscar ativos...').fill(nome);
  const linha = page.locator('tr[wire\\:key^="asset-"]').filter({ hasText: nome });
  await linha.waitFor();
  const id = (await linha.getAttribute('wire:key')).replace('asset-', '');

  // O código interno é gerado ao salvar: só a ficha do ativo o mostra.
  await page.goto(`/assets/${id}/edit`, { waitUntil: 'networkidle' });
  const codigo = await page.inputValue('#qr_code');

  return { id, nome, codigo };
}
