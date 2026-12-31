import { novoAtivo } from './apoio/ativo.mjs';

// Lê a imagem da tela com o mesmo leitor do inventário.
async function lido(page) {
  const imagem = page.locator('#qr-etiqueta');
  await imagem.waitFor();

  return imagem.evaluate(async img => {
    const { Html5Qrcode } = await window.loadQrScanner();
    const caixa = Object.assign(document.createElement('div'), { id: 'leitor-de-prova' });
    document.body.append(caixa);
    const arquivo = new File([await (await fetch(img.src)).blob()], 'qr.png', { type: 'image/png' });
    try {
      return await new Html5Qrcode('leitor-de-prova').scanFile(arquivo, false);
    } finally {
      caixa.remove();
    }
  });
}

export default {
  nome: 'etiqueta: o QR leva o BMP ou o código interno, na ficha e em folha A4',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const marca = `Etiqueta ${Date.now()}`;
    // Número fixo: o leitor recusa sempre os mesmos códigos (cerca de 1 em 70), e um sorteado falharia de vez em quando.
    const bmp = '1798693564384';
    const comBmp = await novoAtivo(page, `${marca} com carga`);
    const semBmp = await novoAtivo(page, `${marca} sem carga, com uma descrição muito longa para conferir que o texto não invade a etiqueta do lado`);
    confere(/^TI-\d{6}$/.test(semBmp.codigo), 'o código interno não saiu na sequência: ' + semBmp.codigo);

    const abrir = async ativo => page.goto(`/assets/${ativo.id}/edit`, { waitUntil: 'networkidle' });

    await abrir(comBmp);
    await page.fill('#patrimony_number', bmp);
    await page.getByRole('button', { name: 'Salvar', exact: true }).click();
    await page.getByText('Ativo atualizado com sucesso.').waitFor();
    await page.waitForLoadState('networkidle');
    const comTexto = await lido(page);
    confere(comTexto === bmp, `o QR do ativo com BMP diz "${comTexto}" em vez de "${bmp}"`);
    await foto('ficha-com-bmp');

    await abrir(semBmp);
    const semTexto = await lido(page);
    confere(semTexto === semBmp.codigo, `o QR do ativo sem BMP diz "${semTexto}" em vez de "${semBmp.codigo}"`);
    await page.setViewportSize({ width: 360, height: 800 });
    await foto('ficha-sem-bmp-celular');
    await page.setViewportSize({ width: 1366, height: 900 });

    const pdf = async endereco => {
      const resposta = await page.request.get(endereco);
      confere(resposta.status() === 200 && (await resposta.body()).subarray(0, 5).toString() === '%PDF-', 'a etiqueta não veio em PDF: ' + endereco);
    };
    await pdf(await page.getByRole('link', { name: 'Imprimir etiqueta' }).getAttribute('href'));

    await page.goto('/assets', { waitUntil: 'networkidle' });
    await page.getByPlaceholder('Buscar ativos...').fill(marca);
    // A linha do ativo já estava na lista sem o filtro: espera a lista ficar só com os dois.
    await page.waitForFunction(() => document.querySelectorAll('tr[wire\\:key^="asset-"]').length === 2);
    await page.getByRole('button', { name: 'Selecionar esta página' }).click();
    await page.getByText('2 selecionado(s) para etiqueta').waitFor();
    await foto('lista-selecionada');
    const endereco = await page.getByRole('link', { name: 'Imprimir etiquetas' }).getAttribute('href');
    const ids = new URL(endereco).searchParams.get('ids').split(',').sort();
    confere(ids.join() === [comBmp.id, semBmp.id].sort().join(), 'o PDF não leva os dois selecionados: ' + ids);
    await pdf(endereco);
    await page.setViewportSize({ width: 360, height: 800 });
    await foto('lista-selecionada-celular');
  },
};
