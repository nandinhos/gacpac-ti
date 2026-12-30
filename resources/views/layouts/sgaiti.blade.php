<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'SGTI-GAC') }}</title>

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="h-full font-sans antialiased text-gray-900 bg-gray-100" 
      x-data="{ 
          sidebarOpen: false, 
          collapsed: localStorage.getItem('sidebarCollapsed') === 'true',
          toggleCollapse() {
              this.collapsed = !this.collapsed;
              localStorage.setItem('sidebarCollapsed', this.collapsed);
          }
      }">
    <x-skip-link />
    <x-live-region />
    <div class="flex min-h-screen">
        <!-- Sidebar para Desktop -->
        <div class="hidden lg:flex lg:flex-col lg:fixed lg:inset-y-0 bg-white border-r border-gray-200 shadow-sm z-30"
             :class="collapsed ? 'w-20' : 'w-64'">
            
            <!-- Logo -->
            <div class="flex items-center flex-shrink-0 h-16 px-4 bg-white border-b border-gray-200 overflow-hidden" :class="collapsed ? 'justify-center' : ''">
                <x-application-logo class="w-auto h-8 text-fab-blue flex-shrink-0" />
                <span class="ml-3 text-lg font-bold text-gray-900 tracking-tight whitespace-nowrap overflow-hidden"
                      x-show="!collapsed">
                    SGTI-GAC
                </span>
            </div>

            <!-- Nav Items -->
            <div class="flex flex-col flex-grow overflow-y-auto overflow-x-hidden">
                <nav aria-label="Menu principal" class="flex-1 px-3 py-4 space-y-6">
                    @php
                        $navGroups = [
                            'Principal' => [
                                ['name' => 'Painel', 'route' => 'dashboard', 'can' => ['system.access'], 'icon' => 'M3 13h1m-1-4h1m-1-4h1m4-4h14a1 1 0 011 1v14a1 1 0 01-1 1H7a1 1 0 01-1-1V5a1 1 0 011-1zm-4 4h14m-1 4h-4m-4 0h-4m-4 4h14'],
                            ],
                            'Gestão de Ativos' => [
                                ['name' => 'Ativos', 'route' => 'assets.index', 'can' => ['viewAny', \App\Models\Asset::class], 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                                ['name' => 'Cautelas', 'route' => 'custody.index', 'can' => ['viewAny', \App\Models\CustodyLog::class], 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                                ['name' => 'Inventário', 'route' => 'inventory.index', 'can' => ['viewAny', \App\Models\InventoryRecord::class], 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
                            ],
                            'Cadastros' => [
                                ['name' => 'Setores', 'route' => 'sectors.index', 'can' => ['viewAny', \App\Models\Sector::class], 'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
                                ['name' => 'Categorias', 'route' => 'categories.index', 'can' => ['viewAny', \App\Models\Category::class], 'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
                            ],
                            'Auditoria' => [
                                ['name' => 'Relatórios', 'route' => 'reports.index', 'can' => ['reports.view'], 'icon' => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                            ],
                        ];

                        $navGroups['Cadastros'][] = ['name' => 'Usuários', 'route' => 'admin.users.index', 'can' => ['viewAny', \App\Models\User::class], 'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z'];
                        $navGroups['Auditoria'][] = ['name' => 'Logs de Auditoria', 'route' => 'admin.audit-logs', 'can' => ['audit.view'], 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'];

                        // Cada pessoa vê só o que pode abrir; grupo vazio some
                        $navGroups = array_filter(array_map(
                            fn (array $items) => array_filter($items, fn (array $item) => auth()->user()->can(...$item['can'])),
                            $navGroups,
                        ));
                    @endphp

                    @foreach($navGroups as $groupName => $items)
                        <div class="space-y-1">
                            {{-- Group Header --}}
                            <p class="px-3 text-xs font-semibold text-gray-500 uppercase tracking-wider"
                                x-show="!collapsed">
                                {{ $groupName }}
                            </p>
                            <div class="h-px bg-gray-200 mx-3 my-2" x-show="collapsed"></div> {{-- Separator for collapsed --}}

                            @foreach($items as $item)
                                <a href="{{ Route::has($item['route']) ? route($item['route']) : '#' }}"
                                   @if(request()->routeIs($item['route'] . '*')) aria-current="page" @endif
                                   class="group flex items-center px-3 py-2 text-sm font-medium rounded-md 
                                          {{ request()->routeIs($item['route'] . '*') 
                                              ? 'bg-fab-blue text-white shadow-md' 
                                              : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 hover:shadow-sm' }}"
                                   :class="collapsed ? 'justify-center' : ''"
                                   title="{{ $item['name'] }}">
                                    
                                    <svg class="flex-shrink-0 w-6 h-6
                                                {{ request()->routeIs($item['route'] . '*') 
                                                    ? 'text-white' 
                                                    : 'text-gray-400 group-hover:text-gray-600' }}"
                                         fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}" />
                                    </svg>
                                    
                                    <span class="ml-3 whitespace-nowrap overflow-hidden"
                                          x-show="!collapsed">
                                        {{ $item['name'] }}
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </nav>
            </div>

            <!-- Toggle Button -->
            <div class="p-4 border-t border-gray-200">
                 <x-ui.icon-button label="Recolher ou expandir menu" class="!w-full !text-gray-500 hover:!text-gray-900" @click="toggleCollapse()">
                     <svg class="w-6 h-6"
                          :class="collapsed ? 'rotate-180' : ''"
                          fill="none" viewBox="0 0 24 24" stroke="currentColor">
                         <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                     </svg>
                 </x-ui.icon-button>
            </div>
        </div>

        <!-- Mobile sidebar -->
        <div x-show="sidebarOpen" x-trap.noscroll="sidebarOpen" x-on:keydown.escape.window="sidebarOpen = false"
             x-effect="mostraAntesDoFoco($el, sidebarOpen)"
             role="dialog" aria-modal="true" aria-label="Menu principal"
             class="fixed inset-0 z-40 flex lg:hidden" style="display: none;" x-cloak>
            <div x-show="sidebarOpen" 
                 x-transition:enter="transition-opacity ease-linear duration-300" 
                 x-transition:enter-start="opacity-0" 
                 x-transition:enter-end="opacity-100" 
                 x-transition:leave="transition-opacity ease-linear duration-300" 
                 x-transition:leave-start="opacity-100" 
                 x-transition:leave-end="opacity-0" 
                 class="fixed inset-0 bg-gray-600 bg-opacity-75" 
                 @click="sidebarOpen = false"></div>
            
            <div x-show="sidebarOpen" 
                 x-effect="mostraAntesDoFoco($el, sidebarOpen)"
                 x-transition:enter="transition ease-in-out duration-300 transform" 
                 x-transition:enter-start="-translate-x-full" 
                 x-transition:enter-end="translate-x-0" 
                 x-transition:leave="transition ease-in-out duration-300 transform" 
                 x-transition:leave-start="translate-x-0" 
                 x-transition:leave-end="-translate-x-full" 
                 class="relative flex flex-col flex-1 w-full max-w-xs bg-white">
                <div class="foco-claro absolute top-0 right-0 pt-2 -mr-12">
                    <x-ui.icon-button label="Fechar menu" class="ml-1 !text-white hover:!bg-white/10" @click="sidebarOpen = false">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </x-ui.icon-button>
                </div>
                <div class="flex-1 h-0 pt-5 pb-4 overflow-y-auto">
                    <div class="flex items-center flex-shrink-0 px-4">
                        <x-application-logo class="w-auto h-8 text-fab-blue" />
                        <span class="ml-2 text-lg font-semibold text-gray-900">SGTI-GAC</span>
                    </div>
                    <nav aria-label="Menu principal" class="mt-5 px-2 space-y-1">
                         {{-- Mobile Nav uses the same structure but flattened or grouped --}}
                         @foreach($navGroups as $groupName => $items)
                            <div class="pt-4 first:pt-0">
                                <p class="px-2 text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">{{ $groupName }}</p>
                                @foreach($items as $item)
                                    <a href="{{ Route::has($item['route']) ? route($item['route']) : '#' }}"
                                       @if(request()->routeIs($item['route'] . '*')) aria-current="page" @endif
                                       class="flex items-center px-2 py-2 text-base font-medium rounded-md 
                                              {{ request()->routeIs($item['route'] . '*') 
                                                  ? 'bg-fab-blue text-white' 
                                                  : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900' }}">
                                        <svg class="flex-shrink-0 w-6 h-6 mr-3 
                                                    {{ request()->routeIs($item['route'] . '*') 
                                                        ? 'text-white' 
                                                        : 'text-gray-400 group-hover:text-gray-500' }}" 
                                             fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}" />
                                        </svg>
                                        {{ $item['name'] }}
                                    </a>
                                @endforeach
                            </div>
                         @endforeach
                    </nav>
                </div>
            </div>
            <div class="flex-shrink-0 w-14"></div>
        </div>

        <!-- Main content -->
        <div class="flex flex-col flex-1 min-w-0" 
             :class="collapsed ? 'lg:pl-20' : 'lg:pl-64'">
            <!-- Top navigation -->
            <div class="sticky top-0 z-10 flex flex-shrink-0 h-16 bg-white shadow">
                <div class="flex items-center px-2 border-r border-gray-200 lg:hidden">
                    <x-ui.icon-button label="Abrir menu" class="!text-gray-500" @click="sidebarOpen = true">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7" />
                        </svg>
                    </x-ui.icon-button>
                </div>
                <div class="flex justify-between flex-1 min-w-0 px-4">
                    <div class="flex items-center flex-1 min-w-0">
                        @canany(['assets.view', 'custody.view', 'users.manage'])
                            @livewire('global-search')
                        @endcanany
                    </div>
                    <div class="flex items-center ml-4 md:ml-6 space-x-4">
                        <!-- Notifications -->
                        @livewire('notifications.dropdown')

                        <!-- Profile dropdown -->
                        <div class="relative ml-3">
                            <x-dropdown align="right" width="48">
                                <x-slot name="trigger">
                                    <button type="button" aria-haspopup="true" x-bind:aria-expanded="open" class="flex items-center max-md:min-h-11 max-md:min-w-11 max-md:justify-center max-w-xs text-sm bg-white rounded-full focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-fab-blue transition-shadow hover:shadow-md">
                                        <span class="sr-only">Menu do usuário</span>
                                        <div class="flex items-center justify-center w-8 h-8 font-medium text-white bg-fab-blue rounded-full text-sm shadow-sm">
                                            {{ substr(Auth::user()->name, 0, 1) }}
                                        </div>
                                        <span class="hidden ml-2 font-medium text-gray-700 md:block">{{ Auth::user()->name }}</span>
                                        <svg class="hidden w-5 h-5 ml-1 text-gray-400 md:block" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                </x-slot>

                                <x-slot name="content">
                                    <nav aria-label="Menu do usuário">
                                    <x-dropdown-link :href="route('profile.edit')" :aria-current="request()->routeIs('profile.edit') ? 'page' : false">
                                        {{ __('Perfil') }}
                                    </x-dropdown-link>

                                    <!-- Authentication -->
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <x-dropdown-link :href="route('logout')"
                                                onclick="event.preventDefault();
                                                            this.closest('form').submit();">
                                            {{ __('Sair') }}
                                        </x-dropdown-link>
                                    </form>
                                    </nav>
                                </x-slot>
                            </x-dropdown>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main content -->
            <main id="conteudo" tabindex="-1" class="flex-1 overflow-y-auto bg-gray-50">
                <div class="py-6">
                    <div class="px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
                        {{ $slot }}
                    </div>
                </div>
            </main>
        </div>
    </div>
    @livewireScripts
    @stack('scripts')
</body>
</html>
