# Lecteurs Darkwood dans un article

Insérez un bloc de code nommé `darkwood-embed` dans le Markdown de la note Joplin. Ajoutez un lien Markdown ordinaire après chaque bloc pour que la note reste consultable directement dans Joplin.

````markdown
```darkwood-embed
{"type":"game","url":"https://darkwaar.com/games/prime-lanterns","title":"Prime Lanterns","cover":"https://darkwaar.com/assets/docs/blog/prime-lanterns/images/promotional-2HIpfG-.png"}
```

[Jouer sur Darkwaar](https://darkwaar.com/games/prime-lanterns)
````

````markdown
```darkwood-embed
{"type":"clip","url":"https://heroclip.darkwood.com/clips/01a20241-c293-748f-9dd4-ccfead5f65d8","title":"Les nombres invisibles","orientation":"portrait","cover":"https://heroclip.darkwood.com/media/clips/les-nombres-invisibles/thumbnail.jpg"}
```

[Regarder sur HeroClip](https://heroclip.darkwood.com/clips/01a20241-c293-748f-9dd4-ccfead5f65d8)
````

````markdown
```darkwood-embed
{"type":"set","url":"https://djmatyo91.darkwood.com/sets/01a20241-c177-7ce9-a9a8-af260e305622","title":"Prime Frequencies","cover":"https://djmatyo91.darkwood.com/covers/prime-frequencies.svg"}
```

[Écouter sur DJ Matyo](https://djmatyo91.darkwood.com/sets/01a20241-c177-7ce9-a9a8-af260e305622)
````

````markdown
```darkwood-embed
{"type":"map","url":"https://geo.darkwood.com/maps/population-europe-2025","title":"Population au 1ᵉʳ janvier 2025","cover":"https://geo.darkwood.com/covers/population-europe-2025.svg"}
```

[Consulter la carte et le tableau sur Geo](https://geo.darkwood.com/maps/population-europe-2025)
````

Le titre, le type et l’URL sont requis. Le titre est limité à 160 caractères et la description facultative à 320 caractères. Les jeux, cartes et workflows utilisent un identifiant canonique. Les clips et sets utilisent leur UUID. Le Markdown est rendu avec CommonMark.

| Type | Produit | URL publique |
|---|---|---|
| `blog-article` | Darkwood Blog | Identifiant numérique public, par exemple `{"type":"blog-article","id":771}` |
| `game-runtime` | Darkwaar | `https://darkwaar.com/game-runtime/<slug>/<version>/index.html` |
| `game` | Darkwaar | `https://darkwaar.com/games/<slug>` |
| `clip` | HeroClip | `https://heroclip.darkwood.com/clips/<uuid>` |
| `set` | DJ Matyo | `https://djmatyo91.darkwood.com/sets/<uuid>` |
| `workflow` | Uniflow | `https://uniflow.io/feed/public/<slug>` |
| `map` | Geo | `https://geo.darkwood.com/maps/<slug>` (ou `/cards/<slug>`) |
| `job` | Darkwood Job | `https://job.darkwood.com/offers/<id>/<slug>` |
| `itch` | itch.io | `https://<compte>.itch.io/<jeu>` avec `upload_id` numérique vérifié |
| `youtube` | YouTube | `https://www.youtube.com/watch?v=<video-id>` |
| `slide` | Darkwood Slide | `https://slide.darkwood.com/?presentation=<slug>` |
| `page` | Darkwood Page | `https://page.darkwood.com/cards/<slug>/` |
| `flow` | Flow | `https://flow.darkwood.com/docs/<section>/<slug>/` |

Chaque carte propose un bouton de consultation sur place et un lien indépendant vers la publication originale. Pour Blog, renseigner uniquement le type et l’identifiant. Portal résout le titre et la destination dans la langue de lecture, avec repli en anglais. Le lecteur `?reader=1` vérifie de nouveau la visibilité et affiche le Markdown public sans HTML brut, commentaires ni contenu premium. Le lien direct conserve le rendu complet de l’article.

Une carte `flow` ouvre la documentation publique de l’exemple. Elle utilise le logo Flow et accepte une description facultative. L’URL se termine par un slash et exclut les paramètres et fragments.

### Slide et Page

````markdown
```darkwood-embed
{"type":"slide","title":"Laravel Pipeline & Darkwood Flow","url":"https://slide.darkwood.com/?presentation=laravel-pipeline-flow","description":"Une comparaison des pipelines Laravel et Darkwood Flow.","slide_count":19}
```
````

````markdown
```darkwood-embed
{"type":"page","title":"Advent of Code","url":"https://page.darkwood.com/cards/content-adventofcode/","description":"Consulter les implémentations, la progression et les publications de Darkwood.","cover":"https://page.darkwood.com/assets/mark.svg","kind":"content","status":"working","topics":["algorithms","php","rust"]}
```
````

Le registre Slide (`library/slide/resources/presentations.json`) fournit le slug et le compilateur de ce catalogue calcule `slide_count` (entier positif facultatif). Pour Page, recopier `kind`, `status` et les sujets depuis [le catalogue public](https://page.darkwood.com/data/cards.json), généré à partir de `tags.json`. Les valeurs autorisées de type et de statut suivent `tags.schema.json`. Jusqu’à huit sujets canoniques sont affichés. Les métadonnées sont renseignées à la rédaction et restent dans la note, sans requête de catalogue au rendu.

La couverture facultative doit être un fichier PNG, JPEG, WebP ou SVG publié sur le même produit, sous `/images/` pour Slide ou `/assets/` pour Page. Le logo du produit reste visible dans l’en-tête avec ou sans couverture. Les champs facultatifs absents ou invalides sont masqués. Chaque carte conserve son titre et un lien direct utilisable au clavier et sans JavaScript. Le texte et les métadonnées s’adaptent à la largeur disponible sur ordinateur, tablette et mobile. Le diaporama peut également se consulter sur place.

### Identité visuelle des produits

Portal résout automatiquement le logo de l’en-tête à partir du type de bloc. Le nom reste un texte accessible et le logo est décoratif. Le logo et la couverture de la contribution occupent des zones distinctes. Les blocs existants et la génération Navi gardent la même syntaxe. Le champ `cover` désigne uniquement le visuel de la contribution. Si le logo est absent ou indisponible, le nom reste visible et aucun pictogramme d’image cassée ne s’affiche.

| Type | Logo canonique |
|---|---|
| `game` | `darkwaar.svg` |
| `clip` | `heroclip.svg` |
| `set` | `djmatyo.svg` |
| `workflow` | `uniflow.svg` |
| `map` | `geo.svg` |
| `job` | `job.svg` |
| `slide` | `slide.svg` |
| `flow` | `flow.svg` |
| `page` | [Marque publique du catalogue Page](https://page.darkwood.com/assets/mark.svg) |
| `youtube` | Lecteur YouTube externe, avec son interface intégrée |

Les SVG Darkwood sont dans `DarkwoodBundle/assets/images/products/` et sont servis avec leur version par l’Asset Mapper de Portal, comme les logos du pied de page. Pour enregistrer un nouveau produit, ajouter son type et ses règles d’URL dans `DarkwoodEmbedExtension`, l’associer à son SVG existant dans `PRODUCT_ICONS`, puis appeler `productHeader()` dans son chemin de rendu. Vérifier la résolution de l’asset et le rendu avec et sans couverture.

Les URL Slide n’acceptent que le paramètre `presentation`. Page exige le slash final. Les deux refusent les fragments, ports et identifiants de connexion. Les lecteurs Slide, Page et Flow chargent uniquement les URL validées au clic. Un bloc avec un titre ou une URL invalide reste un bloc de code.

Portal ouvre le lecteur à la demande, en 9:16 pour les jeux et 16:9 pour les clips par défaut. Le champ `orientation` accepte `portrait` ou `landscape`. Le lecteur audio utilise une zone compacte. Fermer un lecteur arrête la lecture en retirant l’iframe. Le lien original reste disponible si JavaScript est désactivé, et si le lecteur ou le média est indisponible.

Les articles utilisant ces blocs sont rendus comme du Markdown de données, avec HTML brut retiré, liens à schéma risqué désactivés et sans interpolation Twig. Les publications historiques sans bloc utilisent leur chemin de rendu existant. Les URL de lecteur sont construites par Portal. Aucun attribut HTML de la note n’est transmis à l’iframe. La CSP autorise uniquement les lecteurs déjà pris en charge. Elle inclut Blog, Slide, le catalogue Page et la documentation Flow. Le lecteur vidéo est sandboxé sans scripts. Godot et le rejeu audio utilisent leurs scripts de produit. Le jeu autorise seulement les connexions vers son export, ce qui bloque l’accès aux API de session depuis le lecteur.

Les vidéos pédagogiques YouTube, articles scientifiques, PDF et posts X peuvent rester des liens Markdown. Les plans de mixage et fichiers audio du DJ restent ceux de la publication. Le lecteur intégré évite les commandes du studio et le téléchargement initial des fichiers pour dessiner des waveforms.
