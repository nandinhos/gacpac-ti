// Ação em andamento: aparece na tela e não dispara duas vezes, com o servidor lento.
import { novoAtivo } from './apoio/ativo.mjs';
import { imagem } from './apoio/imagem.mjs';

const ESPERA = 1500;

export default {
  nome: 'carregamento: aviso de andamento e um só envio em wire:click, wire:submit, upload e formulário comum',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    // Segura as respostas e guarda o que foi pedido
    const segura = async endereco => {
      const pedidos = [];
      const rota = async route => {
        if (route.request().method() !== 'POST') return route.continue();
        pedidos.push(route.request().postData() ?? '');
        await new Promise(r => setTimeout(r, ESPERA));
        await route.continue().catch(() => {});
      };
      await page.route(endereco, rota);
      return {
        pedidos,
        chamadas: metodo => pedidos.filter(p => p.includes(`"method":"${metodo}"`)).length,
        solta: () => page.unroute(endereco, rota),
      };
    };
    const LIVEWIRE = /livewire[^/]*\/update/;
    const anel = botao => botao.evaluate(b => getComputedStyle(b, '::after').animationName);
    const insiste = async botao => {
      await botao.click({ force: true });
      await botao.click({ force: true });
      await botao.press('Enter');
      await page.waitForTimeout(300);
    };
    const sossega = () => page.waitForLoadState('networkidle');
    // Com o servidor lento, o botão clicado continua à vista, com o anel, até a resposta
    const emAndamento = async (botao, metodo, rotulo) => {
      const elemento = await botao.elementHandle();
      const lento = await segura(LIVEWIRE);
      await elemento.click();
      await page.waitForTimeout(500);
      const visto = await elemento.evaluate(b => ({
        visivel: b.checkVisibility({ opacityProperty: true, visibilityProperty: true }),
        anel: getComputedStyle(b, '::after').animationName,
      }));
      confere(visto.visivel && visto.anel === 'spin', rotulo + ': sem aviso de andamento à vista ' + JSON.stringify(visto));
      await foto(rotulo.replaceAll(' ', '-') + '-em-andamento');
      await elemento.evaluate(b => b.click());
      await elemento.waitForElementState('hidden');
      await sossega();
      confere(lento.chamadas(metodo) === 1, rotulo + ': pediu ' + lento.chamadas(metodo) + ' vezes');
      await lento.solta();
    };

    // 1. wire:click que grava
    await page.goto('/inventory/create', { waitUntil: 'networkidle' });
    await page.selectOption('#responsible_user_id', { index: 1 });
    await page.getByRole('button', { name: 'Criar Inventário' }).click();
    await page.waitForURL(/\/inventory\/\d+$/);
    await sossega();
    let lento = await segura(LIVEWIRE);
    const observacoes = page.getByRole('button', { name: 'Salvar Observações' });
    await observacoes.click();
    await page.waitForFunction(b => b.hasAttribute('data-loading'), await observacoes.elementHandle());
    confere(await anel(observacoes) === 'spin', 'wire:click: o botão não mostra que está em andamento');
    await foto('wire-click-em-andamento');
    await insiste(observacoes);
    confere(await observacoes.evaluate(b => document.activeElement === b), 'wire:click: o botão perdeu o foco durante o pedido');
    await page.waitForFunction(b => ! b.hasAttribute('data-loading'), await observacoes.elementHandle());
    await sossega();
    confere(lento.chamadas('saveNotes') === 1, 'wire:click: gravou ' + lento.chamadas('saveNotes') + ' vezes');
    await lento.solta();

    // 2. wire:submit
    await page.goto('/sectors/create', { waitUntil: 'networkidle' });
    const marca = String(Date.now()).slice(-8);
    await page.fill('#name', 'Setor ' + marca);
    lento = await segura(LIVEWIRE);
    const salvar = page.getByRole('button', { name: 'Salvar' });
    await salvar.click();
    await page.waitForFunction(b => b.hasAttribute('data-loading'), await salvar.elementHandle());
    confere(await anel(salvar) === 'spin', 'wire:submit: o botão não mostra que está em andamento');
    await foto('wire-submit-em-andamento');
    await salvar.click({ force: true });
    await page.locator('#name').press('Enter');
    await page.waitForURL(u => u.pathname !== '/sectors/create');
    await sossega();
    confere(lento.chamadas('save') === 1, 'wire:submit: gravou ' + lento.chamadas('save') + ' vezes');
    await lento.solta();

    // 3. Envio de arquivo: enquanto sobe, o botão de enviar não dispara
    const ativo = await novoAtivo(page, 'Item do termo ' + marca);
    await page.goto('/custody/create', { waitUntil: 'networkidle' });
    await page.selectOption('#user_id', { index: 1 });
    await page.getByPlaceholder('Buscar ativo por nome').fill(ativo.nome);
    await page.getByRole('checkbox', { name: 'Selecionar ' + ativo.nome }).check();
    await page.getByText('1 item selecionado(s)').waitFor();
    await page.getByRole('button', { name: 'Criar Cautela' }).click();
    await page.waitForURL(/\/custody\/\d+$/);
    await sossega();
    await page.getByRole('button', { name: 'Enviar Documento' }).click();
    await page.fill('#uploadJustification', 'Assinado em papel pelo militar');
    await sossega();
    const arquivo = await segura(/livewire[^/]*\/upload-file/);
    lento = await segura(LIVEWIRE);
    await page.setInputFiles('#signedDocument', [await imagem(page, 'assinado.png', '#1f3a6b')]);
    await page.getByText('Enviando o arquivo...').waitFor();
    await foto('arquivo-subindo');
    await page.getByRole('button', { name: 'Enviar', exact: true }).click();
    await page.getByText('Enviando o arquivo...').waitFor({ state: 'hidden' });
    await sossega();
    confere(lento.chamadas('uploadSignedDocument') === 0, 'o formulário foi enviado com o arquivo ainda subindo');
    await lento.solta();
    await arquivo.solta();
    await page.getByRole('button', { name: 'Enviar', exact: true }).click();
    await page.locator('#signedDocument').waitFor({ state: 'hidden' });
    await sossega();

    // 4. Formulário sem Livewire
    await page.goto('/profile', { waitUntil: 'networkidle' });
    lento = await segura(/\/profile$/);
    const perfil = page.locator('form', { has: page.locator('#email') }).getByRole('button', { name: 'Salvar' });
    // Dois cliques na mesma tarefa: com a navegação pendente o Playwright não lê mais a página
    const estado = await perfil.evaluate(b => {
      b.click();
      const lido = { anel: getComputedStyle(b, '::after').animationName, marcado: b.form.hasAttribute('data-loading') };
      b.click();
      return lido;
    });
    confere(estado.marcado && estado.anel === 'spin', 'formulário comum: não mostra que está em andamento ' + JSON.stringify(estado));
    await page.waitForTimeout(ESPERA + 500);
    await sossega();
    confere(lento.pedidos.length === 1, 'formulário comum: enviou ' + lento.pedidos.length + ' vezes');
    await lento.solta();

    // 5. Confirmação em modal: desativar usuário duas vezes desfaria a ação
    await page.goto('/admin/users', { waitUntil: 'networkidle' });
    // Precisa ser alguém sem cautela aberta, senão o servidor recusa
    const chave = 'usuario@gacpac.test';
    const abre = page.locator('main tbody tr', { hasText: chave }).getByRole('button', { name: 'Desativar', exact: true });
    const confirma = page.getByRole('dialog').getByRole('button', { name: 'Desativar', exact: true });
    await abre.click();
    await confirma.waitFor();
    await emAndamento(confirma, 'toggleStatus', 'desativar usuario');

    // Servidor rápido: a resposta chega antes de o modal sumir, e o segundo clique não pode valer
    const volta = page.locator('main tbody tr', { hasText: chave }).getByRole('button', { name: 'Ativar', exact: true });
    await volta.click();
    const reativa = page.getByRole('dialog').getByRole('button', { name: 'Ativar', exact: true });
    await reativa.waitFor();
    await emAndamento(reativa, 'toggleStatus', 'ativar usuario');

    // De novo desativado, para reativar com o servidor rápido
    await abre.click();
    await confirma.click();
    await confirma.waitFor({ state: 'hidden' });
    await sossega();
    await volta.click();
    await reativa.waitFor();
    await page.waitForTimeout(400);
    const caixa = await reativa.boundingBox();
    let envios = 0;
    const conta = pedido => { if (pedido.postData()?.includes('"method":"toggleStatus"')) envios++; };
    page.on('request', conta);
    const [x, y] = [caixa.x + caixa.width / 2, caixa.y + caixa.height / 2];
    await page.mouse.click(x, y);
    await page.waitForTimeout(100);
    await page.mouse.click(x, y);
    await reativa.waitFor({ state: 'hidden' });
    await sossega();
    page.off('request', conta);
    confere(envios === 1, 'modal rápido: alterou ' + envios + ' vezes');
    confere(await page.locator('main tbody tr', { hasText: chave }).getByRole('button', { name: 'Desativar', exact: true }).count() === 1, 'o usuário não voltou a ficar ativo');
    await foto('usuario-reativado');

    // 6. Legenda da foto: grava o texto digitado, uma vez
    await page.goto(`/assets/${ativo.id}/edit?tab=fotos`, { waitUntil: 'networkidle' });
    await page.setInputFiles('#uploadPhotos', [await imagem(page, 'legenda.png', '#1f6b3a')]);
    await page.getByRole('button', { name: 'Salvar Fotos' }).click();
    await page.getByText('Foto(s) enviada(s) com sucesso.').waitFor();
    await sossega();
    const campo = page.getByPlaceholder('Digite a legenda...');
    await page.getByTitle('Clique para editar a legenda').click();
    await campo.fill('Legenda ' + marca);
    await emAndamento(page.getByRole('button', { name: 'Salvar', exact: true }), 'updateCaption', 'salvar legenda');

    // Enter no campo passa pelo mesmo botão
    await page.getByTitle('Clique para editar a legenda').click();
    await campo.fill('Legenda por Enter ' + marca);
    lento = await segura(LIVEWIRE);
    await campo.press('Enter');
    await page.waitForTimeout(500);
    const botaoSalvar = page.getByRole('button', { name: 'Salvar', exact: true });
    confere(await botaoSalvar.isVisible() && await anel(botaoSalvar) === 'spin', 'legenda por Enter: sem aviso de andamento à vista');
    await campo.press('Enter');
    await campo.waitFor({ state: 'hidden' });
    await sossega();
    confere(lento.chamadas('updateCaption') === 1, 'legenda por Enter: gravou ' + lento.chamadas('updateCaption') + ' vezes');
    await lento.solta();
    await page.reload({ waitUntil: 'networkidle' });
    confere((await page.getByTitle('Clique para editar a legenda').innerText()).includes('Legenda por Enter ' + marca), 'legenda: o texto não foi gravado');

    // 7. Exclusão de foto pelo modal
    await page.getByRole('button', { name: 'Excluir', exact: true }).first().click();
    const apagaFoto = page.getByRole('dialog').getByRole('button', { name: 'Sim, excluir', exact: true });
    await apagaFoto.waitFor();
    await emAndamento(apagaFoto, 'deletePhoto', 'excluir foto');

    // 8. Exclusão de notificação pelo modal
    await page.goto('/inventory/create', { waitUntil: 'networkidle' });
    await page.selectOption('#responsible_user_id', { label: await page.locator('#responsible_user_id option', { hasText: 'Superadmin' }).first().innerText() });
    await page.getByRole('button', { name: 'Criar Inventário' }).click();
    await page.waitForURL(/\/inventory\/\d+$/);
    await page.goto('/notifications', { waitUntil: 'networkidle' });
    const linhas = page.locator('main tr[wire\\:key^="notification-"]');
    const excluida = await linhas.first().getAttribute('wire:key');
    await linhas.first().getByRole('button', { name: 'Excluir' }).click();
    const apaga = page.getByRole('dialog').getByRole('button', { name: 'Excluir', exact: true });
    await apaga.waitFor();
    await emAndamento(apaga, 'deleteNotification', 'excluir notificacao');
    await page.locator(`tr[wire\\:key="${excluida}"]`).waitFor({ state: 'detached' });
    await foto('notificacao-excluida');
  },
};
