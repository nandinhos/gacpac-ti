import { novoAtivo } from './apoio/ativo.mjs';
import { anexa } from './apoio/arquivo.mjs';
import { imagem } from './apoio/imagem.mjs';

export default {
  nome: 'devolução selada: comprovante, papel assinado e termo desatualizado',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const fica = await novoAtivo(page, `Monitor que fica ${Date.now()}`);
    const volta = await novoAtivo(page, `Notebook que volta ${Date.now()}`);

    await page.goto('/custody/create', { waitUntil: 'networkidle' });
    await page.selectOption('#user_id', { index: 1 });
    for (const ativo of [fica, volta]) {
      await page.getByPlaceholder('Buscar ativo por nome').fill(ativo.nome);
      await page.locator(`tr[wire\\:key="available-${ativo.id}"] input[type=checkbox]`).check();
    }
    await page.getByText(/2 itens\s+selecionado/).waitFor();
    await page.getByRole('button', { name: 'Criar Cautela' }).click();
    await page.waitForURL(/\/custody\/\d+$/);
    await page.getByText('Imprima o termo, colha a assinatura').waitFor();
    const cautela = page.url();
    await foto('cautela-emitida');

    const envia = async (nome, botao) => {
      await page.getByRole('button', { name: botao }).click();
      await anexa(page, '#signedDocument', [await imagem(page, nome, '#1f3a6b')]);
      await page.fill('#uploadJustification', 'Assinado em papel: ' + nome);
      await page.waitForLoadState('networkidle');
      await page.getByRole('button', { name: 'Enviar', exact: true }).click();
      await page.getByText(/enviado com sucesso!/).waitFor();
      await page.locator('#signedDocument').waitFor({ state: 'hidden' });
    };
    await envia('termo.png', 'Enviar Documento');
    confere(await page.getByText('O termo assinado está desatualizado.').count() === 0, 'termo recém-enviado apareceu como desatualizado');

    await page.goto(cautela + '/edit', { waitUntil: 'networkidle' });
    await page.locator('tr').filter({ hasText: volta.nome }).getByRole('button', { name: 'Devolver' }).click();
    await page.fill('#return_reason', 'Fim da missão');
    await page.getByRole('button', { name: 'Confirmar devolução' }).click();
    await page.getByText('Item devolvido. Os outros continuam com o militar.').waitFor();
    const comprovante = await page.getByRole('link', { name: 'Imprimir comprovante' }).getAttribute('href');

    await page.goto(cautela, { waitUntil: 'networkidle' });
    confere(await page.getByText('Autêntico', { exact: true }).isVisible(), 'a devolução não aparece como autêntica');
    confere(await page.getByText('O termo assinado está desatualizado.').isVisible(), 'a troca de itens não avisou que o termo ficou velho');
    await foto('devolucao-selada-e-termo-desatualizado');

    await envia('comprovante.png', 'Enviar assinado');
    await envia('termo-novo.png', 'Enviar termo novo');
    confere(await page.getByText('O termo assinado está desatualizado.').count() === 0, 'o termo novo não resolveu o aviso');
    confere(await page.getByRole('heading', { name: 'Termos anteriores' }).isVisible(), 'o termo trocado sumiu do histórico');
    await foto('papel-enviado');
    const selo = (await page.locator('p.font-mono').filter({ hasText: /^[0-9a-f]{8} / }).first().innerText()).trim();

    const tamanho = page.viewportSize();
    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForTimeout(300);
    confere(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'a cautela passa da largura do celular');
    await foto('papel-enviado-celular');
    await page.setViewportSize(tamanho);

    await page.goto(comprovante, { waitUntil: 'networkidle' });
    const papel = await page.locator('.print-container').innerText();
    confere(papel.includes(selo), 'o selo do papel não é o da tela');
    confere(papel.includes(volta.nome) && !papel.includes(fica.nome), 'o comprovante não traz só o item devolvido');
    await foto('comprovante');
  },
};
