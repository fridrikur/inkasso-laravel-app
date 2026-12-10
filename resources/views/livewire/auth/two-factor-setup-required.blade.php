<div class="min-h-screen flex items-center justify-center bg-slate-100 p-4">
    <div class="bg-white rounded-3xl shadow-xl p-8 w-full max-w-lg border border-slate-100 space-y-6">
        <div class="text-center space-y-2">
            <div class="mx-auto w-12 h-12 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-2xl">
                {{ $providerType === 'twilio' ? '💬' : '📱' }}
            </div>

            <h1 class="text-xl font-bold text-slate-900">
                2-Faktor Login påkrævet
            </h1>

            <p class="text-xs text-slate-500 leading-relaxed">
                Din rolle kræver 2-faktor godkendelse for at tilgå systemet. Følg anvisningerne herunder for at fuldføre opsætningen.
            </p>
        </div>

        @if (session()->has('status'))
            <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-medium">
                ✓ {{ session('status') }}
            </div>
        @endif

        {{-- TOTP / AUTHENTICATOR APP --}}
        @if ($providerType === 'totp')
            <div class="flex flex-col items-center justify-center p-4 bg-slate-50 rounded-2xl border border-slate-200/80 space-y-3">
                <div class="p-3 bg-white rounded-xl shadow-xs border border-slate-200">
                    @if ($twoFactorSecret && ! blank($user->two_factor_secret))
                        @php
                            $qrSvg = null;

                            if (! empty($twoFactorSecret)) {
                                try {
                                    $company = urlencode(config('app.name', 'App'));
                                    $account = urlencode($user->email ?? $user->name ?? 'bruger');
                                    $otpauthUrl = "otpauth://totp/{$company}:{$account}?secret={$twoFactorSecret}&issuer={$company}";

                                    $renderer = new \BaconQrCode\Renderer\ImageRenderer(
                                        new \BaconQrCode\Renderer\RendererStyle\RendererStyle(192),
                                        new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
                                    );
                                    $qrSvg = (new \BaconQrCode\Writer($renderer))->writeString($otpauthUrl);
                                } catch (\Throwable $e) {
                                    $qrSvg = null;
                                }
                            }
                        @endphp

                        @if ($qrSvg)
                            {!! $qrSvg !!}
                        @else
                            <p class="text-xs text-rose-600 font-medium p-4 text-center">
                                Kunne ikke generere QR-kode. Prøv at nulstille 2FA eller genindlæse siden.
                            </p>
                        @endif
                    @else
                        <p class="text-xs text-amber-600 font-medium p-4 text-center">
                            Genererer 2FA nøgle...
                        </p>
                    @endif
                </div>

                <p class="text-[11px] text-slate-500 text-center">
                    Scan QR-koden med din Authenticator-app (f.eks. Google Authenticator eller Microsoft Authenticator).
                </p>

                @if ($twoFactorSecret)
                    <div class="text-center">
                        <span class="text-[10px] uppercase tracking-wider text-slate-400 block">Manuel opsætningsnøgle</span>
                        <code class="text-xs font-mono font-semibold text-slate-700 select-all">{{ $twoFactorSecret }}</code>
                    </div>
                @endif
            </div>

            <form wire:submit="confirm" class="space-y-4">
                <div>
                    <label for="totp_code" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Indtast 6-cifret kode fra app
                    </label>

                    <input
                        id="totp_code"
                        type="text"
                        wire:model="code"
                        maxlength="6"
                        inputmode="numeric"
                        autocomplete="one-time-code"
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
                    wire:target="confirm"
                    class="w-full py-3 px-4 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white font-bold text-xs rounded-xl transition shadow-sm cursor-pointer"
                >
                    Aktiver 2-Faktor Login
                </button>
            </form>

        {{-- TWILIO SMS --}}
        @else
            <div class="space-y-4">
                <div>
                    <label for="setup_phone" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Mobilnummer til SMS-kode
                    </label>

                    <div class="flex gap-2">
                        <input
                            id="setup_phone"
                            type="text"
                            wire:model="phone"
                            class="flex-1 rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs font-mono outline-none focus:border-indigo-500"
                            placeholder="+4512345678"
                        >

                        <button
                            type="button"
                            wire:click="sendSmsCode"
                            wire:loading.attr="disabled"
                            wire:target="sendSmsCode"
                            class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-60 text-white font-bold text-xs transition cursor-pointer shrink-0"
                        >
                            {{ $smsSent ? 'Send igen' : 'Send kode' }}
                        </button>
                    </div>

                    @error('phone')
                        <p class="text-xs text-rose-600 font-semibold mt-1.5">
                            {{ $message }}
                        </p>
                    @enderror

                    @if ($smsSent)
                        <p class="text-[11px] text-emerald-700 font-medium mt-1.5">
                            SMS-kode sendt ({{ $phone }}). Indtast koden nedenfor.
                        </p>
                    @endif
                </div>

                <form wire:submit="confirm" class="space-y-4">
                    <div>
                        <label for="sms_code" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Indtast 6-cifret SMS-kode
                        </label>

                        <input
                            id="sms_code"
                            type="text"
                            wire:model="code"
                            maxlength="6"
                            inputmode="numeric"
                            autocomplete="one-time-code"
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
                        wire:target="confirm"
                        class="w-full py-3 px-4 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white font-bold text-xs rounded-xl transition shadow-sm cursor-pointer"
                    >
                        Bekræft og aktiver 2FA
                    </button>
                </form>
            </div>
        @endif
    </div>
</div>