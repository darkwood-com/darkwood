# Navi — environnement PHP commun

Ce répertoire est le socle de développement PHP Darkwood. Il ne lance aucun service et ne lit ni ne copie les sources applicatives dans une dérivation.

## Utilisation

```sh
nix --extra-experimental-features 'nix-command flakes' develop --file ./shell.nix --arg lockFile ./flake.lock
# Outils qualité optionnels
nix --extra-experimental-features 'nix-command flakes' develop --file ./shell.nix --arg lockFile ./flake.lock --arg withQualityTools true
```

`default` et le profil qualité utilisent PHP 8.6.0. La version vient du verrou Nixpkgs, indépendamment de celle du client et du daemon Nix.

Le socle minimal apporte PHP, ses extensions natives par défaut et Composer. Le profil `quality` ajoute Symfony CLI, Castor, PHPStan, Psalm, PHPUnit et PHP-CS-Fixer. Psalm utilise le PHAR officiel vérifié par empreinte. Rector reste fourni par le verrou Composer de `tools/rector`. Les outils isolés sous `tools/` et leurs lockfiles restent prioritaires pour les contrôles propres au projet ; les versions globales ne remplacent pas les contraintes Composer de ces outils. Satis et les exemples préexistants restent des sorties optionnelles : ils ne sont plus requis pour ouvrir le shell minimal.

## Composition dans une card

Dans le même monorepo, importer `shell.nix` depuis le flake de la card et fournir son `pkgs` verrouillé sur la même révision que Navi :

```nix
let mkPhpShell = import ../darkwood-php/src/Darkwood/Component/Navi/tools/env/shell.nix;
in mkPhpShell {
  inherit pkgs;
  extraExtensions = { all, ... }: [ all.mbstring ];
  extraPackages = [ pkgs.nodejs_22 ];
}
```

L'API est aussi exposée par `lib.mkPhpShell` du flake Navi. Un dépôt extérieur doit épingler une révision publiée du composant public Navi existant, avec `?dir=tools/env`, et faire suivre son entrée `nixpkgs` à sa propre révision pour conserver la même révision canonique de runtime. Ne pas enregistrer un chemin absolu `/Users/...` dans un lockfile portable.

Une card peut aussi fournir un `shell.nix` fin appelant ce même constructeur avec `lockFile = ./flake.lock`. `nix --extra-experimental-features 'nix-command flakes' develop --file ./shell.nix` évite de capturer le monorepo applicatif comme source de flake. Le constructeur lit uniquement le lock et récupère sa révision Nixpkgs avec vérification du `narHash` ; il ne transmet aucun répertoire applicatif à Nix. `extraPackages` accepte une liste ou une fonction de `pkgs`.

Paramètres : `pkgs`, `lockFile`, `system`, `extraExtensions`, `extraConfig`, `extraPackages`, `withQualityTools`, `shellHook` et `name`. Pas de source applicative, de secrets ou de liste générique de services. FFmpeg, PostgreSQL, Godot, SDK mobiles et outils ML restent des ajouts explicites de la card concernée.

Les lanceurs Castor utilisent l’entrée native `--file shell.nix --arg lockFile ...`, qui ne capture pas le répertoire comme source de flake. `extraConfig` est réservé aux réglages PHP non sensibles : ne jamais y injecter de credential, car la configuration générée appartient au store lisible.

Dans le shell, Symfony CLI utilise le binaire PHP de Navi via `SYMFONY_CLI_PHP_BINARY_PATH`, y compris avec une autre version installée sur la machine. Le shell neutralise un `PHP_INI_SCAN_DIR` hérité d'un autre PHP. Une extension opérateur peut être ajoutée explicitement via `DARKWOOD_PHP_INI_DIR`. Aucun fichier de configuration système n'est réécrit.

## Profil hors ligne

Pour conserver le shell qualité hors ligne, ajouter
`--profile ~/.local/state/nix/profiles/darkwood-navi` à la commande native
du shell qualité. Cette racine couvre les exécutables du shell, Bash interactif
et la source Nixpkgs du verrou. Le profil référence cette source existante
sans la recopier. Le constructeur ne référence aucune source applicative.

## Sources et sécurité du store

Ne pas utiliser `path:.` pour capturer une application. Ne pas transmettre `self`, `vendor`, `node_modules`, `var`, builds ou données privées à un constructeur de sources. `shell.nix` n'accepte aucune source applicative et ne construit que le runtime.

Le fetcher Git d'un flake copie néanmoins les fichiers suivis nécessaires à sa source ; un secret suivi n'est donc pas protégé par Git. Auditer les fichiers suivis avant évaluation. Un input local de type `path:` n'offre pas le filtrage Git : préférer le composant public épinglé pour les consommateurs externes. Ne jamais placer de secrets dans ce répertoire d'environnement.

Les fichiers Compose existants décrivent un PostgreSQL local optionnel historique. Ils sont conservés pour compatibilité, ne sont jamais démarrés par les shells et ne constituent pas une dépendance des autres cards.

## Politique de versions

PHP 8.6 reste le choix par défaut. Le profil de compatibilité PHP 8.5 se lance depuis ce répertoire avec `nix develop path:.#php85`. La sélection native accepte aussi `php = pkgs.php85;` avec le même jeu de paquets. Les consommateurs
alignent leur révision Nixpkgs sur celle de Navi. Pour changer de révision, mettre à jour le pin dans flake.nix, exécuter `nix flake lock path:.`, puis comparer les empreintes des consommateurs autonomes. Vérifier les deux profils avec `php -m` et `composer diagnose`. Composer provient directement de Nixpkgs. Le retour au verrou et au shell précédents reste possible par Git.

Les projets PHP, Node et Godot utilisent la même révision de `nixpkgs`.
Un shell natif lit le verrou de Navi. Un flake autonome peut conserver son
propre verrou pour fonctionner dans un dépôt exporté ou sur un checkout
partiel. Son entrée directe `nixpkgs` doit reprendre la même révision et le
même `narHash`. Lors d'une mise à jour, modifier d'abord le verrou Navi,
puis mettre à jour les entrées directes des consommateurs dans les deux dépôts.
Les outils spécifiques restent dans leurs projets.

Utiliser `nix develop --file ./shell.nix` pour les shells locaux. Sur VPS-4,
HeroClip et DJ Matyo ciblent `path:./tools/env` et Darkwaar cible
`path:./tools/env/nix`. Ces répertoires contiennent uniquement les fichiers
du flake. Un `nix develop .` depuis une application peut copier le monorepo
Git. Un `path:` ciblant l'application peut aussi copier les fichiers ignorés.

Sur VPS-4, le compte qui exécute les commandes Nix épingle aussi son registre
utilisateur. Avec Nix 2.26, `nix develop --file` peut consulter ce registre
pour lancer Bash, en plus du verrou utilisé pour les paquets du shell.
Depuis le répertoire du verrou de Navi, synchroniser cet alias après une
mise à jour de la révision :

```sh
nix_flags='nix-command flakes'
revision=$(python3 -c 'import json; d=json.load(open("flake.lock")); n=d["nodes"]; print(n[n[d["root"]]["inputs"]["nixpkgs"]]["locked"]["rev"])')
nix --extra-experimental-features "$nix_flags" registry pin nixpkgs "github:NixOS/nixpkgs/$revision"
```
