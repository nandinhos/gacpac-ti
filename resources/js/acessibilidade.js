// Liga cada erro (x-input-error) ao seu campo e anuncia erros e avisos (x-ui.alert).
// Observa o DOM porque o Livewire e o Alpine trocam o conteúdo sem recarregar a página,
// e a atualização do Livewire apaga os atributos que o servidor não mandou.
let sequencia = 0;

const CONTROLES = 'input:not([type="hidden"]), select, textarea';

// Procura do erro para fora: o campo mais próximo com o nome do erro
function campoDoErro(lista, nome) {
    for (let no = lista.parentElement; no; no = no.parentElement) {
        const achado = [...no.querySelectorAll(CONTROLES)].find((campo) => campo.id === nome
            || campo.name === nome
            || [...campo.attributes].some((a) => a.name.startsWith('wire:model') && a.value === nome));

        if (achado) return achado;
    }

    return null;
}

function ligaErros() {
    const erros = new Map();

    for (const lista of document.querySelectorAll('[data-erro]')) {
        for (const nome of lista.dataset.erro.split(' ').filter(Boolean)) {
            const campo = campoDoErro(lista, nome);
            if (! campo) continue;

            lista.id ||= `erro-${++sequencia}`;
            erros.set(campo, [...(erros.get(campo) ?? []), lista.id]);
        }
    }

    for (const campo of new Set([...erros.keys(), ...document.querySelectorAll('[data-com-erro]')])) {
        const outros = (campo.getAttribute('aria-describedby') ?? '').split(' ').filter((id) => id && ! id.startsWith('erro-'));
        const ids = [...outros, ...new Set(erros.get(campo) ?? [])].join(' ');

        ids ? campo.setAttribute('aria-describedby', ids) : campo.removeAttribute('aria-describedby');
        erros.has(campo) ? campo.setAttribute('aria-invalid', 'true') : campo.removeAttribute('aria-invalid');
        campo.toggleAttribute('data-com-erro', erros.has(campo));
    }
}

// A região já existe vazia no layout: só assim o leitor de tela anuncia o que entra depois
const anunciado = new WeakMap();

function anuncia() {
    const novos = { polite: [], assertive: [] };

    for (const aviso of document.querySelectorAll('[data-erro], [data-aviso]')) {
        const texto = aviso.getClientRects().length ? aviso.innerText.trim() : '';

        if (texto && anunciado.get(aviso) !== texto) {
            const urgente = aviso.hasAttribute('data-erro') || aviso.dataset.aviso === 'error';
            novos[urgente ? 'assertive' : 'polite'].push(texto);
        }

        anunciado.set(aviso, texto);
    }

    for (const [urgencia, textos] of Object.entries(novos)) {
        const regiao = document.querySelector(`[data-anuncios="${urgencia}"]`);
        if (! regiao || ! textos.length) continue;

        // Esvaziar antes faz a mesma mensagem ser anunciada de novo
        regiao.textContent = '';
        setTimeout(() => { regiao.textContent = textos.join(' '); }, 100);
    }
}

let agendado = false;

function atualiza() {
    if (agendado) return;
    agendado = true;

    requestAnimationFrame(() => {
        agendado = false;
        ligaErros();
        anuncia();
    });
}

// O x-show só desenha no quadro seguinte, e o x-trap prende o foco antes disso em parte das vezes:
// sem controle visível, o foco ficava fora. Tira o display:none num temporizador zero, que roda
// antes do temporizador do x-trap; as transições continuam por conta do x-show.
window.mostraAntesDoFoco = (el, aberto) => {
    if (aberto) setTimeout(() => el.style.removeProperty('display'));
};

document.addEventListener('DOMContentLoaded', () => {
    // No documentElement: o wire:navigate troca o body inteiro
    new MutationObserver(atualiza).observe(document.documentElement, {
        subtree: true,
        childList: true,
        characterData: true,
        attributes: true,
        attributeFilter: ['style', 'data-erro', 'aria-invalid', 'aria-describedby'],
    });
    atualiza();
});
