<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>API Tester</title>
    @livewireStyles
    @include('api-tester::styles')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f6fa; color: #14263d; font: 16px/1.5 system-ui, sans-serif; }
        main { max-width: 74rem; margin: 2rem auto; padding: 0 1rem; }
        main:has(.tester) { max-width: none; margin: 1.25rem auto; padding: 0 clamp(.75rem, 1.1vw, 1.75rem); }
        header, .actions { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
        h1, h2 { margin: 0 0 .75rem; }
        h1 { font-size: 1.8rem; }
        h2 { font-size: 1.15rem; }
        .grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 1rem; }
        .panel { background: white; border: 1px solid #cbd6e2; padding: 1.25rem; border-radius: .75rem; }
        .unlock { max-width: 28rem; margin: 12vh auto; }
        label { display: block; margin: .85rem 0 .2rem; font-weight: 600; }
        input, textarea, select { display: block; width: 100%; color: inherit; background: white; border: 1px solid #8294aa; border-radius: .35rem; padding: .55rem; font: inherit; }
        pre, textarea, code { font-family: ui-monospace, monospace; }
        pre { overflow: auto; margin-bottom: 0; }
        textarea { resize: vertical; }
        button { background: #214f93; color: white; border: 1px solid #214f93; border-radius: .35rem; padding: .5rem .9rem; font: inherit; cursor: pointer; }
        button.secondary { background: white; color: #214f93; }
        button:disabled { opacity: .6; cursor: wait; }
        .submit { margin-top: 1rem; }
        .error { color: #9c241d; }
        :focus-visible { outline: 3px solid #4789e6; outline-offset: 2px; }
        @media (max-width: 48rem) { .grid { grid-template-columns: minmax(0, 1fr); } }
    </style>
</head>
<body>
    <main>@yield('content')</main>
    @livewireScripts
</body>
</html>
