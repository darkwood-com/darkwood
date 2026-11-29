@php
    $frames = json_decode(file_get_contents(resource_path('data/darkwood-weekly-2026-48.json')), true, flags: JSON_THROW_ON_ERROR);
    $media = 'images/darkwood-weekly-2026-48/';
@endphp
<x-darkwood.deck transition="fade" lang="fr">
    <x-darkwood.cover class="weekly-cover" id="weekly-cover" title="Darkwood Weekly — 2026-48"
        subtitle="PHP 8.6 · Symfony 8.2 · Agents IA · Créations" author="Darkwood"
        background="black" date="23–29 novembre 2026">
        <link rel="stylesheet" href="{{ asset($media.'weekly.css') }}">
        <img class="weekly-cover-image" src="{{ asset($media.'cover.jpg') }}" alt="Grille Timebound et créations de l’écosystème Darkwood">
    </x-darkwood.cover>

    @foreach (array_slice($frames, 1, preserve_keys: true) as $index => $frame)
        <x-darkwood.content :class="isset($frame['daily']) ? 'weekly-slide weekly-slide--matrix' : 'weekly-slide'"
            :id="'weekly-'.($index + 1)" :title="$frame['title']"
            :overline="$frame['section']" :page="$index + 1" :pages="count($frames)" label="Darkwood">
            @if (isset($frame['daily']))
                <table class="weekly-matrix">
                    <thead>
                        <tr>
                            <th scope="col">Nov.</th>
                            @foreach ($frame['products'] as $product)
                                <th scope="col">{{ $product }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($frame['daily'] as $row)
                            <tr>
                                <th scope="row">{{ $row[0] }}</th>
                                @foreach (array_slice($row, 1) as $cell)
                                    <td>
                                        @forelse ($cell as [$name, $url])
                                            <a class="weekly-matrix-link" href="{{ $url }}">{{ $name }}</a>
                                        @empty
                                            —
                                        @endforelse
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if (isset($frame['note']))
                    <div class="weekly-note">{{ $frame['note'] }}</div>
                @endif
            @elseif (isset($frame['packages']))
                <dl class="weekly-packages">
                    @foreach ($frame['packages'] as [$name, $slug, $role])
                        <div>
                            <dt>
                                @if (in_array($slug, ['darkwood-bundle', 'navi', 'flow'], true))
                                    <img src="{{ asset($media.$slug.'.svg') }}" alt="">
                                @endif
                                <a href="https://packagist.org/packages/darkwood/{{ $slug }}">{{ $name }}</a>
                            </dt>
                            <dd>{{ $role }}</dd>
                        </div>
                    @endforeach
                </dl>
            @else
                @if (isset($frame['stats']))
                    <dl class="weekly-stats">
                        @foreach ($frame['stats'] as [$value, $label])
                            <div><dt>{{ $value }}</dt><dd>{{ $label }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                <div @class(['weekly-with-image' => isset($frame['image'])])>
                    <div>
                        <ul class="weekly-points">
                            @foreach ($frame['points'] as $point)
                                <li>{{ $point }}</li>
                            @endforeach
                        </ul>
                        @if (isset($frame['code']))
                            <pre class="weekly-code"><code>{{ $frame['code'] }}</code></pre>
                        @endif
                        @if (isset($frame['links']))
                            <nav aria-label="Sources et liens" class="weekly-links">
                                @foreach ($frame['links'] as [$label, $href])
                                    <a href="{{ $href }}">{{ $label }}</a>
                                @endforeach
                            </nav>
                        @endif
                    </div>
                    @if (isset($frame['image']))
                        <figure class="weekly-figure">
                            <img src="{{ asset($media.$frame['image']) }}" alt="{{ $frame['alt'] }}">
                        </figure>
                    @endif
                </div>
            @endif
        </x-darkwood.content>
    @endforeach
</x-darkwood.deck>
