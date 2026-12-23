@props([
    'form',
    'selectOptions' => [],
    'isSearchMode' => false,
    'kreditorSuggestions' => [],
    'showKreditorDropdown' => false,
    'showByDropdown' => false,
    'bySuggestions' => [],
    'modelModifier' => 'lazy',
    'enterAction' => null,
])

@php
    $selectOptions = is_array($selectOptions ?? null) ? $selectOptions : [];
    $kreditorSuggestions = is_array($kreditorSuggestions ?? null) ? $kreditorSuggestions : [];
    $bySuggestions = is_array($bySuggestions ?? null) ? $bySuggestions : [];

    $wireModelFor = function (string $field, ?string $overrideModifier = null) use ($modelModifier): string {
        $mod = $overrideModifier ?? $modelModifier;
        return $mod === 'none' ? "form.{$field}" : "form.{$field}";
    };
@endphp

<div class="space-y-6">
    {{-- SECTION 1: Generelt --}}
    <div class="relative space-y-4">
        @if($isSearchMode)
            <div wire:loading.flex
                wire:target="form,search"
                class="absolute inset-0 bg-white/60 backdrop-blur-sm z-50 items-center justify-center rounded-xl pointer-events-none">
                <div class="flex flex-col items-center space-y-2">
                    <svg class="animate-spin h-6 w-6 text-slate-700" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"/>
                    </svg>
                    <span class="text-sm text-slate-600">Søger...</span>
                </div>
            </div>
        @endif

        <div class="bg-white shadow rounded-lg p-5">
            <h2 class="text-lg font-medium text-gray-700 border-b pb-2 mb-4">Generelt</h2>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-start">
                <div>
                    <label class="block text-sm font-medium">Sagsnr</label>
                    @if($isSearchMode)
                        <input type="text" wire:model.live.debounce.300ms="form.sagsnr" wire:keydown.enter="search" class="mt-1 w-full rounded-md border-gray-300" />
                    @else
                        <input type="text" wire:model.lazy="form.sagsnr" wire:keydown.enter.prevent class="mt-1 w-full rounded-md border-gray-300" />
                    @endif
                </div>

                <div>
                    <label class="block text-sm font-medium">Kreditor nr</label>
                    @if($isSearchMode)
                        <input type="text" wire:model.live.debounce.300ms="form.kreditor_lotusID" wire:keydown.enter="search" class="mt-1 w-full rounded-md border-gray-300" />
                    @else
                        <input type="text" wire:model.lazy="form.kreditor_lotusID" class="mt-1 w-full rounded-md border-gray-300" />
                    @endif
                </div>

                <div class="relative">
                    <label class="block text-sm font-medium">Kreditor/Firma</label>
                    @if($isSearchMode)
                        <input type="text" wire:model.live.debounce.300ms="form.kreditor_navn" wire:keydown.enter="search" autocomplete="off" class="mt-1 w-full rounded-md border-gray-300" />
                    @else
                        <input
                            type="text"
                            wire:model.live.debounce.300ms="form.kreditor_navn"
                            @if($showKreditorDropdown && !empty($kreditorSuggestions))
                                wire:keydown="handleKreditorKeydown($event.key)"
                                wire:click="showKreditorDropdown = true"
                                wire:click.away="closeKreditorDropdown"
                            @endif
                            autocomplete="off"
                            class="mt-1 w-full rounded-md border-gray-300"
                        />
                        @if($showKreditorDropdown && !empty($kreditorSuggestions))
                            <ul class="absolute z-50 mt-1 w-full bg-white border border-gray-200 rounded-md shadow-lg max-h-60 overflow-auto">
                                @foreach($kreditorSuggestions as $k)
                                    <li wire:click="selectKreditor({{ $k['id'] }})" class="px-3 py-2 cursor-pointer hover:bg-gray-100 flex justify-between">
                                        <span>{{ $k['navn'] }}</span>
                                        <span class="text-gray-500 text-sm">{{ $k['lotusID'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </div>

                <div>
                    <label class="block text-sm font-medium">Sag modtaget</label>
                    @if($isSearchMode)
                        <input type="date" wire:model.live="form.modtaget" wire:keydown.enter="search" class="mt-1 w-full rounded-md border-gray-300" />
                    @else
                        <input type="date" wire:model.lazy="form.modtaget" class="mt-1 w-full rounded-md border-gray-300" />
                    @endif
                </div>

                {{-- Status --}}
                @php $isAfsluttet = !empty($form->afsluttet) || !empty($form->afslutning); @endphp
                <div>
                    <label class="block text-sm font-medium">Status</label>
                    @if($isSearchMode)
                        <input type="text" wire:model.live.debounce.300ms="form.status" wire:keydown.enter="search" placeholder="Søg status..." class="mt-1 w-full rounded-md border-gray-300" />
                    @elseif($isAfsluttet)
                        <div class="mt-1 w-full rounded-md border border-gray-200 bg-gray-100 px-3 py-2 text-sm text-gray-500">
                            Afsluttet (Status ikke relevant)
                        </div>
                    @else
                        <select wire:model="form.status" class="mt-1 w-full rounded-md border-gray-300">
                            <option value="">Vælg status</option>
                            @foreach(($selectOptions['status'] ?? []) as $id => $tekst)
                                <option value="{{ $id }}" @selected((string) $form->status === (string) $id)>{{ $tekst }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>

                {{-- Stelnummer --}}
                <div class="md:col-span-3">
                    <label class="block text-sm font-medium">Stelnummer</label>
                    @if($isSearchMode)
                        <input type="text" wire:model.live.debounce.300ms="form.stelnr" wire:keydown.enter="search" class="mt-1 w-full rounded-md border-gray-300" />
                    @else
                        <input type="text" wire:model.lazy="form.stelnr" class="mt-1 w-full rounded-md border-gray-300" />
                    @endif
                </div>

                {{-- Faktureret (placeret til højre som ønsket) --}}
                <div>
                    <label class="block text-sm font-medium">Faktureret</label>
                    @if($isSearchMode)
                        <input type="date" wire:model.live="form.faktureret" wire:keydown.enter="search" class="mt-1 w-full rounded-md border-gray-300" />
                    @else
                        <input type="date" wire:model.lazy="form.faktureret" class="mt-1 w-full rounded-md border-gray-300" />
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- SECTION 2: Debitor (samme grid, kun wire:model + enter skifter) --}}
    <div class="bg-white shadow rounded-lg p-5">
        <h2 class="text-lg font-medium text-gray-700 border-b pb-2 mb-4">Debitor</h2>
        <div class="grid grid-cols-3 gap-6">
            <div class="space-y-3">
                @foreach([
                    ['navn', 'Navn(e)', 'text', null],
                    ['co', 'c/o', 'text', null],
                    ['adresse', 'Adresse', 'text', null],
                    ['pnr', 'CPR/CVR', 'text', 'CPR/CVR'],
                ] as [$field, $label, $type, $placeholder])
                    <div>
                        <label class="block text-sm font-medium text-gray-700">{{ $label }}</label>
                        @if($isSearchMode)
                            <input type="{{ $type }}" wire:model.live.debounce.300ms="form.{{ $field }}" wire:keydown.enter="search" @if($placeholder) placeholder="{{ $placeholder }}" @endif class="mt-1 w-full rounded-md border-gray-300" />
                        @else
                            <input type="{{ $type }}" wire:model.lazy="form.{{ $field }}" @if($placeholder) placeholder="{{ $placeholder }}" @endif class="mt-1 w-full rounded-md border-gray-300" />
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="space-y-3">
                @foreach([
                    ['email', 'Mail #1', 'email', 'Mail'],
                    ['email2', 'Mail #2', 'email', 'Mail'],
                    ['tlf', 'Telefon #1', 'text', 'Telefon #1'],
                    ['tlf2', 'Telefon #2', 'text', 'Telefon #2'],
                    ['mobil', 'Telefon #3', 'text', 'Telefon #3'],
                ] as [$field, $label, $type, $placeholder])
                    <div>
                        <label class="block text-sm font-medium text-gray-700">{{ $label }}</label>
                        @if($isSearchMode)
                            <input type="{{ $type }}" wire:model.live.debounce.300ms="form.{{ $field }}" wire:keydown.enter="search" placeholder="{{ $placeholder }}" class="mt-1 w-full rounded-md border-gray-300" />
                        @else
                            <input type="{{ $type }}" wire:model.lazy="form.{{ $field }}" placeholder="{{ $placeholder }}" class="mt-1 w-full rounded-md border-gray-300" />
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="flex flex-col">
                <label class="block text-sm font-medium text-gray-700 mb-1">Bemærkningsfelt vedr. fx kontakt</label>
                @if($isSearchMode)
                    <textarea wire:model.live.debounce.300ms="form.kontakt_bemaerkning" wire:keydown.enter="search" placeholder="TEKST" class="w-full flex-1 rounded-md border-gray-300 min-h-[220px]"></textarea>
                @else
                    <textarea wire:model.lazy="form.kontakt_bemaerkning" placeholder="TEKST" class="w-full flex-1 rounded-md border-gray-300 min-h-[220px]"></textarea>
                @endif
            </div>
        </div>
    </div>
</div>