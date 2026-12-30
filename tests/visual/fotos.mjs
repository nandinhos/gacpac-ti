import { novoAtivo } from './apoio/ativo.mjs';
import { imagem } from './apoio/imagem.mjs';

export default {
  nome: 'envio, troca da principal e exclusão de fotos',
  papel: 'operador',
  // A falha no envio é provocada de propósito, no fim do cenário
  erros_esperados: [/^recurso 500: .*upload-file/],
  async executar({ page, foto, confere }) {
    const ativo = await novoAtivo(page, 'Computador das fotos');
    await page.goto(`/assets/${ativo.id}/edit?tab=fotos`, { waitUntil: 'networkidle' });

    const cartoes = page.locator('[data-foto]');
    const principal = () => cartoes.filter({ has: page.getByText('Principal', { exact: true }).and(page.locator('span')) });

    await page.setInputFiles('#uploadPhotos', [await imagem(page, 'frente.png', '#002776'), await imagem(page, 'verso.png', '#7a1f1f')]);
    await page.getByText('2 fotos selecionadas').waitFor();
    await page.getByRole('button', { name: 'Salvar Fotos' }).click();
    await page.getByText('Foto(s) enviada(s) com sucesso.').waitFor();
    confere(await cartoes.count() === 2, `a galeria mostra ${await cartoes.count()} foto(s), esperado 2`);
    await foto('duas-enviadas');

    const outra = cartoes.filter({ has: page.getByRole('button', { name: 'Principal' }) });
    const nova = await outra.getAttribute('data-foto');
    await outra.getByRole('button', { name: 'Principal' }).click();
    await page.getByText('Foto principal definida com sucesso.').waitFor();
    confere(await principal().getAttribute('data-foto') === nova, 'a foto principal não trocou');
    await foto('principal-trocada');

    const antiga = page.locator(`[data-foto]:not([data-foto="${nova}"])`);
    await antiga.getByRole('button', { name: 'Excluir' }).click();
    await page.getByRole('button', { name: 'Sim, excluir' }).click();
    await page.getByText('Foto excluída com sucesso.').waitFor();

    await page.reload({ waitUntil: 'networkidle' });
    confere(await cartoes.count() === 1, `sobraram ${await cartoes.count()} foto(s), esperado 1`);
    const restante = cartoes.locator('img');
    await restante.scrollIntoViewIfNeeded();
    await restante.evaluate(img => img.decode().catch(() => {}));
    confere(await restante.evaluate(img => img.naturalWidth) === 480, 'a foto restante não abre como imagem na galeria');

    const arquivo = await page.context().request.get(await restante.getAttribute('src'));
    confere(arquivo.status() === 200 && arquivo.headers()['content-type'].startsWith('image/'), 'o arquivo da foto restante não é servido como imagem');
    await foto('restante');

    // Arrastar passa pela mesma validação do clique.
    const solta = async arquivos => {
      const transferencia = await page.evaluateHandle(lista => {
        const dt = new DataTransfer();
        for (const a of lista) dt.items.add(new File([Uint8Array.from(atob(a.base64), c => c.charCodeAt(0))], a.name, { type: a.mimeType }));
        return dt;
      }, arquivos.map(a => ({ name: a.name, mimeType: a.mimeType, base64: a.buffer.toString('base64') })));
      await page.locator('label[for="uploadPhotos"]').dispatchEvent('drop', { dataTransfer: transferencia });
    };
    await solta([{ name: 'nota.txt', mimeType: 'text/plain', buffer: Buffer.from('não é foto') }]);
    await page.getByText("O arquivo 'nota.txt' tem formato inválido.", { exact: false }).waitFor()
      .catch(() => { throw new Error('arrastar um .txt não mostrou o erro de formato'); });
    await solta([{ name: 'grande.png', mimeType: 'image/png', buffer: Buffer.alloc(11 * 1024 * 1024) }]);
    await page.getByText('O máximo permitido é 10 MB.', { exact: false }).waitFor()
      .catch(() => { throw new Error('arrastar um arquivo de 11 MB não mostrou o erro de tamanho'); });

    await solta([await imagem(page, 'lado.png', '#1f6b3a')]);
    await page.getByText('1 foto selecionada').waitFor().catch(() => { throw new Error('arrastar a foto não a selecionou'); });
    await page.getByRole('button', { name: 'Salvar Fotos' }).click();
    await page.getByText('Foto(s) enviada(s) com sucesso.').waitFor();
    confere(await cartoes.count() === 2, 'a foto arrastada não entrou na galeria');

    // O cartão sem a principal tem os dois botões: é onde o Excluir ficava cortado.
    for (const largura of [1366, 1024, 390]) {
      await page.setViewportSize({ width: largura, height: 844 });
      const cortados = await cartoes.evaluateAll(lista => lista.flatMap(cartao => [...cartao.querySelectorAll('button')]
        .filter(b => b.innerText.trim().toLowerCase() === 'excluir')
        .filter(b => b.getBoundingClientRect().right > cartao.getBoundingClientRect().right - 1 || b.scrollWidth > b.clientWidth)));
      confere(cortados.length === 0, `botão Excluir cortado com ${largura} px de largura`);
      await foto(`galeria-${largura}`);
    }

    // O erro fica ligado ao campo usado, galeria ou câmera, e sai quando entra uma foto válida.
    await page.setViewportSize({ width: 1366, height: 900 });
    const CAMPOS = ['uploadPhotos', 'uploadPhotos_camera'];
    // Para cada campo: se está marcado e o que o aria-describedby lê
    const estado = () => page.evaluate(ids => ids.map(id => {
      const campo = document.getElementById(id);
      return {
        invalido: campo.getAttribute('aria-invalid'),
        descricao: (campo.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean)
          .map(alvo => document.getElementById(alvo)?.innerText.trim() ?? '').join(' '),
      };
    }), CAMPOS);
    const marcado = async (usado, trecho, passo) => {
      await page.waitForFunction(([id, texto]) => {
        const campo = document.getElementById(id);
        return campo.getAttribute('aria-invalid') === 'true'
          && (campo.getAttribute('aria-describedby') ?? '').split(' ').some(alvo => document.getElementById(alvo)?.innerText.includes(texto));
      }, [usado, trecho], { timeout: 5000 })
        .catch(() => { throw new Error(passo + ': o erro não ficou ligado ao campo ' + usado); });
      const outro = (await estado())[1 - CAMPOS.indexOf(usado)];
      confere(outro.invalido === null, passo + ': o campo que não foi usado ficou marcado');
    };
    const recarrega = () => page.reload({ waitUntil: 'networkidle' });
    const limpo = async passo => {
      await page.getByText('1 foto selecionada').waitFor();
      await page.waitForFunction(ids => ids.every(id => ! document.getElementById(id).hasAttribute('aria-invalid')
        && ! document.getElementById(id).hasAttribute('aria-describedby')), CAMPOS, { timeout: 5000 })
        .catch(async () => { throw new Error(passo + ': a foto válida não limpou o erro do campo: ' + JSON.stringify(await estado())); });
    };
    const valida = await imagem(page, 'valida.png', '#444444');
    for (const campo of CAMPOS) {
      const casos = [
        ['formato inválido', { name: 'nota.txt', mimeType: 'text/plain', buffer: Buffer.from('não é foto') }, 'tem formato inválido'],
        ['arquivo de 11 MB', { name: 'grande.png', mimeType: 'image/png', buffer: Buffer.alloc(11 * 1024 * 1024) }, 'O máximo permitido é 10 MB'],
      ];
      for (const [caso, arquivo, trecho] of casos) {
        // Recarregar: o envio soma às fotos já escolhidas, e a contagem tem de partir do zero
        await recarrega();
        await page.setInputFiles('#' + campo, [arquivo]);
        await marcado(campo, trecho, `${caso} em ${campo}`);
        await page.setInputFiles('#' + campo, [valida]);
        await limpo(`${caso} em ${campo}`);
      }

      const envio = /upload-file/;
      await recarrega();
      await page.route(envio, rota => rota.fulfill({ status: 500, body: 'falha provocada' }));
      await page.setInputFiles('#' + campo, [valida]);
      await marcado(campo, 'Falha no upload', `falha no envio em ${campo}`);
      await foto('falha-no-envio-' + campo);
      await page.unroute(envio);
      await page.setInputFiles('#' + campo, [valida]);
      await limpo(`falha no envio em ${campo}`);
    }
  },
};
