import { novoAtivo } from './apoio/ativo.mjs';
import { imagem } from './apoio/imagem.mjs';

export default {
  nome: 'upgrade de ativo em cautela: baixa na mesma tela e cautela nova preenchida',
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

    const confirma = page.getByRole('button', { name: 'Devolver os 2 itens e continuar' });
    await confirma.waitFor();
    const janela = page.locator('[aria-labelledby="custody-checkin-title"]');
    confere((await janela.innerText()).includes(outro.nome), 'a janela não avisa que o outro item também será devolvido');
    confere((await janela.innerText()).includes('Atenção: esta cautela tem mais 1 item'), 'falta o alerta de que há mais itens');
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
    await page.getByText(/2 itens\s+selecionado/).waitFor();
    await foto('cautela-nova-preenchida');
    await page.getByRole('button', { name: 'Criar Cautela' }).click();
    await page.waitForURL(u => u.pathname !== '/custody/create');

    await page.goto('/custody', { waitUntil: 'networkidle' });
    confere(await page.locator('tr[wire\\:key^="custody-"]').filter({ hasText: computador.nome }).count() === 2, 'faltou a cautela nova ao lado da baixada');
  },
};
