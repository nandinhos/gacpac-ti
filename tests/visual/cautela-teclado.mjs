// Cria uma cautela só com o teclado: Tab, setas, espaço e Enter. Nenhum clique, do começo ao fim.
export default {
  nome: 'teclado: cria um ativo e uma cautela sem nenhum clique',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    // Só o ponteiro dispara pointerdown; o Enter e o espaço não. Prova que nada foi clicado.
    let cliques = 0;
    await page.exposeFunction('houveClique', () => cliques++);
    await page.addInitScript(() => addEventListener('pointerdown', () => window.houveClique(), true));

    const tabAte = async (alvo, nome) => {
      await alvo.waitFor();
      for (let i = 0; i < 80; i++) {
        if (await alvo.evaluate(e => e === document.activeElement)) return;
        await page.keyboard.press('Tab');
      }
      throw new Error('o Tab não chegou a ' + nome);
    };
    const escolhe = async (seletor, nome) => {
      await tabAte(page.locator(seletor), nome);
      await page.keyboard.press('ArrowDown');
      confere(await page.inputValue(seletor), 'a seta não escolheu ' + nome);
    };
    const nomeAtivo = 'Ativo só de teclado';

    await page.goto('/assets/create', { waitUntil: 'networkidle' });
    await tabAte(page.locator('#name'), 'descrição');
    await page.keyboard.type(nomeAtivo);
    await escolhe('#category_id', 'a categoria');
    await tabAte(page.getByRole('button', { name: 'Salvar' }), 'Salvar');
    await page.keyboard.press('Enter');
    await page.waitForURL(u => u.pathname === '/assets');

    await page.goto('/custody/create', { waitUntil: 'networkidle' });
    await escolhe('#user_id', 'o militar');
    await tabAte(page.getByPlaceholder('Buscar ativo por nome'), 'a busca');
    await page.keyboard.type(nomeAtivo);
    const caixa = page.getByRole('checkbox', { name: 'Selecionar ' + nomeAtivo });
    await page.waitForFunction(() => document.querySelectorAll('tr[wire\\:key^="available-"]').length === 1);
    await tabAte(caixa, 'a caixa do ativo');
    await page.keyboard.press('Space');
    await page.getByText(/1 item\s+selecionado/).waitFor();
    await foto('selecionado');
    await tabAte(page.getByRole('button', { name: 'Criar Cautela' }), 'Criar Cautela');
    await page.keyboard.press('Enter');
    await page.waitForURL(u => u.pathname !== '/custody/create');

    await page.goto('/custody', { waitUntil: 'networkidle' });
    const linha = page.locator('tr[wire\\:key^="custody-"]').filter({ hasText: nomeAtivo });
    await tabAte(linha.getByRole('link', { name: 'Detalhes' }), 'Detalhes da cautela nova');
    await page.keyboard.press('Enter');
    await page.waitForURL(/\/custody\/\d+$/);
    await page.waitForLoadState('networkidle');
    await foto('cautela-criada');
    confere(await page.getByText(nomeAtivo).first().isVisible(), 'a cautela não mostra o ativo escolhido');
    confere(await page.getByText('Aberta', { exact: true }).isVisible(), 'a cautela nova não aparece como aberta');
    confere(cliques === 0, 'o cenário clicou ' + cliques + ' vez(es)');
  },
};
