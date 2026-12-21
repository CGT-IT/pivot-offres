# PIVOT Offres

Extension WordPress qui publie les offres touristiques de **PIVOT/Web 3.1** (Commissariat général au Tourisme, Wallonie) : pages de listing paramétrables, recherche et pagination entièrement côté navigateur, cartographie, fiches détail optimisées pour le référencement.

**Aucune offre n'est écrite en base de données.** Tout passe par un cache fichier, renouvelé automatiquement et réinitialisable à la main.

**Multilingue fr / nl / en / de.** Les traductions des contenus viennent de PIVOT ; l'interface d'administration et les textes visibles sont livrés traduits. Les langues publiées sont celles de l'extension de traduction du site — WPML, Polylang, TranslatePress et Weglot sont reconnus d'office ; sans extension, le site reste monolingue.

---

## Installation

1. Copiez le dossier `pivot-offres` dans `wp-content/plugins/`.
2. Activez l'extension.
3. Ouvrez **PIVOT → Réglages**, choisissez l'environnement (stage ou production), collez la clé `ws_key` correspondante, puis cliquez sur **Tester la connexion**.
4. Créez votre première page dans **PIVOT → Ajouter une page**.

L'activation crée la table de journal et les deux dossiers de cache — `wp-content/uploads/pivot-cache/` pour les index servis au navigateur, `wp-content/pivot-cache-private/` pour tout le reste —, planifie les tâches de reconstruction, reprend les pages de l'ancien plugin PIVOT s'il en trouve (voir ci-dessous) et rafraîchit les permaliens.

**Prérequis** : WordPress 6.0, PHP 7.4, permaliens autres que « simple », et les dossiers `wp-content` et `uploads` accessibles en écriture.

---

## Reprise depuis l'ancien plugin PIVOT

Un site qui utilisait l'ancien plugin **Pivot** (versions 2.x, tables `{prefix}pivot_pages` et `{prefix}pivot_filter`) retrouve à l'activation ses pages de listing et leurs filtres, aux mêmes adresses.

1. **Désactivez** l'ancien plugin, sans le **supprimer** : sa désinstallation efface ses tables, et avec elles ce qu'il y a à reprendre. Les deux plugins ne peuvent pas être actifs ensemble, car ils déclarent tous deux `pivot_settings()`.
2. Activez PIVOT Offres. Un encadré dresse le bilan : pages et filtres repris, points à revoir.
3. Les index se construisent en arrière-plan, une page par minute. Une page visitée avant son tour affiche un message d'attente le temps de sa construction.

La reprise ne tourne qu'une fois, et seulement si aucune page de listing n'existe encore : des pages recréées à la main ne se retrouvent pas en double. Activé pendant que l'ancien plugin l'était encore, PIVOT Offres ne démarre pas (collision de noms) : la reprise a lieu au premier écran d'administration qui suit la désactivation de l'ancien. Pour la relancer — une page supprimée par erreur, un registre qui n'était pas vide —, utilisez **PIVOT → Cache et outils → Ancien plugin PIVOT** : les pages déjà reprises et les adresses déjà prises sont écartées. Les tables de l'ancien plugin ne sont jamais modifiées.

| Ancien plugin | PIVOT Offres |
|---|---|
| Titre, chemin, requête, carte, tri | repris tels quels ; titres traduits depuis WPML (contexte `pivot`) |
| Fiches sous le chemin d'une page (`/agenda/CODE&type=9`) | redirigées en 301 vers `/details/CODE&type=9` (voir [URL des fiches détail](#url-des-fiches-détail)) |
| Nombre de colonnes | **Colonnes** de la page ; offres par page : 12, 15 pour 5 colonnes, 18 pour 6 |
| Image de bandeau | **Image d'en-tête** de la page |
| Description | texte d'introduction |
| Tri aléatoire | non repris : les offres suivent l'ordre de PIVOT |
| Type de page, shortcode | non repris : l'affichage suit le type de chaque offre |
| `[pivot_shortcode]`, `_slider`, `_event`, `_event_slider` dans les contenus | toujours affichés, par `[pivot_offres]` (voir [Anciens shortcodes](#anciens-shortcodes)) |
| Filtre « Nom » (`urn:fld:nomofr`) | aucun critère : la **recherche libre** de la page est activée (elle cherche dans le nom). Une page sans ce filtre est reprise sans recherche libre |
| Commune, Localité | critères **Commune** et **Localité**, en liste déroulante |
| Cases « Type » (`urn:typ:…`) | un critère **Type d'offre** à cases à cocher |
| Cases « Valeur » (`urn:val:class:3star`…) | un critère à cases à cocher sur le champ (`urn:fld:class`), au nom du groupe |
| Cases oui/non | une bascule par case |
| Groupe d'un filtre | **Groupe** du critère, traductions WPML comprises. Un critère qui réunit plusieurs lignes, comme « Classement », prend plutôt le nom du groupe pour libellé |
| Date de début et date de fin | un critère **Dates** « du … au … » sur la période de l'événement |
| Nombres | critère numérique ; un minimum et un maximum sur le même champ deviennent « entre deux valeurs » |

Trois différences de comportement à connaître :

- Un critère à cases à cocher propose toutes les valeurs présentes dans les offres de la page, et non plus seulement celles que l'ancien plugin avait retenues.
- Plusieurs cases cochées d'un même critère se combinent en « ou ».
- Les pages d'agenda de l'ancien plugin excluaient elles-mêmes les événements terminés. Ici, c'est la requête PIVOT qui décide des offres affichées.

La clé `ws_key` de l'ancien plugin est reprise si aucune n'est encore saisie. L'environnement est alors réglé sur la production, ou sur stage si l'ancienne adresse du service pointait vers stage.

---

## Comment ça marche

### Le cycle des données

```
PIVOT/Web ──► index JSON (fichier)  ──► navigateur : recherche, filtres, pagination, carte
   │            reconstruit par cron, tenu à jour chaque nuit par différentiel
   │                  │ si « complet avec offres liées »
   │                  ▼
   └────────► fiche détail (fichier) ──► page /details/CODE&type=TYPE
```

Une page de listing exécute sa requête pré-programmée en entier **une seule fois par cycle de cache**, en mode paginé, et en tire un index compact : pour chaque offre, uniquement ce que la page affiche et filtre. Cet index est servi au navigateur comme fichier statique. Entre deux reconstructions, il est tenu à jour chaque nuit par le différentiel de PIVOT : seules les offres ajoutées, modifiées ou retirées sont redemandées (voir [Mise à jour par différentiel](#mise-à-jour-par-différentiel)).

Le visiteur qui tape dans le champ de recherche, coche un filtre ou change de page ne déclenche donc **aucun appel à PIVOT** : tout se joue dans son navigateur, sur les données déjà chargées.

### Ce qui est rendu côté serveur

La première page de résultats est écrite en HTML par PHP, à partir du même index. Les moteurs de recherche et les visiteurs sans JavaScript voient donc des offres, des liens et une pagination fonctionnelle. Le script prend ensuite la main sans recharger la page.

### Renouvellement du cache

| Contenu | Réglage | Renouvellement |
|---|---|---|
| Index des listes | `Listes d'offres` | chaque nuit par différentiel ; reconstruction complète de sécurité la nuit, une fois la durée écoulée ; en journée, seulement si l'index manque ou a été invalidé. Sans différentiel : tâche planifiée toutes les 15 minutes, un index par passage |
| Fiches détail | `Fiches détail` | à la première visite après expiration ; ou à chaque reconstruction d'un index en mode **Complet avec offres liées**, puis chaque nuit pour les offres modifiées |
| Thesaurus | `Thesaurus` | à la demande, durée longue conseillée |
| Erreurs | `Erreurs` | évite de marteler le service sur une offre absente |
| Pictogrammes | — | chaque jour pour les manquants, et quand le thème change ses usages ; jamais effacés par **Tout vider** (voir [Pictogrammes](#pictogrammes)) |

Une fiche détail absente du cache coûte au visiteur un appel à PIVOT, d'une demi-seconde environ. Une page de listing réglée sur **Complet avec offres liées** reçoit, en construisant son index, chaque offre au niveau de détail de la fiche : elle la range au passage dans le cache des fiches, sans appel supplémentaire. Les fiches de ses offres s'ouvrent alors dès la première visite, que l'on vienne d'une vignette, d'un moteur de recherche ou d'un lien direct. En contrepartie, la construction de l'index est environ trois fois plus longue, et le cache privé grossit de 30 à 60 Ko par offre. Avec la mise à jour par différentiel, ces fiches sont gardées jusqu'à la reconstruction complète suivante, et celles des offres modifiées sont réécrites chaque nuit. Sans différentiel, gardez la durée `Fiches détail` au moins égale à celle des `Listes d'offres` : sinon les fiches expirent avant que la reconstruction suivante ne les renouvelle.

Reconstruction manuelle : **PIVOT → Cache et outils**, le bouton **Reconstruire maintenant** de l'écran d'édition d'une page de listing (barre de progression, traitement par lots), ou, depuis la page de listing publique ouverte en étant connecté, **Reconstruire l'index** dans la barre d'administration. Ce dernier traite aussi par lots, affiche l'avancement dans le bouton et recharge la page une fois l'index écrit ; son infobulle donne le nombre d'offres de l'index actuel et son âge. Contrairement au bouton de l'écran d'édition, il ne supprime pas l'index au départ : les visiteurs gardent l'ancien jusqu'à ce que le nouveau le remplace. Une reconstruction déjà en cours, lancée par une tâche planifiée, est poursuivie et non recommencée. Sans JavaScript, le lien fait un premier lot et laisse la suite à la tâche de fond. Le bouton est proposé à qui peut gérer les pages de listing.

Une seule fiche à remettre à jour, par exemple après l'ajout d'une traduction dans PIVOT : ouvrez-la connecté, puis **Rafraîchir l'offre** dans la barre d'administration. L'offre est retirée du cache et la page la redemande aussitôt à PIVOT ; l'infobulle du bouton indique depuis quand la version affichée est en cache. Le bouton est proposé à qui peut gérer les pages de listing. Il ne touche pas aux vignettes, qui viennent de l'index de chaque page de listing : pour elles, reconstruisez l'index.

### Cache de page (W3 Total Cache)

W3 Total Cache garde le HTML des pages de listing et des fiches, et le sert aux visiteurs sans passer par WordPress : sans purge, une page reconstruite resterait ancienne pour eux jusqu'à l'expiration de ce cache, alors qu'un administrateur connecté, qui le contourne, verrait la nouvelle. Quand W3 Total Cache est actif, le plugin vide donc lui-même :

| Événement | Ce qui est vidé |
|---|---|
| Index écrit (reconstruction complète, manuelle ou planifiée, ou différentiel) | la page de listing dans chaque langue et toutes ses pages de pagination, plus les contenus publiés qui l'insèrent par `[pivot_offres listing="…"]`, dans le texte ou dans les données d'Elementor |
| Offres ajoutées, modifiées ou retirées par le différentiel ; toutes les offres d'une page **Complet avec offres liées** reconstruite en entier, qui réécrit leurs fiches | leur fiche détail dans chaque langue |
| Bouton **Rafraîchir l'offre** | la fiche détail dans chaque langue |

Les fiches sont vidées sous leurs deux adresses, `/details/CODE&type=ID` et `/details/CODE`. Ne sont **pas** vidés : les contenus qui passent par `[pivot_offres query="…"]`, `codes="…"` ou les anciens shortcodes, qui ont leur propre cache ; un modèle Elementor (en-tête, section globale) qui insère une page de listing ; les fiches des offres d'une page en **Résumé** ou **Complet** reconstruite en entier : la reconstruction ne touche pas à leur cache, elles ne changent donc pas. Le filtre `pivot_page_cache_urls` ajoute ou retire des adresses.

Les index volumineux sont construits par tranches : si le budget de temps est dépassé, la construction reprend en arrière-plan. Réduisez **Offres par appel** si votre hébergeur coupe les requêtes longues.

### Mise à jour par différentiel

PIVOT sait dire ce qui a changé dans une requête depuis la dernière réception validée (`query/CODE/diff`, puis `/ack`). Sur un site de 1 500 offres, c'est quelques offres par jour. Chaque nuit, à l'**Heure de la mise à jour** (04:00 par défaut, heure du site), le plugin demande donc pour chaque page de listing :

1. **Ce qui a changé**, en version légère : codes et opérations. Quand rien n'a bougé, la réponse fait 126 octets, et c'est tout pour la nuit.
2. **S'il y a des changements**, les offres concernées en un second appel, au niveau de détail de la page. L'index est réécrit localement, les fiches détail suivent, puis la réception est validée chez PIVOT.

Pour 5 pages, une nuit sans changement représente 5 appels, environ 630 octets et 6 secondes, là où une reconstruction complète télécharge 18 à 70 Mo.

**Ce qui garantit que rien ne se perd** :

- La référence du différentiel est posée au **début** de chaque reconstruction complète, avant le téléchargement : une offre modifiée pendant la construction ressortira la nuit suivante.
- La réception n'est validée qu'**après** l'écriture de l'index. Si la validation se perd, les mêmes changements reviennent la nuit suivante et sont réappliqués sans dommage.
- Tout écart ramène à une reconstruction complète, qui repose la référence : une offre modifiée ou retirée que le plugin ne connaît pas, plus de 50 changements (ou 20 % de la page), une référence perdue chez PIVOT (toutes les offres reviennent « ajoutées »), une configuration de page modifiée, des fiches locales disparues.
- Après trois échecs d'affilée — un quart d'heure d'écart, six tentatives par nuit au plus — le différentiel est réinitialisé chez PIVOT (`/clear`) et la page est reconstruite.
- La reconstruction complète reste programmée à intervalle régulier (`Listes d'offres`), la nuit : elle rattrape ce que le différentiel ne voit pas, comme la photo d'une offre changée sans que l'offre elle-même soit modifiée. **7 jours** suffisent.

**Limites** :

- PIVOT tient **un seul différentiel par clé et par requête**. Deux pages de listing sur la même requête se voleraient les changements : elles restent en reconstruction complète, et l'écran d'édition le signale. De même, décochez **Mise à jour par différentiel** sur une copie du site (préproduction, poste local) qui utilise la même clé et la même requête.
- WordPress ne lance ses tâches planifiées qu'à la première visite qui suit l'heure prévue. Pour une heure exacte, désactivez le déclenchement par les visites (`define( 'DISABLE_WP_CRON', true );` dans `wp-config.php`) et faites appeler `wp-cron.php` par une tâche cron du serveur, toutes les 5 ou 15 minutes.

L'écran d'édition d'une page de listing indique la dernière vérification et le nombre de changements appliqués. Le **Journal** consigne les échecs et les reprises ; au niveau *tout*, il garde aussi une ligne par mise à jour appliquée.

---

## Pages de listing

Chaque page associe une URL de votre site à un code de requête PIVOT. Aucune page WordPress n'est à publier : l'adresse est créée par l'extension.

Les éditeurs gèrent les pages de listing et le formulaire **Shortcode** ; les réglages, les types d'offres, les champs affichés, le cache et le journal restent réservés aux administrateurs. Les filtres `pivot_listing_capability` et `pivot_admin_capability` déplacent ces deux limites (voir [Crochets PHP](#crochets-php)).

| Réglage | Effet |
|---|---|
| URL | un ou plusieurs segments, ex. `sejourner/hotels` |
| Code de requête | `QRY-00-0000-0000` |
| Paramètres | pour une requête paramétrable : `radius=10`, une par ligne |
| Richesse des données | **Résumé** (rapide), **Complet** — indispensable dès qu'un filtre porte sur un champ PIVOT —, ou **Complet avec offres liées**, qui met aussi en cache les fiches détail des offres de la page (voir [Renouvellement du cache](#renouvellement-du-cache)) |
| Offres par page | pagination navigateur |
| Colonnes | vignettes par ligne à partir de 1200 px de large ; en dessous, trois au plus dès 992 px, deux sur tablette (dès 576 px), une sur mobile — les paliers de la grille Bootstrap |
| Carte | pointe les offres géolocalisées de la page, chacune avec l'épingle PIVOT de son type d'offre (voir [Pictogrammes](#pictogrammes)). Sans centre saisi, elle se cadre sur les épingles et se recadre à chaque filtre sur celles qui restent, ainsi que quand sa taille change (fenêtre, carte dont la hauteur suit les vignettes), tant que le visiteur ne l'a pas déplacée ou zoomée. Avec un centre et un zoom, elle reste fixe |
| Territoires de chasse | sur la carte, les territoires où une chasse est déclarée (voir [Territoires de chasse](#territoires-de-chasse-sur-la-carte-dun-listing)). **Automatique** : quand la page contient des itinéraires ; ou **Toujours**, **Jamais**. Sans effet si le réglage général *sur les cartes des listings* est décoché |
| Image d'en-tête | bandeau au-dessus du titre, repris comme image de partage (`og:image`) |
| Tri | urn d'un champ, croissant ou décroissant, appliqué à l'écriture de l'index : PIVOT ne le reçoit pas. Un champ de date (`urn:fld:date:datedeb`) range chaque offre sur sa première période pas encore terminée ; les offres terminées, puis celles sans valeur, passent en dernier. Vide : l'ordre de PIVOT |
| Critères de recherche | voir ci-dessous |

### Ajouter un filtre : les critères suggérés

Le plus simple est de ne rien saisir. Sous le titre **Critères de recherche**, le plugin lit un échantillon de soixante offres de votre requête et propose les critères qui ont un sens, chacun avec son nombre de valeurs, sa couverture et deux ou trois exemples :

> **Province** — 5 valeurs · 100 % des offres — *Namur · Liège · Luxembourg* &nbsp; **[Ajouter]**

Un clic pose le critère entièrement réglé : libellé, source, urn, contrôle et clé d'URL. Si le critère porte sur un champ PIVOT et que la page est encore en mode résumé, la richesse des données bascule sur **Complet** au passage — sinon le champ ne serait pas renvoyé et le filtre resterait vide.

Sont écartés d'office : les champs présents sur moins de 10 % des offres, ceux qui n'ont qu'une seule valeur, ceux qui en ont presque autant que d'offres (une référence interne n'est pas un critère), les descriptifs et les coordonnées de contact.

Un champ numérique échappe à la règle des valeurs trop nombreuses : cent prix différents ne font pas une liste, mais une très bonne jauge. Il est proposé comme **nombre à comparer**, avec son étendue :

> **Nombre de personnes** — de 12 à 80 · 100 % des offres &nbsp; **[Ajouter]**

Les dates d'un événement sont proposées de la même façon, en tête de liste, comme **date ou période** :

> **Dates** — du 01/02/2025 au 21/01/2027 · 100 % des offres &nbsp; **[Ajouter]**

L'analyse est mise en cache pour la durée des listes d'offres ; le lien **Réanalyser les offres** la refait immédiatement.

### Régler un critère à la main

**Ajouter un critère sur mesure** ouvre un critère vierge :

- **Libellé** : ce que verra le visiteur.
- **Groupe** : facultatif, voir ci-dessous.
- **Source** : type d'offre, localité, commune, code postal, province, ou **champ PIVOT**.
- **Contrôle** : liste déroulante, cases à cocher, saisie libre, interrupteur, nombre à comparer, date ou période.

Les valeurs proposées au visiteur sont toujours déduites des offres de la page, avec leur nombre d'occurrences : elles suivent vos données sans que vous ayez à les tenir à jour.

### Grouper des critères

Un groupe réunit plusieurs critères sous un même intertitre : typiquement une série d'interrupteurs, « Équipements » au-dessus de *Terrasse*, *Parking* et *Wifi*. Donnez le même nom de groupe à chacun ; le champ propose ceux déjà utilisés dans la page.

- Le groupe s'affiche à la place du premier de ses critères, et ses critères y restent dans leur ordre.
- Le nom du groupe se traduit une seule fois pour tous ses critères, dans le tableau **Groupes de critères** sous la liste. Un groupe ajouté y apparaît après enregistrement ; sans traduction, son nom s'affiche tel quel.
- Le groupe ne sert qu'à l'affichage : le changer ne reconstruit pas l'index.

### Critères numériques

Capacité, nombre de chambres, prix, distance, dénivelé : un nombre ne se choisit pas dans une liste, il se compare. Le contrôle **Nombre à comparer** ouvre trois réglages :

| Réglage | Valeurs |
|---|---|
| Comparaison | **Au moins (≥)**, **Au plus (≤)**, **Entre deux valeurs**, **Égal à (=)** |
| Affichage | **Champ de saisie**, ou **Jauge (curseur)** bornée par la plus petite et la plus grande valeur des offres de la page |
| Unité | facultative, affichée à côté du nombre : `€`, `km`, `m`… |

C'est vous qui fixez la comparaison ; le visiteur ne saisit qu'un nombre, et lit à côté ce qu'il signifie : « au moins [ 3 ] », « entre [ 10 ] € et [ 50 ] € ». Pour un budget, pensez au champ du prix *minimum* avec **Au plus** : « au plus 50 € » retient les offres dont le prix le plus bas tient dans ce budget.

- **Saisie contrôlée** : « 9,50 » et « 9.50 » sont acceptés, les espaces de groupement ignorés (« 1 250 »). Une saisie qui n'est pas un nombre est signalée sous le champ et le critère ne s'applique pas ; rien n'est corrigé à la place du visiteur. Deux bornes inversées sont remises dans l'ordre.
- **Jauge** : laissée en butée, elle ne restreint rien. Les deux curseurs d'un intervalle ne se croisent pas. Une jauge ne sert pas l'égalité : avec **Égal à**, l'affichage repasse sur le champ de saisie.
- **Offres sans valeur** : une offre qui n'a pas ce champ est écartée dès que le critère est utilisé, comme pour tout autre critère.
- **Adresse** : une borne par paramètre, `?chambres_min=3`, `?prix_max=50`, `?distance_min=5&distance_max=10` ; l'égalité garde la clé nue, `?etoiles=4`.
- **Recherche plein texte** : les valeurs numériques n'y entrent pas — taper « 4 » ne ramène pas tous les hôtels de quatre chambres.

Le type du champ décide des nombres reconnus : `UInt`, `UFloat`, `SFloat` et `Currency`. Durées et heures (« 3:30 ») n'en font pas partie.

### Critères de date

Pour un agenda : « du 1er au 31 octobre », « jusqu'au 31 décembre ». Le contrôle **Date ou période** affiche le calendrier du navigateur, dans la langue du visiteur, borné par la première et la dernière date des offres de la page.

| Réglage | Valeurs |
|---|---|
| Comparaison | **Entre deux dates (du … au …)**, **À partir d'une date**, **Jusqu'à une date**, **À une date précise** |

Ce qui est comparé dépend de l'urn choisie :

| Urn | Le critère retient une offre dont… |
|---|---|
| `urn:obj:date` | l'une des périodes **touche** les dates demandées : l'événement a lieu pendant, même s'il a commencé avant ou finit après |
| `urn:fld:date:datedeb` | l'une des périodes **commence** dans les dates demandées |
| `urn:fld:date:datefin` | l'une des périodes **se termine** dans les dates demandées |
| tout autre champ `Date` | la date elle-même tombe dans les dates demandées |

`urn:obj:date` est le bon choix dans la plupart des cas. Le catalogue des champs le propose sous le nom **Période (date de début et date de fin)**, juste à côté de la date de début.

- **Plusieurs périodes** : un événement peut en avoir plusieurs (un objet `urn:obj:date` par période). Il suffit que l'une d'elles réponde.
- **Sans première date, une période terminée ne compte pas** : « jusqu'au 31 octobre » se lit « d'aujourd'hui au 31 octobre ». Sinon, un spectacle joué en mars et en décembre sortirait pour octobre au titre de mars. Des dates passées demandées explicitement (« du 1er au 31 mars ») restent respectées. Cette règle ne vaut pas pour une date isolée (« tout autre champ `Date` » ci-dessus).
- **Une période est continue** : « Du 19/12/2025 au 31/12/2026, tous les dimanches » répond à n'importe quel jour entre ces deux dates. Le détail de l'ouverture est un texte libre, que le filtre ne lit pas.
- **Adresse** : même règle que pour un nombre, au format ISO : `?date_min=2026-10-01&date_max=2026-10-31`, `?date_max=2026-12-31`, `?date=2026-10-10` pour une date précise. `10/10/2026` est aussi accepté.
- **Dates inversées** : remises dans l'ordre.
- **Offres sans date** : écartées dès que le critère est utilisé.
- **Recherche plein texte** : les dates n'y entrent pas.

### Trouver le bon champ PIVOT

Aucune urn à retenir : le lien **Parcourir les champs disponibles**, sous la case Urn, ouvre le catalogue des champs lu dans le thesaurus.

- Les champs sont groupés par catégorie, avec leur libellé traduit et leur type PIVOT.
- Un champ de recherche filtre sur le libellé, l'urn ou la catégorie.
- Le sélecteur de type d'offre place en tête les types **réellement présents dans cette page**, repérés lors de la dernière construction de l'index. Ce sont les seuls dont les champs produiront des valeurs ; les autres types du thesaurus restent accessibles en dessous.
- Cliquer sur un champ remplit l'urn, reprend son libellé s'il est encore vide, et sélectionne le contrôle adapté :

| Type PIVOT | Contrôle proposé |
|---|---|
| `Boolean` | interrupteur |
| `Choice`, `HChoice` | liste déroulante |
| `MultiChoice`, `HMultiChoice` | cases à cocher |
| `UInt` | nombre à comparer, **au moins** |
| `Currency` | nombre à comparer, **au plus** |
| `UFloat`, `SFloat` | nombre à comparer, **entre deux valeurs** |
| `Date`, et la **Période** `urn:obj:date` | date ou période, **entre deux dates** |
| `String`, `StringML`, `TextML`, `URL`, `EMail`… | saisie libre |
| autres | liste déroulante |

La case Urn accepte toujours la saisie directe, avec l'autocomplétion du navigateur sur les champs déjà chargés.

Le catalogue vient du cache thesaurus : il ne coûte qu'un appel à PIVOT la première fois. Si la liste paraît incomplète après une évolution du modèle de données, réinitialisez ce cache depuis **Cache et outils**.

Un filtre sur un champ PIVOT exige la richesse **Complet** : le mode résumé ne renvoie pas les `spec`.

---

## Visites guidées

À la première ouverture de **Pages de listing**, **Ajouter une page**, **Champs affichés** et **Réglages**, une visite guidée se lance : un projecteur éclaire l'élément concerné et une bulle explique à quoi il sert.

- L'avancement est enregistré **par utilisateur** : chaque personne de l'équipe voit la visite une fois, et elle ne se rouvre pas ensuite. La visite est retenue **dès son ouverture**, pas à sa dernière étape : quitter la page en cours de route ne la fait pas revenir.
- Le bouton à côté du titre de chaque écran la rejoue à la demande.
- **PIVOT → Cache et outils → Aide** remet toutes les visites à zéro pour votre compte.
- Les touches ← et → parcourent les étapes, Échap ferme.

### La visite détaillée d'un critère

Le bloc **Critères de recherche** porte son propre lien, **Comment régler un critère ?**. Il ouvre une visite de dix étapes qui passe les cinq réglages un par un — libellé, source, urn, contrôle, clé d'URL — en expliquant ce que chacun change pour le visiteur, puis aborde les traductions, le retrait d'un critère et le rappel sur la richesse « Complet ».

Cette visite ne se lance jamais toute seule : elle répond à un clic. Et si aucun critère n'est encore présent à l'écran, elle en ajoute un d'elle-même pour avoir quelque chose à montrer.

Une étape dont la cible est absente de la page est silencieusement sautée, et le compteur s'ajuste : sur un site monolingue, par exemple, l'étape consacrée aux traductions d'un critère ne s'affiche pas. Les visites restent donc justes quel que soit l'état de l'écran.

Pour adapter les textes, ajouter une visite ou en retirer une, passez par le filtre `pivot_onboarding_tours`.

---

## Mises à jour

Les sites sont prévenus des nouvelles versions publiées sur GitHub ([mdegembe/pivot-offres](https://github.com/mdegembe/pivot-offres)), comme pour une extension de wordpress.org : **Extensions** et **Tableau de bord → Mises à jour** proposent la mise à jour, et **Voir les détails** affiche les notes de version. WordPress vérifie toutes les 12 heures. Le lien **Vérifier les mises à jour**, sous l'extension dans la liste, force la vérification.

Un site doit recevoir une première fois à la main la version 2.10.0 ou une version ultérieure : c'est elle qui apporte ce mécanisme. Le dossier doit s'appeler `pivot-offres`.

Rien n'est proposé sur une copie de développement, reconnue à son dossier `.git` : la mise à jour y remplacerait le dépôt et les changements non commités. Pour tester malgré tout, ajoutez `define( 'PIVOT_UPDATER_FORCE', true );` dans `wp-config.php`.

### Publier une version

1. Dans `pivot-offres.php`, montez le numéro à deux endroits : l'en-tête `Version:` et la constante `PIVOT_VERSION`.
2. Commitez, posez le tag et poussez :
   ```
   git commit -am "Version 2.10.1"
   git tag v2.10.1
   git push origin master --tags
   ```
3. L'action GitHub `.github/workflows/release.yml` vérifie que le tag correspond aux deux numéros, construit `pivot-offres.zip` et crée la Release. Ses notes sont générées à partir des commits ; corrigez-les dans GitHub si besoin, ce sont elles que les sites affichent.

Une Release sans `pivot-offres.zip` n'est jamais proposée aux sites. Si l'action échoue (numéros incohérents), corrigez, supprimez le tag (`git tag -d v2.10.1` puis `git push origin :refs/tags/v2.10.1`) et recommencez.

---

## Vérifier la version installée

Deux endroits l'affichent : la liste des extensions de WordPress, et la première ligne du tableau **PIVOT → Cache et outils → Diagnostic**.

Si vous ne voyez pas une nouveauté annoncée, c'est presque toujours que l'ancienne version est encore en place. Sur une installation locale, remplacez le contenu du dossier `wp-content/plugins/pivot-offres/` par celui de l'archive, plutôt que de passer par l'envoi de zip : WordPress refuse d'écraser un dossier existant. Supprimez d'abord les fichiers présents, sans quoi des restes de l'ancienne version cohabitent avec la nouvelle.

Attention : passer par **Extensions → Supprimer** exécute la désinstallation, qui efface les réglages et les pages de listing. Préférez le remplacement de fichiers.

Videz ensuite le cache de votre navigateur (Ctrl+F5) pour le JavaScript et les styles.

---

## En cas de problème à l'activation

Depuis la version 1.1.1, le plugin refuse de se charger plutôt que de provoquer une erreur fatale. Il affiche alors un encadré rouge dans l'administration qui nomme précisément le problème. Les causes possibles :

| Message | Ce qu'il faut faire |
|---|---|
| Ces noms sont déjà déclarés sur le site | Un autre plugin, votre thème, ou votre code PIVOT existant utilise déjà un des noms du plugin. Désactivez-le ou renommez ses fonctions. |
| PIVOT Offres demande PHP 7.4 ou plus récent | Demandez la mise à jour de PHP à votre hébergeur. |
| L'extension PHP « SimpleXML » (ou « libxml », « json ») est absente | Faites installer `php-xml` et `php-json` par votre hébergeur : sans elles, les réponses de PIVOT sont illisibles et le cache ne peut pas être écrit. |
| Le dossier … n'est pas accessible en écriture | Corrigez les droits du dossier nommé : `wp-content/uploads`, où sont rangés les index, ou `wp-content`, qui accueille le cache privé (`pivot-cache-private/`). |

Le plugin ne traduit aucune chaîne avant l'action `init` : il ne déclenche donc pas l'avertissement « Translation loading for the … domain was triggered too early » de WordPress 6.7, ni la cascade de « Cannot modify header information » qu'il entraîne quand l'affichage des erreurs est actif (Local, MAMP, serveur de développement).

Si l'activation aboutit mais qu'une étape d'installation a échoué (table de journal, dossier de cache, tâches planifiées), un avertissement jaune le signale et détaille l'étape en cause.

### Obtenir le message exact

Si l'écran reste blanc, ajoutez ceci dans `wp-config.php`, juste avant la ligne `/* That's all, stop editing! */` :

```php
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
```

Rechargez la page d'activation : l'erreur complète, avec le fichier et le numéro de ligne, apparaît dans `wp-content/debug.log`. WordPress envoie aussi cette information par courriel à l'adresse d'administration du site.

---

## Multilingue

Le plugin **ne gère pas les langues lui-même**. Il suit l'extension de traduction installée sur le site, quelle qu'elle soit. Sans extension de traduction, le site est monolingue : une seule langue, une seule URL par page, aucun préfixe inventé.

Ce qui reste toujours vrai, dans les deux cas : **les libellés des offres viennent de PIVOT**, qui les fournit en français, néerlandais, anglais et allemand. Une offre en cache contient les quatre ; la langue n'est choisie qu'à l'affichage.

### Extensions reconnues

WPML, Polylang, TranslatePress et Weglot sont détectés sans configuration. Le plugin leur demande la liste des langues, la langue par défaut, la langue courante et l'URL de chaque page.

Pour les URL, il procède par ordre : il demande d'abord la conversion à l'extension, puis, si elle refuse — WPML ne convertit que les adresses correspondant à un contenu WordPress, et les nôtres n'en sont pas —, il lit sa configuration d'URL et applique lui-même la règle. Les quatre formats de WPML sont couverts : répertoires, répertoire pour la langue par défaut, domaine par langue, langue en paramètre. Polylang de même.

Pour toute autre extension, quatre filtres suffisent :

```php
add_filter( 'pivot_site_languages',   fn() => array( 'fr', 'nl' ) );
add_filter( 'pivot_default_language', fn() => 'fr' );
add_filter( 'pivot_current_language', fn( $code ) => ma_langue_courante() );
add_filter( 'pivot_language_url',     fn( $url, $path, $lang ) => mon_url( $path, $lang ), 10, 3 );
```

Le premier suffit à activer le mode multilingue ; le quatrième n'est nécessaire que si votre extension ne réécrit pas déjà les liens dans la page.

### Langues hors PIVOT

Un site publié en espagnol garde ses pages espagnoles : elles existent, elles sont indexées, mais leurs contenus reprennent la langue par défaut, puisque PIVOT ne fournit pas cette langue. L'écran des réglages signale ces langues d'un repère orange.

### Vous installez une extension de traduction après coup

C'est prévu. Le plugin garde une empreinte de la configuration linguistique. Dès qu'elle change — extension installée, langue ajoutée ou retirée, langue par défaut modifiée — il :

- marque tous les index comme périmés, pour qu'ils soient reconstruits par langue ;
- demande un rafraîchissement des permaliens ;
- affiche un message dans l'administration qui nomme l'extension détectée, liste les langues, et rappelle ce qu'il vous reste à faire.

Ce qu'il vous reste à faire, précisément : traduire le titre et l'URL de chaque page de listing (section **Traductions** de l'écran d'édition), et le libellé de vos critères. Rien n'est perdu : ce qui n'est pas traduit reprend la langue par défaut, le site reste cohérent en attendant.

### Surcharger la traduction d'un critère

Oui, et c'est là que ça se passe. Chaque critère a un repli **Traductions de ce critère** qui apparaît dès que le site est multilingue :

- un **libellé par langue**, pour remplacer le titre du filtre ;
- des **traductions de valeurs**, une ligne `valeur|texte` par correction.

La colonne de gauche attend la clé stable de la valeur, listée sous **Valeurs disponibles pour ce critère** après la première construction de l'index. Une clé stable ne change pas d'une langue à l'autre : un lien filtré (`?province=namur`) reste valable dans toutes les versions du site.

Ces surcharges priment sur ce que renvoie PIVOT. Elles ne servent qu'à corriger une traduction absente ou inadaptée — dans le cas courant, laissez PIVOT faire.

Sans libellé saisi dans une langue, un critère sur un champ PIVOT prend le nom que PIVOT donne à ce champ dans cette langue, comme le faisait l'ancien plugin : « Balade et randonnée » s'affiche « Walk and hike » en anglais. Le libellé de la langue par défaut reste toujours celui que vous avez saisi. Ce libellé est écrit dans l'index : il s'applique à sa prochaine construction.

### Vérifier

**PIVOT → Cache et outils → Diagnostic** indique l'extension détectée, les langues publiées, et l'URL d'exemple générée pour chacune. Deux adresses identiques y sont signalées : cela veut dire que votre extension ne distingue pas les URL fabriquées par le plugin, et le message vous indique quoi faire. Dans ce cas une seule balise `hreflang` est publiée, plutôt que plusieurs identiques.

---

## URL des fiches détail

Une fiche est publiée à l'adresse `https://exemple.be/details/CODEPIVOT&type=IDTYPE`, par exemple `/details/CHB-01-000RV1&type=3`. Sur un site multilingue, le préfixe de langue vient de l'extension de traduction : `/nl/details/CHB-01-000RV1&type=3`.

| Adresse demandée | Résultat |
|---|---|
| `/details/CHB-01-000RV1&type=3` | fiche servie |
| `/details/CHB-01-000RV1`, `/details/CHB-01-000RV1/` (sans le type) | redirection 301 vers `/details/CHB-01-000RV1&type=3` |
| `/details/CHB-01-000RV1&type=3/` (barre oblique finale) | redirection 301 vers `/details/CHB-01-000RV1&type=3` |
| `/details/CHB-01-000RV1?type=3` (type en chaîne de requête) | redirection 301 vers `/details/CHB-01-000RV1&type=3` |
| `/details/chb-01-000rv1&type=3`, `/details/CHB-01-000RV1&type=99` (minuscules, mauvais type) | redirection 301 vers `/details/CHB-01-000RV1&type=3` |
| `/details/CODE-INCONNU&type=3` | 404 |
| `/agenda/CHB-01-000RV1&type=3`, `/nl/hebergements/gites/CHB-01-000RV1&type=3` | redirection 301 vers `/details/CHB-01-000RV1&type=3`, `/nl/details/CHB-01-000RV1&type=3` |

Une fiche n'a qu'une adresse : celle de sa balise canonique, de ses balises `hreflang`, du plan du site et des vignettes. Toute autre forme est redirigée vers elle, dans la même langue : `/nl/details/CHB-01-000RV1/` va vers `/nl/details/CHB-01-000RV1&type=3`. La balise canonique seule ne suffisait pas : Google retenait souvent une autre forme que celle déclarée. Les autres paramètres de l'adresse sont conservés (`?utm_source=…`). Seules les requêtes GET et HEAD sont redirigées.

La redirection n'a pas lieu, et la fiche est servie telle quelle avec sa balise canonique, dans deux cas :

- le plugin ne sait pas donner à la langue en cours une adresse distincte de celle de la langue par défaut (Weglot, ou une extension non reconnue sans le filtre `pivot_language_url` ; **Cache et outils → Diagnostic** signale ces langues) : rediriger enverrait le visiteur vers l'autre langue ;
- le début de l'adresse demandée, avant `details/`, ne correspond pas à celui de l'adresse canonique, parce que l'extension de traduction a réécrit l'adresse reçue : rediriger risquerait une boucle.

Le filtre `pivot_detail_redirect` change l'adresse de destination, ou coupe la redirection en renvoyant une chaîne vide.

La dernière ligne du tableau vient de l'ancien plugin PIVOT. Il servait aussi chaque fiche sous le chemin de la page de listing qui la montrait, et ces adresses restent dans les textes, les favoris et les moteurs de recherche. N'importe quel chemin est accepté, sur un ou plusieurs segments, pourvu qu'il se termine par `CODE&type=N` : une page renommée ou non reprise garde ainsi ses anciennes adresses. La redirection se coupe dans **PIVOT → Réglages → Affichage → Anciennes adresses de fiche** ; elle est active par défaut et reste sans effet sur un site qui n'a jamais utilisé l'ancien plugin.

Seul le code sert à retrouver l'offre, en majuscules ou en minuscules. Les deux formes de code de PIVOT sont reconnues : avec tirets (`CHB-01-000RV1`) et avec soulignés (`CGT_0001_00000087`). Le type de l'adresse canonique est le type réel de l'offre, lu dans PIVOT, quel que soit celui de l'adresse demandée. Une offre dont PIVOT ne donne pas le type garde l'adresse sans type.

WordPress ajoute d'habitude une barre oblique finale aux adresses par une redirection 301. Le plugin la désactive sur les fiches : `/details/CODE&type=3` reste tel quel, et c'est la forme avec barre oblique qui est redirigée.

---

## Référencement

- Titre, méta description et canonique sur les listes et les fiches ; `rel="prev"`/`rel="next"` sur les pages paginées. Une page de listing sans description SEO saisie prend le début de son introduction ; toute méta description est coupée à 160 caractères, sur un espace.
- Titre d'une fiche : le type, le nom, la localité, et pour un événement le mois et l'année de la période présentée — « Gîte Le Vieux Moulin, Mellier », « Restaurant Au couillon, Neufchâteau », « Brame du cerf, Fauvillers, septembre 2027 ». La date distingue les éditions d'un événement qui revient chaque année.
  - Le type n'est mis que pour les types dont le libellé PIVOT se lit comme un nom commun : hôtel, gîte, chambre d'hôtes, meublé, camping, village de vacances, aires et endroits de camp, producteur, artisan, boutique de terroir ; la restauration devient « Restaurant ». Il est omis quand le nom le dit déjà (« Camping de la Sûre », « Brasserie du Lac »), la localité quand le nom la contient.
  - Le nom du site n'est ajouté que si le titre complet tient en 65 caractères.
  - Filtres : `pivot_detail_title_parts` (éléments `type`, `name`, `locality`, `date`) et `pivot_title_type_label` (type placé avant le nom).
- Open Graph et Twitter Card. L'image de partage d'une page de listing est son **image d'en-tête**, à défaut celle de la première offre affichée ; le filtre `pivot_listing_image` peut la remplacer.
- JSON-LD, seule source de données structurées (les gabarits ne portent plus de micro-données `itemprop`, qui décrivaient une seconde entité pour la même offre) :
  - sur les listes, un `CollectionPage` et l'`ItemList` des offres affichées ;
  - sur les fiches, un `WebPage` (langue, date de modification de l'offre), l'offre elle-même et un `BreadcrumbList`.
- Le type schema.org de l'offre suit le type PIVOT (`Hotel`, `BedAndBreakfast`, `Campground`, `Event`, `Restaurant`, `TouristTrip`…), à défaut sa famille. Les propriétés suivent le type :
  - un événement porte ses dates (la prochaine période, heures comprises) et son lieu. Sans date lisible, il est décrit comme `TouristAttraction`, Google rejetant un `Event` sans date de début. Les autres propriétés qui conditionnent l'encadré Événements de Google :
    - le **lieu** (`location`) prend le nom du champ « lieu de l'événement » (`urn:fld:lieuevt`), à défaut celui d'une salle (type 24) liée comme offre connexe, à défaut la commune ; l'adresse et les coordonnées sont celles de l'événement, à défaut celles de la salle ;
    - l'**organisateur** (`organizer`) est le contact lié comme « Organisation » (`urn:lnk:contact:orga`), à défaut une structure événementielle, un « MICE - Organisateur » ou une structure associative liée, avec son site, son téléphone et son courriel ;
    - le **prix** (`offers`) : un `Offer` à 0 € et `isAccessibleForFree` si la case « gratuit » (`urn:fld:tarifind:gratuite`) est cochée, sinon les prix minimum et maximum par public (`urn:fld:tarifind:pmin:adult`, `…:pmax:enfant`, prévente…) : un `Offer` pour un seul montant, un `AggregateOffer` de la fourchette pour plusieurs. Son adresse est le site de réservation de l'offre, à défaut la fiche. Le filtre `pivot_event_prices` corrige les montants retenus ;
  - un itinéraire porte son point de départ (`itinerary`) ;
  - un lieu ou un établissement porte adresse, coordonnées GPS, téléphone, équipements (`amenityFeature`) ; un établissement, en plus, son courriel, et un hébergement son classement (`starRating`) et son nombre de chambres ;
  - `sameAs` rassemble le site officiel et les réseaux sociaux, sans les sites de réservation.
- Plan du site : les pages de listing et les fiches de toutes les langues sont ajoutées au plan du site XML de WordPress (`wp-sitemap-pivot-listings-1.xml`, `wp-sitemap-pivot-offers-1.xml`). Les adresses viennent des index déjà construits : aucun appel à PIVOT.
  - Avec **Yoast SEO**, qui remplace le plan du site de WordPress par le sien, les mêmes adresses entrent dans son index `sitemap_index.xml`, sous `pivot-listings-sitemap.xml` et `pivot-offers-sitemap.xml` (`pivot-offers-sitemap2.xml`… au-delà du nombre d'adresses par plan de Yoast, 1 000 par défaut). Ce branchement n'existe que si Yoast est actif et que son plan du site est activé ; le cache des plans de Yoast est vidé à chaque mise à jour d'un index. Le lien du plan du site dans `llms.txt` suit.
- `/llms.txt` : le sommaire du site à l'usage des agents conversationnels (format [llmstxt.org](https://llmstxt.org)), avec les pages de listing de chaque langue et leur description, puis le plan du site. Aucune adresse technique n'y figure (pas de route REST `/wp-json/`). Un fichier `llms.txt` déposé à la racine du site l'emporte.
- Plan du site et `llms.txt` se désactivent dans **PIVOT → Réglages**, section Affichage.
- Une offre introuvable renvoie un vrai 404, jamais une page vide indexable.
- Fiches non traduites : sans descriptif dans la langue (`nl:urn:fld:descmarket` pour le néerlandais), une fiche reprend le texte français et fait doublon avec la page française. Sur un site multilingue, elle reste accessible aux visiteurs mais porte `noindex, follow` (balise robots du cœur, ou celle de Yoast SEO), sort des `hreflang` des autres langues et du plan du site. Une offre sans aucun descriptif n'a rien à traduire et reste indexée ; le français l'est toujours. Réglage **PIVOT → Réglages → Langues → Fiches non traduites**, coché par défaut ; le plan du site suit à la reconstruction suivante des index (marque `nt` de l'entrée d'index). Filtre `pivot_offer_translated`.
- Photos supprimées dans PIVOT : une photo encore liée à l'offre mais effacée chez PIVOT répond par une erreur 500 (`[EPI007] Error reading image`), un code de média inconnu par une icône générique ; la galerie affichait un cadre vide. Deux niveaux les retirent :
  - dans le navigateur, `assets/js/pivot-images.js` (chargé dans l'en-tête des pages du plugin et des contenus qui utilisent le shortcode) retire toute photo qui échoue : de la galerie (la suivante prend la grande place), des vignettes (les pastilles de fermeture restent) et de la bulle de carte ;
  - sur le serveur, les photos d'une fiche affichée sont vérifiées en tâche de fond (`pivot_check_media`, une miniature par photo), une fois par mois, une fois par semaine pour une photo introuvable. Une photo introuvable sort de la galerie, de l'image de partage et du JSON-LD ; la vignette des listes prend la photo suivante à la prochaine écriture de l'index ; la fiche est vidée du cache de page et le journal le note. Les résultats sont dans le groupe de cache **Vérification des photos** ; le filtre `pivot_check_media_enabled` coupe la vérification côté serveur.
- Une fiche n'a qu'une adresse : ses autres formes (sans le type, `?type=`, barre oblique finale) sont redirigées en 301 vers son adresse canonique. Voir [URL des fiches détail](#url-des-fiches-détail).
- Si Yoast SEO est actif, la canonique est alignée automatiquement. Sur les pages du plugin, ses balises Open Graph et Twitter sont retirées : celles du plugin, avec l'image de la page ou de l'offre, restent seules, au lieu de passer après le logo du site. Avec une autre extension SEO, vérifiez qu'Open Graph et la méta description ne sortent pas en double sur les pages du plugin.

---

## Insérer des offres dans une page ou un article

Le shortcode `[pivot_offres]` pose une liste de vignettes dans un contenu WordPress ordinaire : ni carte, ni critères, rien à manipuler pour le visiteur. C'est l'usage éditorial — trois hébergements dans un article, les nouveautés en page d'accueil — par opposition aux pages de listing, qui sont des outils de recherche.

### Trois sources

```
[pivot_offres listing="hebergements" nombre="3"]
[pivot_offres query="QRY-00-0000-0000" nombre="4" tri="nom"]
[pivot_offres codes="ALD-01-00096Z,CHB-01-000RV1"]
```

- **`listing`** — reprend l'index d'une page de listing existante. C'est la forme à préférer : rien n'est redemandé à PIVOT, l'index est déjà là.
- **`query`** — interroge directement une requête pré-programmée. Seules les offres nécessaires sont demandées — toutes pour un tri par date —, et le résultat est mis en cache : un shortcode ne déclenche pas un appel par affichage de page.
- **`codes`** — une sélection nommée, dans l'ordre que vous écrivez. Pour un article qui met trois adresses en avant.

### Attributs

| Attribut | Défaut | Effet |
|---|---|---|
| `nombre` | 6 | nombre de vignettes |
| `colonnes` | 3 | de 1 à 6 ; repasse à 2 puis 1 sur petit écran |
| `tri` | `defaut` | `defaut` (l'ordre de PIVOT), `nom`, `aleatoire`, `debut`, `fin`. `debut` et `fin` rangent les événements sur la date de début ou de fin de leur période en cours ou à venir, la plus proche d'abord ; les événements terminés, puis les offres sans date, viennent après. Un `-` devant inverse l'ordre : `tri="-debut"`. Avec `query`, un tri par date demande la requête entière à PIVOT (500 offres au plus) : au-delà, passez par `listing` |
| `filtre` | — | `province:namur\|type:hotel` — restreint sur les critères de la page ; un critère numérique prend une étendue : `chambres:3..` (au moins 3), `prix:..50` (au plus 50), `distance:5..10` ; un critère de date aussi : `date:2026-10-01..2026-10-31`, `date:..31/12/2026`, `date:2026-10-10`, et en relatif `date:aujourdhui..+30` (les 30 prochains jours) |
| `titre` | — | titre affiché au-dessus |
| `lien` | `non` | `oui` ajoute un lien vers la page de listing |
| `lien_texte` | *Voir toutes les offres* | libellé de ce lien |
| `classe` | — | classe CSS supplémentaire |

### Un formulaire pour le construire

**PIVOT → Shortcode** évite d'avoir à retenir la syntaxe : vous choisissez la source, le nombre, les colonnes, l'ordre, une restriction éventuelle, et le shortcode s'écrit au fur et à mesure. Un bouton le copie, un autre affiche l'**aperçu réel** juste en dessous, sans rien perdre de ce que vous étiez en train d'essayer.

Le formulaire rappelle aussi les clés de critères disponibles pour chaque page, avec quelques-unes de leurs valeurs : c'est ce qu'il faut pour écrire `filtre="province:namur"` sans se tromper. Pour un critère numérique, il rappelle l'étendue des valeurs, `chambres : 1..165`.

Les étendues s'écrivent avec `..` et non avec `<` ou `>` : WordPress vide un attribut de shortcode qui contient un `<` sans `>` correspondant.

L'écran d'édition d'une page de listing affiche par ailleurs le shortcode correspondant, prêt à copier.

### Anciens shortcodes

Les shortcodes de l'ancien plugin restent affichés : `[pivot_shortcode]`, `[pivot_shortcode_slider]`, `[pivot_shortcode_event]` et `[pivot_shortcode_event_slider]` sont traduits à l'affichage vers `[pivot_offres]`, sans que les contenus soient modifiés en base — pages, Elementor, widgets et traductions WPML compris.

```
[pivot_shortcode query='OTH-A0-006J-6FFM' type='default' nboffers='30' nbcol='4']
→ [pivot_offres query="OTH-A0-006J-6FFM" nombre="30" colonnes="4"]
```

| Ancien attribut | Devient |
|---|---|
| `query` | `query` |
| `nboffers` | `nombre` (au plus 48) ; par défaut 3, ou 6 pour les carrousels |
| `nbcol` | `colonnes` (au plus 6) ; par défaut 4, ou 2 pour les carrousels |
| `sortmode='shuffle'` | `tri="aleatoire"` |
| `sortmode='asc'` et `sortfield='urn:fld:nomofr'` | `tri="nom"` |
| `sortfield='urn:fld:date:datedeb'` / `'urn:fld:date:datefin'` | `tri="debut"` / `tri="fin"` ; précédé de `-` avec `sortmode='desc'`. Un tri sur un autre champ garde l'ordre de PIVOT |
| `type`, `details` | sans objet : la vignette suit le type de chaque offre |
| `filterurn`, `filtervalue`, `date1`, `value1`, `date2`, `value2` | **ignorés** |

Les carrousels s'affichent en grille. Les filtres que l'ancien plugin ajoutait à la requête ne sont pas transmis à PIVOT : la sélection s'affiche sans eux. Un éditeur ou un administrateur connecté voit alors, au-dessus des vignettes, un avertissement avec le shortcode `[pivot_offres]` à poser à la place, une fois le filtre porté dans la requête PIVOT elle-même. Les visiteurs ne le voient pas.

### Détails qui comptent

Les vignettes passent par le **même gabarit** que les pages de listing : si votre thème a surchargé `pivot-offres/parts/card.php`, sa version est reprise ici aussi.

Une erreur de configuration — page inexistante, source manquante — n'affiche un message qu'aux personnes qui peuvent administrer l'extension. Un visiteur ne voit rien.

---

## Robustesse des données

Les réponses de PIVOT varient d'une offre à l'autre : un champ présent ici peut manquer là. Toute lecture passe par `pivot_get()`, qui renvoie une valeur de repli plutôt qu'un avertissement PHP.

```php
$locality = pivot_get( $offer, 'address.locality' );      // null si absent
pivot_echo( $offer, 'address.zip', '<span>', '</span>' );  // n'affiche rien si absent
```

Une offre incomplète produit une fiche plus courte, jamais une erreur.

---

## Personnalisation

### Gabarits

Copiez-les dans votre thème, dans un dossier `pivot-offres/`, pour les surcharger : `listing.php`, `detail.php`, `parts/card.php`, `parts/filter-range.php`, `parts/filter-date.php`, `parts/closures-alert.php`, `parts/closures.php`, et `parts/inline.php` pour le bloc du shortcode `[pivot_offres]` : un thème qui pose ses vignettes dans des colonnes Bootstrap sur ses pages de listing y reprend la même grille.

Un thème qui réécrit `listing.php` affiche lui-même l'image d'en-tête : `$pivot_listing['image']` en donne l'adresse, et `$pivot_listing['image_id']` son identifiant dans la médiathèque (0 si elle n'en vient pas), pour `wp_get_attachment_image()`.

Il applique aussi le nombre de colonnes, `$pivot_listing['columns']` (de 1 à 6). Le gabarit de l'extension pose la classe `pivot-cols-N` sur la grille, et `pivot.css` en tire les paliers. Un thème bâti sur Bootstrap pose plutôt chaque vignette dans une colonne. Comme le script réécrit la grille dès que l'index arrive, il lui donne les classes de cette colonne dans `data-column-class`, et il enveloppe chaque vignette de la même façon côté serveur :

```php
<?php $col = 'col-12 col-sm-6 col-lg-4'; // trois colonnes ?>
<div id="pivot-grid" class="row" data-column-class="<?php echo esc_attr( $col ); ?>">
	<?php foreach ( $pivot_slice as $pivot_item ) : ?>
		<div class="<?php echo esc_attr( $col ); ?>">
			<?php Pivot_Templates::instance()->part( 'card', array( 'item' => $pivot_item ) ); ?>
		</div>
	<?php endforeach; ?>
</div>
```

Pour afficher les groupes de critères, un thème qui réécrit ses critères les parcourt par `Pivot_Templates::filter_groups( $filters, $pivot_listing, $lang )`. La fonction renvoie des blocs `key`, `label` et `filters`. Un bloc a un `label` quand il réunit un groupe ; il en est dépourvu pour un critère seul.

Un thème qui réécrit `listing.php` et ses critères doit prévoir les contrôles `range` et `date` : sans cela, un critère numérique ou de date retombe sur une liste déroulante vide. Le plus simple est de déléguer aux gabarits de l'extension, qui portent les attributs `data-*` lus par le script :

```php
<?php if ( 'range' === $filter['type'] ) : ?>
	<?php Pivot_Templates::instance()->part( 'filter-range', array( 'filter' => $filter ) ); ?>
<?php elseif ( 'date' === $filter['type'] ) : ?>
	<?php Pivot_Templates::instance()->part( 'filter-date', array( 'filter' => $filter ) ); ?>
<?php endif; ?>
```

### Toute image déclare sa taille

Une image sans `width` ni `height` n'a pas de place réservée : la page se décale quand elle arrive, et une image lente peut s'étaler avant que la feuille de style ne la contienne. Chaque `<img>` d'un gabarit porte donc ses dimensions, sans les mesurer : on reprend la taille demandée à PIVOT.

- **Pictogramme :** `pivot_picto_img( $urn, $usage, $attrs )`, ou `pivot_picto_img_url( $url, $attrs )` pour une adresse déjà calculée (celle de l'index, d'un classement). Ces fonctions écrivent la balise avec la taille demandée. Un usage qui ne donne qu'une dimension (`'h' => 25`) est demandé à PIVOT dans un cadre carré (`w=25;h=25`) : PIVOT renvoie exactement ce cadre, le dessin centré sur un fond transparent. Seuls les classements gardent leur seule hauteur, leur largeur suivant le nombre d'étoiles.
- **Photo demandée en largeur et hauteur** (`;w=428;h=285`) : ces deux valeurs.
- **Photo demandée sur une seule dimension**, ou miniature PIVOT (`THB_LW` 480 px de large, `THB_MW` 300 px) : les proportions du cadre d'affichage, 16/9 par défaut. Le navigateur en tire une place provisoire, puis adopte les vraies proportions de l'image une fois chargée.
- **Si le CSS ne fixe qu'une dimension** (une hauteur, par exemple), il doit fixer l'autre à `auto`. Sans cela, l'attribut devient une taille imposée.
- **Marqueur Leaflet :** passez `iconSize` et `iconAnchor` à `L.icon()`. `Pivot_Pictos::size( $urn, $usage )` les donne.

### Lire et afficher les champs d'une offre

Un gabarit de fiche lit les champs par ces fonctions, plutôt que de les réécrire dans le thème :

| Fonction | Renvoie |
|---|---|
| `Pivot_Fields::raw( $offer, $urn, $lang )` | valeur brute du premier champ : urn de valeur, date, nombre |
| `Pivot_Fields::value( $offer, $urn, $lang )` | valeur affichable : libellé traduit d'un choix, « Oui »… |
| `Pivot_Fields::label( $spec, $type_id, $lang )` | libellé d'un champ, de l'offre ou du thesaurus |
| `Pivot_Fields::offer_label( $offer, $urn, $lang )` | libellé du champ d'une offre |
| `Pivot_Fields::subcat_labels( $offer, $lang, $subcat, $with_value )` | libellés d'une sous-catégorie : environnements, revêtements… |
| `Pivot_Templates::category_rows( $offer, $lang, $cat, $subcat )` | champs renseignés d'une catégorie (`urn:cat:visite`…) : `urn`, `type`, `label`, `value`, et pour une case qui est l'option d'un champ à choix multiples, `group` et `group_label` (« Langues de visite ») |
| `Pivot_Templates::grouped_specs( $offer, $lang )` | tous les champs, par catégorie ; chaque ligne porte aussi son `type` |
| `Pivot_Templates::offer_description_html( $offer, $lang, $urns )` | descriptif avec la mise en forme de PIVOT, filtré ; `offer_description()` le donne en texte |
| `Pivot_Shortcodes::query_items( $query, $number, $shuffle, $lang )` | offres d'une requête, pour un carrousel de thème ; en cache, l'aléatoire tiré à chaque affichage |

**Une valeur de champ s'affiche par `Pivot_Fields::html( $value, $type )`**, jamais par `esc_html()` seul. Un champ `TextML` (compléments de visite, de tarif, horaires…) porte du HTML : échappé, il s'afficherait `<p>` compris. `html()` le filtre par `wp_kses_post()` et échappe toute autre valeur. Ce HTML ne tient ni dans un `<p>` ni dans un `<span>` : prévoyez un `<div>`. Là où il faut une ligne de texte — une liste, un attribut —, `Pivot_Fields::text( $value, $type )` réduit le HTML à son texte.

```php
<?php foreach ( Pivot_Templates::category_rows( $offer, $lang, 'urn:cat:tarif' ) as $row ) : ?>
	<div>
		<strong><?php echo esc_html( $row['label'] ); ?></strong>
		<?php echo Pivot_Fields::html( $row['value'], $row['type'] ); ?>
	</div>
<?php endforeach; ?>
```

Un `TextML` sans texte (`<p><br></p>`) est un champ vide : `Pivot_Fields::render()` renvoie alors une chaîne vide, et le champ n'apparaît pas.

### Un gabarit par type d'offre

Une fiche d'hébergement n'a pas à ressembler à une fiche d'itinéraire. Le gabarit le plus spécifique disponible est utilisé, du plus précis au plus général :

```
pivot-offres/detail-chb-01-000rv1.php     une offre nommément désignée
pivot-offres/detail-type-10.php           un type PIVOT
pivot-offres/detail-evenement.php         une famille
pivot-offres/detail.php                   le gabarit commun
```

Les vignettes suivent la même règle : `parts/card-type-10.php`, `parts/card-evenement.php`, `parts/card.php`.

Vous n'écrivez que ce que vous voulez distinguer, le reste est hérité.

#### La vignette et le JavaScript

Une page de listing est rendue deux fois : par le serveur d'abord, puis par le navigateur, qui réécrit la grille dès que l'index arrive — y compris sur la première page, et à chaque recherche, filtre ou changement de page.

Dès qu'un gabarit de vignette est présent dans votre thème, **le plugin l'exécute au moment de construire l'index et embarque le HTML obtenu**, dans chaque langue. Le navigateur le repose tel quel : votre vignette est la même partout, sans qu'il faille l'écrire une seconde fois en JavaScript.

Ce pré-rendu ne se déclenche que pour les types dont le gabarit sort du gabarit commun. Un site qui n'a rien surchargé garde exactement l'index d'avant. À l'inverse, une vignette surchargée pour tous les types **multiplie l'index par trois environ** (× 2 après compression) : c'est le prix d'un rendu fidèle, et il ne se paie que là où vous l'avez demandé.

Le rendu JavaScript de `assets/js/pivot-listing.js` ne sert plus que pour le gabarit commun, dont il reproduit la structure. Dès que votre thème fournit une vignette, c'est elle qui est rendue, des deux côtés.

Après chaque rendu de la grille, le script émet l'événement `pivot:rendered` sur `#pivot-grid` : un script de thème qui décore les vignettes s'y raccroche, comme `pivot-closures.js` pour les fermetures.

Conséquence pratique : **un gabarit de vignette modifié ne se voit qu'après reconstruction de l'index**, alors qu'un gabarit de fiche s'applique immédiatement. Videz l'index depuis **Cache et outils** pendant que vous travaillez dessus.

### Les familles

Les familles évitent d'écrire un gabarit par type : PIVOT en compte une centaine. Ce sont **celles que PIVOT déclare lui-même**, lues par le service `thesaurus/family` : hébergement, découverte et divertissement, itinéraires… Rien n'est deviné.

Le slug qui entre dans le nom du gabarit dérive du **libellé français** de la famille, quelle que soit la langue de la page. Autrement dit `detail-hebergement.php` s'applique aussi bien à `/hebergements/` qu'à `/nl/verblijven/` : vous écrivez un gabarit, pas un par langue. Si une famille n'a pas de libellé français, son urn sert de slug — `detail-fam-1.php` — plutôt qu'un libellé d'une autre langue, qui rendrait le nom du fichier instable.

**PIVOT → Types d'offres** liste les types réellement rencontrés dans vos pages. Pour chacun : sa famille, les gabarits cherchés — fiche et vignette, du plus précis au plus général — et **celui qui est réellement en service**, dans votre thème ou dans le plugin. C'est l'écran à ouvrir pour savoir où écrire.

La famille reste modifiable au cas par cas. Seules ces **corrections** sont enregistrées : un type laissé sur la famille de PIVOT continue de la suivre, y compris si PIVOT le reclasse plus tard.

**Si le service `family` ne répond pas**, aucune famille n'est connue et tous les types passent par le gabarit commun. Aucune famille de remplacement n'est inventée : des slugs maison ne correspondraient à aucun de vos gabarits, et le rattachement serait faux sans que rien ne le signale. L'écran le dit et refuse d'enregistrer, pour ne pas figer ce vide dans la configuration.

Par le code : `pivot_type_family`, `pivot_type_families`, `pivot_template_hierarchy`.

### Des champs en plus sur certaines vignettes

Une vignette d'événement a besoin des dates ; une vignette d'hébergement, de la capacité. Ces champs doivent **voyager avec l'index** : la pagination et la recherche se faisant dans le navigateur, une vignette ne peut pas interroger PIVOT au moment de s'afficher.

Cela se déclare dans le code, à côté du gabarit qui s'en sert :

```php
add_filter( 'pivot_card_fields', function ( $fields, $type_id ) {
	if ( 'evenement' === Pivot_Types::family( $type_id ) ) {
		$fields[] = 'urn:obj:date';
		$fields[] = 'urn:fld:lieuevt';
	}
	return $fields;
}, 10, 2 );
```

Les valeurs arrivent dans `$item['x']`, sous l'urn privée de son préfixe :

```php
$dates = pivot_get( $item, 'x.date.values', array() );  // une entrée par période
$lieu  = pivot_get( $item, 'x.lieuevt.value' );
```

Modifier ce filtre change ce que contient l'index : reconstruisez-le pour que les vignettes en profitent.

Ce filtre **transporte la donnée, il n'affiche rien**. Le gabarit commun ignore `$item['x']` : c'est à votre gabarit de famille de décider ce qui se voit et où. L'écran **Types d'offres** rappelle, pour chaque type, les champs déclarés — utile quand une donnée manque, comme quand une donnée embarquée ne se voit nulle part.

#### Les champs structurés, et les dates en particulier

Un champ peut être un **objet** : `urn:obj:date` ne porte pas de valeur propre, ses dates et ses heures vivent dans des champs enfants, et l'objet peut se répéter — plusieurs périodes pour un même événement.

Le plugin descend dans ces objets et assemble une phrase lisible plutôt qu'une suite d'étiquettes :

```
26/08/2026
Du 01/09/2026 au 05/09/2026, de 10:00 à 18:00, Fermé le lundi
Du 12/12/2026 au 20/12/2026          (reconstruit depuis l'intervalle consolidé)
```

Chaque période est une entrée de `values` ; `value` en donne la concaténation.

### Territoires de chasse sur la carte d'un listing

Les territoires où une chasse est déclarée **le jour même** sont dessinés sur la carte : en rouge plein quand la chasse ferme les chemins au public, en orange pointillé sans fermeture. Un panneau **replié** en haut à droite de la carte, le bouton **Chasse**, porte le nombre de territoires en chasse visibles. Déplié, il permet de masquer les territoires, de **choisir un autre jour** (jours précédent et suivant, ou calendrier, à partir d'aujourd'hui), et donne la légende et la source. Un clic sur un territoire donne le mode de chasse (battue, affût, autre), la fermeture et la date.

**Où, et comment l'activer** — aucun gabarit n'a à s'en occuper :

| Carte | Affichage | Réglage |
| --- | --- | --- |
| Listing (`#pivot-map`, gabarit du plugin ou du thème) | ajouté par le script du listing | **PIVOT → Réglages → Cartographie → Territoires de chasse** : *sur les cartes des listings*, puis le réglage **Territoires de chasse** de chaque page : *Automatique* (par défaut, quand la page contient des itinéraires, types de `pivot_track_offer_types`), *Toujours* ou *Jamais* |
| Fiche d'itinéraire, carte dessinée par le thème avec Leaflet | ajouté à **toute carte Leaflet** de la fiche, sans code du thème | **PIVOT → Réglages → Cartographie** : *sur les cartes des fiches d'itinéraire* |

Sur une fiche d'itinéraire, le plugin pose juste après Leaflet (handle `leaflet`, celui du plugin) un crochet `L.Map.addInitHook` : chaque carte créée sur la page reçoit le panneau. Le crochet ne s'imprime que si le thème charge `leaflet` ; Leaflet n'est pas chargé pour autant sur une fiche sans carte. Pour exclure une carte, mettez `data-pivot-hunting="off"` sur son conteneur. Ailleurs (une autre page, un autre handle de Leaflet), un thème peut l'ajouter lui-même à sa carte : `Pivot_Hunting::enqueue( $lang )` en PHP, puis `PivotHunting.attach( map )` en JavaScript.

Les données viennent du Service public de Wallonie : [Chasse - Territoires et dates (version anonymisée)](https://geoportail.wallonie.be/catalogue/999ef018-235f-4a38-94c9-cc0c79da61b8.html) (DNF), synchronisées chaque jour avec les déclarations de chasse, sous licence CC-BY 4.0 : la carte cite la source dans son attribution. Elles n'ont pas de valeur légale ; le panneau le rappelle et renvoie vers [partageonslaforet.be](https://partageonslaforet.be/). Elles couvrent la saison en cours (1er juillet – 30 juin).

C'est le **navigateur du visiteur** qui interroge le service ArcGIS du SPW (il accepte les autres domaines) : la table des dates (`/1/query`) donne les territoires du jour, la couche des territoires (`/0/query`, GeoJSON simplifié) leurs contours, environ 70 Ko un mardi, 300 Ko un samedi de novembre. Rien ne passe par WordPress ni par PIVOT, et chaque date lue reste en mémoire le temps de la page. Si le service ne répond pas, le panneau le dit et la carte reste utilisable. Le code est dans `assets/js/pivot-hunting.js` et `includes/class-pivot-hunting.php`.

Filtres : `pivot_hunting_enabled` (afficher ou non : `$enabled`, la page ou l'offre, `listing` ou `detail`), `pivot_hunting_style` (options Leaflet des contours `closed` et `open` ; ils portent aussi les classes `pivot-hunting-closed` et `pivot-hunting-open`), `pivot_hunting_info_url` (lien sous la légende, vide pour l'ôter), `pivot_hunting_service` (adresse du service). Le panneau est `.pivot-hunting` dans `assets/css/pivot.css`.

### Bulle d'une épingle sur la carte d'un listing

Un clic sur une épingle ouvre un aperçu de l'offre : photo (masquée tant que le tracé GPX est affiché), type d'offre, nom, prochaine date pour un événement, localité, bouton **Voir la fiche** et, pour un itinéraire, **Afficher le tracé**. Rien à configurer : le rendu vit dans `assets/js/pivot-listing.js` et `assets/css/pivot.css`.

Le thème règle la couleur du bouton par `--pivot-popup-accent` (texte blanc dessus ; gris foncé par défaut) et la police par `--pivot-popup-font` (à défaut celle de la page autour de la carte), par exemple `#pivot-map { --pivot-popup-accent: #6e217d; }`. Les éléments portent les classes `pivot-map-popup-*` dans `.pivot-map-popup-wrap`. Pour y ajouter une donnée du thème (prix, capacité…), écoutez l'événement `pivot:popup`, émis sur la carte à chaque ouverture avec `detail.item` (l'offre de l'index, `x` compris) et `detail.popup` (l'élément de la bulle) :

```js
document.getElementById( 'pivot-map' ).addEventListener( 'pivot:popup', function ( event ) {
	var price = event.detail.item.x && event.detail.item.x.tarifind_pmin;
	if ( price ) {
		event.detail.popup.querySelector( '.pivot-map-popup-title' ).insertAdjacentHTML( 'afterend', '<p>' + price + ' €</p>' );
	}
} );
```

### Tracé GPX sur la carte d'un listing

Sur la carte d'une page de listing, la bulle d'un itinéraire propose **Afficher le tracé** : le fichier GPX de l'offre est chargé et dessiné sur la carte, qui se recadre dessus. Un seul tracé à la fois ; le bouton devient **Masquer le tracé**. Rien à configurer, et aucun gabarit à écrire : le comportement vit dans `assets/js/pivot-listing.js` et sert tous les thèmes qui gardent `#pivot-map`.

Le GPX est un média lié de type `urn:val:typmed:gpx`, lu par `Pivot_Templates::offer_gpx( $offer )` — la même fonction sert au téléchargement et à la carte d'une fiche. Le service media de PIVOT autorise la lecture depuis un autre domaine : le navigateur charge le fichier directement, sans relais par le site.

**Selon la richesse des données de la page :**

- **Complet avec offres liées** : l'index connaît l'adresse du GPX (`$item['g']`). Le bouton n'apparaît que pour les offres qui en ont un.
- **En deçà**, PIVOT ne dit pas quel média est un GPX. Le bouton est proposé sur la foi du type — les itinéraires, réglables par `pivot_track_offer_types` — et l'adresse est demandée au clic à la route `GET /wp-json/pivot/v1/gpx/CODE`. Elle lit l'offre au niveau de la fiche détail, dans le même cache : le premier clic coûte un appel à PIVOT, les suivants rien. Une offre sans GPX répond 404 et le bouton affiche **Tracé indisponible**.

Le trait se règle par `pivot_track_style` (options d'un `L.Polyline` : `color`, `weight`, `opacity`) ou en CSS : il porte la classe `pivot-map-track-line`, sur un liseré blanc `pivot-map-track-casing`, et `stroke` y prend le pas sur `color`. La bulle est enveloppée dans `.pivot-map-popup`, le bouton est `.pivot-map-track-button` (`aria-pressed` quand le tracé est affiché). À chaque tracé affiché ou masqué, l'événement `pivot:track` est émis sur la carte, avec `detail.code` et `detail.shown`.

### Zones de fermeture : chasse, travaux, inondation

PIVOT décrit les fermetures d'un itinéraire par des offres à part, de type **Zone de fermeture** (33), liées à l'itinéraire. Chaque zone porte son type de fermeture (`urn:fld:typeferm` : période de chasse, travaux, inondation, sanitaire) et ses jours de fermeture, en objets `urn:obj:date`. Un itinéraire peut traverser plusieurs zones : leurs dates s'additionnent.

Le plugin les lit tout seul, sans configuration :

- **Vignette** : « L'itinéraire est fermé ce jeudi 1 octobre » en rouge le jour d'une fermeture, et « Impact chasse + » en orange tant qu'il reste une fermeture à venir. Le « + » mène au bloc des dates de la fiche. Les périodes voyagent dans l'index, sous `$item['cl']` : `[début, fin, type]`, en AAAAMMJJ, les jours qui se touchent réunis.
- **Fiche** : une alerte sous l'en-tête, fermée aujourd'hui ou prochaine fermeture (`parts/closures-alert.php`), et la liste de toutes les dates à venir, mois par mois, avec les zones concernées (`parts/closures.php`, ancre `#pivot-closures`).

**Le jour est celui du visiteur.** Une vignette est rendue dans l'index pour plusieurs jours, une fiche peut sortir d'un cache de page : le serveur écrit les périodes dans `data-pivot-closures` avec l'état du jour où il rend la page, et `assets/js/pivot-closures.js` le recalcule dans le navigateur. Le balisage est libre ; le script reconnaît, dans l'élément qui porte `data-pivot-closures` :

| Attribut | Effet |
|---|---|
| `data-pivot-closure="today"` | affiché si l'offre est fermée aujourd'hui |
| `data-pivot-closure="upcoming"` | affiché s'il reste une fermeture, aujourd'hui compris |
| `data-pivot-closure="open"` / `"next"` / `"none"` | ouverte aujourd'hui / fermée un jour prochain / plus aucune fermeture ; plusieurs conditions séparées par une espace doivent toutes être remplies |
| `data-pivot-closure-kind="pchasse"` | restreint la condition à un type de fermeture |
| `data-pivot-closure-date="today"` / `"next"` | reçoit la date du jour / de la prochaine fermeture, en toutes lettres |
| `data-pivot-closure-end="AAAAMMJJ"` | ligne masquée une fois la date passée, signalée `is-today` le jour même |

`Pivot_Closures` fournit de quoi l'écrire dans un gabarit de thème : `periods()`, `schedule()`, `status()`, `when()`, `date_tag()`, et `badges()` pour les pastilles d'une vignette.

```php
<?php echo Pivot_Closures::badges( pivot_get( $item, 'cl', array() ), array( 'url' => $pivot_url, 'type' => 8 ) ); ?>
```

**Deux conditions côté données :**

- La page de listing doit être réglée sur **Complet avec offres liées**. En deçà, PIVOT ne donne d'une offre liée que son code — pas même son type : impossible de savoir que c'est une zone de fermeture. La fiche détail, elle, est toujours demandée à ce niveau.
- Les dates d'une zone peuvent changer sans que l'itinéraire soit modifié : le différentiel de nuit ne le voit pas. La reconstruction complète régulière (`Listes d'offres`, 7 jours conseillés) les rattrape.

La version 2.9.0 ajoute ces données, et l'adresse du GPX, aux fiches gardées pour le différentiel : la première mise à jour de nuit qui suit fait une reconstruction complète. Pour les voir tout de suite, reconstruisez depuis **Cache et outils**.

Par le code : `pivot_closure_offer_types`, `pivot_closure_impact_label`, `pivot_closure_closed_text`, `pivot_closure_open_text`.

### Ajouter un événement à son agenda

Un bouton **Ajouter à mon agenda** ouvre un petit menu à trois entrées :

- **Fichier .ics** : Apple Calendrier, Outlook pour ordinateur, Thunderbird, et la plupart des agendas sur téléphone ;
- **Google Agenda** et **Outlook.com** : le formulaire de création d'événement du service, prérempli.

Le gabarit de fiche commun (`detail.php`) le pose dans l'encart latéral de toute offre qui a des dates. Dans un gabarit de thème, une ligne suffit :

```php
<?php if ( Pivot_Calendar::has_dates( $pivot_offer ) ) : ?>
	<?php echo pivot_calendar_button( pivot_get( $pivot_offer, 'code' ), array( 'name' => $pivot_name ) ); ?>
<?php endif; ?>
```

`pivot_calendar_button()` ne prend que le code de l'offre : les dates sont lues au moment du clic. Le bouton se pose donc aussi dans une vignette, dont le HTML est figé dans l'index (voir `templates/examples/card-evenement.php`). **Reconstruisez les index** après l'avoir ajouté à une vignette.

| Argument | Rôle |
|---|---|
| `class` | classes du bouton, pour reprendre ceux du thème (`btn btn-primary`) ; par défaut `pivot-button pivot-button-ghost` |
| `name` | nom de l'offre, lu par les lecteurs d'écran à la suite du libellé : utile quand une page porte plusieurs boutons |
| `icon` | HTML de l'icône (`<i class="far fa-calendar-plus"></i>`) ; `false` pour aucune ; par défaut un calendrier en SVG |
| `label` | libellé du bouton |
| `lang` | langue des entrées ; par défaut celle de la page |

Le menu est un `<details>` : il s'ouvre au clic comme au clavier, sans script. `assets/js/pivot-calendar.js`, chargé avec le bouton, le referme quand on clique ailleurs, qu'on appuie sur Échap ou qu'un agenda a été choisi.

**Ce que reçoit l'agenda.** Le point d'entrée est `/?pivot_calendar=CODE&pivot_to=ics|google|outlook&pivot_lang=fr`. Il n'est pas indexé (`X-Robots-Tag`, liens `nofollow`) et pas mis en cache de page.

- Le fichier .ics reçoit **toutes les périodes à venir** de l'événement, une entrée par période, 50 au plus ; Google et Outlook.com, qui n'acceptent qu'un événement, **la période en cours ou la prochaine**. Pour un événement terminé : la dernière période.
- Une période **d'un jour, avec une heure de début**, devient un rendez-vous, de la première heure d'ouverture à la dernière heure de fermeture, ou d'une heure si la fermeture n'est pas connue. Une fermeture avant l'ouverture (22:00 – 02:00) passe au lendemain.
- Une période **sans heure, ou sur plusieurs jours**, devient une entrée « journée entière », marquée disponible : une exposition de trois mois ouverte de 10 à 18 heures ne doit pas occuper l'agenda jour et nuit. Ses horaires vont dans la description.
- La description reprend les dates et horaires tels que la fiche les écrit, le début du descriptif, puis l'adresse de la fiche. Le lieu est l'adresse complète de l'événement, sur une ligne (`Pivot_Calendar::location()`) : lieu nommé (champ « lieu de l'événement », à défaut salle liée), rue avec numéro et boîte, lieu-dit, code postal et localité, pays (« Place Saint-Remacle 24, 4970 Stavelot, Belgique »). Sans rue, c'est l'adresse de la salle liée si elle en a une. Beaucoup d'événements n'ont dans PIVOT que le code postal et la localité : le pays aide alors l'agenda à situer l'adresse. Pour l'export d'une page, cette ligne est préparée dans chaque langue à la construction de l'index (clé `el`).
- Les heures sont lues dans le fuseau de `pivot_timezone` et écrites en temps universel.

Par le code : `pivot_calendar_event` retouche une entrée (titre, description, lieu) ; `pivot_calendar_links` retire ou ajoute une entrée du menu.

#### Exporter l'agenda d'une page

Une page de listing qui contient des événements propose **Exporter dans mon agenda (.ics)** : un fichier avec tous ses événements à venir, une entrée par période. Le gabarit commun (`listing.php`) le pose sous les critères. Dans un gabarit de thème :

```php
<?php echo pivot_calendar_listing_button( $pivot_listing, array( 'class' => 'btn btn-primary' ) ); ?>
```

Mêmes arguments que le bouton d'un événement (`class`, `label`, `icon`, `lang`). Rien n'est rendu si la page n'a pas d'événement. C'est un formulaire : posez-le **hors du formulaire des critères**, un formulaire ne s'imbrique pas dans un autre.

- **L'export suit les filtres.** Le bouton affiche le nombre d'événements gardés. `pivot-listing.js` tient à jour la liste des offres que les filtres et la recherche gardent, et le serveur n'exporte que celles-là. Sans filtre, ou sans JavaScript, c'est toute la page. Le bouton se désactive quand aucun événement ne reste.
- **Aucun appel à PIVOT au moment de l'export.**
  - À la construction de l'index, chaque offre garde ses périodes avec leurs heures dans sa fiche neutre (clé `ev`, qui ne passe pas dans l'index public).
  - À chaque publication de l'index, l'agenda de la page est préparé dans chaque langue et rangé dans le cache privé.
  - L'export l'assemble au moment de la demande et écarte les périodes terminées ce jour-là. Au plus 50 entrées par événement et 2 000 par fichier.
- **Après la mise à jour du plugin, reconstruisez les index** des pages d'événements. Sans cela, le bouton n'apparaît pas, et le point d'entrée répond que l'agenda est en préparation. La mise à jour de nuit suivante le fait de toute façon : le format des fiches neutres a changé (`RECORD_FORMAT` 5).

Le point d'entrée est `POST /?pivot_calendar_listing=ID&pivot_lang=fr`, avec un champ `codes` facultatif (codes séparés par des virgules). Le fichier porte le titre de la page (`X-WR-CALNAME`). Le filtre `pivot_calendar_event` s'applique aussi à ces entrées, au moment de la publication : il reçoit alors la fiche neutre de l'offre au lieu de l'offre.

### Gabarits d'exemple

`templates/examples/` contient deux fichiers commentés qui ne sont jamais chargés : `card-evenement.php` et `detail-hebergement.php`. Copiez-les dans `pivot-offres/` de votre thème et renommez-les pour qu'ils s'appliquent.

### Champs écartés : deux niveaux, à ne pas confondre

**Écartés partout.** Les **filtres de catégorisation** — les champs dynamiques par lesquels chaque opérateur marque ses offres — et les **filtres Cirkwi** disparaissent du catalogue de champs, des suggestions de critères, des fiches et des vignettes. Ils ne sont donc pas non plus filtrables. Ils servent au classement interne et à l'export, pas à décrire une offre.

La reconnaissance se fait sur le drapeau `dynamic` du thesaurus, sur la catégorie `urn:cat:filtre`, et sur les fragments `filtcat` et `cirkwi` dans l'urn. Les champs dépréciés sont écartés de la même façon. Pour en ajouter : le filtre `pivot_excluded_urn_patterns`.

**Masqués au visiteur, mais toujours filtrables.** D'autres champs n'ont rien à montrer à un visiteur — identifiants internes, statut juridique, données de gestion, ou champs déjà affichés ailleurs sur la fiche — tout en restant de bons critères de recherche. Ceux-là restent dans le catalogue et disparaissent seulement de l'écran.

**Cette liste se règle depuis l'administration.** L'écran **PIVOT → Champs affichés** liste les champs réellement rencontrés dans vos pages, sur trois niveaux — catégorie, sous-catégorie, champ — avec une case à chacun. Décocher masque, recocher rétablit, y compris un champ que le plugin masque par défaut.

La case d'une catégorie commande tous ses champs et **n'enregistre qu'une seule règle**. Pour exprimer « tout sauf celui-ci » : décochez la catégorie, puis recochez le champ à garder. Une zone de recherche filtre la liste, et un bouton efface tous les réglages d'un coup.

Seuls les **écarts** sont enregistrés : un champ auquel personne n'a touché continue de suivre les règles livrées, même si une mise à jour les modifie. La mention « réglé ici » signale les champs que vous avez déplacés.

Les champs écartés partout y figurent aussi, en lecture seule et sans case : ils ne sont ni affichables ni filtrables, et les voir évite de les chercher ailleurs.

**Après un changement, reconstruisez les index.** Les fiches détail suivent immédiatement, mais les vignettes et les descriptifs des listings sont écrits dans les fichiers d'index.

Les règles restent également modifiables par code, et **le code a le dernier mot** : vos réglages sont fusionnés dans les listes avant que les filtres PHP s'appliquent.

| Règle | Filtre | Ce qui est masqué |
|---|---|---|
| urn exacte | `pivot_hidden_urns` | `nomreco`, `statjur`, `class:title`, `class:value`, `class:superior`, `idautor`, `dateech`, `hsu`, `url`, `copyr`, `nomofr`, `codecgt` |
| arbre entier | `pivot_hidden_urn_trees` | `urn:cat:ident`, `urn:cat:accueil:attest`, `urn:cat:filtre`, `urn:cat:cirkwi`, `urn:cat:link:contact`, `urn:cat:qrcode`, `urn:cat:hist`, `urn:cat:xml`, `urn:cat:note` |
| arbre sauf exceptions | `pivot_hidden_tree_exceptions` | sous `urn:cat:descmarket:descmarket`, tout sauf `urn:fld:descmarket` |

Un arbre se compare sur l'urn du champ **et** sur sa catégorie et sa sous-catégorie. La correspondance s'arrête aux frontières de segment : `urn:cat:notoriete` ne tombe pas sous la règle `urn:cat:note`.

`urn:cat:link:contact` est masqué **du tableau des informations**, pas de la fiche : téléphone, courriel et site ont leur propre bloc dans `detail.php`, qui lit les champs directement. La règle supprime le doublon, pas le contact.

Pour masquer un champ de plus, sans toucher au code :

```php
add_filter( 'pivot_hidden_urn_trees', function ( $trees ) {
	$trees[] = 'urn:cat:comptabilite';
	return $trees;
} );
```

### Champs dont l'urn porte la langue

La plupart des champs portent leurs traductions dans le thesaurus, sous une urn unique. **Quelques-uns non** : PIVOT publie une urn par langue, préfixée.

```
urn:fld:descmarket        français (forme nue)
nl:urn:fld:descmarket     néerlandais
en:urn:fld:descmarket     anglais
de:urn:fld:descmarket     allemand
```

C'est le cas des descriptifs, de la dénomination `urn:fld:nomofr` et de l'intitulé des médias. Le plugin en fait **un seul champ à quatre versions** : la fiche n'en montre qu'une, celle de la langue lue, avec repli sur la forme française quand la traduction manque.

Deux conséquences pratiques :

- **Vos règles d'exclusion s'écrivent une fois.** `urn:fld:nomreco` couvre aussi `nl:urn:fld:nomreco` : la comparaison se fait toujours sur l'urn débarrassée de son préfixe. Idem pour les gabarits, qui reçoivent l'urn nue dans `$row['urn']`.
- **La langue prime sur l'ordre des champs.** Le descriptif essaie toutes les urns de la langue demandée avant les formes nues. Sans cela, dès qu'on déclare plusieurs urns par `pivot_description_urns`, la première remplie en français gagnerait contre la deuxième remplie en néerlandais.

### Pictogrammes

PIVOT sert ses pictogrammes (classements, équipements, balisages, épingles de carte) sans en-tête de cache : chaque visiteur les lui redemande. Le plugin les copie dans `uploads/pivot-cache/pictos/`, dans les tailles et couleurs que le thème déclare, et `pivot_picto_url()` sert la copie locale :

```php
pivot_picto_url( 'urn:val:class:3star', 'class' );      // usage déclaré
pivot_picto_url( 'urn:fld:phone1', array( 'h' => 20 ) ); // paramètres PIVOT
pivot_picto_url( 'urn:fld:eqpsrv:wifi', 30 );            // hauteur, ancienne signature
```

Un pictogramme absent du dossier est servi par PIVOT, comme avant. Pour une urn dont PIVOT n'a qu'une image transparente, la fonction renvoie une chaîne vide, et `pivot_picto_is_empty( $urn )` permet d'afficher l'équipement en texte.

Les usages se déclarent par le filtre `pivot_pictos`. Ceux du plugin : `class` (h=22), `equipment` (h=30), `signal` (w=25) et `pin` (épingle de carte : modifier=pin, modifier=ori, w=30). Les urns sont soit des sources lues dans le thesaurus (`class`, `signal`, `equipment`, `types`), soit des urns explicites. Un paramètre répété s'écrit en tableau.

**La carte d'un listing pose chaque offre avec l'épingle de son type**, l'usage `pin` : la maison d'un hébergement, le calendrier d'un événement… Les types sont ceux que la dernière construction de l'index a relevés ; leur épingle part avec sa taille dans la configuration du script (`pins`), qui place la pointe sur l'offre avant que l'image n'arrive. Un type sans épingle chez PIVOT, ou un index pas encore construit, garde le marqueur de Leaflet. Les thèmes en héritent sans rien écrire. Une autre taille se règle sur l'usage `pin` (la carte suit, taille comprise) ; le filtre `pivot_map_pins` change les épingles d'une page, ou rend les marqueurs de Leaflet :

```php
add_filter( 'pivot_pictos', function ( $usages ) {
	$usages['pin']['args']['w'] = 40;                    // épingles de 40 px
	return $usages;
} );

add_filter( 'pivot_map_pins', '__return_empty_array' ); // marqueurs de Leaflet
```

```php
add_filter( 'pivot_pictos', function ( $usages ) {
	$usages['class']['args']['c'] = '71BE63';        // couleur des classements
	$usages['equipment']['urns'][] = 'urn:fld:pmr';  // une urn de plus
	$usages['contact'] = array(                      // un usage du thème
		'args' => array( 'h' => 20, 'c' => '5F7089' ),
		'urns' => array( 'urn:fld:phone1', 'urn:fld:mail1' ),
	);
	return $usages;
} );
```

Le téléchargement est automatique : à l'activation, chaque jour pour les pictogrammes manquants, et dès qu'un thème change ses usages (vérifié à l'ouverture de l'administration). Quand de nouveaux pictogrammes arrivent, les index sont reconstruits, puisque les vignettes en portent l'adresse. À la main : **PIVOT → Cache et outils → Pictogrammes**, ou `wp pivot pictos` (`--force` pour tout reprendre, `--dry-run` pour la liste).

Ces fichiers sont propres à chaque site et ne se versionnent pas. Ils vivent sous `uploads` pour survivre aux mises à jour du thème et du plugin, et **Tout vider** n'y touche pas : les index pointent vers eux.

### Styles

`assets/css/pivot.css` est volontairement discret et pilotable par variables :

```css
.pivot-listing, .pivot-detail {
	--pivot-accent: #0b5d3b;
	--pivot-radius: 0;
	--pivot-gap: 1rem;
}
```

Le nombre de colonnes d'une page de listing se règle dans son écran d'édition. `--pivot-card-min`, la largeur minimale d'une vignette, ne vaut plus que pour une grille sans nombre de colonnes, comme celle d'un `listing.php` de thème antérieur à ce réglage.

### Crochets PHP

| Crochet | Usage |
|---|---|
| `pivot_excluded_urn_patterns` | fragments d'urn écartant un champ de partout, filtrage compris |
| `pivot_hidden_urns` | urns masquées au visiteur, mais toujours filtrables |
| `pivot_hidden_urn_trees` | arbres masqués au visiteur, mais toujours filtrables |
| `pivot_hidden_tree_exceptions` | arbre masqué => urns qu'on y conserve |
| `pivot_description_urns` | urns essayées pour le descriptif de vignette et de fiche (par défaut `urn:fld:descmarket` seul) |
| `pivot_name_urns` | urns essayées pour la dénomination traduite d'une offre |
| `pivot_site_languages` | déclarer les langues du site |
| `pivot_default_language` | déclarer la langue par défaut |
| `pivot_current_language` | déclarer la langue de la requête en cours |
| `pivot_language_url` | fournir l'URL d'une page dans une langue |
| `pivot_hreflang_map` | codes hreflang publiés (fr-BE, nl-BE…) |
| `pivot_locale_map` | correspondance langue PIVOT / locale WordPress |
| `pivot_index_record` | enrichir la fiche neutre d'une offre avant traduction |
| `pivot_grouped_specs` | réorganiser les blocs de la fiche |
| `pivot_index_item` | enrichir une entrée d'index, avant le rendu de la vignette |
| `pivot_pictos` | tailles, couleurs et urns des pictogrammes copiés localement |
| `pivot_card_fields` | champs supplémentaires embarqués dans les vignettes d'un type |
| `pivot_track_offer_types` | types d'offre dont la carte propose le tracé GPX sans le connaître d'avance (8 par défaut) |
| `pivot_track_style` | style du tracé GPX sur la carte d'un listing |
| `pivot_hunting_enabled` | territoires de chasse sur une carte : oui ou non, par listing ou par fiche |
| `pivot_hunting_style` | style des territoires de chasse (`closed`, `open`) |
| `pivot_hunting_info_url` | lien d'information sous la légende des chasses |
| `pivot_hunting_service` | service ArcGIS des territoires de chasse |
| `pivot_map_pins` | épingles de la carte d'un listing, par type d'offre (`url`, `size`) ; vide pour les marqueurs de Leaflet |
| `pivot_offer_gpx` | adresse du fichier GPX d'une offre (proxy, CDN) |
| `pivot_closure_offer_types` | types d'offre lus comme des zones de fermeture (33 par défaut) |
| `pivot_closure_impact_label` | libellé court d'un type de fermeture : « Impact chasse » |
| `pivot_closure_closed_text` | phrase « fermé ce … » d'une vignette ou d'une fiche |
| `pivot_closure_open_text` | phrase « prochaine fermeture » d'une fiche |
| `pivot_type_families` | ajouter ou renommer des familles |
| `pivot_type_family` | forcer la famille d'un type d'offre |
| `pivot_template_hierarchy` | ajouter ou réordonner les gabarits candidats |
| `pivot_listing_index` | modifier l'index complet avant écriture |
| `pivot_offer_schema` | ajuster le JSON-LD d'une offre |
| `pivot_detail_title_parts` | éléments du titre d'une fiche : type, nom, localité, date |
| `pivot_title_type_label` | type placé avant le nom dans le titre d'une fiche |
| `pivot_offer_translated` | décider si une offre est traduite dans une langue (noindex, hreflang, plan du site) |
| `pivot_check_media_enabled` | vérifier ou non, en tâche de fond, les photos des fiches affichées |
| `pivot_event_prices` | montants (en euros) retenus pour le prix d'un événement dans le JSON-LD |
| `pivot_schema_type_map` | correspondance type PIVOT → type schema.org |
| `pivot_timezone` | fuseau des heures d'événement publiées en JSON-LD et envoyées aux agendas (`Europe/Brussels` par défaut) |
| `pivot_calendar_event` | retoucher une entrée d'agenda : titre, description, lieu (`$event`, `$source` — l'offre, ou sa fiche neutre pour l'agenda d'une page —, `$period`, `$lang`) |
| `pivot_calendar_links` | entrées du menu « Ajouter à mon agenda » (`ics`, `google`, `outlook`) |
| `pivot_listing_image` | image de partage (`og:image`) d'une page de listing |
| `pivot_sitemap_urls` | adresses publiées dans le plan du site XML |
| `pivot_detail_redirect` | destination de la redirection 301 d'une fiche demandée sous une autre forme que son adresse canonique ; chaîne vide pour la couper (`$target`, `$requested`, `$offer`) |
| `pivot_llms_txt` | contenu de `/llms.txt` |
| `pivot_field_control_map` | contrôle de filtre proposé pour chaque type de champ |
| `pivot_onboarding_tours` | étapes des visites guidées |
| `pivot_suggestion_ignored_urns` | champs à ne jamais proposer en critère |
| `pivot_image_url` | réécrire l'URL des images (CDN, proxy…) |
| `pivot_admin_capability` | droit requis pour la configuration : réglages, types d'offres, champs affichés, cache et outils, journal (`manage_options` par défaut) |
| `pivot_listing_capability` | droit requis pour gérer les pages de listing et le formulaire Shortcode (`edit_others_pages` par défaut : éditeurs et administrateurs) |
| `pivot_site_root` | racine utilisée pour construire les URL du plugin |
| `pivot_private_cache_dir` | emplacement du cache privé, hors de l'arborescence servie par le Web |
| `pivot_sslverify` | vérification du certificat lors des appels à PIVOT (`true` par défaut) |
| `pivot_logs_max_rows` | nombre maximal de lignes conservées dans le journal (50 000 par défaut) |
| `pivot_cache_flushed` | action déclenchée après une purge de cache |
| `pivot_offer_refreshed` | action déclenchée quand une offre est retirée du cache par le bouton **Rafraîchir l'offre** (`$code`, `$url`, `$type`) |
| `pivot_index_published` | action déclenchée après l'écriture d'un index (`$listing`, `$count`, `$previous`) |
| `pivot_offers_changed` | action déclenchée quand la fiche détail d'offres a changé : différentiel, ou reconstruction complète en « complet avec offres liées » (`$changed` : type par code, `$listing`) |
| `pivot_page_cache_urls` | adresses vidées du cache de page de W3 Total Cache (`$urls`, `$reason`) |
| `pivot_purge_logs` | action à déclencher (`do_action`) pour purger le journal sans attendre la maintenance quotidienne |

**À vérifier lors de la mise en service** : le descriptif par défaut est `urn:fld:descmarket`, seul. Les urns de téléphone, de courriel et de site web varient selon les types d'offres et les organismes. Consultez la structure logique de vos types (`/thesaurus/typeofr/{id}`) et ajoutez à `pivot_description_urns` si vos données portent d'autres niveaux de descriptif. Inutile d'y déclarer les variantes traduites : donnez l'urn nue, les versions préfixées par la langue sont trouvées seules.

```php
add_filter( 'pivot_description_urns', function () {
	return array( 'urn:fld:descmarket', 'urn:fld:desccourt' );
} );
```

---

## Journal

**PIVOT → Journal** liste les appels au webservice : service, URL, code HTTP, durée, poids, statut de cache. La clé `ws_key` n'y apparaît jamais.

Quatre niveaux, du plus verbeux au plus discret : *tout* (y compris les lectures en cache), *appels réseau et erreurs*, *avertissements*, *erreurs seulement*. En production, **Erreurs seulement** suffit et garde la table légère.

La rétention est réglable de 1 à 90 jours ; une tâche quotidienne supprime les entrées plus anciennes.

---

## Structure

```
pivot-offres/
├── pivot-offres.php              amorçage, activation, désactivation, reprises de version
├── uninstall.php                 nettoyage complet
├── includes/
│   ├── preflight.php             contrôles avant chargement : PHP, extensions, collisions, dossiers
│   ├── updater.php               mises à jour depuis les Releases GitHub
│   ├── helpers.php               pivot_get(), réglages, URL d'images
│   ├── class-pivot-i18n.php      langues, détection, ponts WPML et Polylang
│   ├── class-pivot-cache.php     cache fichier (aucune offre en base)
│   ├── class-pivot-logger.php    journal et rétention
│   ├── class-pivot-client.php    HTTP, paramètres matriciels, ws_key
│   ├── class-pivot-parser.php    XML PIVOT → tableaux normalisés
│   ├── class-pivot-thesaurus.php thesaurus en cache long
│   ├── class-pivot-listings.php  registre des pages de listing
│   ├── class-pivot-legacy-import.php reprise des pages de l'ancien plugin PIVOT
│   ├── class-pivot-repository.php lecture des offres et des requêtes
│   ├── class-pivot-index-builder.php construction de l'index client
│   ├── class-pivot-suggestions.php  critères déduits d'un échantillon d'offres
│   ├── class-pivot-fields.php    lecture des champs, exclusions, objets date
│   ├── class-pivot-closures.php  zones de fermeture liées : vignettes, alerte et dates de la fiche
│   ├── class-pivot-types.php     familles de types lues dans le thesaurus
│   ├── class-pivot-rewrites.php  URL de listing et fiches /details/
│   ├── class-pivot-rest.php      livraison de l'index, progression, GPX d'une offre
│   ├── class-pivot-calendar.php  « Ajouter à mon agenda » (.ics, Google Agenda, Outlook.com) et export de l'agenda d'une page
│   ├── class-pivot-seo.php       titres, canoniques, JSON-LD, llms.txt
│   ├── class-pivot-sitemap.php   pages de listing et fiches dans le plan du site XML
│   ├── class-pivot-media.php     photos supprimées dans PIVOT : vérification et retrait
│   ├── class-pivot-sitemap-yoast.php   les mêmes dans le plan du site de Yoast SEO
│   ├── class-pivot-templates.php rendu et aides d'affichage
│   ├── class-pivot-admin-bar.php boutons « Rafraîchir l'offre » (fiches) et « Reconstruire l'index » (listings)
│   ├── class-pivot-page-cache.php purge du cache de page de W3 Total Cache
│   ├── class-pivot-shortcodes.php shortcode d'insertion éditoriale
│   ├── class-pivot-legacy-shortcodes.php anciens [pivot_shortcode…], rendus par [pivot_offres]
│   ├── class-pivot-onboarding.php visites guidées
│   ├── class-pivot-pictos.php    copie locale des pictogrammes, commande wp pivot pictos
│   └── class-pivot-cron.php      tâches planifiées
├── admin/                        réglages, pages de listing, types d'offres, champs affichés, shortcode, outils, journal
├── templates/                    gabarits surchargeables, et exemples dans examples/
├── languages/                    .pot et catalogues nl, de, en
├── assets/                       CSS, JavaScript, et Leaflet dans vendor/
├── lib/plugin-update-checker/    bibliothèque des mises à jour (MIT)
└── .github/workflows/release.yml construction du zip et de la Release à chaque tag
```

---

## Points d'attention

- **WP-Cron** : si votre site le désactive (`DISABLE_WP_CRON`), déclenchez la reconstruction par un cron système : `wp cron event run --due-now`.
- **Fichier statique** : l'index est servi depuis `uploads`. Si votre configuration ne sert pas ce dossier directement, basculez **Livraison de l'index** sur **Route REST**.
- **Taille de l'index** : une requête de plusieurs milliers d'offres produit un JSON de plusieurs mégaoctets, téléchargé entièrement par le visiteur. Au-delà de ~2 000 offres par page, préférez plusieurs pages de listing plus ciblées. Un fichier est écrit **par langue** : quatre langues multiplient l'espace disque occupé, pas le poids téléchargé par le visiteur.
- **Vignettes surchargées et taille de l'index** : un gabarit de vignette dans votre thème fait embarquer le HTML rendu dans l'index, pour les types concernés. Mesuré sur 2 000 offres : 1,1 Mo → 3,5 Mo bruts, 55 Ko → 127 Ko compressés. Surchargez la vignette des familles qui en ont besoin plutôt que le gabarit commun, et le surcoût reste proportionné.
- **Après un déploiement** : réinitialisez le cache du thesaurus. Le filtrage par clé change la structure renvoyée, et les familles en dépendent.
- **Ajout d'une langue** : ajouter une langue dans l'extension de traduction périme tous les index. Ils se reconstruisent d'eux-mêmes, mais lancez-les depuis **Cache et outils** si vous voulez que la nouvelle version soit disponible immédiatement.
- **Une clé par opérateur** : PIVOT n'autorise qu'un opérateur touristique par clé, et désactive une clé utilisée depuis plusieurs adresses IP.
- **Leaflet** et Leaflet.markercluster sont livrés avec le plugin, dans `assets/vendor/`, et servis par le site : aucun appel à un CDN. La marche à suivre pour changer de version est dans `assets/vendor/README.md`.
