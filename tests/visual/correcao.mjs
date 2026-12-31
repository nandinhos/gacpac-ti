import { novoAtivo } from './apoio/ativo.mjs';
import { anexa } from './apoio/arquivo.mjs';
import { imagem } from './apoio/imagem.mjs';

export default {
  nome: 'correção de dado oficial exige documento e entra no histórico',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    const marca = Date.now();
    const ativo = await novoAtivo(page, `Computador a corrigir ${marca}`);
    const certo = `Computador corrigido ${marca}`;

    await page.goto(`/assets/${ativo.id}/edit`, { waitUntil: 'networkidle' });
    await page.getByRole('link', { name: 'Corrigir dado oficial' }).click();
    await page.waitForURL(u => u.pathname === `/assets/${ativo.id}/correction`);
    await page.waitForLoadState('networkidle');

    await page.fill('#name', certo);
    await page.fill('#patrimony_number', `${marca}`);
    await page.fill('#justification', 'Descrição digitada errada no cadastro.');
    await page.getByRole('button', { name: 'Registrar correção' }).click();
    await page.getByText('Anexe o documento comprobatório').waitFor()
      .catch(() => { throw new Error('tentar sem documento não mostrou o erro'); });
    await foto('sem-documento');

    await anexa(page, '#document', await imagem(page, 'nota.png', '#002776'));
    await page.getByText('Enviando o arquivo...').waitFor({ state: 'hidden' });
    await page.waitForLoadState('networkidle');
    await page.getByRole('button', { name: 'Registrar correção' }).click();
    await page.getByText('Correção registrada com sucesso.').waitFor();
    await page.getByText('reimprima a etiqueta').waitFor();
    await page.getByText('Histórico de correções').waitFor();
    await page.getByText(`${ativo.nome} → ${certo}`).waitFor();
    confere(await page.inputValue('#name') === certo, 'a ficha não mostra a descrição corrigida');
    await foto('historico');

    const link = page.getByRole('link', { name: 'nota.png' });
    const arquivo = await page.context().request.get(await link.getAttribute('href'));
    confere(arquivo.status() === 200 && arquivo.headers()['content-type'].startsWith('image/'), 'o documento não abre');

    await page.setViewportSize({ width: 390, height: 844 });
    await foto('historico-celular');
  },
};
