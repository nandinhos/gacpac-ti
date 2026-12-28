// Só teclado: pular o menu, modal que prende e devolve o foco, e o que o leitor de tela recebe.
export default {
  nome: 'teclado: pular para o conteúdo, foco no modal, Esc e devolução do foco',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    // Descrição do elemento com foco, e se ele está dentro de um diálogo
    const foco = () => page.evaluate(() => {
      const e = document.activeElement;
      return {
        id: e.id,
        texto: (e.getAttribute('aria-label') ?? e.innerText ?? '').trim(),
        noDialogo: !! e.closest('[role="dialog"]'),
        contorno: getComputedStyle(e).outlineStyle,
        largura: e.getBoundingClientRect().width,
      };
    });
    const pulaParaOConteudo = async (tela) => {
      await page.keyboard.press('Tab');
      const atual = await foco();
      confere(atual.texto === 'Pular para o conteúdo', tela + ': o primeiro Tab foi para "' + atual.texto + '"');
      confere(atual.largura > 50, tela + ': o atalho com foco continua escondido');
    };
    const focoDentro = async (passo) => {
      await page.waitForFunction(() => document.activeElement.closest('[role="dialog"]'), null, { timeout: 5000 })
        .catch(() => { throw new Error(passo + ': o foco não entrou no modal'); });
    };
    const circula = async (passo) => {
      const vistos = new Set();
      for (const tecla of [...Array(5).fill('Tab'), ...Array(5).fill('Shift+Tab')]) {
        await page.keyboard.press(tecla);
        const atual = await foco();
        confere(atual.noDialogo, passo + ': ' + tecla + ' tirou o foco do modal, foi para "' + atual.texto + '"');
        vistos.add(atual.texto);
      }
      confere(vistos.size > 1, passo + ': o Tab não anda dentro do modal');
    };
    const devolvido = async (botao, passo) => {
      await page.waitForFunction(b => document.activeElement === b, await botao.elementHandle(), { timeout: 5000 })
        .catch(() => { throw new Error(passo + ': o foco não voltou ao botão que abriu o modal'); });
    };
    const anunciado = async (urgencia, trecho) => {
      await page.locator(`[data-anuncios="${urgencia}"]`).filter({ hasText: trecho }).waitFor({ state: 'attached', timeout: 5000 })
        .catch(() => { throw new Error('a região ' + urgencia + ' não anunciou "' + trecho + '"'); });
    };

    // 1. Pular para o conteúdo
    await page.goto('/sectors', { waitUntil: 'networkidle' });
    await pulaParaOConteudo('setores');
    await foto('pular');
    await page.keyboard.press('Enter');
    confere((await foco()).id === 'conteudo', 'Enter no atalho não levou o foco ao conteúdo');

    // 2. Modal de confirmação
    const excluir = page.getByRole('button', { name: 'Excluir', exact: true }).first();
    await excluir.focus();
    await page.keyboard.press('Enter');
    const confirma = page.getByRole('dialog', { name: 'Excluir Setor' });
    await confirma.waitFor();
    await focoDentro('excluir setor');
    const inicial = await foco();
    confere(inicial.texto === 'Cancelar', 'o foco inicial deveria ser Cancelar, é "' + inicial.texto + '"');
    confere(inicial.contorno !== 'none', 'o botão com foco não tem contorno visível');
    await foto('modal-com-foco');
    await circula('excluir setor');
    await page.keyboard.press('Escape');
    await confirma.waitFor({ state: 'hidden' });
    await devolvido(excluir, 'excluir setor');

    // 3. Erro ligado ao campo pelos componentes
    await page.goto('/sectors/create', { waitUntil: 'networkidle' });
    await pulaParaOConteudo('novo setor');
    await page.locator('#name').evaluate(e => e.removeAttribute('required'));
    await page.getByRole('button', { name: 'Salvar' }).click();
    await page.waitForFunction(() => document.querySelector('#name').getAttribute('aria-invalid') === 'true', null, { timeout: 5000 })
      .catch(() => { throw new Error('o campo com erro não ficou marcado com aria-invalid'); });
    const mensagem = await page.evaluate(() => document.getElementById(document.querySelector('#name').getAttribute('aria-describedby'))?.innerText.trim());
    confere(mensagem, 'o aria-describedby do campo não aponta para a mensagem');
    await anunciado('assertive', mensagem);
    await foto('erro-ligado');

    // O perfil guarda os erros da senha num saco próprio: o campo também tem de ficar marcado
    await page.goto('/profile', { waitUntil: 'networkidle' });
    await page.fill('#update_password_current_password', 'senha-errada');
    await page.fill('#update_password_password', 'nova-senha-123');
    await page.fill('#update_password_password_confirmation', 'outra-senha-123');
    await page.locator('#update_password_password_confirmation').press('Enter');
    for (const id of ['update_password_current_password', 'update_password_password']) {
      await page.waitForFunction(i => {
        const campo = document.getElementById(i);
        return campo.getAttribute('aria-invalid') === 'true'
          && document.getElementById(campo.getAttribute('aria-describedby'))?.innerText.trim();
      }, id, { timeout: 5000 })
        .catch(() => { throw new Error('perfil: o erro não ficou ligado ao campo ' + id); });
    }
    await foto('erro-ligado-no-perfil');

    // 4. Aviso de sucesso anunciado, e o leitor de QR no modal comum
    await page.goto('/inventory/create', { waitUntil: 'networkidle' });
    await page.selectOption('#responsible_user_id', { index: 1 });
    await page.getByRole('button', { name: 'Criar Inventário' }).click();
    await page.waitForURL(/\/inventory\/\d+$/);
    await page.waitForLoadState('networkidle');
    await anunciado('polite', 'Inventário criado com sucesso.');

    const camera = page.getByRole('button', { name: 'Câmera' });
    await camera.focus();
    await page.keyboard.press('Enter');
    const leitor = page.getByRole('dialog', { name: 'Escanear QR Code' });
    await leitor.waitFor();
    await focoDentro('leitor de QR');
    await page.locator('#reader *').first().waitFor({ state: 'attached' });
    await foto('leitor-de-qr');
    await circula('leitor de QR');
    await page.keyboard.press('Escape');
    await leitor.waitFor({ state: 'hidden' });
    await devolvido(camera, 'leitor de QR');
    confere(await page.locator('#reader *').count() === 0, 'o leitor continuou ligado depois do Esc');

    // Reabrir depois de fechar tem de montar o leitor de novo
    await page.keyboard.press('Enter');
    await page.locator('#reader *').first().waitFor({ state: 'attached' });
    await leitor.getByRole('button', { name: 'Cancelar' }).click();
    await leitor.waitFor({ state: 'hidden' });
  },
};
