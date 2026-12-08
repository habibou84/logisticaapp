<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SupplyMovementType;
use App\Http\Controllers\Controller;
use App\Models\SupplyItem;
use App\Models\SupplyLevel;
use App\Models\SupplyMovement;
use App\Services\Supplies\SupplyRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Magasin (Équipe › Véhicules et atelier › Magasin) : articles (pièces, consommables, équipements des livreurs,
 * téléphones, outillage), entrées, sorties, pertes, inventaire, journal des mouvements. Droit « Magasin ».
 */
class SupplyController extends Controller
{
    public function __construct(private readonly SupplyRoom $room) {}

    public function index(Request $request): JsonResponse
    {
        $store = $this->room->store($request->user()->company_id);
        $quantities = SupplyLevel::where('supply_location_id', $store->id)->pluck('quantity', 'supply_item_id');
        $items = SupplyItem::query()->orderBy('name')->get()
            ->map(fn (SupplyItem $item) => $this->present($item, (int) ($quantities[$item->id] ?? 0)));
        $active = $items->where('is_active', true);

        return response()->json([
            'data' => $items->values(),
            'summary' => [
                'items' => $active->count(),
                'low' => $active->where('is_low', true)->where('quantity', '>', 0)->count(),
                'out' => $active->where('is_low', true)->where('quantity', '<=', 0)->count(),
                'value' => (int) $active->sum('value'),
            ],
            'categories' => SupplyItem::CATEGORIES,
            'units' => SupplyItem::UNITS,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        // Stock de départ : une première entrée au prix indiqué
        $initial = (int) ($request->validate(['quantity' => ['nullable', 'integer', 'min:0', 'max:1000000']], [], ['quantity' => 'quantité'])['quantity'] ?? 0);
        $item = SupplyItem::create([...$data, 'company_id' => $request->user()->company_id]);
        if ($initial > 0) {
            $this->room->receive($request->user(), $item, $initial, $item->unit_cost ?: null, null, 'Stock de départ');
        }

        return response()->json(['data' => $this->present($item->fresh(), $initial)], 201);
    }

    public function update(Request $request, SupplyItem $supplyItem): JsonResponse
    {
        $supplyItem->update($this->validated($request, $supplyItem));

        return response()->json(['data' => $this->present($supplyItem->fresh(), $this->inStore($supplyItem))]);
    }

    /** Entrée, sortie, perte ou inventaire d'un article */
    public function move(Request $request, SupplyItem $supplyItem): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::enum(SupplyMovementType::class)],
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'unit_cost' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'supplier' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
        ], [], ['quantity' => 'quantité', 'unit_cost' => 'prix d\'achat', 'supplier' => 'fournisseur', 'note' => 'motif', 'receipt' => 'facture']);
        $user = $request->user();
        $note = $data['note'] ?? null;

        $movement = match (SupplyMovementType::from($data['type'])) {
            SupplyMovementType::Receipt => $this->room->receive($user, $supplyItem, $data['quantity'], $data['unit_cost'] ?? null, $data['supplier'] ?? null, $note, $request->file('receipt')),
            SupplyMovementType::Issue => $this->room->issue($user, $supplyItem, $data['quantity'], $note),
            SupplyMovementType::Loss => $this->room->lose($user, $supplyItem, $data['quantity'], $note),
            SupplyMovementType::Adjustment => $this->room->count($user, $supplyItem, $data['quantity'], $note),
        };

        return response()->json([
            'data' => $this->present($supplyItem->fresh(), $this->inStore($supplyItem)),
            // Inventaire sans écart : aucun mouvement
            'movement' => $movement ? $this->presentMovement($movement->load(['item', 'user'])) : null,
        ], 201);
    }

    public function movements(Request $request): JsonResponse
    {
        $type = SupplyMovementType::tryFrom((string) $request->query('type'));
        $movements = SupplyMovement::query()->with(['item', 'user'])
            ->when($request->query('item'), fn ($q, $id) => $q->where('supply_item_id', (int) $id))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->latest('id')->paginate(50);

        return response()->json([
            'data' => collect($movements->items())->map(fn (SupplyMovement $m) => $this->presentMovement($m))->values(),
            'meta' => ['current_page' => $movements->currentPage(), 'last_page' => $movements->lastPage(), 'total' => $movements->total()],
            'types' => collect(SupplyMovementType::cases())->mapWithKeys(fn (SupplyMovementType $t) => [$t->value => $t->label()]),
        ]);
    }

    public function receipt(SupplyMovement $supplyMovement): StreamedResponse
    {
        abort_unless($supplyMovement->receipt_path !== null, 404);

        return Storage::disk('local')->response($supplyMovement->receipt_path);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SupplyItem $item = null): array
    {
        $companyId = $request->user()->company_id;
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(SupplyItem::CATEGORIES))],
            'name' => ['required', 'string', 'max:120', Rule::unique('supply_items', 'name')->where('company_id', $companyId)->ignore($item?->id)],
            'reference' => ['nullable', 'string', 'max:60'],
            'unit' => ['required', Rule::in(SupplyItem::UNITS)],
            'unit_cost' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ], ['name.unique' => 'Un article porte déjà ce nom.'], [
            'category' => 'catégorie', 'name' => 'nom', 'reference' => 'référence', 'unit' => 'unité', 'unit_cost' => 'prix d\'achat',
            'low_stock_threshold' => 'seuil d\'alerte',
        ]);
        $data['unit_cost'] = (int) ($data['unit_cost'] ?? 0);

        return $data;
    }

    private function inStore(SupplyItem $item): int
    {
        return (int) SupplyLevel::where('supply_item_id', $item->id)
            ->where('supply_location_id', $this->room->store($item->company_id)->id)->value('quantity');
    }

    /** @return array<string, mixed> */
    private function present(SupplyItem $item, int $quantity): array
    {
        return [
            ...$item->only(['id', 'category', 'name', 'reference', 'unit', 'unit_cost', 'low_stock_threshold', 'notes', 'is_active']),
            'category_label' => SupplyItem::CATEGORIES[$item->category] ?? $item->category,
            'quantity' => $quantity,
            'value' => $quantity * $item->unit_cost,
            'is_low' => $item->isLow($quantity),
        ];
    }

    /** @return array<string, mixed> */
    private function presentMovement(SupplyMovement $m): array
    {
        return [
            'id' => $m->id,
            'item_id' => $m->supply_item_id,
            'item' => $m->item?->name,
            'unit' => $m->item?->unit,
            'type' => $m->type->value,
            'type_label' => $m->type->label(),
            'quantity_change' => $m->quantity_change,
            'quantity_after' => $m->quantity_after,
            'unit_cost' => $m->unit_cost,
            'amount' => $m->unit_cost !== null ? abs($m->quantity_change) * $m->unit_cost : null,
            'supplier' => $m->supplier,
            'note' => $m->note,
            'user' => $m->user?->name,
            'receipt_url' => $m->receipt_path ? "/api/v1/supplies/movements/{$m->id}/receipt" : null,
            'created_at' => $m->created_at,
        ];
    }
}
