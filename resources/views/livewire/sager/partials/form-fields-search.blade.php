@include('livewire.sager.partials.form-fields-layout', [
    'form' => $form,
    'selectOptions' => $selectOptions ?? [],
    'isSearchMode' => true,
    'kreditorSuggestions' => [],
    'showKreditorDropdown' => false,
    'showByDropdown' => false,
    'bySuggestions' => [],
])