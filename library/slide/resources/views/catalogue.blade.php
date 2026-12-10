<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $selected['title'] }} — Slide</title>
    @vite(['resources/css/app.css', 'resources/css/catalogue.css', 'resources/js/catalogue.js'])
</head>
<body class="dw-product sw-library theme-light">
<a class="library-skip" href="#presentation"><span data-dw-text="skip">Skip to the presentation</span></a>
<header class="library-header dw-navbar dw-header-row">
    <a class="library-brand" href="{{ route('home') }}" aria-label="Slide — home" data-dw-aria-label="home"><span class="library-logo"><img src="/darkwood/logos/dw512x512-uni-dark.png" width="32" height="32" alt="Darkwood"></span></a>
    <span class="library-section-label"><span data-dw-text="presentations">Presentations</span></span>
    <div class="library-actions dw-header-actions">
        <div id="library-language" class="dw-header-actions"></div>
        <button id="theme-switcher" class="dw-header-action dw-theme-toggle" type="button" aria-label="Change theme" data-dw-aria-label="theme" title="Change theme"><span id="theme-icon" aria-hidden="true"></span></button>
        <button id="library-menu" class="dw-header-action dw-header-icon-button" type="button" aria-expanded="false" aria-controls="library-sidebar" aria-label="Open presentations" data-dw-aria-label="open_menu"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path class="menu-open" d="M3 6h18M3 12h18M3 18h18"/><path class="menu-close" d="m6 6 12 12M18 6 6 18"/></svg></button>
    </div>
</header>
<div class="library-layout">
    <aside id="library-sidebar" class="library-sidebar dw-navigation" aria-label="Presentation library" data-dw-aria-label="library">
        <h2><span data-dw-text="presentations">Presentations</span> <span>{{ count($presentations) }}</span></h2>
        <nav aria-label="Choose a presentation" data-dw-aria-label="choose"><ul class="dw-nav-tabs">
        @foreach ($presentations as $presentation)
            <li data-presentation-id="{{ $presentation['id'] }}">
                <a href="{{ route('home', ['presentation' => $presentation['source_slug']]) }}" data-deck-url="{{ route('slidewire.'.$presentation['source_slug']) }}" data-title="{{ $presentation['title'] }}" @if($selected['id'] === $presentation['id']) aria-current="page" @endif><span>{{ $presentation['title'] }}</span><small>{{ $presentation['source_slug'] }}</small></a>
            </li>
        @endforeach
        </ul></nav>
    </aside>
    <main id="presentation" class="library-main" tabindex="-1">
        <div class="library-heading"><div><p><span data-dw-text="darkwood_library">Darkwood library</span></p><h1 id="deck-title">{{ $selected['title'] }}</h1></div><a id="deck-direct" href="{{ route('slidewire.'.$selected['source_slug']) }}" target="_blank" rel="noopener"><span data-dw-text="open_separately">Open presentation in a new tab</span> <span aria-hidden="true">↗</span></a></div>
        <div class="library-player"><iframe id="deck-player" src="{{ route('slidewire.'.$selected['source_slug']) }}" title="{{ $selected['title'] }} — Slide presentation" allow="fullscreen" allowfullscreen></iframe></div>
        <p class="library-hint"><span data-dw-text="hint">Use the slide controls or click in the player to navigate with the keyboard.</span></p>
        <p id="library-announcement" class="library-sr" aria-live="polite"></p>
    </main>
</div>
<footer class="dw-site-footer">
    <div class="dw-site-footer__inner dw-product-footer">
        <div class="dw-identity">
            <a class="dw-identity__link" href="https://darkwood.com/contact" data-dw-text="contact">Contact</a>
            <a class="dw-identity__link" href="https://darkwood.com/legal-mentions" data-dw-text="legal_mentions">Legal mentions</a>
            <a class="dw-identity__link" href="https://darkwood.com/">
                <img class="library-footer-logo" src="/darkwood/logos/dw512x512-uni-dark.png" width="24" height="24" alt="Darkwood">
            </a>
        </div>
    </div>
</footer>
</body>
</html>
