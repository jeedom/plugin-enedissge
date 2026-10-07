# Plugin Enedis SGE

## Présentation

Le plugin **Enedis SGE** récupère automatiquement les données de vos compteurs électriques (PRM) directement auprès d'Enedis :

- la **consommation d'énergie quotidienne**, historisée jour par jour ;
- les **informations techniques et contractuelles** du point de livraison : adresse, segment, type de compteur, heures creuses, tarif d'acheminement, puissance souscrite…

Chaque PRM correspond à un équipement Jeedom. Les données sont mises à jour automatiquement, sans action de votre part.

## Prérequis

- Une box Jeedom **connectée à votre compte market** (Réglages > Système > Configuration > Mises à jour/Market).
- Pour chaque PRM suivi, un **accord de communication des données** signé avec Domadoo. Sans cet accord, Enedis refusera les demandes.
- Le numéro de **PRM** (aussi appelé PDL) de chaque site : 14 chiffres, présent sur votre facture d'électricité ou sur l'écran du compteur Linky.

## Installation

1. Installez le plugin depuis le market, puis activez-le.
2. Aucune configuration n'est nécessaire : le plugin utilise automatiquement votre compte market.

À l'activation, le plugin programme ses relevés automatiques à une heure tirée au hasard entre 1h et 6h du matin.

## Ajouter des PRM

### Un par un

1. Cliquez sur **Ajouter un PRM** et donnez un nom à l'équipement (par exemple le nom du site).
2. Dans l'onglet **Équipement**, saisissez le numéro de **PRM** (14 chiffres).
3. Vérifiez que **Activer** est coché, puis cliquez sur **Sauvegarder**.

À la sauvegarde, les informations techniques du PRM sont récupérées immédiatement auprès d'Enedis.

> Un même PRM ne peut être ajouté qu'une seule fois. Si vous saisissez un PRM déjà présent, un message vous indique l'équipement concerné.

### Importer une liste

Pour ajouter plusieurs PRM d'un coup, cliquez sur **Importer une liste**. Vous pouvez soit charger un fichier CSV ou TXT, soit coller directement la liste.

Format attendu : **un PRM par ligne**, avec le nom du site en option.

```
25852098337945;Bureau Lyon
24380318190106;Entrepôt
30001650178964
```

- Séparateurs acceptés : point-virgule `;`, virgule `,` ou tabulation.
- Une ligne d'en-tête (`PRM;Nom`) est ignorée automatiquement.
- **Si le nom n'est pas fourni, le numéro de PRM est utilisé comme nom d'équipement.**
- Les PRM déjà présents sont ignorés.

Le résultat de l'import indique les PRM créés, ceux déjà présents et les lignes invalides.

> Lors d'un import en masse, les informations techniques ne sont pas récupérées immédiatement : elles seront complétées lors du prochain relevé hebdomadaire.

## Les commandes

Chaque équipement dispose des commandes suivantes.

### Mesures (historisées)

| Commande | Unité | Description |
|---|---|---|
| Energie | Wh | Énergie consommée par jour |
| Puissance | W | Réservée pour une prochaine version |

Les valeurs d'énergie sont enregistrées **à la date du jour de consommation**, et non à l'heure du relevé. Le graphique d'historique reflète donc exactement les journées mesurées par Enedis.

### Informations techniques et contractuelles

| Commande | Exemple |
|---|---|
| Adresse | 736 CH DES AMES DU PURGATOIRE |
| Code postal | 06600 |
| Commune | ANTIBES |
| Etat contrat | En service |
| Segment | C5 |
| Type compteur | Compteur Linky |
| Heures creuses | HC (22H56-6H56) |
| Tarif acheminement | Tarif BT<=36kVA Moyenne Utilisation… |
| Puissance souscrite | 6 kVA |
| Puissance raccordement | 9 kVA |

Ces commandes peuvent être utilisées dans vos scénarios et sur le dashboard.

## Mises à jour automatiques

| Donnée | Fréquence | Moment |
|---|---|---|
| Consommation quotidienne | Tous les jours | Entre 1h et 6h |
| Informations techniques | Une fois par semaine | Entre 1h et 6h, un jour fixe |

L'horaire est tiré au hasard à l'installation et reste le même ensuite. Vous pouvez le consulter dans **Réglages > Système > Moteur de tâches** (tâches `dailyPull` et `weeklyInfos`).

Enedis publie les consommations **le lendemain**. Chaque relevé quotidien récupère les 3 derniers jours, afin de rattraper automatiquement une donnée publiée en retard.

## Importer l'historique

Vous pouvez récupérer l'historique de consommation passé, jusqu'à **36 mois** en arrière.

### Pour plusieurs PRM

1. Sur la page du plugin, cliquez sur **Import historique**.
2. Choisissez la date de début.
3. Cochez les PRM concernés. Le champ de recherche filtre la liste par nom ou numéro de PRM, et **Tout cocher** ne s'applique qu'aux lignes affichées.
4. Cliquez sur **Importer**.

### Pour un seul PRM

Dans l'équipement, cliquez sur le bouton **Historique**. La fenêtre ne propose alors que ce PRM.

> Le PRM doit être sauvegardé avant de lancer l'import.

Le résultat s'affiche pour chaque PRM : nombre de jours importés, ou **Erreur** (passez la souris dessus pour voir le détail).

Un import peut prendre **15 à 20 secondes par PRM**. Ne fermez pas la fenêtre pendant l'opération.

Les jours déjà présents sont simplement mis à jour : relancer un import ne crée pas de doublon.

## Supprimer tous les PRM

Le bouton **Tout supprimer** sur la page du plugin supprime l'ensemble des équipements **ainsi que leurs historiques**. Une confirmation est demandée. Cette action est irréversible.

## Dépannage

**Les commandes restent vides**
Vérifiez que l'équipement est bien **activé**. Un équipement désactivé n'est jamais mis à jour.

**« Le PRM doit comporter 14 chiffres »**
Le numéro saisi est incomplet ou contient des caractères en trop. Un PRM comporte exactement 14 chiffres.

**Pas de valeur pour hier**
C'est normal en début de journée : Enedis publie les données le lendemain, parfois avec du retard. Elles seront récupérées lors d'un des relevés suivants.

**Erreur commençant par « SGE » dans les logs**
Il s'agit d'une réponse d'Enedis. Les cas les plus courants sont :

- **Aucune mesure trouvée** : Enedis ne dispose pas de données pour ce PRM sur la période demandée (compteur non communicant, mise en service récente…).
- **Habilitations / accord client** : l'accord de communication des données n'est pas (ou plus) valide pour ce PRM. Contactez Domadoo.
- **Erreur temporaire** : réessayez plus tard. Si l'erreur persiste, contactez le support.

**Consulter les logs**
Allez dans **Analyse > Logs > enedissge**. Pour plus de détails, passez le niveau de log du plugin en **Debug** dans sa configuration.