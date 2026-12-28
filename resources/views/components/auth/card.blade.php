@props(['titulo' => null])

{{-- Moldura das telas de acesso: login e senha --}}
<x-guest-layout>
    <div class="foco-claro min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-gradient-to-br from-[#001a4d] via-[#002776] to-black relative overflow-hidden">
        <!-- Decorative elements for glass effect -->
        <div class="absolute top-[-10%] left-[-10%] w-80 h-80 bg-fab-blue/20 rounded-full blur-3xl animate-pulse"></div>
        <div class="absolute bottom-[-10%] right-[-10%] w-96 h-96 bg-white/5 rounded-full blur-3xl"></div>

        <div class="w-full sm:max-w-md mt-6 px-10 py-12 bg-white/10 backdrop-blur-xl border border-white/20 shadow-[0_8px_32px_0_rgba(0,0,0,0.37)] overflow-hidden sm:rounded-2xl z-10">
            <div class="mb-10 text-center">
                <div class="flex justify-center mb-6">
                    <x-application-logo role="img" aria-label="SGTI-GAC" class="w-24 h-24 fill-current text-white drop-shadow-[0_0_10px_rgba(255,255,255,0.5)]" />
                </div>
                <p class="text-3xl font-extrabold text-white tracking-widest uppercase italic">
                    {{ __('SGTI-GAC') }}
                </p>
                <div class="h-1 w-20 bg-white/30 mx-auto mt-2 rounded-full"></div>
                <p class="text-sm text-blue-100/70 mt-4 font-medium uppercase tracking-tighter">
                    {{ __('Sistema de Gestão de TI - GAC-PAC') }}
                </p>
            </div>

            @if($titulo)
                <h1 class="mb-6 text-center text-lg font-bold uppercase tracking-widest text-white">{{ $titulo }}</h1>
            @else
                <h1 class="sr-only">Entrar no sistema</h1>
            @endif

            {{ $slot }}

            <div class="mt-12 pt-8 border-t border-white/10 text-center space-y-2">
                <p class="text-[9px] text-blue-200/80 uppercase tracking-[0.3em] font-medium leading-relaxed">
                    {{ __('Setor de Tecnologia da Informação') }}
                </p>
                <div class="flex items-center justify-center space-x-2">
                    <span class="h-[1px] w-4 bg-white/10"></span>
                    <p class="text-[8px] text-white/70 font-bold uppercase tracking-tighter">
                        © {{ date('Y') }} Força Aérea Brasileira
                    </p>
                    <span class="h-[1px] w-4 bg-white/10"></span>
                </div>
            </div>
        </div>
    </div>
</x-guest-layout>
