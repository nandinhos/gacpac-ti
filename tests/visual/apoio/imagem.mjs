// PNG de uma cor com um número, desenhado no próprio navegador.
export async function imagem(page, nome, cor) {
  const dados = await page.evaluate(([texto, fundo]) => {
    const tela = Object.assign(document.createElement('canvas'), { width: 480, height: 360 });
    const c = tela.getContext('2d');
    c.fillStyle = fundo;
    c.fillRect(0, 0, 480, 360);
    c.fillStyle = 'white';
    c.font = '48px sans-serif';
    c.fillText(texto, 40, 190);
    return tela.toDataURL('image/png').split(',')[1];
  }, [nome, cor]);

  return { name: nome, mimeType: 'image/png', buffer: Buffer.from(dados, 'base64') };
}
