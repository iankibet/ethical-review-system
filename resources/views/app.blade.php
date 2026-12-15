<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="application-name" content="{{ config('app.name') }}">
    <meta name="description" content="{{ config('app.name') }} administration portal">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }}</title>
    {{-- Brand colours from config/theme.php (validated hex values) --}}
    <style>
        html:root { /* beats tokens.css defaults, which load later */
            --sh-primary: {{ config('theme.primary') }};
            --sh-secondary: {{ config('theme.secondary') }};
            --sh-on-primary: {{ config('theme.on_primary') }};
            --sh-on-secondary: {{ config('theme.on_secondary') }};
        }
    </style>
    {{-- Apply the saved colour mode before first paint (no light flash) --}}
    <script>
        try {
            const mode = localStorage.getItem('sh-color-mode') || 'system';
            if (mode === 'dark' || (mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        } catch (e) {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div id="app"></div>
</body>
</html>
