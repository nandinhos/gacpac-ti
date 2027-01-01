// Em cerca de 1 a cada 70 etiquetas o desenho do QR imita um dos cantos e o localizador do
// html5-qrcode desiste. Girar a imagem alguns graus muda a escolha dele.
const GIROS = [4, -4, 8, -8, 13, -13, 20, -20];
const LADO_MAXIMO = 1600;

// A biblioteca cria endereços para o arquivo e não libera todos: com a câmera relendo sem parar,
// a memória do aparelho só cresceria. Eles são criados antes de scanFile devolver a promessa.
function lerArquivo(leitor, arquivo) {
    const criar = URL.createObjectURL;
    const criados = [];
    let leitura;

    URL.createObjectURL = (conteudo) => {
        const endereco = criar.call(URL, conteudo);
        criados.push(endereco);

        return endereco;
    };

    try {
        leitura = leitor.scanFile(arquivo, false);
    } finally {
        URL.createObjectURL = criar;
    }

    return leitura.finally(() => criados.forEach((endereco) => URL.revokeObjectURL(endereco)));
}

function tela(largura, altura) {
    return Object.assign(document.createElement('canvas'), { width: largura, height: altura });
}

// `imagem` é uma ImageBitmap ou o <video> da câmera; `elemento` é o id de um elemento só da leitura.
// Devolve o texto do primeiro giro lido, ou null.
export async function relerComGiros(imagem, elemento, continuar = () => true) {
    const { Html5Qrcode } = await window.loadQrScanner();
    const largura = imagem.videoWidth ?? imagem.width;
    const altura = imagem.videoHeight ?? imagem.height;
    if (! largura || ! altura) return null;

    // Cópia feita uma vez: todos os giros leem o mesmo quadro do vídeo
    const escala = Math.min(1, LADO_MAXIMO / Math.max(largura, altura));
    const base = tela(Math.round(largura * escala), Math.round(altura * escala));
    base.getContext('2d').drawImage(imagem, 0, 0, base.width, base.height);

    const leitor = new Html5Qrcode(elemento);

    try {
        for (const graus of GIROS) {
            if (! continuar()) return null;

            const angulo = graus * Math.PI / 180;
            const seno = Math.abs(Math.sin(angulo));
            const cosseno = Math.abs(Math.cos(angulo));
            const girada = tela(Math.ceil(base.width * cosseno + base.height * seno), Math.ceil(base.width * seno + base.height * cosseno));
            const desenho = girada.getContext('2d');
            desenho.fillStyle = '#fff';
            desenho.fillRect(0, 0, girada.width, girada.height);
            desenho.translate(girada.width / 2, girada.height / 2);
            desenho.rotate(angulo);
            desenho.drawImage(base, -base.width / 2, -base.height / 2);

            const conteudo = await new Promise((pronto) => girada.toBlob(pronto, 'image/png'));

            try {
                return await lerArquivo(leitor, new File([conteudo], 'giro.png', { type: 'image/png' }));
            } catch {
                // Não leu neste giro: tenta o próximo
            }
        }

        return null;
    } finally {
        leitor.clear();
    }
}
