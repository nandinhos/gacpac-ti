import { novoAtivo } from './apoio/ativo.mjs';
import { imagem } from './apoio/imagem.mjs';

export default {
  nome: 'upgrade de ativo em cautela: devolve só ele na mesma tela e cautela nova preenchida',
  papel: 'operador',
  async executar({ page, foto, confere }) {
    const computador = await novoAtivo(page, `Notebook cautelado ${Date.now()}`);
    const outro = await novoAtivo(page, `Item da mesma cautela ${Date.now()}`);

    await page.goto('/custody/create', { waitUntil: 'networkidle' });
    await page.selectOption('#user_id', { index: 1 });
    const militar = await page.inputValue('#user_id');
    for (const ativo of [computador, outro]) {
      await page.getByPlaceholder('Buscar ativo por nome').fill(ativo.nome);
      await page.locator(`tr[wire\\:key="available-${ativo.id}"] input[type=checkbox]`).check();
    }
    await page.getByText(/2 itens\s+selecionado/).waitFor();
    await page.getByRole('button', { name: 'Criar Cautela' }).click();
    await page.waitForURL(u => u.pathname !== '/custody/create');

    // Preenche tudo e só então descobre a cautela: nada pode se perder.
    await page.goto(`/assets/${computador.id}/maintenance/create`, { waitUntil: 'networkidle' });
    await page.getByText('Este ativo está em uma cautela aberta.').waitFor();
    await foto('aviso-ao-abrir');
    await page.fill('#description', 'Troca de memória');
    await page.fill('#performed_by', 'Seção Técnica');
    await page.check('#is_upgrade');
    await page.locator('#upgrade_MEMORIA').waitFor();
    await page.fill('#upgrade_MEMORIA', '32 GB');
    await page.setInputFiles('#fotos_photosAfter', [await imagem(page, 'depois.png', '#1f6b3a')]);
    await page.locator('[data-previa="photosAfter"] img').waitFor();
    await page.getByRole('button', { name: 'Registrar Manutenção' }).click();

    const confirma = page.getByRole('button', { name: 'Devolver este item e continuar' });
    await confirma.waitFor();
    const janela = page.locator('[aria-labelledby="custody-checkin-title"]');
    confere((await janela.innerText()).includes(outro.nome), 'a janela não mostra o outro item da cautela');
    confere((await janela.innerText()).includes('Atenção: esta cautela tem mais 1 item'), 'falta o alerta de que há mais itens');
    const junto = janela.getByLabel(new RegExp(outro.nome));
    confere(!(await junto.isChecked()), 'o outro item veio marcado para devolver');
    await junto.check();
    await janela.getByRole('button', { name: 'Devolver os 2 itens e continuar' }).waitFor();
    await junto.uncheck();
    await confirma.waitFor();
    confere(await janela.getByRole('button', { name: 'Manter a cautela' }).isVisible(), 'falta a opção de manter a cautela');
    confere(await page.inputValue('#checkinReason') === 'Devolução para upgrade', 'o motivo não veio sugerido');
    await page.waitForTimeout(500); // fim da animação de abertura
    await foto('janela-da-baixa');
    const tamanho = page.viewportSize();
    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForTimeout(300);
    await foto('janela-da-baixa-celular');
    await page.setViewportSize(tamanho);

    await confirma.click();
    await page.getByText('Seus dados continuam aqui').waitFor();
    await janela.waitFor({ state: 'hidden' });
    confere(await page.inputValue('#description') === 'Troca de memória', 'a descrição se perdeu na baixa');
    confere(await page.inputValue('#upgrade_MEMORIA') === '32 GB', 'o valor novo se perdeu na baixa');
    confere(await page.locator('[data-previa="photosAfter"] img').isVisible(), 'a foto se perdeu na baixa');
    confere(await page.getByText('Este ativo está em uma cautela aberta.').count() === 0, 'o aviso de cautela continua depois da baixa');
    await foto('de-volta-ao-formulario');

    await page.getByRole('button', { name: 'Registrar Manutenção' }).click();
    await page.waitForURL(u => u.pathname === `/assets/${computador.id}/edit`);
    await page.waitForLoadState('networkidle');
    await page.getByRole('button', { name: 'Concluir manutenção' }).click();
    await page.getByRole('button', { name: 'Sim, concluir' }).click();
    const nova = page.getByRole('link', { name: 'Emitir cautela nova' });
    await nova.waitFor();
    await page.getByRole('button', { name: 'Sim, concluir' }).waitFor({ state: 'hidden' });
    await foto('oferta-da-cautela-nova');

    await nova.click();
    await page.waitForURL(u => u.pathname === '/custody/create');
    await page.waitForLoadState('networkidle');
    confere(await page.inputValue('#user_id') === militar, 'a cautela nova não trouxe o militar');
    await page.getByText(/1 item\s+selecionado/).waitFor();
    await foto('cautela-nova-preenchida');
    await page.getByRole('button', { name: 'Criar Cautela' }).click();
    await page.waitForURL(u => u.pathname !== '/custody/create');

    await page.goto('/custody', { waitUntil: 'networkidle' });
    const linhas = page.locator('tr[wire\\:key^="custody-"]');
    confere(await linhas.filter({ hasText: computador.nome }).count() === 1, 'o item devolvido deveria constar só na cautela nova');
    const anterior = linhas.filter({ hasText: outro.nome });
    confere((await anterior.innerText()).includes('1 já devolvido'), 'a lista não mostra que um item foi devolvido');
    await foto('lista-de-cautelas');

    // Retificação pela própria cautela: inclui um item que faltou e devolve o que restava.
    await anterior.getByRole('link', { name: 'Detalhes' }).click();
    await page.getByText('Devolução para upgrade').first().waitFor();
    await foto('cautela-com-item-devolvido');
    const detalhes = page.url();
    await page.goto(detalhes + '/print', { waitUntil: 'networkidle' });
    await foto('termo-da-cautela-aberta');
    await page.goto(detalhes, { waitUntil: 'networkidle' });
    await page.getByRole('link', { name: 'Devolver ou incluir item' }).click();
    await page.waitForURL(u => u.pathname.endsWith('/edit'));
    await page.waitForLoadState('networkidle');
    await page.locator('tr').filter({ hasText: outro.nome }).getByRole('button', { name: 'Devolver' }).click();
    const devolve = page.locator('[aria-labelledby="return-item-title"]');
    await devolve.getByText('Este é o último item com o militar').waitFor();
    await devolve.getByRole('button', { name: 'Confirmar devolução' }).click();
    await devolve.getByText('Informe a justificativa.').waitFor();
    await page.waitForTimeout(500);
    await foto('devolver-exige-justificativa');
    await page.fill('#return_reason', 'Fim de uso');
    await devolve.getByRole('button', { name: 'Confirmar devolução' }).click();
    await page.getByText('Último item devolvido: a cautela foi baixada.').waitFor();
    await foto('cautela-baixada-pelo-ultimo-item');
    await page.goto(page.url() + '/print', { waitUntil: 'networkidle' });
    await foto('termo-com-devolucoes');
  },
};
