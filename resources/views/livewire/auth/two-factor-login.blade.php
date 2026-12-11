<div class="min-h-screen flex items-center justify-center bg-slate-100 p-4">
    <div class="bg-white rounded-3xl shadow-xl p-8 w-full max-w-md border border-slate-100 space-y-6">
        <div class="text-center space-y-2">
            <div class="mx-auto w-12 h-12 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-2xl">
                {{ $providerType === 'twilio' ? '💬' : '🔐' }}
            </div>

            <h1 class="text-xl font-bold text-slate-900">
                2-Faktor Godkendelse
            </h1>

            <p class="text-xs text-slate-500 leading-relaxed">
                @if ($providerType === 'twilio')
                    Indtast den 6-cifrede kode, som er sendt til dit telefonnummer på SMS.
                @else
                    Indtast den 6-cifrede engangskode fra din Authenticator-app for at fuldføre login.
                @endif
            </p>
        </div>

        @if ($providerType === 'twilio' && $smsResent)
            <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-medium">
                ✓ En ny SMS-kode er sendt.
            </div>
        @endif

        @if ($providerType === 'twilio' && $phoneError)
            <div class="p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium">
                ⚠ {{ $phoneError }}
            </div>
        @endif

        <form wire:submit="verify" class="space-y-4">
            <div>
                <label for="login_2fa_code" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                    {{ $providerType === 'twilio' ? '6-cifret SMS-kode' : '6-cifret kode fra app' }}
                </label>

                <input
                    id="login_2fa_code"
                    type="text"
                    wire:model="code"
                    maxlength="6"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    autofocus
                    class="w-full rounded-xl border border-slate-200 px-4 py-3 text-center text-lg tracking-widest font-mono outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10"
                    placeholder="123456"
                >

                @error('code')
                    <p class="text-xs text-rose-600 font-semibold mt-1.5">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="verify"
                class="w-full py-3 px-4 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white font-bold text-xs rounded-xl transition shadow-sm cursor-pointer"
            >
                Bekræft og log ind
            </button>
        </form>

        @if ($providerType === 'twilio')
            <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-3">
                <span class="text-[11px] text-slate-500">
                    Ikke modtaget koden?
                </span>

                <button
                    type="button"
                    wire:click="resendSms"
                    wire:loading.attr="disabled"
                    wire:target="resendSms"
                    class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 disabled:opacity-60 text-slate-800 font-bold text-xs transition cursor-pointer shrink-0"
                >
                    Send igen
                </button>
            </div>
        @endif
    </div>
</div>