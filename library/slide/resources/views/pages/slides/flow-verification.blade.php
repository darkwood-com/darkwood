@php
$frames = json_decode(file_get_contents(resource_path('data/flow-verification.json')),true,flags: JSON_THROW_ON_ERROR);
@endphp
<x-darkwood.deck transition="fade" lang="fr">
@foreach ($frames as $index => $frame)
<x-darkwood.slide :id="'flow-'.($index+1)" variant="content">
<img style="position:absolute;inset:0;width:100%;height:90%;object-fit:contain" src="{{ asset('images/flow-verification/'.$frame['image']) }}" alt="{{ $frame['title'] }}">
<x-darkwood.footer label="Flow · 20 décembre 2026" />
</x-darkwood.slide>
@endforeach
</x-darkwood.deck>
