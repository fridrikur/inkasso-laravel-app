<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ setting('app_name', 'Sagsbehandling') }} - {{ $title ?? 'Dashboard' }}</title>

    {{-- DYNAMISK FARVETEMA FRA SYSTEMSETTINGS --}}
    <style>
        :root {
            --theme-primary: {{ setting('theme_primary', '#4f46e5') }};
            --theme-sidebar-bg: {{ setting('theme_sidebar_bg', '#0f172a') }};
            --theme-sag-editor-bg: {{ setting('theme_sag_editor_bg', '#ffffff') }};
            --theme-sag-editor-wrapper-bg: {{ setting('theme_sag_editor_wrapper_bg', '#f1f5f9') }};
            --theme-sag-editor-header: {{ setting('theme_sag_editor_header', '#4f46e5') }};
        }
        [x-cloak] { display: none !important; }
    </style>

    {{-- CHART.JS GLOBAL IMPORT --}}
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body
    x-data="{
        sidebarOpen: window.innerWidth >= 1024,
        toggleSidebar() { this.sidebarOpen = !this.sidebarOpen; }
    }"
    class="bg-slate-100 font-sans antialiased text-slate-900 min-h-screen flex flex-col"
>
    {{-- ⚠️ GLOBAL SANDKASSE BANNER (VISES PÅ ALLE SIDER) --}}
    @if(setting('environment', 'sandbox') === 'sandbox')
        <div class="bg-amber-400 text-amber-950 font-bold text-xs sm:text-sm py-2 px-4 text-center shadow-sm z-50 flex items-center justify-center gap-2 w-full">
            <svg class="w-4 h-4 sm:w-5 sm:h-5 animate-pulse shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
            <span class="tracking-wide uppercase">⚠️ Kører i Sandkasse tilstand</span>
        </div>
    @endif

    {{-- 2-TRINS INAKTIVITETS & RE-AUTH MODAL --}}
    <div id="session-warning"
         style="display:none;"
         class="fixed inset-0 bg-slate-950/60 backdrop-blur-md flex items-center justify-center z-50">
        <div class="bg-white rounded-3xl p-6 shadow-2xl w-full max-w-md text-center border border-slate-100 space-y-4">
            <div id="modal-step-warning" class="space-y-4">
                <div class="mx-auto w-12 h-12 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center">
                    <svg class="w-6 h-6 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Sessionen udløber snart</h2>
                    <p class="text-sm text-slate-500 mt-1">
                        Du bliver logget ud om
                        <span id="countdown" class="font-mono font-bold text-rose-600">30</span>
                        sekunder pga. inaktivitet.
                    </p>
                </div>

                <button type="button"
                        wire:click="extendSession"
                        class="w-full bg-[var(--theme-primary)] hover:opacity-90 text-white font-semibold px-4 py-2.5 rounded-xl transition shadow-sm cursor-pointer text-sm">
                    Fortsæt med at være logget på
                </button>
            </div>

            <div id="modal-step-reauth" class="space-y-4" style="display:none;">
                <div class="mx-auto w-12 h-12 rounded-2xl bg-[var(--theme-primary)]/10 text-[var(--theme-primary)] flex items-center justify-center">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                </div>

                <div>
                    <h2 class="text-lg font-bold text-slate-900">Du er blevet logget ud</h2>
                    <p class="text-sm text-slate-500 mt-1">
                        Skriv din adgangskode for at fortsætte direkte, hvor du slap.
                    </p>
                </div>

                <form onsubmit="reAuthenticate(event)" class="space-y-3">
                    <div class="text-left">
                        <input type="password"
                               id="re-auth-password"
                               placeholder="Indtast din adgangskode"
                               required
                               class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm focus:border-[var(--theme-primary)] focus:ring-4 focus:ring-[var(--theme-primary)]/10 outline-none text-center">
                        <p id="re-auth-error" class="text-xs text-rose-600 font-semibold mt-1 text-center" style="display:none;"></p>
                    </div>

                    <button type="submit"
                            id="re-auth-btn"
                            class="w-full bg-slate-900 hover:bg-slate-800 text-white font-semibold px-4 py-2.5 rounded-xl transition shadow-sm flex items-center justify-center gap-2 cursor-pointer text-sm">
                        <span>Lås op og fortsæt</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{-- HOVED LAYOUT WRAPPER --}}
    <div class="min-h-screen flex w-full relative overflow-x-hidden">
        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition.opacity
            @click="sidebarOpen = false"
            class="fixed inset-0 z-30 bg-slate-950/40 lg:hidden"
        ></div>

        {{-- VENSTRE SIDEBAR MENU --}}
        <aside
            x-cloak
            :class="sidebarOpen ? 'w-64 translate-x-0 opacity-100' : 'w-0 -translate-x-full opacity-0 pointer-events-none'"
            class="fixed inset-y-0 left-0 z-40 bg-[var(--theme-sidebar-bg)] text-white transition-all duration-300 ease-in-out lg:static shrink-0 overflow-y-auto flex flex-col justify-between shadow-2xl border-r border-slate-800"
        >
            <div class="p-5 space-y-6 w-64">
                {{-- LOGO OG OVERSKRIFT --}}
                <div class="flex items-center justify-between border-b border-slate-800 pb-4">
                    <div class="flex items-center gap-2.5">
                        <span class="p-2 rounded-xl bg-[var(--theme-primary)] text-white font-bold text-base shadow-sm">⚖️</span>
                        <div>
                            <span class="font-bold text-base tracking-wide text-white block">{{ setting('app_name', 'InkassoApp') }}</span>
                            <span class="text-[10px] text-slate-400 uppercase tracking-wider block">
                                @if(auth()->user()?->hasRole('Admin'))
                                    Admin Portal
                                @elseif(auth()->user()?->hasRole('Kreditor'))
                                    Kreditor Portal
                                @else
                                    Medarbejder Portal
                                @endif
                            </span>
                        </div>
                    </div>
                    <button @click="toggleSidebar" class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer" title="Skjul menu">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                        </svg>
                    </button>
                </div>

                <nav class="space-y-6 text-sm font-medium">
                    {{-- 💼 MEDARBEJDER MENU --}}
                    @hasrole('Medarbejder')
                        <div class="space-y-1">
                            <div class="px-3 text-[11px] font-bold text-slate-400 uppercase tracking-wider">Oversigt</div>
                            <a href="{{ route('medarbejder.dashboard') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('medarbejder.dashboard') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>📊</span> Dashboard
                            </a>
                        </div>

                        <div class="space-y-1">
                            <div class="px-3 text-[11px] font-bold text-slate-400 uppercase tracking-wider">Sagsbehandling</div>
                            <a href="{{ route('medarbejder.sager.index') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('medarbejder.sager.index') || request()->routeIs('medarbejder.sager.edit') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                               onclick="return window.triggerSagLeave(event)">
                                <span>📂</span> Sager
                            </a>
                            <a href="{{ route('medarbejder.sager.search') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('medarbejder.sager.search') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>🔍</span> Søg Sager
                            </a>
                        </div>
                    @endhasrole

                    {{-- 👑 ADMIN MENU --}}
                    @role('Admin')
                        <div class="space-y-1">
                            <div class="px-3 text-[11px] font-bold text-slate-400 uppercase tracking-wider">Oversigt</div>
                            <a href="{{ route('dashboard') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('dashboard*') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>📊</span> Dashboard
                            </a>
                        </div>

                        <div class="space-y-1">
                            <div class="px-3 text-[11px] font-bold text-slate-400 uppercase tracking-wider">Sagsbehandling</div>

                            {{-- 🟢 SAGER DROPDOWN --}}
                            <div class="relative pt-1" x-data="{ sagerOpen: {{ request()->routeIs('sager.*') || request()->routeIs('admin.sager.status.*') || request()->routeIs('dropdowns.*') || request()->routeIs('debitorer.*') || request()->routeIs('gdpr.*') || request()->routeIs('admin.breve.*') || request()->routeIs('breve.*') ? 'true' : 'false' }} }">
                                <button
                                    @click="sagerOpen = !sagerOpen"
                                    class="w-full flex items-center justify-between px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer {{ request()->routeIs('sager.*') || request()->routeIs('admin.sager.status.*') || request()->routeIs('dropdowns.*') || request()->routeIs('debitorer.*') || request()->routeIs('gdpr.*') || request()->routeIs('admin.breve.*') || request()->routeIs('breve.*') ? 'bg-[var(--theme-primary)] text-white font-bold shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                                >
                                    <div class="flex items-center gap-3">
                                        <span>📂</span>
                                        <span>Sager</span>
                                    </div>
                                    <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="{'rotate-180': sagerOpen}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>

                                <div
                                    x-show="sagerOpen"
                                    x-cloak
                                    class="mt-1.5 w-full bg-slate-900 border border-slate-800 rounded-xl shadow-xl py-2 z-50 space-y-1 text-xs"
                                >
                                    <a href="{{ route('sager.index') }}"
                                       class="flex items-center gap-2.5 px-4 py-2 font-semibold transition {{ request()->routeIs('sager.index') || request()->routeIs('sager.edit') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span>📂</span> Alle sager
                                    </a>

                                    <a href="{{ route('sager.aabne') }}"
                                       wire:navigate
                                       @class([
                                           'flex items-center justify-between gap-2 rounded-xl px-3 py-2 text-xs font-bold transition',
                                           'bg-indigo-600 text-white' => request()->routeIs('sager.aabne'),
                                           'text-slate-300 hover:bg-slate-800 hover:text-white' => ! request()->routeIs('sager.aabne'),
                                       ])>
                                        <span class="flex items-center gap-2">
                                            <span>📂</span>
                                            <span>Åbne sager</span>
                                        </span>

                                        @if(($activeLocksCount ?? 0) > 0)
                                            <span
                                                @class([
                                                    'inline-flex items-center justify-center rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums',
                                                    'bg-white/20 text-white' => request()->routeIs('sager.aabne'),
                                                    'bg-indigo-100 text-indigo-700' => ! request()->routeIs('sager.aabne'),
                                                ])
                                            >
                                                {{ $activeLocksCount }}
                                            </span>
                                        @endif
                                    </a>

                                    <a href="{{ route('sager.import') }}"
                                       class="flex items-center gap-2.5 px-4 py-2 font-semibold transition {{ request()->routeIs('sager.import') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span>📥</span> Importer sager
                                    </a>

                                    <a href="{{ route('debitorer.index') }}"
                                       class="flex items-center gap-2.5 px-4 py-2 font-semibold transition {{ request()->routeIs('debitorer.*') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span>👥</span> Debitorer
                                    </a>

                                    <a href="{{ route('dropdowns.index') }}"
                                       class="flex items-center gap-2.5 px-4 py-2 font-semibold transition {{ request()->routeIs('dropdowns*') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span>💬</span> Dropdown tekster
                                    </a>

                                    <div class="space-y-1" x-data="{ open: {{ request()->routeIs('admin.breve.*', 'breve.filter') ? 'true' : 'false' }} }">
                                        <button
                                            type="button"
                                            @click="open = !open"
                                            class="w-full flex items-center justify-between px-4 py-2 rounded-xl text-xs font-bold text-slate-300 hover:bg-slate-800 hover:text-white transition cursor-pointer"
                                        >
                                            <span class="flex items-center gap-2.5">
                                                <span>✉️</span> Brev-administration
                                            </span>
                                            <span class="text-[10px] transition-transform duration-200" :class="open ? 'rotate-90' : ''">▶</span>
                                        </button>

                                        <div x-show="open" x-cloak class="pl-3 space-y-1 pt-1">
                                            <a href="{{ route('admin.breve.rediger') }}"
                                               class="flex items-center gap-2.5 px-4 py-2 rounded-xl text-xs font-semibold transition {{ request()->routeIs('admin.breve.rediger') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                                <span>📄</span> Skabeloner
                                            </a>
                                            <a href="{{ route('breve.filter') }}"
                                               class="flex items-center gap-2.5 px-4 py-2 rounded-xl text-xs font-semibold transition {{ request()->routeIs('breve.filter') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                                <span>🔍</span> Brev filtrering
                                            </a>
                                            <a href="{{ route('admin.breve.felter') }}"
                                               class="flex items-center gap-2.5 px-4 py-2 rounded-xl text-xs font-semibold transition {{ request()->routeIs('admin.breve.felter') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                                <span>⚙️</span> Flettefelter & filter
                                            </a>
                                        </div>
                                    </div>

                                    <a href="{{ route('sager.search') }}"
                                       class="flex items-center gap-2.5 px-4 py-2 font-semibold transition {{ request()->routeIs('sager.search') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span>🔍</span> Søg Sager
                                    </a>

                                    <a href="{{ route('gdpr.sager.retention') }}"
                                       class="flex items-center gap-2.5 px-4 py-2 font-semibold transition {{ request()->routeIs('gdpr*') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span>🛡️</span> GDPR Retention
                                    </a>

                                    <a href="{{ route('sager.import.log') }}"
                                       class="flex items-center gap-2.5 px-4 py-2 font-semibold transition {{ request()->routeIs('sager.import.log') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span>📊</span> Import Log
                                    </a>

                                    <a href="{{ route('sager.papirkurv') }}"
                                       class="flex items-center gap-2.5 px-4 py-2 font-semibold transition {{ request()->routeIs('sager.papirkurv') ? 'text-white bg-slate-800' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span>🗑️</span> Papirkurv
                                    </a>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <div class="px-3 text-[11px] font-bold text-slate-400 uppercase tracking-wider">Parter</div>
                            <a href="{{ route('kreditorer.index') }}"
                               wire:navigate
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('kreditorer*') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>🏢</span> Kreditorer
                            </a>
                            <a href="{{ route('konsulenter.manage-konsulenter') }}"
                               wire:navigate
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('manage-konsulenter') || request()->routeIs('konsulenter*') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>💼</span> Konsulenter
                            </a>
                        </div>

                        <div class="space-y-1">
                            <div class="px-3 text-[11px] font-bold text-slate-400 uppercase tracking-wider">Værktøjer & Admin</div>
                            <a href="{{ route('sager.doctor') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('sager.doctor') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>🩺</span> Doctor Norton 3.0
                            </a>
                            <a href="{{ route('autotekster.index') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('autotekster*') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>💬</span> Autotekster
                            </a>
                            <a href="{{ route('users.manage-users') }}"
                               class="flex items-center justify-between px-3.5 py-2 rounded-xl transition {{ request()->routeIs('users*') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span class="flex items-center gap-3">
                                    <span>👤</span>
                                    <span>Brugere & Roles</span>
                                </span>

                                @if(($unreadIpAlertsCount ?? 0) > 0)
                                    <span
                                        title="{{ $unreadIpAlertsCount }} ulæste login-forsøg fra forkert IP"
                                        class="inline-flex items-center justify-center px-1.5 py-0.5 text-[10px] font-bold leading-none text-white bg-rose-600 rounded-full tabular-nums"
                                    >
                                        {{ $unreadIpAlertsCount }}
                                    </span>
                                @endif
                            </a>
                            <a href="{{ route('admin.system-settings.index') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('admin.system-settings.*') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>⚙️</span> Systemindstillinger
                            </a>
                            <a href="{{ route('backups.index') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('backups*') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>💾</span> Backups
                            </a>
                        </div>
                    @endrole

                    {{-- 🏢 KREDITOR MENU --}}
                    @hasrole('Kreditor')
                        <div class="space-y-1">
                            <div class="px-3 text-[11px] font-bold text-slate-400 uppercase tracking-wider">Kreditor Overblik</div>
                            <a href="{{ route('kreditor.dashboard') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('kreditor.dashboard') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>📊</span> Dashboard
                            </a>
                        </div>

                        <div class="space-y-1">
                            <div class="px-3 text-[11px] font-bold text-slate-400 uppercase tracking-wider">Sagsstyring</div>
                            <a href="{{ route('kreditor.sager.index') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('kreditor.sager.index') || request()->routeIs('kreditor.sag.*') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>📂</span> Alle sager
                            </a>
                            <a href="{{ route('kreditor.search') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('kreditor.search') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>🔍</span> Søg i sager
                            </a>
                            <a href="{{ route('kreditor.sag.create') }}"
                               class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition {{ request()->routeIs('kreditor.sag.create') ? 'bg-[var(--theme-primary)] text-white font-bold' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span>➕</span> Opret ny sag
                            </a>
                        </div>
                    @endhasrole
                </nav>
            </div>

            {{-- BUND BRUGER-PROFIL --}}
            <div class="p-4 border-t border-slate-800/80 bg-slate-950/40 w-64">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-full bg-[var(--theme-primary)]/20 text-[var(--theme-primary)] font-bold flex items-center justify-center border border-[var(--theme-primary)]/30 shrink-0">
                        {{ strtoupper(substr(auth()->user()?->name ?? 'U', 0, 1)) }}
                    </div>
                    <div class="truncate text-xs">
                        <p class="font-bold text-slate-200 truncate">{{ auth()->user()?->name ?? 'Bruger' }}</p>
                        <p class="text-slate-500 truncate">{{ auth()->user()?->email ?? '' }}</p>
                    </div>
                </div>
            </div>
        </aside>

        {{-- HOVED INDHOLDSOMRÅDE --}}
        <div class="flex-1 flex flex-col min-w-0 w-full">
            <header class="bg-white border-b border-slate-200 px-4 sm:px-6 py-2.5 flex items-center justify-between sticky top-0 z-20 shadow-sm">
                <div class="flex items-center gap-4">
                    <button
                        @click="toggleSidebar"
                        type="button"
                        class="p-2 rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-100 transition flex items-center gap-2 text-xs font-bold shadow-sm cursor-pointer"
                        title="Åbn/Skjul hovedmenu"
                    >
                        <svg class="w-4 h-4 text-[var(--theme-primary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                        <span x-text="sidebarOpen ? 'Skjul menu' : 'Hovedmenu'">Hovedmenu</span>
                    </button>

                    <div
                        x-data="{
                            time: '',
                            updateClock() {
                                const now = new Date();
                                this.time = now.toLocaleTimeString('da-DK', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                            }
                        }"
                        x-init="updateClock(); setInterval(() => updateClock(), 1000)"
                        class="hidden md:flex items-center gap-2 border-l border-slate-200 pl-4 text-xs text-slate-500"
                    >
                        <span class="text-slate-400">📅</span>
                        <span class="font-medium text-slate-700">
                            {{ \Carbon\Carbon::now()->locale('da')->isoFormat('dddd [d.] D. MMM YYYY') }}
                        </span>
                        <span class="text-slate-300">•</span>
                        <span class="text-slate-400">⏰</span>
                        <span x-text="time" class="font-mono font-bold text-slate-800">00:00:00</span>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    @auth
                        <div class="hidden sm:flex items-center gap-2 px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
                            <div class="w-6 h-6 rounded-lg bg-[var(--theme-primary)] text-white font-bold text-[10px] flex items-center justify-center shrink-0">
                                {{ strtoupper(substr(auth()->user()?->name ?? 'U', 0, 1)) }}
                            </div>
                            <div class="text-left">
                                <span class="font-bold text-slate-800 block leading-tight">{{ auth()->user()?->name ?? 'Bruger' }}</span>
                                <span class="text-[10px] text-[var(--theme-primary)] font-semibold block leading-tight">
                                    {{ auth()->user()?->getRoleNames()?->first() ?? 'Bruger' }}
                                </span>
                            </div>
                        </div>

                        <div
                            x-data="{
                                seconds: {{ $sessionSeconds ?? 0 }},
                                formatTime(sec) {
                                    let h = String(Math.floor(sec / 3600)).padStart(2, '0');
                                    let m = String(Math.floor((sec % 3600) / 60)).padStart(2, '0');
                                    let s = String(sec % 60).padStart(2, '0');
                                    return `${h}:${m}:${s}`;
                                }
                            }"
                            x-init="setInterval(() => seconds++, 1000)"
                            class="hidden rounded-xl bg-slate-100 px-3.5 py-2 text-sm text-slate-600 sm:block"
                        >
                            Session:
                            <span x-text="formatTime(seconds)" class="font-mono font-bold text-slate-900">00:00:00</span>
                        </div>
                    @endauth

                    @role('Admin')
                        @if(($unreadIpAlertsCount ?? 0) > 0)
                            <a
                                href="{{ route('dashboard') }}"
                                title="{{ $unreadIpAlertsCount }} ulæste IP-loginadvarsler"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 px-3 py-2 text-xs font-bold text-rose-700 transition shadow-sm"
                            >
                                <span>🚨</span>
                                <span class="hidden md:inline">IP-alarmer</span>
                                <span class="px-1.5 py-0.5 text-[10px] font-bold bg-rose-600 text-white rounded-full tabular-nums">
                                    {{ $unreadIpAlertsCount }}
                                </span>
                            </a>
                        @endif

                        <button
                            @click="$dispatch('open-quick-menu')"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[var(--theme-primary)] hover:opacity-90 px-3.5 py-2 text-xs font-bold text-white transition shadow-sm cursor-pointer"
                        >
                            <span>⚡ Quick Menu</span>
                        </button>
                        <x-performance-badge />
                    @endrole

                    @auth
                        <form method="POST" action="{{ route('logout') }}" class="inline">
                            @csrf
                            <button
                                type="submit"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-100 hover:border-rose-300 font-bold text-xs transition shadow-sm cursor-pointer"
                                title="Log af systemet"
                            >
                                <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                </svg>
                                <span class="hidden md:inline">Log af</span>
                            </button>
                        </form>
                    @endauth
                </div>
            </header>

            <main class="flex-1 w-full max-w-7xl mx-auto p-4 sm:p-6 lg:p-8">
                {{ $slot ?? $appSlot ?? '' }}
                @yield('content')
            </main>
        </div>
    </div>

    <div
        x-data="confirmModalService()"
        x-on:keydown.escape.window="cancel()"
        x-show="open"
        x-cloak
        x-transition.opacity
        class="fixed inset-0 z-[999] flex items-center justify-center bg-slate-950/65 backdrop-blur-xs p-4"
    >
        <div
            @click.away="cancel()"
            x-transition:enter="transition ease-out duration-150 transform scale-95 opacity-0"
            x-transition:enter-end="transform scale-100 opacity-100"
            class="w-full max-w-md bg-white rounded-3xl shadow-2xl border border-slate-100 p-6 space-y-5"
        >
            <div class="flex items-start gap-3.5">
                <div class="w-11 h-11 rounded-2xl bg-amber-50 border border-amber-200/80 text-amber-600 flex items-center justify-center text-xl shrink-0">
                    ⚠️
                </div>
                <div class="space-y-1">
                    <h3 class="text-base font-bold text-slate-900">
                        Bekræft handling
                    </h3>
                    <p class="text-xs text-slate-600 leading-relaxed" x-text="message"></p>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-100">
                <button
                    type="button"
                    @click="cancel()"
                    class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs transition cursor-pointer"
                >
                    Annuller
                </button>

                <button
                    type="button"
                    @click="accept()"
                    class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow-xs transition cursor-pointer"
                >
                    Bekræft
                </button>
            </div>
        </div>
    </div>

    <livewire:admin.quick-menu />
    @livewireScripts

    <script>
        window.releaseActiveSagLock = function () {
            const sagId = window.__activeSagId ?? null;
            if (!sagId || !navigator.sendBeacon) return;

            const formData = new FormData();
            formData.append('sag_id', sagId);
            formData.append('_token', '{{ csrf_token() }}');
            navigator.sendBeacon('{{ route('sager.release-lock') }}', formData);
            window.__activeSagId = null;
        };

        document.addEventListener("DOMContentLoaded", function () {
            let warningDelay = 900 * 1000; // 15 minutter (brug f.eks. 30 * 1000 til 30 sek. test)
            let countdownTime = 30; // 30 sekunder nedtælling

            let warningTimer;
            let countdownInterval;
            let isWarningVisible = false;

            function startTimers() {
                if (isWarningVisible) return;
                clearTimeout(warningTimer);
                clearInterval(countdownInterval);

                warningTimer = setTimeout(showModal, warningDelay);
            }

            function showModal() {
                isWarningVisible = true;
                const modal = document.getElementById('session-warning');
                const countdownEl = document.getElementById('countdown');
                let timeLeft = countdownTime;

                if (countdownEl) {
                    countdownEl.innerText = timeLeft;
                }

                if (modal) {
                    modal.style.display = 'flex';
                }

                clearInterval(countdownInterval);
                countdownInterval = setInterval(() => {
                    timeLeft--;
                    if (countdownEl) {
                        countdownEl.innerText = timeLeft;
                    }

                    if (timeLeft <= 0) {
                        clearInterval(countdownInterval);
                        if (typeof window.releaseActiveSagLock === 'function') {
                            window.releaseActiveSagLock();
                        }
                        window.location.href = '/internal/force-logout';
                    }
                }, 1000);
            }

            window.addEventListener('click', startTimers);
            window.addEventListener('keypress', startTimers);

            startTimers();
        });

        window.printPreview = function () {
            const printEl = document.getElementById('print-container');
            if (!printEl) {
                alert('Ingen forhåndsvisning fundet til udskrivning.');
                return;
            }

            // Tving blur på aktivt element (f.eks. emne, sub-emne eller WYSIWYG-editor), så ændringer synkroniseres
            const activeEl = document.activeElement;
            if (activeEl && printEl.contains(activeEl) && typeof activeEl.blur === 'function') {
                activeEl.blur();
            }

            const openPrintWindow = () => {
                // 1. Klon hele #print-container, så A4-ramme, farver og positionering bevares
                const clone = printEl.cloneNode(true);

                // 2. Fjern alle værktøjslinjer, knapper, inputfelter, tekstfelter og skjulte elementer fra kopien
                const unwantedElements = clone.querySelectorAll(
                    '.print\\:hidden, button, input, select, textarea, [x-ref="toolbar"], .wysiwyg-toolbar'
                );
                unwantedElements.forEach((el) => el.remove());

                // Fjern eventuelle skærm-specifikke skygger/afrundinger på klonen
                clone.style.boxShadow = 'none';
                clone.style.borderRadius = '0';
                clone.style.margin = '0';

                // Kopiér stylesheets fra hovedsiden, så Tailwind- og app-CSS også gælder i printvinduet
                const headAssets = Array.from(
                    document.querySelectorAll('link[rel="stylesheet"], style')
                )
                    .map((el) => el.outerHTML)
                    .join('\n');

                const printOuterHtml = clone.outerHTML;

                // 3. Åbn udskrivningsvinduet med præcis A4-ramme og bevarede sort-nuancer
                const printWindow = window.open('', '_blank', 'height=800,width=900');
                if (!printWindow) {
                    alert('Tillad pop-up-vinduer i browseren for at udskrive brevet.');
                    return;
                }

                printWindow.document.open();
                printWindow.document.write(`
                    <!DOCTYPE html>
                    <html lang="da">
                    <head>
                        <meta charset="utf-8">
                        <title>Udskriv brev</title>
                        ${headAssets}
                        <style>
                            @page {
                                size: A4 portrait;
                                margin: 0;
                            }

                            *, *::before, *::after {
                                box-sizing: border-box;
                                -webkit-print-color-adjust: exact !important;
                                print-color-adjust: exact !important;
                            }

                            html, body {
                                margin: 0 !important;
                                padding: 0 !important;
                                width: 210mm;
                                height: 297mm;
                                background: #ffffff !important;
                            }

                            #print-container {
                                position: relative !important;
                                width: 210mm !important;
                                height: 297mm !important;
                                margin: 0 !important;
                                padding: 0 !important;
                                overflow: hidden !important;
                                background: #ffffff !important;
                                box-shadow: none !important;
                                border-radius: 0 !important;
                            }

                            /* Sikr at emne (h3) og sub-emne ikke får ekstra standard-margin i print */
                            #print-container h3 {
                                margin-top: 0 !important;
                                margin-bottom: 0 !important;
                            }

                            /* Standard-tabeller i brevteksten */
                            #print-container table:not(.firma-brevhoved-tabel) {
                                width: 100%;
                                border-collapse: collapse;
                                margin: 12px 0;
                            }

                            #print-container table:not(.firma-brevhoved-tabel) th,
                            #print-container table:not(.firma-brevhoved-tabel) td {
                                border: 1px solid #cbd5e1;
                                padding: 6px 10px;
                                text-align: left;
                            }

                            /* Brevhoved-tabellen skal være helt uden cellekanter og ekstra margin */
                            .firma-brevhoved-tabel,
                            .firma-brevhoved-tabel tr,
                            .firma-brevhoved-tabel td,
                            .firma-brevhoved-tabel th {
                                width: auto !important;
                                margin: 0 !important;
                                border: none !important;
                                border-width: 0 !important;
                                outline: none !important;
                                box-shadow: none !important;
                                background: transparent !important;
                            }

                            .firma-brevhoved-tabel td {
                                padding: 1px 12px 1px 0 !important;
                                vertical-align: top !important;
                            }

                            .print\\:hidden,
                            button,
                            input,
                            select,
                            textarea,
                            [x-ref="toolbar"],
                            .wysiwyg-toolbar {
                                display: none !important;
                            }
                        </style>
                    </head>
                    <body>
                        ${printOuterHtml}
                    </body>
                    </html>
                `);
                printWindow.document.close();
                printWindow.focus();

                const triggerPrintAndClose = () => {
                    printWindow.focus();
                    printWindow.print();
                    printWindow.close();
                };

                if (printWindow.document.readyState === 'complete') {
                    setTimeout(triggerPrintAndClose, 250);
                } else {
                    printWindow.addEventListener('load', () => setTimeout(triggerPrintAndClose, 250), { once: true });
                }
            };

            // Kort pause så Livewire/Alpine nåede at opdatere DOM'en efter blur
            setTimeout(openPrintWindow, 180);
        };
    </script>

    {{-- GLOBAL TOAST CONTAINER (Lytter automatisk på alle dispatches fra Livewire-komponenter) --}}
    <x-toaster />
    @livewire('active-locks-manager')
    <script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('wysiwygEditor', ({ wireModel, initialValue, isProtected }) => ({
            showHtml: false,
            htmlContent: '',
            isProtected: Boolean(isProtected),
            wireModel,
            isSyncingFromLivewire: false,

            init() {
                const startHtml = this.$wire?.get(this.wireModel) ?? initialValue ?? '';
                if (this.$refs.editor) {
                    this.$refs.editor.innerHTML = startHtml;
                }
                this.htmlContent = startHtml;

                if (this.$wire && this.wireModel) {
                    this.$watch(`$wire.${this.wireModel}`, (newVal) => {
                        if (this.isSyncingFromLivewire) return;

                        const nextHtml = newVal ?? '';
                        const activeEl = document.activeElement;
                        const isEditingEditor = this.$refs.editor && this.$refs.editor.contains(activeEl);
                        const isEditingTextarea = this.$refs.htmlArea && activeEl === this.$refs.htmlArea;

                        if (!isEditingEditor && this.$refs.editor && this.$refs.editor.innerHTML !== nextHtml) {
                            this.$refs.editor.innerHTML = nextHtml;
                        }

                        if (!isEditingTextarea && this.htmlContent !== nextHtml) {
                            this.htmlContent = this.showHtml ? this.formatHtml(nextHtml) : nextHtml;
                        }
                    });
                }
            },

            setLivewireValue(html) {
                if (!this.$wire || !this.wireModel) return;
                this.isSyncingFromLivewire = true;
                this.$wire.set(this.wireModel, html, false);
                queueMicrotask(() => {
                    this.isSyncingFromLivewire = false;
                });
            },

            syncToLivewire() {
                if (!this.$refs.editor) return;
                this.setLivewireValue(this.$refs.editor.innerHTML);
            },

            format(command) {
                if (this.isProtected) {
                    alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet og kan ikke formateres.');
                    return;
                }
                if (!this.$refs.editor) return;
                this.$refs.editor.focus();
                document.execCommand(command, false, null);
                this.syncToLivewire();
            },

            insertHtml(html) {
                if (this.isProtected) {
                    alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet.');
                    return;
                }
                if (!this.$refs.editor) return;

                this.$refs.editor.focus();

                if (document.queryCommandSupported && document.queryCommandSupported('insertHTML')) {
                    document.execCommand('insertHTML', false, html);
                } else {
                    this.$refs.editor.innerHTML = (this.$refs.editor.innerHTML || '') + html;
                }

                this.syncToLivewire();
            },

            insertFlexRow() {
                const flexHtml = '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;"><div style="padding-left: 6em; width: 16.66666667%;">at</div><div style="width: 67.333333%; display: flex;">tekst...</div></div>';
                this.insertHtml(flexHtml);
            },

            insertTroOgLove() {
                const troOgLoveHtml = [
                    '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                    '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                    '  <div style="width: 67.333333%; display: flex;">jeg/vi frivilligt har afleveret den købte bil til {firmanavn}, og jeg/vi giver samtidig {firmanavn} fuldmagt til at sælge bilen bedst muligt, eventuelt på auktion, således at salgsprovenuet anvendes til nedbringelse af {firmanavn} krav i henhold til købekontrakten,</div>',
                    '</div>',
                    '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                    '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                    '  <div style="width: 67.333333%; display: flex;">jeg/vi således ikke længere har råd til at have bilen og således ej anskaffer anden bil i forbindelse med nærværende,</div>',
                    '</div>',
                    '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                    '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                    '  <div style="width: 67.333333%; display: flex;">bilen på afleveringstidspunktet indeholder det samme udstyr m.v. som på købstidspunktet, og at der således ikke er fjernet udstyr fra bilen,</div>',
                    '</div>',
                    '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                    '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                    '  <div style="width: 67.333333%; display: flex;">der ikke er foretaget udlæg, pantsætning eller lignende af bilen, og</div>',
                    '</div>',
                    '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                    '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                    '  <div style="width: 67.333333%; display: flex;">{firmanavn} på mine/vore vegne kan rekvirere en ny registreringsattest, såfremt den originale er bortkommet.</div>',
                    '</div>',
                    '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                    '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                    '  <div class="pagebreak"></div>',
                    '  <div style="width: 67.333333%; display: flex;">private ejendele ved aflevering/afhentning af køretøjet er fjernet. {firmanavn} bærer ikke ansvaret for eventuelle efterladte effekter, og kan ikke gøres erstatningsansvarlig herfor.</div>',
                    '</div>'
                ].join('\n');

                this.insertHtml(troOgLoveHtml);
            },

            fixA4Layout() {
                if (this.isProtected) {
                    alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet.');
                    return;
                }
                if (!this.$refs.editor) return;

                const container = document.createElement('div');
                container.innerHTML = this.$refs.editor.innerHTML || '';

                container.querySelectorAll('*').forEach((el) => {
                    Array.from(el.attributes).forEach((attr) => {
                        if (attr.name.startsWith('data-mce-')) {
                            el.removeAttribute(attr.name);
                        }
                    });

                    const pos = (el.style.position || '').toLowerCase();
                    if (pos === 'absolute' || pos === 'fixed') {
                        el.style.position = 'static';
                        el.style.left = '';
                        el.style.right = '';
                        el.style.top = '';
                        el.style.bottom = '';
                    }

                    if (el.style.maxWidth === '' && ['div', 'table', 'p'].includes(el.tagName.toLowerCase())) {
                        el.style.maxWidth = '100%';
                        el.style.boxSizing = 'border-box';
                    }

                    const displayVal = (el.style.display || '').toLowerCase();
                    if (displayVal.includes('flex') && el.children.length >= 2) {
                        const leftCol = el.children[0];
                        const rightCol = el.children[el.children.length - 1];

                        el.style.display = 'flex';
                        el.style.flexDirection = 'row';
                        el.style.alignItems = 'baseline';
                        el.style.gap = '12px';
                        el.style.width = '100%';
                        el.style.maxWidth = '100%';

                        leftCol.style.flex = '0 0 90px';
                        leftCol.style.width = '90px';
                        leftCol.style.paddingLeft = '2em';
                        leftCol.style.boxSizing = 'border-box';

                        rightCol.style.flex = '1 1 auto';
                        rightCol.style.width = 'auto';
                        rightCol.style.minWidth = '0';
                        rightCol.style.display = 'block';
                        rightCol.style.boxSizing = 'border-box';
                    }
                });

                container.querySelectorAll('p, div.clearfix').forEach((el) => {
                    const text = (el.textContent || '').replace(/\u00a0/g, '').trim();
                    const hasMediaOrTable = el.querySelector('table, img, br, hr');
                    if (!text && !hasMediaOrTable) {
                        el.remove();
                    }
                });

                this.$refs.editor.innerHTML = container.innerHTML;
                this.syncToLivewire();

                if (this.showHtml) {
                    this.htmlContent = this.formatHtml(this.$refs.editor.innerHTML);
                }
            },

            formatHtml(html) {
                if (!html) return '';

                const cleaned = html.trim().replace(/>\s+</g, '><');

                const withBreaks = cleaned
                    .replace(/(<\/?(?:div|p|br|hr|ul|ol|li|table|thead|tbody|tr|td|th|h[1-6]|blockquote|pre|section|article|header|footer|span|strong|em|u|b|i|a)[^>]*>)/gi, '\n$1\n')
                    .replace(/\n{2,}/g, '\n')
                    .trim();

                const voidTags = new Set(['br', 'hr', 'img', 'input', 'meta', 'link', 'area', 'base', 'col', 'embed', 'param', 'source', 'track', 'wbr']);
                let indent = 0;

                return withBreaks
                    .split('\n')
                    .map(line => line.trim())
                    .filter(line => line.length > 0)
                    .map(line => {
                        const isClosing = /^<\/[^>]+>$/.test(line);
                        const tagMatch = line.match(/^<([a-z0-9-]+)[^>]*\/?>$/i);
                        const tagName = tagMatch ? tagMatch[1].toLowerCase() : null;
                        const isSelfClosing = /\/>$/.test(line) || (tagName && voidTags.has(tagName));
                        const isOpening = tagName && !isClosing && !isSelfClosing;

                        if (isClosing) {
                            indent = Math.max(0, indent - 1);
                        }

                        const indentedLine = `${'  '.repeat(indent)}${line}`;

                        if (isOpening) {
                            indent++;
                        }

                        return indentedLine;
                    })
                    .join('\n');
            },

            toggleHtmlCode() {
                if (this.isProtected) {
                    alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet.');
                    return;
                }
                if (!this.$refs.editor) return;

                if (this.showHtml) {
                    this.$refs.editor.innerHTML = this.htmlContent;
                    this.syncToLivewire();
                } else {
                    this.htmlContent = this.formatHtml(this.$refs.editor.innerHTML);
                }

                this.showHtml = !this.showHtml;
            },

            updateFromTextarea() {
                if (!this.$refs.editor) return;
                this.$refs.editor.innerHTML = this.htmlContent;
                this.syncToLivewire();
            },

            handleDrop(event) {
                if (this.isProtected || this.showHtml || !this.$refs.editor) {
                    return;
                }

                const token = event.dataTransfer ? event.dataTransfer.getData('text/plain') : '';
                if (!token) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();

                const editor = this.$refs.editor;
                editor.focus();

                if (document.caretRangeFromPoint) {
                    const range = document.caretRangeFromPoint(event.clientX, event.clientY);
                    if (range) {
                        const sel = window.getSelection();
                        sel.removeAllRanges();
                        sel.addRange(range);
                    }
                }

                const sel = window.getSelection();
                if (sel && sel.rangeCount > 0) {
                    const range = sel.getRangeAt(0);
                    range.deleteContents();
                    const node = document.createTextNode(token);
                    range.insertNode(node);
                    range.setStartAfter(node);
                    range.collapse(true);
                    sel.removeAllRanges();
                    sel.addRange(range);
                } else {
                    editor.innerHTML = (editor.innerHTML || '') + token;
                }

                this.syncToLivewire();
            },
        }));
    });
    window.confirmModalService = function () {
        return {
            open: false,
            message: '',
            resolver: null,

            init() {
                window.__confirmModalInstance = this;

                window.addEventListener('open-confirm-modal', (event) => {
                    this.ask(event.detail?.message || 'Er du sikker?');
                });
            },

            ask(message) {
                this.message = message || 'Er du sikker?';
                this.open = true;

                return new Promise((resolve) => {
                    this.resolver = resolve;
                });
            },

            accept() {
                this.open = false;
                if (this.resolver) {
                    const resolve = this.resolver;
                    this.resolver = null;
                    resolve(true);
                }
            },

            cancel() {
                this.open = false;
                if (this.resolver) {
                    const resolve = this.resolver;
                    this.resolver = null;
                    resolve(false);
                }
            },
        };
    };

    (function installGlobalConfirmHandler() {
        const nativeConfirm = window.confirm.bind(window);

        window.confirmModal = function (message) {
            const instance = window.__confirmModalInstance;
            if (instance && typeof instance.ask === 'function') {
                return instance.ask(message);
            }
            return Promise.resolve(nativeConfirm(message));
        };

        document.addEventListener('alpine:init', () => {
            if (window.Alpine && typeof window.Alpine.magic === 'function') {
                window.Alpine.magic('confirmDialog', () => (message) => window.confirmModal(message));
            }
        });

        document.addEventListener('livewire:init', () => {
            if (!window.Livewire || typeof window.Livewire.interceptRequest !== 'function') {
                return;
            }

            // Livewire 3 sender bekræftelses-beskeder som del af action payload/meta
            window.Livewire.interceptRequest(({ request, onSend, onSuccess, onFailure, onError }) => {
                // Håndterer standard requests uden at blokere baggrunds-kald
            });
        });
    })();
</script>
</body>
</html>