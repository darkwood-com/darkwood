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
<!-- GitHub mark from Font Awesome Free 5.11.2 by Fonticons, Inc. https://fontawesome.com/license/free (CC BY 4.0) -->
<a href="https://darkwood.com/changelog/slide" target="_blank" rel="noopener noreferrer">Changelog</a>
<a class="dw-header-action dw-header-icon-button" href="https://github.com/darkwood-com/darkwood" target="_blank" rel="noopener noreferrer" aria-label="Community and feedback on GitHub" title="Community and feedback on GitHub">
    <svg aria-hidden="true" focusable="false" width="18" height="18" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 496 512"><path d="M165.9 397.4c0 2-2.3 3.6-5.2 3.6-3.3.3-5.6-1.3-5.6-3.6 0-2 2.3-3.6 5.2-3.6 3-.3 5.6 1.3 5.6 3.6zm-31.1-4.5c-.7 2 1.3 4.3 4.3 4.9 2.6 1 5.6 0 6.2-2s-1.3-4.3-4.3-5.2c-2.6-.7-5.5.3-6.2 2.3zm44.2-1.7c-2.9.7-4.9 2.6-4.6 4.9.3 2 2.9 3.3 5.9 2.6 2.9-.7 4.9-2.6 4.6-4.6-.3-1.9-3-3.2-5.9-2.9zM244.8 8C106.1 8 0 113.3 0 252c0 110.9 69.8 205.8 169.5 239.2 12.8 2.3 17.3-5.6 17.3-12.1 0-6.2-.3-40.4-.3-61.4 0 0-70 15-84.7-29.8 0 0-11.4-29.1-27.8-36.6 0 0-22.9-15.7 1.6-15.4 0 0 24.9 2 38.6 25.8 21.9 38.6 58.6 27.5 72.9 20.9 2.3-16 8.8-27.1 16-33.7-55.9-6.2-112.3-14.3-112.3-110.5 0-27.5 7.6-41.3 23.6-58.9-2.6-6.5-11.1-33.3 2.6-67.9 20.9-6.5 69 27 69 27 20-5.6 41.5-8.5 62.8-8.5s42.8 2.9 62.8 8.5c0 0 48.1-33.6 69-27 13.7 34.7 5.2 61.4 2.6 67.9 16 17.7 25.8 31.5 25.8 58.9 0 96.5-58.9 104.2-114.8 110.5 9.2 7.9 17 22.9 17 46.4 0 33.7-.3 75.4-.3 83.6 0 6.5 4.6 14.4 17.3 12.1C428.2 457.8 496 362.9 496 252 496 113.3 383.5 8 244.8 8zM97.2 352.9c-1.3 1-1 3.3.7 5.2 1.6 1.6 3.9 2.3 5.2 1 1.3-1 1-3.3-.7-5.2-1.6-1.6-3.9-2.3-5.2-1zm-10.8-8.1c-.7 1.3.3 2.9 2.3 3.9 1.6 1 3.6.7 4.3-.7.7-1.3-.3-2.9-2.3-3.9-2-.6-3.6-.3-4.3.7zm32.4 35.6c-1.6 1.3-1 4.3 1.3 6.2 2.3 2.3 5.2 2.6 6.5 1 1.3-1.3.7-4.3-1.3-6.2-2.2-2.3-5.2-2.6-6.5-1zm-11.4-14.7c-1.6 1-1.6 3.6 0 5.9 1.6 2.3 4.3 3.3 5.6 2.3 1.6-1.3 1.6-3.9 0-6.2-1.4-2.3-4-3.3-5.6-2z"/></svg>
</a>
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
