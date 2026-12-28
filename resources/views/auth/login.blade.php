<x-auth.card>
        <!-- Session Status -->
        <x-auth-session-status class="mb-6" :status="session('status')" />

        <form method="POST" action="{{ route('login') }}" class="space-y-6">
            @csrf

            <!-- Email Address -->
            <div class="group">
                <x-auth.label for="email">{{ __('Identidade Militar / E-mail') }}</x-auth.label>
                <x-auth.input id="email" type="email" name="email" :value="old('email')" required autocomplete="username" placeholder="usuario@fab.mil.br" />
                <x-input-error :messages="$errors->get('email')" class="mt-2 !text-red-300 text-xs" />
            </div>

            <!-- Password -->
            <div class="group">
                <div class="flex items-center justify-between mb-1 ml-1">
                    <x-auth.label for="password">{{ __('Senha') }}</x-auth.label>
                    @if (Route::has('password.request'))
                        <a class="text-[10px] font-bold uppercase tracking-widest text-blue-200 hover:text-white transition-colors" href="{{ route('password.request') }}">
                            {{ __('Recuperar Acesso') }}
                        </a>
                    @endif
                </div>
                <x-auth.input id="password"
                                type="password"
                                name="password"
                                required autocomplete="current-password"
                                placeholder="••••••••" />
                <x-input-error :messages="$errors->get('password')" class="mt-2 !text-red-300 text-xs" />
            </div>

            <!-- Remember Me -->
            <div class="flex items-center ml-1">
                <input id="remember_me" type="checkbox" class="rounded-lg border-white/10 bg-white/5 text-fab-blue shadow-sm focus:ring-white/20 w-4 h-4" name="remember">
                <label for="remember_me" class="ms-3 text-xs font-semibold text-blue-100/90 uppercase tracking-widest">{{ __('Manter conectado') }}</label>
            </div>

            <div class="pt-2">
                <x-auth.button>
                    {{ __('Acessar Sistema') }}
                </x-auth.button>
            </div>
        </form>
</x-auth.card>
