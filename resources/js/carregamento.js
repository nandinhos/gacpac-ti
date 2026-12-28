// Ação que grava ou envia arquivo não dispara de novo enquanto está em andamento.
// Vale para os componentes de botão (data-botao). O Livewire marca com data-loading o botão que
// fez o pedido (no wire:submit.prevent, o formulário); o formulário comum é marcado aqui.
// Não se usa disabled: o botão perderia o foco, que os modais precisam devolver a ele.
const subindo = new Set();

document.addEventListener('livewire-upload-start', (evento) => subindo.add(evento.target));
for (const fim of ['finish', 'error', 'cancel']) {
    document.addEventListener(`livewire-upload-${fim}`, (evento) => subindo.delete(evento.target));
}

// Na captura: chega antes do wire:click e do x-on:click. O Enter num campo também passa por aqui,
// porque o navegador clica no botão de envio do formulário.
document.addEventListener('click', (evento) => {
    const botao = evento.target.closest?.('[data-botao]');
    if (! botao) return;

    const envia = botao.type === 'submit';
    const escopo = botao.closest('form, [role="dialog"]');

    if (botao.hasAttribute('data-loading')
        || (envia && botao.form?.hasAttribute('data-loading'))
        || (envia && [...subindo].some((campo) => escopo?.contains(campo)))) {
        evento.preventDefault();
        evento.stopImmediatePropagation();
    }
}, true);

// Formulário sem Livewire (entrar, perfil, senha). O wire:submit já chega com o padrão cancelado.
document.addEventListener('submit', (evento) => {
    const formulario = evento.target;
    if (evento.defaultPrevented || formulario.method !== 'post') return;

    formulario.hasAttribute('data-loading') ? evento.preventDefault() : formulario.setAttribute('data-loading', 'true');
});

// Voltar pelo histórico traz a página como ficou: o formulário não pode continuar travado.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-loading]').forEach((formulario) => formulario.removeAttribute('data-loading'));
});
