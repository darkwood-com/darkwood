<x-darkwood.deck transition="fade" lang="fr">
    <x-darkwood.cover date="11 décembre 2026" author="Darkwood">
        <x-slot:title>Un seul effet par message</x-slot:title>
    </x-darkwood.cover>
    <x-darkwood.content label="Darkwood Daily" title="Pourquoi un message revient">
        <p>Un service traite le colis A3. S’il s’arrête avant l’accusé de réception, le transport peut livrer A3 une seconde fois.</p>
        <p><a href="https://symfony.com/doc/current/messenger.html#writing-idempotent-handlers">Symfony Messenger, gestionnaires idempotents</a></p>
    </x-darkwood.content>
    <x-darkwood.content label="Darkwood Daily" title="La clé identifie le même événement">
        <p>Les deux livraisons portent la même clé métier A3. Une contrainte d’unicité persistante protège le registre lorsque deux traitements arrivent en même temps.</p>
        <p><a href="https://symfony.com/doc/current/messenger.html#writing-idempotent-handlers">Consulter l’exemple Symfony</a></p>
    </x-darkwood.content>
    <x-darkwood.content label="Darkwood Daily" title="Trois états dans le registre">
        <p>Un essai en échec reste à reprendre. Une livraison réussie valide la clé. Un nouveau passage avec cette clé devient un doublon.</p>
        <p><a href="https://flow.darkwood.com/docs/getting-started/dispatch-ledger/">Exécuter l’exemple Flow</a></p>
    </x-darkwood.content>
</x-darkwood.deck>
