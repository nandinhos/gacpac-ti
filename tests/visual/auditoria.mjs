import { novoAtivo } from './apoio/ativo.mjs';

export default {
  nome: 'cautela com histórico não é excluída e os movimentos ficam na auditoria',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    const emite = async nome => {
      const ativo = await novoAtivo(page, nome);
      await page.goto('/custody/create', { waitUntil: 'networkidle' });
      await page.selectOption('#user_id', { index: 1 });
      await page.getByPlaceholder('Buscar ativo por nome').fill(ativo.nome);
      await page.locator(`tr[wire\\:key="available-${ativo.id}"] input[type=checkbox]`).check();
      await page.getByText(/1 item\s+selecionado/).waitFor();
      await page.getByRole('button', { name: 'Criar Cautela' }).click();
      await page.waitForURL(/\/custody\/\d+$/);
      await page.waitForLoadState('networkidle');
      return ativo;
    };
    const engano = await emite(`Teclado por engano ${Date.now()}`);
    const devolvido = await emite(`Notebook devolvido ${Date.now()}`);

    await page.getByRole('button', { name: 'Dar Baixa na Cautela' }).click();
    await page.fill('#checkinJustification', 'Fim da missão de teste');
    await page.getByRole('button', { name: 'Confirmar Baixa' }).click();
    await page.getByText('Cautela baixada com sucesso!').waitFor();

    await page.goto('/custody', { waitUntil: 'networkidle' });
    const linha = ativo => page.locator('tr[wire\\:key^="custody-"]').filter({ hasText: ativo.nome });
    confere(await linha(devolvido).getByRole('button', { name: 'Excluir' }).count() === 0, 'a cautela baixada ainda oferece "Excluir"');
    await foto('lista');
    await linha(engano).getByRole('button', { name: 'Excluir' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Excluir' }).click();
    await linha(engano).waitFor({ state: 'detached' });

    await page.goto('/admin/audit-logs', { waitUntil: 'networkidle' });
    await page.getByText(/Mostrando\s+1\s+a\s+15\s+de\s+\d+\s+registros/).waitFor();
    await foto('lista-com-paginas');
    await page.locator('select[wire\\:model\\.live="event"]').selectOption('login');
    await page.locator('tr[wire\\:key^="audit-"]').filter({ hasNotText: 'Entrada' }).first().waitFor({ state: 'detached' });
    await foto('entradas');
    await page.reload({ waitUntil: 'networkidle' });
    await page.getByPlaceholder('Buscar Conteúdo...').fill(engano.nome);
    const registros = page.locator('tr[wire\\:key^="audit-"]').filter({ hasText: 'Cautela' });
    // A devolução é da outra cautela: some quando a busca termina.
    await page.locator('tr[wire\\:key^="audit-"]').filter({ hasText: 'Devolução' }).first().waitFor({ state: 'detached' });
    confere(await registros.count() === 2, 'a entrega e a retirada do item não estão na auditoria');
    for (const registro of await registros.all()) await registro.locator('summary').click();
    confere(await registros.first().getByText('(vazio)').isVisible(), 'a auditoria não mostra que a cautela ficou sem itens');
    await foto('auditoria');

    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForTimeout(300);
    confere(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'a auditoria passa da largura do celular');
    await foto('auditoria-celular');
  },
};
