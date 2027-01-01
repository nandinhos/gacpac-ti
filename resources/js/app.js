// Alpine is automatically included by Livewire 4
// Do not import Alpine manually to avoid duplicate instances

// Leitor de QR empacotado: o trecho só é baixado quando a tela de inventário o pede
import './acessibilidade';
import './carregamento';
import { relerComGiros } from './releitura';

window.loadQrScanner = () => import('html5-qrcode');
window.relerComGiros = relerComGiros;
