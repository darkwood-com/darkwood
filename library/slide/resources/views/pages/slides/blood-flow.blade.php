@php
$frames = json_decode(file_get_contents(resource_path('data/blood-flow.json')),true,flags: JSON_THROW_ON_ERROR);
@endphp
<x-darkwood.deck transition="fade" lang="fr">
@foreach ($frames as $index => $frame)
<x-darkwood.slide :id="'blood-flow-'.($index+1)" variant="content">
<img style="position:absolute;inset:0;width:100%;height:90%;object-fit:contain" src="{{ asset('images/blood-flow/'.$frame['image']) }}" alt="{{ $frame['alt'] }}">
<x-darkwood.footer label="Blood × Flow · 27 décembre 2026" />
</x-darkwood.slide>
@endforeach
</x-darkwood.deck>
