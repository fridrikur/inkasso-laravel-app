@php
    $gdprStatus = $sag->gdpr_status ?? [];
    $daysLeft = $gdprStatus['days_left'] ?? null;
    $deadline = $sag->gdpr_deadline?->format('d.m.Y');
@endphp

<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50/90 px-4 py-3 text-amber-900 shadow-sm">
    <div class="flex items-start gap-3">
        <div class="mt-0.5 shrink-0 text-amber-600">
            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 5a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 5Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
            </svg>
        </div>

        <div class="flex-1 text-sm">
            <p class="font-semibold text-amber-950">
                GDPR-påmindelse: Sagen udløber snart
            </p>
            <p class="mt-0.5 text-amber-800">
                @if($daysLeft !== null)
                    Der er ca. <strong>{{ $daysLeft }} {{ $daysLeft === 1 ? 'dag' : 'dage' }}</strong> tilbage
                @else
                    Sagen nærmer sig 5-års fristen
                @endif
                @if($deadline)
                    (frist: <strong>{{ $deadline }}</strong>),
                @endif
                før sagen låses og skal anonymiseres eller slettes.
            </p>
        </div>
    </div>
</div>