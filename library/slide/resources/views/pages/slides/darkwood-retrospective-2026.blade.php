@php
    $deck = json_decode(file_get_contents(resource_path('data/darkwood-retrospective-2026.json')), true, flags: JSON_THROW_ON_ERROR);
    $media = 'images/darkwood-retrospective-2026/';
    $pageCount = count($deck['months']) + 4;
@endphp

<x-darkwood.deck transition="fade" lang="fr">
    <x-darkwood.cover id="retrospective-cover" class="retrospective-cover" title="Darkwood en 2026"
        subtitle="Des premières expérimentations aux projets jouables" author="@matyo91"
        background="black" date="Bilan au 12 décembre 2026">
        <link rel="stylesheet" href="{{ asset($media.'retrospective.css') }}">
        <a class="retrospective-cover-visual" href="{{ $deck['cover']['url'] }}">
            <img src="{{ asset($media.$deck['cover']['file']) }}" alt="{{ $deck['cover']['alt'] }}">
        </a>
    </x-darkwood.cover>

    <x-darkwood.content id="retrospective-figures" title="Trois chiffres pour l’année"
        overline="Bilan arrêté au 12 décembre" :page="2" :pages="$pageCount">
        <dl class="retrospective-figures">
            <div>
                <dt><a href="https://blog.darkwood.com/sitemap.xml">944</a></dt>
                <dd>articles distincts depuis le 1er janvier, toutes langues confondues</dd>
            </div>
            <div>
                <dt><a href="https://darkwaar.com/games">101</a></dt>
                <dd>jeux et prototypes publics sur Darkwaar, hors collection et Knotwild</dd>
            </div>
            <div>
                <dt><a href="https://darkwoodcom.itch.io/knotwild-the-next-adventure">88</a></dt>
                <dd>salles dans la bêta Web de Knotwild, dont 18 secrètes</dd>
            </div>
        </dl>
    </x-darkwood.content>

    @foreach ($deck['months'] as $index => $month)
        <x-darkwood.content :id="'retrospective-month-'.($index + 1)" :title="$month['title']"
            :overline="$month['month']" :page="$index + 3" :pages="$pageCount">
            <div class="retrospective-layout">
                <div>
                    <ul class="retrospective-points">
                        @foreach ($month['points'] as $point)
                            <li>{{ $point }}</li>
                        @endforeach
                    </ul>
                    @if ($month['links'] !== [])
                        <nav aria-label="Pour aller plus loin" class="retrospective-links">
                            @foreach ($month['links'] as $link)
                                <a href="{{ $link['url'] }}">{{ $link['label'] }}</a>
                            @endforeach
                        </nav>
                    @endif
                </div>
                <div @class(['retrospective-media', 'retrospective-media--pair' => count($month['images']) > 1])>
                    @foreach ($month['images'] as $image)
                        <a href="{{ $image['url'] }}">
                            <img src="{{ asset($media.$image['file']) }}" alt="{{ $image['alt'] }}">
                        </a>
                    @endforeach
                </div>
            </div>
        </x-darkwood.content>
    @endforeach

    <x-darkwood.content id="retrospective-2027" title="Ce que je veux éprouver en 2027"
        :page="$pageCount - 1" :pages="$pageCount">
        <ul class="retrospective-points">
            <li>Faire essayer un puzzle tactique court dans Darkwaar et observer ce que les joueurs comprennent avant de donner un ordre.</li>
            <li>Comparer une tâche récurrente de Navi exécutée localement et via API, sur les mêmes exemples.</li>
            <li>Continuer à fixer les critères de validation avant de déléguer, puis vérifier le résultat dans les conditions d’usage.</li>
        </ul>
    </x-darkwood.content>

    <x-darkwood.content id="retrospective-sources" title="À lire et à essayer"
        :page="$pageCount" :pages="$pageCount">
        <ul class="retrospective-points retrospective-sources">
            <li><a href="https://blog.darkwood.com/fr/article/knotwild-the-next-adventure-creer-une-aventure-independante-avec-godot-et-l-ia">Knotwild, l’article avec le jeu intégré</a></li>
            <li><a href="https://apps.darkwood.com/media/apps/projects/hellcats-over-the-pacific/releases/7a689e4c9-native/index.html">Hellcats, la démo Godot</a></li>
            <li><a href="https://heroclip.darkwood.com/clips/forest-of-signals-long">Forest of Signals, les huit scènes du storyboard</a></li>
            <li><a href="https://symfony.com/hackathon/projects/darkwood-mcp-experience">Darkwood MCP Experience, la démo du hackathon</a></li>
            <li><a href="https://github.com/darkwood-com/darkwood">Les sources publiques de Darkwood</a></li>
        </ul>
    </x-darkwood.content>
</x-darkwood.deck>
