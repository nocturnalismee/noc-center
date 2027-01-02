@extends('layouts.guest')

@section('title', 'Sign in — '.config('app.name'))

@inject('turnstile', 'App\Services\Turnstile')

@section('content')
    @php($turnstileEnabled = $turnstile->enabled())

    <h1 class="text-[24px] font-semibold leading-8 tracking-[-0.01em] text-text">Sign in</h1>
    <p class="mt-1 text-[13.5px] text-text-sub">Use your NOC Center account to continue.</p>

    @if ($errors->any())
        <div
            class="mt-5 rounded-control border border-critical/40 bg-critical/5 px-3 py-2.5"
            role="alert"
            data-error-summary
            tabindex="-1"
            x-data
            x-init="$nextTick(() => $el.focus())"
        >
            <ul class="space-y-1 text-[13px] text-critical">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-5">
        @csrf

        <div>
            <label for="email" class="field-label">Email</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email') }}"
                required
                @if (! $errors->any()) autofocus @endif
                autocomplete="username"
                class="field"
                aria-describedby="{{ $errors->has('email') ? 'email-error' : '' }}"
            >
            @error('email')
                <p id="email-error" class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="field-label">Password</label>
            <div class="relative" data-password-field>
                <input
                    id="password"
                    name="password"
                    type="password"
                    required
                    autocomplete="current-password"
                    class="field pr-11"
                    aria-describedby="{{ $errors->has('password') ? 'password-error' : '' }}"
                >
                <button
                    type="button"
                    data-password-toggle
                    aria-pressed="false"
                    aria-label="Show password"
                    class="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-control text-text-muted hover:text-text"
                >
                    <x-heroicon-o-eye class="h-4 w-4" />
                </button>
            </div>
            @error('password')
                <p id="password-error" class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-between gap-4">
            <label for="remember" class="flex min-h-11 cursor-pointer items-center gap-2 text-[13px] text-text-sub">
                <input
                    id="remember"
                    name="remember"
                    type="checkbox"
                    value="1"
                    class="h-4 w-4 rounded border-border-strong accent-text"
                >
                Remember this device
            </label>

            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="text-[13px] text-focus hover:underline">Forgot password?</a>
            @endif
        </div>

        @if ($turnstileEnabled)
            <div role="group" aria-label="Security verification">
                <div
                    class="cf-turnstile"
                    data-sitekey="{{ $turnstile->siteKey() }}"
                    data-theme="auto"
                    data-callback="nocTurnstileSuccess"
                    data-error-callback="nocTurnstileError"
                ></div>
                <p id="turnstile-client-error" class="mt-1.5 text-[12px] text-critical" role="alert" hidden>Security check failed. Refresh the page and try again.</p>
                @error('cf-turnstile-response')
                    <p id="turnstile-error" class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <button type="submit" class="primary-button h-11 w-full">Sign in</button>
    </form>
@endsection

@if ($turnstileEnabled)
    @push('scripts')
        <script nonce="{{ $cspNonce }}">
            window.nocTurnstileSuccess = function () {
                var error = document.getElementById('turnstile-client-error');
                if (error) error.hidden = true;
            };
            window.nocTurnstileError = function () {
                var error = document.getElementById('turnstile-client-error');
                if (error) error.hidden = false;
                return true;
            };
        </script>
        <script
            src="https://challenges.cloudflare.com/turnstile/v0/api.js"
            async
            defer
            nonce="{{ $cspNonce }}"
        ></script>
    @endpush
@endif
