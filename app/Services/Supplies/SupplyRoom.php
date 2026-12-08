<?php

namespace App\Services\Supplies;

use App\Enums\Permission;
use App\Enums\SupplyMovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\SupplyItem;
use App\Models\SupplyLevel;
use App\Models\SupplyLocation;
use App\Models\SupplyMovement;
use App\Models\User;
use App\Notifications\SupplyAlert;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Magasin (moyens généraux) : tous les mouvements passent par ici. Chaque mouvement met à jour le niveau
 * (verrouillé) et s'inscrit au journal immuable supply_movements. Le prix d'un article est son prix d'achat moyen
 * pondéré, recalculé à chaque entrée chiffrée.
 */
class SupplyRoom
{
    /** Le magasin de l'entreprise (créé au premier besoin) */
    public function store(int $companyId): SupplyLocation
    {
        return SupplyLocation::forCompany($companyId)->where('kind', SupplyLocation::STORE)->orderBy('id')->first()
            ?? SupplyLocation::create(['company_id' => $companyId, 'kind' => SupplyLocation::STORE, 'name' => 'Magasin']);
    }

    /**
     * Entrée : achat, don, récupération. Le prix d'achat, s'il est donné, entre dans le prix moyen de l'article.
     */
    public function receive(?User $actor, SupplyItem $item, int $quantity, ?int $unitCost = null, ?string $supplier = null, ?string $note = null, ?UploadedFile $receipt = null): SupplyMovement
    {
        $this->ensurePositive($quantity);

        return DB::transaction(function () use ($actor, $item, $quantity, $unitCost, $supplier, $note, $receipt) {
            $item = SupplyItem::forCompany($item->company_id)->lockForUpdate()->findOrFail($item->id);
            if ($unitCost !== null) {
                $held = max(0, (int) SupplyLevel::where('supply_item_id', $item->id)->sum('quantity'));
                $item->unit_cost = (int) round(($held * $item->unit_cost + $quantity * $unitCost) / ($held + $quantity));
                $item->save();
            }

            return $this->move($item, SupplyMovementType::Receipt, $quantity, $actor, $note, [
                'unit_cost' => $unitCost,
                'supplier' => $this->text($supplier, 120),
                'receipt_path' => $receipt?->store("supplies/{$item->id}", 'local'),
            ]);
        });
    }

    /** Sortie du magasin : utilisé, remis, monté sur un véhicule (le motif est demandé) */
    public function issue(?User $actor, SupplyItem $item, int $quantity, ?string $note): SupplyMovement
    {
        return $this->takeOut(SupplyMovementType::Issue, $actor, $item, $quantity, $note);
    }

    /** Perte, casse ou vol */
    public function lose(?User $actor, SupplyItem $item, int $quantity, ?string $note): SupplyMovement
    {
        return $this->takeOut(SupplyMovementType::Loss, $actor, $item, $quantity, $note);
    }

    /**
     * Inventaire : la quantité comptée remplace la quantité en magasin. Rien à corriger : pas de mouvement.
     */
    public function count(?User $actor, SupplyItem $item, int $counted, ?string $note = null): ?SupplyMovement
    {
        if ($counted < 0) {
            throw new BusinessRuleException('La quantité comptée ne peut pas être négative.', 'quantity');
        }

        return DB::transaction(function () use ($actor, $item, $counted, $note) {
            $delta = $counted - $this->lockedLevel($item, $this->store($item->company_id))->quantity;

            return $delta === 0 ? null : $this->move($item, SupplyMovementType::Adjustment, $delta, $actor, $note ?? 'Inventaire', ['unit_cost' => $item->unit_cost]);
        });
    }

    /**
     * Recalcule les niveaux d'un article depuis le journal (contrôle ou réparation du cache).
     */
    public function rebuild(SupplyItem $item): void
    {
        DB::transaction(function () use ($item) {
            $totals = SupplyMovement::forCompany($item->company_id)->where('supply_item_id', $item->id)
                ->groupBy('supply_location_id')->selectRaw('supply_location_id, SUM(quantity_change) AS quantity')->get();
            foreach ($totals as $row) {
                SupplyLevel::updateOrCreate(
                    ['supply_item_id' => $item->id, 'supply_location_id' => $row->supply_location_id],
                    ['quantity' => (int) $row->quantity],
                );
            }
        });
    }

    private function takeOut(SupplyMovementType $type, ?User $actor, SupplyItem $item, int $quantity, ?string $note): SupplyMovement
    {
        $this->ensurePositive($quantity);
        if (blank($note)) {
            throw new BusinessRuleException('Indiquez le motif (pour quel véhicule, remis à qui, ce qui s\'est passé).', 'note');
        }

        return $this->move($item, $type, -$quantity, $actor, $note, ['unit_cost' => $item->unit_cost]);
    }

    /**
     * @param  array<string, mixed>  $extra  unit_cost, supplier, receipt_path
     */
    private function move(SupplyItem $item, SupplyMovementType $type, int $change, ?User $actor, ?string $note, array $extra = []): SupplyMovement
    {
        return DB::transaction(function () use ($item, $type, $change, $actor, $note, $extra) {
            $store = $this->store($item->company_id);
            $level = $this->lockedLevel($item, $store);
            $before = $level->quantity;
            if ($before + $change < 0) {
                throw new BusinessRuleException("Seulement {$before} {$item->unit}(s) en magasin.", 'quantity');
            }
            $level->quantity = $before + $change;
            $level->save();

            $movement = SupplyMovement::create([
                'company_id' => $item->company_id,
                'supply_item_id' => $item->id,
                'supply_location_id' => $store->id,
                'type' => $type,
                'quantity_change' => $change,
                'quantity_after' => $level->quantity,
                'user_id' => $actor?->id,
                'note' => $this->text($note, 255),
                ...$extra,
            ]);
            $this->alertIfLow($item, $before, $level->quantity);

            return $movement;
        });
    }

    private function lockedLevel(SupplyItem $item, SupplyLocation $location): SupplyLevel
    {
        SupplyLevel::firstOrCreate(['supply_item_id' => $item->id, 'supply_location_id' => $location->id]);

        return SupplyLevel::query()->where('supply_item_id', $item->id)->where('supply_location_id', $location->id)
            ->lockForUpdate()->firstOrFail();
    }

    /**
     * Alerte quand le magasin passe sous le seuil, puis quand il tombe à zéro (une fois par franchissement).
     */
    private function alertIfLow(SupplyItem $item, int $before, int $after): void
    {
        $threshold = $item->low_stock_threshold;
        if ($threshold === null || ! $item->is_active) {
            return;
        }
        $crossedThreshold = $after <= $threshold && $before > $threshold;
        $ranOut = $after <= 0 && $before > 0;
        if (! $crossedThreshold && ! $ranOut) {
            return;
        }
        $title = $after <= 0 ? "Rupture au magasin : {$item->name}" : "Stock bas au magasin : {$item->name}";
        $body = "Il reste {$after} {$item->unit}(s) (seuil : {$threshold}).";

        DB::afterCommit(function () use ($item, $title, $body) {
            $team = User::forCompany($item->company_id)->where('status', 'active')->whereNull('merchant_id')->get()
                ->filter(fn (User $u) => ! $u->isCourier() && ! $u->isMechanic() && $u->can(Permission::SuppliesManage->value));
            if ($team->isNotEmpty()) {
                Notification::send($team, new SupplyAlert($item, $title, $body));
            }
        });
    }

    private function ensurePositive(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new BusinessRuleException('La quantité doit être supérieure à zéro.', 'quantity');
        }
    }

    private function text(?string $value, int $max): ?string
    {
        return filled($value) ? mb_substr(trim($value), 0, $max) : null;
    }
}
