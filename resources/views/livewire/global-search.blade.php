{{-- Busca do cabeçalho: digitar, descer com a seta, Enter abre, Esc fecha --}}
<div class="relative w-full md:max-w-md" role="search"
     x-data="{
         aberta: false,
         itens() { return [...this.$root.querySelectorAll('[data-resultado]')] },
         anda(passo) {
             const itens = this.itens();
             const proximo = itens.indexOf(document.activeElement) + passo;

             proximo < 0 ? this.$refs.campo.focus() : itens[Math.min(proximo, itens.length - 1)]?.focus();
         },
         async abrePrimeiro() {
             {{-- Enter antes de a espera da digitação vencer: busca o que está no campo e só então abre --}}
             await this.$wire.$set('term', this.$refs.campo.value);
             setTimeout(() => this.itens()[0]?.click());
         },
     }"
     x-on:click.outside="aberta = false"
     x-on:focusout="if ($event.relatedTarget && ! $root.contains($event.relatedTarget)) aberta = false"
     x-on:keydown.escape.stop="$refs.campo.focus(); aberta = false"
     x-on:keydown.arrow-down.prevent="aberta = true; anda(1)"
     x-on:keydown.arrow-up.prevent="anda(-1)">
    <label for="busca-geral" class="sr-only">Buscar ativo, cautela ou militar</label>
    <x-text-input id="busca-geral" type="search" x-ref="campo" wire:model.live.debounce.300ms="term"
                  class="block w-full text-sm max-md:min-h-11" placeholder="Busca geral" autocomplete="off" maxlength="255"
                  x-on:focus="aberta = true" x-on:input="aberta = true"
                  x-on:keydown.enter.prevent="aberta = true; abrePrimeiro()" />

    @if($ready)
        <div x-show="aberta" data-busca-resultados
             class="fixed inset-x-2 top-16 z-50 max-h-[70vh] overflow-y-auto rounded-md bg-white py-1 shadow-lg ring-1 ring-black/5 md:absolute md:inset-x-0 md:top-full md:mt-1">
            <p class="sr-only" data-aviso="info">
                {{ $groups ? collect($groups)->flatten(1)->count().' resultado(s) na busca geral' : 'Nenhum resultado na busca geral' }}
            </p>

            @forelse($groups as $group => $items)
                <div role="group" aria-label="{{ $group }}" wire:key="busca-{{ $group }}">
                    <p class="px-3 pt-2 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-500" aria-hidden="true">{{ $group }}</p>
                    <ul>
                        @foreach($items as $item)
                            <li wire:key="busca-{{ $group }}-{{ $item['url'] }}">
                                <a href="{{ $item['url'] }}" data-resultado @if($item['newTab']) target="_blank" rel="noopener" @endif
                                   class="block min-h-11 px-3 py-2 hover:bg-gray-100 focus:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-fab-blue">
                                    <span class="block break-words text-sm font-medium text-gray-900">{{ $item['label'] }}</span>
                                    <span class="block break-words text-xs text-gray-600">{{ $item['detail'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <p class="px-3 py-2 text-sm text-gray-600">Nenhum resultado.</p>
            @endforelse
        </div>
    @endif
</div>
