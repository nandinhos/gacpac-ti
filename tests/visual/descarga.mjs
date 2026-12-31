import { imagem } from './apoio/imagem.mjs';
import { novoAtivo } from './apoio/ativo.mjs';
import { anexa } from './apoio/arquivo.mjs';

export default {
  nome: 'descarga: exige motivo, justificativa, documento e conferência das peças',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    const { id, nome } = await novoAtivo(page, `Computador a descarregar ${Date.now()}`);
    const linha = page.locator(`tr[wire\\:key="asset-${id}"]`);

    await page.goto(`/assets/${id}/maintenance/create`, { waitUntil: 'networkidle' });
    await page.fill('#description', 'Ampliação de memória');
    await page.fill('#performed_by', 'Seção Técnica');
    await page.check('#is_upgrade');
    await page.fill('#upgrade_MEMORIA', '32 GB DDR4');
    await page.setInputFiles('#fotos_photosAfter', [await imagem(page, 'depois.png', '#1f6b3a')]);
    await page.locator('[data-previa="photosAfter"] img').waitFor();
    await page.getByRole('button', { name: 'Registrar Manutenção' }).click();
    await page.waitForURL(u => u.pathname === `/assets/${id}/edit`);
    await page.waitForLoadState('networkidle');
    confere(await page.locator('#status option[value="BAIXADO"]').count() === 0, 'o formulário ainda oferece a baixa sem documento');

    await page.goto('/assets', { waitUntil: 'networkidle' });
    await page.getByPlaceholder('Buscar ativos...').fill(nome);
    await linha.waitFor();
    confere(await page.getByRole('button', { name: 'Excluir' }).count() === 0, 'a lista ainda oferece "Excluir"');
    await linha.getByRole('link', { name: 'Descarregar' }).click();
    await page.waitForURL(u => u.pathname === `/assets/${id}/discharge`);
    await page.waitForLoadState('networkidle');

    const registrar = page.getByRole('button', { name: 'Registrar descarga' });
    await registrar.click();
    for (const erro of ['Escolha o motivo da descarga.', 'Informe a justificativa.', 'Anexe o documento comprobatório']) {
      await page.getByText(erro).waitFor();
    }
    await foto('sem-a-prova');

    await page.selectOption('#reason', 'AVARIADO');
    await page.fill('#justification', 'Placa-mãe queimada, sem peça de reposição.');
    await anexa(page, '#document', await imagem(page, 'laudo.png', '#002776'));
    await page.getByText('Enviando o arquivo...').waitFor({ state: 'hidden' });
    await page.waitForLoadState('networkidle');
    await registrar.click();
    await page.getByText('confirme a conferência antes de descarregar').waitFor();
    await foto('pecas-sem-conferir');

    await page.getByLabel('Conferi as peças listadas').check();
    await registrar.click();
    await page.getByText('Descarga registrada. O ativo saiu da carga.').waitFor();
    await page.getByText('Avariado, sem conserto').waitFor();
    await page.waitForLoadState('networkidle');
    confere(await page.inputValue('#status') === 'BAIXADO', 'a descarga não mudou o status');
    confere(await page.getByRole('link', { name: 'Descarregar' }).count() === 0, 'o ativo descarregado ainda oferece a descarga');
    await foto('descarregado');

    const arquivo = await page.context().request.get(await page.getByRole('link', { name: 'laudo.png' }).getAttribute('href'));
    confere(arquivo.status() === 200 && arquivo.headers()['content-type'].startsWith('image/'), 'o documento não abre');

    await page.goto('/assets', { waitUntil: 'networkidle' });
    await page.getByPlaceholder('Buscar ativos...').fill(nome);
    await page.getByText('Nenhum ativo encontrado.').waitFor();
    await page.selectOption('#status', 'BAIXADO');
    await linha.waitFor();
    await foto('lista-de-baixados');
    await page.getByPlaceholder('Buscar ativos...').fill('');
    await page.selectOption('#status', 'TODOS');
    await page.locator('tr[wire\\:key^="asset-"]').filter({ hasText: 'Disponível' }).first().waitFor();
    confere(await linha.count() === 1, 'a lista de todos não traz o baixado');
    await foto('lista-de-todos');


    // Cadastro indevido: o BMP preso no cadastro errado passa para o certo.
    const bmp = `BMP-${Date.now()}`;
    const errado = await novoAtivo(page, `Cadastro duplicado ${bmp}`);
    const certo = await novoAtivo(page, `Cadastro certo ${bmp}`);
    const usarBmp = async ativo => {
      await page.goto(`/assets/${ativo}/edit`, { waitUntil: 'networkidle' });
      await page.fill('#patrimony_number', bmp);
      await page.getByRole('button', { name: 'Salvar', exact: true }).click();
    };
    await usarBmp(errado.id);
    await page.getByText('Ativo atualizado com sucesso.').waitFor();
    await usarBmp(certo.id);
    await page.getByText(`já está cadastrado em outro ativo: ${errado.nome}`).waitFor();
    await foto('bmp-preso-no-duplicado');

    await page.goto(`/assets/${errado.id}/discharge`, { waitUntil: 'networkidle' });
    await page.selectOption('#reason', 'CADASTRO_INDEVIDO');
    await page.fill('#justification', 'Mesmo equipamento cadastrado duas vezes.');
    await anexa(page, '#document', await imagem(page, 'conferencia.png', '#002776'));
    await page.getByText('Enviando o arquivo...').waitFor({ state: 'hidden' });
    await page.waitForLoadState('networkidle');
    await foto('cadastro-indevido');
    await registrar.click();
    await page.getByText(`Números liberados: BMP (patrimônio): ${bmp}`).waitFor();
    await page.waitForLoadState('networkidle');
    await foto('bmp-liberado');
    await usarBmp(certo.id);
    await page.getByText('Ativo atualizado com sucesso.').waitFor();
    confere(await page.inputValue('#patrimony_number') === bmp, 'o cadastro certo não ficou com o BMP');

    await page.goto('/assets', { waitUntil: 'networkidle' });
    await page.setViewportSize({ width: 390, height: 844 });
    await foto('lista-celular');
    await page.goto(`/assets/${id}/edit`, { waitUntil: 'networkidle' });
    await foto('descarregado-celular');
  },
};
