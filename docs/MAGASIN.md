# Magasin : pièces et moyens généraux

Le magasin tient le stock de ce que l'entreprise achète pour travailler : pièces et consommables de l'atelier
(plaquettes, pneus, huile), équipements remis aux livreurs (casques, sacs de livraison, tenues), téléphones,
outillage. Écran **Équipe › Véhicules et atelier › Magasin** (`/admin/magasin`).

Il est séparé du **Stock** des clients (marchandises des marchands, lié aux courses) : rien n'est partagé.

## Droit
« Magasin (pièces et moyens généraux) » (`supplies.manage`) : l'administrateur et le responsable du parc l'ont ; on
peut le donner à un rôle sur mesure (magasinier).

## Articles
Nom, catégorie (pièce détachée, consommable, équipement du livreur, téléphone et appareil, outillage, autre), unité
(pièce, paire, litre…), référence, seuil d'alerte, précisions (modèles compatibles). Un article qui ne sert plus
s'archive : il garde son historique et sort des totaux.

## Mouvements
| Mouvement | Effet | Demandé |
|---|---|---|
| **Entrée** | ajoute au magasin | quantité ; prix d'achat, fournisseur, facture (photo ou PDF) si on les a |
| **Sortie** | retire du magasin | quantité et motif (véhicule, personne à qui c'est remis) |
| **Perte ou casse** | retire du magasin | quantité et ce qui s'est passé |
| **Inventaire** | la quantité comptée remplace la quantité en magasin | quantité comptée (aucun écart : rien n'est écrit) |

- Une sortie ne dépasse jamais ce qui reste en magasin.
- Le journal ne se modifie pas : une erreur se corrige par un inventaire.
- **Prix moyen** : chaque entrée chiffrée recalcule le prix de l'article (moyenne pondérée des achats). Les sorties
  et la valeur du stock sont comptées à ce prix.

## Alertes
Le magasin passe sous le seuil d'un article, puis tombe à zéro : les comptes qui ont le droit « Magasin » sont
prévenus (cloche, temps réel), une fois par franchissement. Le lien ouvre la liste des articles à réapprovisionner.

## Technique
- Tables `supply_items`, `supply_locations` (le magasin ; la dotation d'une personne au lot suivant),
  `supply_levels` (cache, recalculable par `SupplyRoom::rebuild`), `supply_movements` (journal immuable).
- `App\Services\Supplies\SupplyRoom` : tous les mouvements passent par lui (niveau verrouillé, journal, alerte).
- API `/api/v1/supplies` (liste, création, modification), `/supplies/{article}/movements`, `/supplies/movements`.

## Lots suivants
1. **Dotations** : remise d'articles à un mécanicien (sa caisse) ou à un livreur (casque, sac, téléphone), retour au
   magasin ; à la clôture d'une panne, le mécanicien choisit les pièces dans sa dotation et le coût va au carnet du
   véhicule.
2. Achats sur place reliés au magasin ; statistiques (coût des pièces par véhicule et par mécanicien, équipements
   détenus par livreur).
