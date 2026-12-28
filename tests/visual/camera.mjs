import { novoAtivo } from './apoio/ativo.mjs';

// Câmera de mentira: um canvas que mostra a etiqueta gerada pelo sistema.
// `modo` recebe o nome do erro que o navegador daria, ou 'sem-https'.
function cameraSimulada(etiqueta) {
  const camera = window.__camera = { modo: 'ok', mostra: true, trilhas: [] };
  const imagem = new Image();
  imagem.src = etiqueta;
  Object.defineProperty(window, 'isSecureContext', { configurable: true, get: () => camera.modo !== 'sem-https' });

  navigator.mediaDevices.enumerateDevices = async () => [{ kind: 'videoinput', deviceId: 'simulada', groupId: '', label: 'Câmera simulada' }];
  navigator.mediaDevices.getUserMedia = async () => {
    if (camera.modo !== 'ok') throw new DOMException('simulado', camera.modo);
    const tela = Object.assign(document.createElement('canvas'), { width: 640, height: 480 });
    const desenho = tela.getContext('2d');
    const desenha = () => {
      desenho.fillStyle = '#fff';
      desenho.fillRect(0, 0, 640, 480);
      if (camera.mostra && imagem.complete) desenho.drawImage(imagem, 170, 90, 300, 300);
    };
    desenha();
    setInterval(desenha, 100);
    const fluxo = tela.captureStream(10);
    camera.trilhas.push(...fluxo.getVideoTracks());

    return fluxo;
  };
}

export default {
  nome: 'câmera: ler a etiqueta no inventário, repetir, negar e desligar (360 x 740)',
  papel: 'admin',
  async executar({ page, foto, confere }) {
    const lido = await novoAtivo(page, 'Monitor lido pela câmera');
    const digitado = await novoAtivo(page, 'Monitor digitado no inventário');
    await page.goto(`/assets/${lido.id}/edit`, { waitUntil: 'networkidle' });
    const etiqueta = await page.locator('#qr-etiqueta').getAttribute('src');

    await page.addInitScript(cameraSimulada, etiqueta);
    await page.goto('/inventory/create', { waitUntil: 'networkidle' });
    await page.selectOption('#responsible_user_id', { index: 1 });
    await page.getByRole('button', { name: 'Criar Inventário' }).click();
    await page.waitForURL(/\/inventory\/\d+$/);
    await page.setViewportSize({ width: 360, height: 740 });
    await page.reload({ waitUntil: 'networkidle' });

    const campo = page.getByLabel('Código do ativo');
    const leitor = page.getByRole('dialog', { name: 'Escanear QR Code' });
    const permitir = leitor.getByRole('button', { name: 'Permitir câmera' });
    const aviso = page.locator('[data-leitura]:visible');
    const conferido = ativo => page.locator(`tr[wire\\:key="found-${ativo.id}"]`);
    const modo = nome => page.evaluate(n => { window.__camera.modo = n; }, nome);
    const desligada = () => page.waitForFunction(() => window.__camera.trilhas.length && window.__camera.trilhas.every(t => t.readyState === 'ended'), null, { timeout: 5000 })
      .catch(() => { throw new Error('a câmera continuou ligada'); });

    // Espera o aviso da cor e do texto pedidos, e confere que aparece inteiro sem rolar
    const avisa = async (cor, texto) => {
      await page.locator(`[data-leitura="${cor}"]:visible`).filter({ hasText: texto }).waitFor();
      confere(await aviso.count() === 1, 'há mais de um aviso de leitura na tela');
      const caixa = await aviso.boundingBox();
      confere(caixa.x >= 0 && caixa.y >= 0 && caixa.x + caixa.width <= 360 && caixa.y + caixa.height <= 740,
        `o aviso "${texto}" fica fora da tela: ${JSON.stringify(caixa)}`);
    };
    const anunciado = texto => page.waitForFunction(
      t => [...document.querySelectorAll('[data-anuncios]')].some(r => r.textContent.includes(t)), texto, { timeout: 5000 },
    ).catch(() => { throw new Error('o leitor de tela não recebeu o aviso: ' + texto); });

    // 1. Câmera negada, ausente e sem HTTPS: causa em português e digitação utilizável
    await page.getByRole('button', { name: 'Câmera' }).click();
    await permitir.waitFor();
    confere(await leitor.getByText('Ler de uma imagem').isVisible(), 'falta o botão "Ler de uma imagem"');
    for (const [nome, texto] of [['NotAllowedError', 'A câmera foi bloqueada'], ['NotFoundError', 'Nenhuma câmera encontrada'], ['sem-https', 'endereço seguro (HTTPS)']]) {
      await modo(nome);
      await permitir.click();
      await leitor.getByText(texto).waitFor();
      await foto('camera-' + nome);
    }
    await leitor.getByRole('button', { name: 'Fechar', exact: true }).click();
    await leitor.waitFor({ state: 'hidden' });
    confere(await campo.isEditable(), 'o campo de digitação ficou bloqueado');

    // 2. Leitura pela câmera simulada
    await modo('ok');
    await page.getByRole('button', { name: 'Câmera' }).click();
    await permitir.click();
    const sucesso = `Conferido: ${lido.nome} (${lido.codigo})`;
    await avisa('success', sucesso);
    await conferido(lido).waitFor({ state: 'attached' });
    await anunciado(sucesso);
    await foto('conferido-com-leitor-aberto');
    confere(await leitor.isVisible(), 'o leitor fechou depois da leitura');
    confere(await page.locator('#reader video').evaluate(v => ! v.paused), 'a câmera parou depois da leitura');

    // A etiqueta parada no quadro não vira segunda leitura
    await page.waitForTimeout(4000);
    await avisa('success', sucesso);

    // 3. A etiqueta sai do quadro e volta: avisa em outra cor e não registra de novo
    await page.evaluate(() => { window.__camera.mostra = false; });
    await page.waitForTimeout(3500);
    await page.evaluate(() => { window.__camera.mostra = true; });
    await avisa('warning', 'já foi registrado');
    confere(await conferido(lido).count() === 1, 'a mesma etiqueta registrou duas vezes');
    await foto('leitura-repetida');

    // 4. Leitura por foto, com o mesmo resultado
    const png = Buffer.from(etiqueta.split(',')[1], 'base64');
    await page.evaluate(() => { window.__camera.mostra = false; });
    await leitor.locator('input[type=file]').setInputFiles({ name: 'etiqueta.png', mimeType: 'image/png', buffer: png });
    await avisa('warning', 'já foi registrado');

    // 5. Fechar o leitor e sair da tela desligam a câmera
    await leitor.getByRole('button', { name: 'Fechar', exact: true }).click();
    await leitor.waitFor({ state: 'hidden' });
    await desligada();
    await avisa('warning', 'já foi registrado');

    await page.getByRole('button', { name: 'Câmera' }).click();
    await permitir.click();
    await page.locator('#reader video').waitFor();
    await page.evaluate(() => window.dispatchEvent(new Event('pagehide')));
    await desligada();
    await page.keyboard.press('Escape');
    await leitor.waitFor({ state: 'hidden' });

    // 6. Digitação: o mesmo aviso, trocado a cada leitura
    const digita = async codigo => {
      await campo.fill(codigo);
      await page.getByRole('button', { name: 'Encontrar' }).click();
    };
    await digita(digitado.codigo);
    await avisa('success', `Conferido: ${digitado.nome} (${digitado.codigo})`);
    await conferido(digitado).waitFor();
    await foto('conferido-digitando');
    await digita('NAO-EXISTE');
    await avisa('error', 'Ativo não encontrado: NAO-EXISTE.');
    await anunciado('Ativo não encontrado: NAO-EXISTE.');
    await foto('nao-encontrado');
  },
};
