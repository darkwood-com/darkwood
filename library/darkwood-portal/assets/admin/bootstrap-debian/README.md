# Distribution Debian de Bootstrap 3

L’admin utilise les fichiers Bootstrap 3.4.1 de **Debian Bookworm Security**, version
`3.4.1+dfsg-3+deb12u2`. Cette révision corrige CVE-2024-6485 et CVE-2025-1647.
Le numéro npm local `3.4.1` correspond à l’API Bootstrap requise par
Bootstrap Switch. Le paquet contient le JavaScript et le CSS utilisés, ainsi
que la police Glyphicons. [Suivi de sécurité Debian](https://security-tracker.debian.org/tracker/source-package/twitter-bootstrap3)

Les paquets ont été téléchargés par APT depuis les index signés de Debian.

| Paquet | Version | SHA-256 |
| --- | --- | --- |
| `libjs-bootstrap` | `3.4.1+dfsg-3+deb12u2` | `c2b732105ac8f99948ae242fa1c1a95f0daebd569f4233c997e011ee71bf1229` |
| `fonts-glyphicons-halflings` | `1.009~3.4.1+dfsg-3+deb12u2` | `5a570d64fab14243a277771c9d5493f2b0e0e15e77a04c57caf3f28274d194bf` |

Les fichiers minifiés proviennent de `/usr/share/javascript/bootstrap`. Les
polices sont les cibles des liens du paquet Debian. Le fichier `LICENSE`
reprend la notice Debian. Une mise à jour doit également modifier le chemin
versionné dans Encore et les deux templates admin qui le référencent.
