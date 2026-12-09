<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        {{-- Portal header — clean top‐bar for end users --}}
        <flux:header container class="border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:brand href="{{ route('portal.tickets.index') }}" wire:navigate class="max-lg:hidden">
                <x-slot name="logo">
                    <img src="{{ asset('images/logo-confipetrol-dark.png') }}" alt="Confipetrol" class="block h-6 w-auto max-h-full object-contain dark:hidden" />
                    <img src="{{ asset('images/logo-confipetrol.png') }}" alt="Confipetrol" class="hidden h-6 w-auto max-h-full object-contain dark:block" />
                </x-slot>
            </flux:brand>

            {{-- Logo compacto en celular (el brand completo se oculta bajo lg). --}}
            <a href="{{ route('portal.home') }}" wire:navigate class="lg:hidden" aria-label="Inicio">
                <img src="{{ asset('images/logo-confipetrol-dark.png') }}" alt="Confipetrol" class="block h-6 w-auto dark:hidden" />
                <img src="{{ asset('images/logo-confipetrol.png') }}" alt="Confipetrol" class="hidden h-6 w-auto dark:block" />
            </a>

            <flux:navbar class="-mb-px max-lg:hidden">
                <flux:navbar.item icon="home" :href="route('portal.home')" :current="request()->routeIs('portal.home')" wire:navigate>
                    Inicio
                </flux:navbar.item>
                <flux:navbar.item icon="plus-circle" :href="route('portal.tickets.create')" :current="request()->routeIs('portal.tickets.create')" wire:navigate>
                    Crear ticket
                </flux:navbar.item>
                <flux:navbar.item icon="inbox" :href="route('portal.tickets.index')" :current="request()->routeIs('portal.tickets.index')" wire:navigate>
                    Mis tickets
                </flux:navbar.item>
                <flux:navbar.item icon="computer-desktop" :href="route('portal.assets.index')" :current="request()->routeIs('portal.assets.*')" wire:navigate>
                    Mis activos
                </flux:navbar.item>
                <flux:navbar.item icon="chat-bubble-left-right" :href="route('portal.chatbot')" :current="request()->routeIs('portal.chatbot')" wire:navigate>
                    Asistente
                </flux:navbar.item>
                <flux:navbar.item icon="book-open" :href="route('portal.kb.index')" :current="request()->routeIs('portal.kb.*')" wire:navigate>
                    Centro de ayuda
                </flux:navbar.item>
            </flux:navbar>

            <flux:spacer />

            {{-- Campanita de notificaciones (lee de tabla `notifications`,
                 polling 30s, mismo shape Filament que /soporte y /admin). --}}
            <livewire:portal.notifications-bell />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <div class="px-2 py-1.5">
                        <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                        <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                    </div>

                    <flux:menu.separator />

                    <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                        Configuración
                    </flux:menu.item>

                    <flux:menu.separator />

                    @if (auth()->user()->azure_id)
                        <flux:menu.item :href="route('auth.azure.logout')" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer">
                            Cerrar sesión
                        </flux:menu.item>
                    @else
                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer">
                                Cerrar sesión
                            </flux:menu.item>
                        </form>
                    @endif
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        <flux:main container>
            {{-- Mobile nav: va dentro de main (no como segundo flux:header, que comparte
                 [grid-area:header] y se monta encima de la campana y el avatar). --}}
            <nav class="lg:hidden -mx-6 -mt-6 mb-6 overflow-x-auto border-b border-zinc-200 px-3 dark:border-zinc-700" aria-label="Menú del portal">
                <flux:navbar class="w-max">
                    <flux:navbar.item icon="home" :href="route('portal.home')" :current="request()->routeIs('portal.home')" wire:navigate>
                        Inicio
                    </flux:navbar.item>
                    <flux:navbar.item icon="plus-circle" :href="route('portal.tickets.create')" :current="request()->routeIs('portal.tickets.create')" wire:navigate>
                        Crear
                    </flux:navbar.item>
                    <flux:navbar.item icon="inbox" :href="route('portal.tickets.index')" :current="request()->routeIs('portal.tickets.index')" wire:navigate>
                        Mis tickets
                    </flux:navbar.item>
                    <flux:navbar.item icon="computer-desktop" :href="route('portal.assets.index')" :current="request()->routeIs('portal.assets.*')" wire:navigate>
                        Activos
                    </flux:navbar.item>
                    <flux:navbar.item icon="chat-bubble-left-right" :href="route('portal.chatbot')" :current="request()->routeIs('portal.chatbot')" wire:navigate>
                        Asistente
                    </flux:navbar.item>
                    <flux:navbar.item icon="book-open" :href="route('portal.kb.index')" :current="request()->routeIs('portal.kb.*')" wire:navigate>
                        Ayuda
                    </flux:navbar.item>
                </flux:navbar>
            </nav>

            {{ $slot }}
        </flux:main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
