<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    @include('partials.head')
</head>

<body class="min-h-screen bg-white dark:bg-zinc-800">
    <flux:sidebar sticky collapsible="mobile"
        class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:sidebar.header>
            <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
            <flux:sidebar.collapse class="lg:hidden" />
        </flux:sidebar.header>

        <flux:sidebar.nav>
            <flux:sidebar.group :heading="__('Platform')" class="grid">
                <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')"
                    wire:navigate>
                    {{ __('Dashboard') }}
                </flux:sidebar.item>
            </flux:sidebar.group>

            @can('ordenes.ver')
            <flux:sidebar.group :heading="__('Operaciones')" class="grid">
                <flux:sidebar.item icon="clipboard-document-list"
                    :href="route('operaciones.ordenes-trabajo')"
                    :current="request()->routeIs('operaciones.ordenes-trabajo') || request()->routeIs('operaciones.ordenes-trabajo.show') || request()->routeIs('operaciones.ordenes-trabajo.revisar')"
                    wire:navigate>
                    {{ __('Órdenes de Trabajo') }}
                </flux:sidebar.item>
                @if (\App\Models\AjusteModulos::activo('revision-medidores'))
                <flux:sidebar.item icon="calculator"
                    :href="route('operaciones.revision-medidores.index')"
                    :current="request()->routeIs('operaciones.revision-medidores*')"
                    wire:navigate>
                    {{ __('Revisión de Medidores') }}
                </flux:sidebar.item>
                @endif
                @if (\App\Models\AjusteModulos::activo('survey-auditoria'))
                <flux:sidebar.item icon="clipboard-document-check"
                    :href="route('operaciones.survey-auditoria.index')"
                    :current="request()->routeIs('operaciones.survey-auditoria*')"
                    wire:navigate>
                    {{ __('Auditoría de Suspensiones') }}
                </flux:sidebar.item>
                @endif
            </flux:sidebar.group>
            @endcan


            @can('auditorias.ver')
            <flux:sidebar.group :heading="__('Auditorías')" class="grid">
                <flux:sidebar.item icon="clipboard-document-check"
                    :href="route('auditor.auditorias')"
                    :current="request()->routeIs('auditor.*')"
                    wire:navigate>
                    {{ __('Auditorías') }}
                </flux:sidebar.item>
            </flux:sidebar.group>
            @endcan

            @can('mis-ordenes.ver')
            <flux:sidebar.group :heading="__('Mis Tareas')" class="grid">
                <flux:sidebar.item icon="clipboard-document-check"
                    :href="route('tecnico.mis-ordenes')"
                    :current="request()->routeIs('tecnico.*') && ! request()->routeIs('tecnico.sin-senal.*')"
                    wire:navigate>
                    {{ __('Mis Órdenes') }}
                </flux:sidebar.item>
                @if (auth()->user()->can('mis-ordenes.reportar') && ! \App\Http\Middleware\RequierePreoperacionalDelDia::bloquea(auth()->user()))
                    {{-- Página aparte (sin wire:navigate): funciona sin señal desde el celular. Se oculta hasta enviar el preoperacional de hoy. --}}
                    <flux:sidebar.item icon="signal-slash"
                        :href="route('tecnico.sin-senal.pagina')"
                        data-test="enlace-sin-senal">
                        {{ __('Visitas sin señal') }}
                    </flux:sidebar.item>
                @endif
            </flux:sidebar.group>
            @endcan

            @if (\App\Models\AjusteModulos::activo(\App\Models\AjusteModulos::SST_PREOPERACIONAL))
            @canany(['sst.preoperacional', 'sst.ver'])
            <flux:sidebar.group :heading="__('SST')" class="grid">
                @can('sst.preoperacional')
                <flux:sidebar.item icon="truck"
                    :href="route('sst.preoperacional.inicio')"
                    :current="request()->routeIs('sst.preoperacional.*')"
                    wire:navigate>
                    {{ __('Preoperacional moto') }}
                </flux:sidebar.item>
                @endcan
                @can('sst.ver')
                <flux:sidebar.item icon="shield-check"
                    :href="route('sst.preoperacionales.index')"
                    :current="request()->routeIs('sst.preoperacionales.*')"
                    wire:navigate>
                    {{ __('Panel SST') }}
                </flux:sidebar.item>
                @endcan
            </flux:sidebar.group>
            @endcanany
            @endif

            @canany(['informes.ordenes', 'informes.tecnico', 'informes.auditorias'])
            <flux:sidebar.group :heading="__('Informes')" class="grid">
                <flux:sidebar.item icon="document-chart-bar"
                    :href="route('informes.index')"
                    :current="request()->routeIs('informes.*')"
                    wire:navigate>
                    {{ __('Informes') }}
                </flux:sidebar.item>
            </flux:sidebar.group>
            @endcanany

            {{-- @can('mapa.ver')
            <flux:sidebar.group :heading="__('Mapa')" class="grid">
                <flux:sidebar.item icon="map"
                    :href="route('mapa.index')"
                    :current="request()->routeIs('mapa.*')"
                    wire:navigate>
                    {{ __('Mapa de Ubicaciones') }}
                </flux:sidebar.item>
            </flux:sidebar.group>
            @endcan --}}

            @if(Auth::user()->company?->gis_habilitado)
            <flux:sidebar.group :heading="__('Ubicacion')" class="grid">
                <flux:sidebar.item icon="globe-alt"
                    :href="route('operaciones.consulta-gis')"
                    :current="request()->routeIs('operaciones.consulta-gis')"
                    wire:navigate>
                    {{ __('Consulta Ubicacion') }}
                </flux:sidebar.item>
            </flux:sidebar.group>
            @endif
        </flux:sidebar.nav>

        <flux:spacer />

        <flux:sidebar.nav>
            @canany(['usuarios.ver', 'roles.ver', 'admin.configuracion'])
            <flux:sidebar.group :heading="__('Administración')" class="grid">
                @can('usuarios.ver')
                <flux:sidebar.item icon="users" :href="route('admin.users')"
                    :current="request()->routeIs('admin.users')" wire:navigate>
                    {{ __('Usuarios') }}
                </flux:sidebar.item>
                @endcan
                @can('roles.ver')
                <flux:sidebar.item icon="shield-check" :href="route('admin.roles')"
                    :current="request()->routeIs('admin.roles')" wire:navigate>
                    {{ __('Roles y Permisos') }}
                </flux:sidebar.item>
                @endcan
                @can('admin.configuracion')
                <flux:sidebar.item icon="cog-6-tooth" :href="route('admin.configuracion')"
                    :current="request()->routeIs('admin.configuracion')" wire:navigate>
                    {{ __('Configuración') }}
                </flux:sidebar.item>
                <flux:sidebar.item icon="queue-list" :href="route('admin.cola')"
                    :current="request()->routeIs('admin.cola')" wire:navigate>
                    {{ __('Cola de trabajos') }}
                </flux:sidebar.item>
                @endcan
            </flux:sidebar.group>
            @endcanany
        </flux:sidebar.nav>

        <flux:sidebar.nav>
            @can('mis-ordenes.ver')
                <x-avisos-de-ordenes />
            @endcan
            <x-instalar-app />
        </flux:sidebar.nav>

        <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
    </flux:sidebar>

    <!-- Mobile User Menu -->
    <flux:header class="lg:hidden">
        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

        <flux:spacer />

        <flux:dropdown position="top" align="end">
            <flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" />

            <flux:menu>
                <flux:menu.radio.group>
                    <div class="p-0 text-sm font-normal">
                        <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                            <flux:avatar :name="auth()->user()->fullName()" :initials="auth()->user()->initials()" />

                            <div class="grid flex-1 text-start text-sm leading-tight">
                                <flux:heading class="truncate">{{ auth()->user()->fullName() }}</flux:heading>
                                <flux:text class="truncate text-zinc-400">{{ auth()->user()->getRoleNames()->first() ?? auth()->user()->email }}</flux:text>
                            </div>
                        </div>
                    </div>
                </flux:menu.radio.group>

                <flux:menu.separator />

                <flux:menu.radio.group>
                    <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                        {{ __('Settings') }}
                    </flux:menu.item>
                </flux:menu.radio.group>

                <flux:menu.separator />

                <form method="POST" action="{{ route('logout') }}" class="w-full">
                    @csrf
                    <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle"
                        class="w-full cursor-pointer" data-test="logout-button">
                        {{ __('Log out') }}
                    </flux:menu.item>
                </form>
            </flux:menu>
        </flux:dropdown>
    </flux:header>

    {{ $slot }}

    @persist('toast')
        <flux:toast.group>
            <flux:toast />
        </flux:toast.group>
    @endpersist

    @stack('scripts')
    @fluxScripts
    @filamentScripts
</body>

</html>
