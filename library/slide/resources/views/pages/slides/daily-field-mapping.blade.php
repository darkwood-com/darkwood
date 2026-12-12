<x-darkwood.deck transition="fade" lang="fr">
    <x-darkwood.cover date="12 décembre 2026" author="Darkwood">
        <x-slot:title>Quand les champs changent de nom</x-slot:title>
    </x-darkwood.cover>
    <x-darkwood.content label="Darkwood Daily" title="Un champ change de nom">
        <p>Une source envoie raw_label. Le modèle public expose label. Une règle de correspondance nomme chaque champ.</p>
        <p><a href="https://symfony.com/doc/current/object_mapper.html">Documentation Symfony Object Mapper</a></p>
    </x-darkwood.content>
    <x-darkwood.content label="Darkwood Daily" title="Le sens inverse a sa propre règle">
        <p>Décidez séparément quel champ le modèle doit lire et quel champ il doit exposer. Un renommage de sortie peut masquer une règle d’entrée.</p>
        <p><a href="https://github.com/symfony/symfony/pull/69308">Proposition de correctif Symfony</a></p>
    </x-darkwood.content>
    <x-darkwood.content label="Darkwood Daily" title="Un champ peut être absent ou nul">
        <p>Une clé absente indique que l’entrée ne contient pas le champ. Une clé présente avec une valeur nulle peut représenter un choix explicite.</p>
        <p><a href="https://flow.darkwood.com/docs/getting-started/field-mapping/">Exécuter l’exemple Flow</a></p>
    </x-darkwood.content>
</x-darkwood.deck>
