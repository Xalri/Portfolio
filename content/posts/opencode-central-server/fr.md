Depuis trois semaines je bosse sur un fork privé d'opencode. Le premier commit date du 11 novembre. Aujourd'hui j'en ai 182 à moi, par-dessus les 22 000 et quelques qui étaient déjà là. Le fork ajoute une seule chose : un serveur central auquel l'opencode de chaque machine se connecte, du coup mes conversations apparaissent dans une interface web et une app mobile au lieu d'un terminal par machine.

## Le relais

Central, c'est un petit serveur avec un fichier SQLite. Chaque instance d'opencode ouvre un seul WebSocket sortant vers lui, donc rien sur les machines n'a besoin d'être joignable depuis internet. Deux commandes pour tout mettre en place :

```
opencode connect https://<central>
opencode rc
```

`connect` demande un mot de passe et retient la machine. `rc` tourne en démon, garde le lien ouvert et affiche un lien de connexion avec un QR code. Le lien ne marche qu'une fois et expire au bout de 5 minutes. Ensuite on a un cookie de 30 jours.

Le premier jour, ça a fait 18 commits : connexion par mot de passe, tokens de machine, liens d'appairage, une image de conteneur et un manifest k3s. Il tourne sur le même cluster que dans [mon serveur passé sous k3s](/blog/moving-my-server-to-k3s), et un push sur la branche dev le déploie tout seul.

## Pro et perso

Un profil a son propre mot de passe, ses machines, ses conversations et ses réglages. Une machine appartient au profil dont elle a utilisé le mot de passe. Les deux profils sont accessibles depuis la même interface, mais rien ne passe de l'un à l'autre : la mémoire, les réglages et la recherche restent dans un seul profil.

## Le téléphone

L'app est native (Expo), pas un site web emballé. Elle est arrivée le 23 novembre, avec les notifications un jour plus tard. Elles ignorent une conversation que l'app a déjà ouverte, « terminé » ne sonne que pour les runs de plus de deux minutes, et ouvrir la conversation sur le web efface celle du téléphone.

Les mises à jour passent par OTA, avec un piège : une OTA ne peut pas embarquer de code natif, donc une nouvelle dépendance native veut dire un vrai build. C'est pour ça que l'anneau d'usage dans la zone de saisie est fait de deux demi-cercles plutôt que d'une lib SVG.

## Ce que c'est devenu

Une note de mémoire partagée par profil, injectée dans le prompt système et synchronisée chaque minute. Un Board à quatre colonnes (à traiter, en cours, terminé, échoué) pour voir tous les agents qui tournent d'un coup d'œil. Des projets, pour regrouper des conversations de plusieurs dossiers, avec un navigateur de dossiers. Un importeur de transcripts d'un autre agent de code. Le thème et quelques autres réglages me suivent d'une machine à l'autre. Un anneau sur le téléphone qui montre où j'en suis de la limite de mon abonnement.

Les mises à jour aussi : sur une machine liée, `opencode upgrade` télécharge le nouveau build depuis central plutôt que depuis internet. Je publie les six builds par plateforme avec un script, à la main. La mise à jour redémarre opencode ensuite, ce qui coupe la conversation en cours, donc j'ai appris à la lancer entre deux prompts.

Ça fait environ 18 600 lignes de TypeScript : 2 200 pour le serveur, 9 100 pour l'interface web et 7 200 pour l'app. Central ne logge pas encore les requêtes HTTP, et les erreurs de synchro n'apparaissent qu'en debug. Quand quelque chose cloche, je devine plus que je ne voudrais.
