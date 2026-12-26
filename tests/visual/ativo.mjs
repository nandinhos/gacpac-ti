import { novoAtivo } from './apoio/ativo.mjs';

export default {
  nome: 'cadastro de ativo e edição da localização',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const ativo = await novoAtivo(page, 'Computador do cadastro');
    const local = 'Sala 204, bancada 2';

    await page.goto(`/assets/${ativo.id}/edit`, { waitUntil: 'networkidle' });
    await page.fill('#location', local);
    await page.getByRole('button', { name: 'Salvar', exact: true }).click();
    await page.getByText('Ativo atualizado com sucesso.').waitFor();

    await page.reload({ waitUntil: 'networkidle' });
    await foto('localizacao-salva');
    const valor = await page.inputValue('#location');
    confere(valor === local, `a localização voltou como "${valor}" depois de recarregar`);
  },
};
