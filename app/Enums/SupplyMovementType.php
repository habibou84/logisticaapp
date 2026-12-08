<?php

namespace App\Enums;

/**
 * Mouvements du magasin (pièces, consommables, équipements).
 */
enum SupplyMovementType: string
{
    // Achat chez un fournisseur, don, récupération
    case Receipt = 'receipt';
    // Sortie du magasin (utilisé, remis, monté sur un véhicule)
    case Issue = 'issue';
    // Correction après inventaire
    case Adjustment = 'adjustment';
    // Perte, casse, vol
    case Loss = 'loss';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Entrée',
            self::Issue => 'Sortie',
            self::Adjustment => 'Inventaire',
            self::Loss => 'Perte ou casse',
        };
    }
}
