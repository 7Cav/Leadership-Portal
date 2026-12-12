<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title inertia>{{ config('app.name') }}</title>
    {{-- The 7Cav crest (public/assets/cav-shield.png), cut to these sizes in orange (#F36C21). The browser-test server uses a grey set, so its tab is told apart from the live portal's, and the tutorial a blue one (#1100ff). --}}
    @php($base = app()->environment('e2e') ? '/e2e' : '')
    @php($icons = app(\App\Tutorial\TutorialSandbox::class)->entered() ? '/tutorial-icons' : $base)
    {{-- Browsers keep a tab icon by its address, so each link carries the file's version: a redrawn icon shows at once. --}}
    @php($ver = fn (string $set) => '?v='.substr((string) @md5_file(public_path(ltrim($set.'/favicon-32x32.png', '/'))), 0, 8))
    {{-- Both sets ride on each link (data-normal, data-tutorial), so entering or leaving the tutorial swaps the tab icon without a reload (resources/js/lib/favicon.js). --}}
    @foreach ([['icon', 'favicon.ico', ' sizes="48x48"'], ['icon', 'favicon-32x32.png', ' type="image/png" sizes="32x32"'], ['icon', 'favicon-16x16.png', ' type="image/png" sizes="16x16"'], ['apple-touch-icon', 'apple-touch-icon.png', '']] as [$rel, $file, $attrs])
    <link rel="{{ $rel }}"{!! $attrs !!} href="{{ $icons }}/{{ $file }}{{ $ver($icons) }}" data-normal="{{ $base }}/{{ $file }}{{ $ver($base) }}" data-tutorial="/tutorial-icons/{{ $file }}{{ $ver('/tutorial-icons') }}">
    @endforeach
    {{--
      Apply the saved light/dark choice before first paint (Story 1.15), falling back to the OS
      setting. Must run before the stylesheet renders anything, hence inline and synchronous.
      The key matches THEME_STORAGE_KEY in resources/js/composables/useTheme.js. The nonce is what
      lets it run under the content security policy (SetSecurityHeaders, #485).
    --}}
    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            var theme = null;
            try { theme = localStorage.getItem('portal-theme'); } catch (e) {}
            if (theme !== 'light' && theme !== 'dark') {
                theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            document.documentElement.classList.toggle('dark', theme === 'dark');
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body class="font-sans antialiased">
    {{-- @inertia is re-registered in AppServiceProvider so the page JSON can't close its own script tag. --}}
    @inertia
</body>
</html>
