// Escolhe o arquivo e espera o envio terminar: enquanto ele sobe, a tela ignora de propósito
// o clique em "Enviar", e o cenário ficaria esperando um pedido que nunca saiu.
export async function anexa(page, campo, arquivos) {
  await page.locator(campo).evaluate(() => {
    window.__envioTerminou = false;
    document.addEventListener('livewire-upload-finish', () => { window.__envioTerminou = true; }, { once: true });
  });
  await page.setInputFiles(campo, arquivos);
  await page.waitForFunction(() => window.__envioTerminou);
}
