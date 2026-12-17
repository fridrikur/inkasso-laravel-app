<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8 animate-pulse">
    <h1>Vises ikke?</h1>

    {{-- HEADER SKELETON --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-2">
            <div class="h-6 w-28 bg-slate-200 rounded-full"></div>
            <div class="h-8 w-44 bg-slate-200 rounded-xl"></div>
            <div class="h-4 w-72 bg-slate-100 rounded-lg"></div>
        </div>
        <div class="h-10 w-32 bg-slate-200 rounded-xl"></div>
    </div>

    {{-- SØGEBAR SKELETON --}}
    <div class="bg-white rounded-3xl border border-slate-200/80 p-5 shadow-sm">
        <div class="h-10 w-full bg-slate-100 rounded-xl"></div>
    </div>

    {{-- FILTER-FANER SKELETON --}}
    <div class="flex items-center gap-2 overflow-x-auto pb-2">
        <div class="h-9 w-28 bg-slate-200 rounded-2xl shrink-0"></div>
        <div class="h-9 w-32 bg-slate-200 rounded-2xl shrink-0"></div>
        <div class="h-9 w-32 bg-slate-200 rounded-2xl shrink-0"></div>
        <div class="h-9 w-36 bg-slate-200 rounded-2xl shrink-0"></div>
    </div>

    {{-- DATATABEL SKELETON --}}
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 bg-slate-50/50 flex items-center justify-between">
            <div class="h-4 w-24 bg-slate-200 rounded"></div>
            <div class="h-4 w-32 bg-slate-100 rounded"></div>
        </div>

        <div class="divide-y divide-slate-100">
            @for($i = 0; $i < 8; $i++)
                <div class="px-6 py-4 flex items-center justify-between gap-4">
                    <div class="h-4 w-20 bg-slate-200 rounded"></div>
                    <div class="h-4 w-40 bg-slate-100 rounded"></div>
                    <div class="h-4 w-24 bg-slate-100 rounded"></div>
                    <div class="h-4 w-20 bg-slate-100 rounded"></div>
                    <div class="h-6 w-24 bg-slate-200 rounded-full"></div>
                    <div class="h-8 w-16 bg-slate-100 rounded-xl"></div>
                </div>
            @endfor
        </div>
    </div>

</div>