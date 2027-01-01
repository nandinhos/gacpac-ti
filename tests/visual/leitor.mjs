import recusados from './apoio/qr-recusados.mjs';

// Câmera de mentira: um canvas com a etiqueta parada, trocada por `window.__camera.etiqueta`.
function cameraSimulada() {
    const camera = window.__camera = { etiqueta: null, trilhas: [] };
    const imagem = new Image();
    Object.defineProperty(window, 'isSecureContext', { configurable: true, get: () => true });

    navigator.mediaDevices.enumerateDevices = async () => [{ kind: 'videoinput', deviceId: 'simulada', groupId: '', label: 'Câmera simulada' }];
    navigator.mediaDevices.getUserMedia = async () => {
        const tela = Object.assign(document.createElement('canvas'), { width: 640, height: 480 });
        const desenho = tela.getContext('2d');
        const desenha = () => {
            if (camera.etiqueta && imagem.src !== camera.etiqueta) imagem.src = camera.etiqueta;
            desenho.fillStyle = '#fff';
            desenho.fillRect(0, 0, 640, 480);
            if (camera.etiqueta && imagem.complete) desenho.drawImage(imagem, 170, 90, 300, 300);
        };
        desenha();
        setInterval(desenha, 100);
        const fluxo = tela.captureStream(10);
        camera.trilhas.push(...fluxo.getVideoTracks());

        return fluxo;
    };
}

export default {
    nome: 'leitor: os 13 códigos recusados são lidos por imagem e pela câmera',
    papel: 'admin',
    async executar({ page, foto, confere }) {
        const registros = [];
        page.on('request', pedido => { if (pedido.method() === 'POST' && pedido.postData()?.includes('findAsset')) registros.push(pedido.postData()); });

        await page.addInitScript(cameraSimulada);
        await page.goto('/inventory/create', { waitUntil: 'networkidle' });
        await page.selectOption('#responsible_user_id', { index: 1 });
        await page.getByRole('button', { name: 'Criar Inventário' }).click();
        await page.waitForURL(/\/inventory\/\d+$/);
        await page.waitForLoadState('networkidle');

        const leitor = page.getByRole('dialog', { name: 'Escanear QR Code' });
        const abre = () => page.getByRole('button', { name: 'Câmera' }).click();
        // O aviso mostra o código exato que foi lido, e os ativos não precisam existir
        const avisa = async (codigo, via) => page.locator('[data-leitura="error"]:visible')
            .getByText(`Ativo não encontrado: ${codigo}.`, { exact: true }).waitFor()
            .catch(() => { throw new Error(`o código ${codigo} não foi lido ${via}`); });
        const envia = (nome, mimeType, dados) => leitor.locator('input[type=file]').setInputFiles({ name: nome, mimeType, buffer: Buffer.from(dados.split(',')[1], 'base64') });

        // 1. Por imagem
        await abre();
        for (const [codigo, imagem] of Object.entries(recusados)) {
            await envia(`${codigo}.png`, 'image/png', imagem);
            await avisa(codigo, 'pela imagem');
        }
        await foto('lidos-por-imagem');

        // 2. Foto grande sem QR: avisa e não registra nada
        const foto12mp = await page.evaluate(() => {
            const tela = Object.assign(document.createElement('canvas'), { width: 4000, height: 3000 });
            const c = tela.getContext('2d');
            c.fillStyle = '#ddd';
            c.fillRect(0, 0, 4000, 3000);
            for (let i = 0; i < 400; i++) {
                c.fillStyle = `hsl(${(i * 47) % 360} 40% 40%)`;
                c.fillRect((i * 397) % 3900, (i * 211) % 2900, 30 + i % 90, 20 + i % 60);
            }

            return tela.toDataURL('image/jpeg', 0.9);
        });
        const antes = registros.length;
        await envia('sem-qr.jpg', 'image/jpeg', foto12mp);
        await leitor.getByText('Não foi encontrado um código nesta imagem').waitFor();
        confere(registros.length === antes, 'a foto sem QR registrou uma leitura');
        await foto('foto-sem-qr');

        // 3. Pela câmera, com a etiqueta parada. As releituras são contadas por fora.
        await page.evaluate(() => {
            const original = window.relerComGiros;
            const releituras = window.__releituras = { iniciadas: 0, lidas: [], fechaNaProxima: false };
            window.relerComGiros = (...argumentos) => {
                releituras.iniciadas++;
                const leitura = original(...argumentos);
                // Fecha com a releitura em andamento
                if (releituras.fechaNaProxima) {
                    releituras.fechaNaProxima = false;
                    window.dispatchEvent(new Event('pagehide'));
                }

                return leitura.then((codigo) => {
                    if (codigo) releituras.lidas.push(codigo);

                    return codigo;
                });
            };
        });
        const mostra = codigo => page.evaluate(etiqueta => { window.__camera.etiqueta = etiqueta; }, codigo && recusados[codigo]);
        const iniciadas = () => page.evaluate(() => window.__releituras.iniciadas);
        const pedidos = codigo => registros.filter(corpo => corpo.includes(`"${codigo}"`)).length;
        const permite = () => leitor.getByRole('button', { name: 'Permitir câmera' }).click();
        const desligada = () => page.waitForFunction(() => window.__camera.trilhas.every(t => t.readyState === 'ended'), null, { timeout: 5000 });
        const parouDeReler = async () => {
            await page.waitForTimeout(500);
            const antesDaEspera = await iniciadas();
            await page.waitForTimeout(2000);
            confere(await iniciadas() === antesDaEspera, 'as releituras continuaram com o leitor fechado');
        };

        await permite();
        await leitor.locator('#reader video').waitFor();
        for (const codigo of Object.keys(recusados)) {
            await mostra(codigo);
            await avisa(codigo, 'pela câmera');
        }
        await foto('lidos-pela-camera');

        // Quatro segundos parada: a releitura continua vendo a etiqueta e não registra de novo
        // Este a leitura normal não acha na câmera: quem o vê é só a releitura
        const parada = '118977';
        await mostra(parada);
        await avisa(parada, 'pela câmera');
        const pedidosAntes = pedidos(parada);
        const vistas = () => page.evaluate(c => window.__releituras.lidas.filter(l => l === c).length, parada);
        const vistasAntes = await vistas();
        await page.waitForTimeout(4000);
        confere(await vistas() > vistasAntes + 1, 'a releitura parou de ver a etiqueta parada');
        confere(pedidos(parada) === pedidosAntes, 'a etiqueta parada foi registrada de novo');

        // Fechar o leitor encerra as releituras
        await mostra(null);
        const emVazio = await iniciadas();
        await page.waitForFunction(n => window.__releituras.iniciadas > n, emVazio);
        await leitor.getByRole('button', { name: 'Fechar', exact: true }).click();
        await leitor.waitFor({ state: 'hidden' });
        await desligada();
        await parouDeReler();

        // Releitura que termina depois de fechado não registra nada
        const pedidosAoFechar = pedidos(parada);
        await mostra(parada);
        await page.evaluate(() => { window.__releituras.fechaNaProxima = true; });
        await abre();
        await permite();
        await page.waitForFunction(() => ! window.__releituras.fechaNaProxima);
        await desligada();
        await parouDeReler();
        confere(pedidos(parada) === pedidosAoFechar, 'houve leitura registrada depois de fechar o leitor');
    },
};
