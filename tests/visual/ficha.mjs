import { imagem } from './apoio/imagem.mjs';
import { novoAtivo } from './apoio/ativo.mjs';

export default {
  nome: 'ficha: filtro de modificados, ficha em PDF e baixa que exige conferir as peças',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const marca = `Ficha ${Date.now()}`;
    const parado = await novoAtivo(page, `${marca} sem mudança`);
    const { id, nome } = await novoAtivo(page, `${marca} modificado`);

    await page.goto(`/assets/${id}/maintenance/create`, { waitUntil: 'networkidle' });
    await page.fill('#description', 'Ampliação de memória');
    await page.fill('#performed_by', 'Seção Técnica');
    await page.fill('#cost', '350.50');
    await page.check('#is_upgrade');
    await page.fill('#upgrade_MEMORIA', '32 GB DDR4');
    await page.setInputFiles('#fotos_photosAfter', [await imagem(page, 'depois.png', '#1f6b3a')]);
    await page.locator('[data-previa="photosAfter"] img').waitFor();
    await page.getByRole('button', { name: 'Registrar Manutenção' }).click();
    await page.waitForURL(u => u.pathname === `/assets/${id}/edit`);

    await page.goto('/assets', { waitUntil: 'networkidle' });
    await page.getByPlaceholder('Buscar ativos...').fill(marca);
    const linha = ativo => page.locator(`tr[wire\\:key="asset-${ativo}"]`);
    await linha(parado.id).waitFor();
    await page.selectOption('#modified', '1');
    await linha(parado.id).waitFor({ state: 'detached' });
    confere((await linha(id).innerText()).includes('Custo de upgrades: R$ 350,50'), 'a lista não mostra o custo dos upgrades');
    await foto('somente-modificados');

    const endereco = await linha(id).getByRole('link', { name: 'Ficha em PDF' }).getAttribute('href');
    const ficha = await page.request.get(endereco);
    confere(ficha.status() === 200 && (await ficha.body()).subarray(0, 5).toString() === '%PDF-', 'a ficha não veio em PDF');

    await page.goto(`/assets/${id}/edit`, { waitUntil: 'networkidle' });
    await page.selectOption('#status', 'BAIXADO');
    await page.getByRole('button', { name: 'Salvar' }).click();
    const janela = page.getByRole('dialog').filter({ hasText: 'Baixar ativo modificado' });
    await janela.waitFor();
    confere((await janela.innerText()).includes('Memória: 32 GB DDR4'), 'a confirmação não lista a peça instalada');
    await page.waitForTimeout(500); // fim da animação de abertura
    await janela.getByRole('button', { name: 'Confirmar baixa' }).click();
    await janela.getByText('confirme a conferência antes de dar baixa').waitFor();
    await foto('baixa-sem-confirmar-recusada');

    await page.reload({ waitUntil: 'networkidle' });
    confere(await page.inputValue('#status') !== 'BAIXADO', `${nome} foi baixado sem a conferência`);

    await page.selectOption('#status', 'BAIXADO');
    await page.getByRole('button', { name: 'Salvar' }).click();
    await janela.waitFor();
    await janela.getByLabel('Conferi as peças listadas').check();
    await janela.getByRole('button', { name: 'Confirmar baixa' }).click();
    await page.getByText('Ativo atualizado com sucesso.').waitFor();
    await page.waitForLoadState('networkidle');
    confere(await page.inputValue('#status') === 'BAIXADO', 'a baixa confirmada não foi gravada');
    await foto('baixa-confirmada');
  },
};
