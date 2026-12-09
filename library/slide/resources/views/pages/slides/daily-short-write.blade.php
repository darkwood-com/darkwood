<x-darkwood.deck transition="fade">
<x-darkwood.cover date="2026-12-06">
    <x-slot:title>Reprendre une écriture partielle</x-slot:title>
</x-darkwood.cover>
<x-darkwood.content title="Compter les octets acceptés" label="01 | Darkwood Daily">
    <p>Le terminal accepte deux octets sur ABCDEF. Le programme conserve le suffixe CDEF.</p>
</x-darkwood.content>
<x-darkwood.content title="Garder la file pendant une pause" label="02 | Darkwood Daily">
    <p>Une tentative acceptant zéro octet laisse CDEF intact. Après trois octets acceptés, il reste F.</p>
</x-darkwood.content>
<x-darkwood.content title="Vérifier l’ordre de sortie" label="03 | Darkwood Daily">
    <p>L’ultime écriture vide la file. Le flux reconstitué est ABCDEF, une fois et dans l’ordre.</p>
</x-darkwood.content>
</x-darkwood.deck>
