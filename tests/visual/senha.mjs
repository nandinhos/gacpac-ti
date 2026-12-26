export default {
  nome: 'telas de senha: moldura, título, erro e celular',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    async function prova(caminho, titulo, erro, preenche, botao) {
      await page.goto(caminho, { waitUntil: 'networkidle' });
      const moldura = async quando => {
        confere(await page.getByRole('img', { name: 'SGTI-GAC' }).isVisible(), `${caminho} ${quando}: sem o logotipo`);
        confere(await page.getByRole('heading', { level: 1, name: titulo }).isVisible(), `${caminho} ${quando}: sem o título "${titulo}"`);
        const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        confere(sobra <= 0, `${caminho} ${quando}: rola ${sobra} px para o lado`);
      };
      await moldura('ao abrir');
      await preenche();
      await page.getByRole('button', { name: botao }).click();
      await page.getByText(erro).waitFor().catch(() => { throw new Error(`${caminho}: o envio inválido não mostrou "${erro}"`); });
      await moldura('com erro');
      await foto(titulo);
    }

    await page.setViewportSize({ width: 390, height: 844 });

    // Exige sessão, por isso vem antes de sair.
    await prova('/confirm-password', 'Confirmar Senha', 'A senha informada está incorreta.',
      () => page.fill('#password', 'senha-errada'), 'Confirmar');

    await page.context().clearCookies();

    await prova('/forgot-password', 'Recuperar Acesso', 'Não encontramos um usuário com esse endereço de e-mail.',
      () => page.fill('#email', 'ninguem@exemplo.invalid'), 'Enviar Link de Redefinição de Senha');

    await prova('/reset-password/exemplo', 'Redefinir Senha', 'A confirmação do campo senha não confere.',
      async () => {
        await page.fill('#email', 'ninguem@exemplo.invalid');
        await page.fill('#password', 'uma-senha-longa-1');
        await page.fill('#password_confirmation', 'outra-senha-longa-2');
      }, 'Redefinir Senha');
  },
};
