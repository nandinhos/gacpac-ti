import { imagem } from './apoio/imagem.mjs';

export default {
  nome: 'upgrade: troca de memória e de disco, configuração atual e anulação',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const nome = `Computador com upgrade ${Date.now()}`;
    await page.goto('/assets/create', { waitUntil: 'networkidle' });
    await page.fill('#name', nome);
    await page.selectOption('#category_id', { index: 1 });
    await page.fill('#factory_MEMORIA', '8 GB DDR4');
    await page.fill('#factory_ARMAZENAMENTO', 'HD 1 TB');
    await page.getByRole('button', { name: 'Salvar' }).click();
    await page.waitForURL(u => u.pathname === '/assets');

    await page.getByPlaceholder('Buscar ativos...').fill(nome);
    const linha = page.locator('tr[wire\\:key^="asset-"]').filter({ hasText: nome });
    await linha.waitFor();
    const id = (await linha.getAttribute('wire:key')).replace('asset-', '');

    await page.goto(`/assets/${id}/maintenance/create`, { waitUntil: 'networkidle' });
    await page.fill('#description', 'Troca de memória e disco');
    await page.fill('#performed_by', 'Seção Técnica');
    await page.fill('#cost', '480.90');
    await page.check('#is_upgrade');
    await page.locator('#upgrade_MEMORIA').waitFor();
    confere((await page.locator('#antes_MEMORIA').innerText()).includes('8 GB DDR4'), 'o "antes" da memória não mostra o valor de fábrica');
    confere((await page.locator('#antes_ARMAZENAMENTO').innerText()).includes('HD 1 TB'), 'o "antes" do armazenamento não mostra o valor de fábrica');
    await page.fill('#upgrade_MEMORIA', '16 GB DDR4');
    await page.fill('#upgrade_ARMAZENAMENTO', 'SSD 480 GB');
    await page.setInputFiles('#fotos_photosAfter', [await imagem(page, 'depois.png', '#1f6b3a')]);
    await page.locator('[data-previa="photosAfter"] img').waitFor();
    await foto('formulario-do-upgrade');
    await page.getByRole('button', { name: 'Registrar Manutenção' }).click();
    await page.waitForURL(u => u.pathname === `/assets/${id}/edit`);
    await page.waitForLoadState('networkidle');

    const atual = componente => page.locator(`tr[data-componente="${componente}"] [data-coluna="atual"]`).innerText();
    const abreConfiguracao = async () => {
      await page.getByRole('button', { name: 'Configuração' }).click();
      await page.locator('tr[data-componente="MEMORIA"]').waitFor();
    };

    await abreConfiguracao();
    confere((await atual('MEMORIA')).includes('16 GB DDR4'), 'a memória atual não é a do upgrade');
    confere((await atual('ARMAZENAMENTO')).includes('SSD 480 GB'), 'o disco atual não é o do upgrade');
    await foto('configuracao-depois-do-upgrade');

    await page.getByRole('button', { name: 'Manutenções' }).click();
    const registro = page.locator('tr[wire\\:key^="record-"]').filter({ hasText: 'Troca de memória e disco' });
    await registro.waitFor();
    const texto = await registro.innerText();
    confere(texto.includes('8 GB DDR4 → 16 GB DDR4'), 'o histórico não mostra antes e depois da memória');
    confere(texto.includes('HD 1 TB → SSD 480 GB'), 'o histórico não mostra antes e depois do disco');
    confere(texto.includes('480,90') && texto.includes('Seção Técnica') && texto.includes('Válido'), 'faltam custo, responsável ou situação');
    confere(await registro.getByRole('button', { name: 'Excluir' }).count() === 0, 'o upgrade oferece exclusão');
    await foto('historico-do-upgrade');

    await registro.getByRole('button', { name: 'Anular' }).click();
    await page.fill('#upgrade_annulment_reason', 'Peças devolvidas ao estoque');
    await page.waitForTimeout(500); // fim da animação de abertura
    await foto('confirmacao-da-anulacao');
    await page.getByRole('button', { name: 'Anular upgrade' }).click();
    await page.getByText('Upgrade anulado. A configuração atual foi recalculada.').waitFor();
    await page.waitForLoadState('networkidle');
    await page.getByRole('button', { name: 'Anular upgrade' }).waitFor({ state: 'hidden' });
    confere((await registro.innerText()).includes('Anulado'), 'o upgrade não aparece como anulado');
    confere((await registro.innerText()).includes('fora do total'), 'o custo anulado não está marcado fora do total');
    await foto('upgrade-anulado');

    await abreConfiguracao();
    confere((await atual('MEMORIA')).includes('8 GB DDR4'), 'a memória não voltou à de fábrica');
    confere((await atual('ARMAZENAMENTO')).includes('HD 1 TB'), 'o disco não voltou ao de fábrica');
    await foto('configuracao-recalculada');
  },
};
