<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\Company;
use App\Models\SupplyItem;
use App\Models\SupplyLevel;
use App\Models\SupplyMovement;
use App\Models\User;
use App\Notifications\SupplyAlert;
use App\Services\Supplies\SupplyRoom;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Magasin (moyens généraux) : articles, entrées chiffrées (prix moyen), sorties et pertes motivées, inventaire,
 * journal des mouvements, alertes de stock bas ; réservé au droit « Magasin ».
 */
class SuppliesTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private User $fleetManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        Storage::fake('local');
        $this->fleetManager = $this->userWithRole(Role::FleetManager, ['name' => 'Kouamé Parc']);
        Sanctum::actingAs($this->fleetManager);
    }

    private function item(array $data = []): SupplyItem
    {
        $id = $this->postJson('/api/v1/supplies', [
            'category' => 'part', 'name' => 'Plaquettes de frein', 'unit' => 'paire', 'unit_cost' => 2000, 'low_stock_threshold' => 2, ...$data,
        ])->assertCreated()->json('data.id');

        return SupplyItem::findOrFail($id);
    }

    private function move(SupplyItem $item, array $data)
    {
        return $this->postJson("/api/v1/supplies/{$item->id}/movements", $data);
    }

    public function test_item_is_created_with_its_starting_stock(): void
    {
        $item = $this->item(['quantity' => 10, 'reference' => 'PF-01']);

        $this->getJson('/api/v1/supplies')->assertOk()
            ->assertJsonPath('data.0.name', 'Plaquettes de frein')
            ->assertJsonPath('data.0.quantity', 10)
            ->assertJsonPath('data.0.value', 20000)
            ->assertJsonPath('data.0.is_low', false)
            ->assertJsonPath('summary.items', 1)
            ->assertJsonPath('summary.value', 20000)
            ->assertJsonPath('categories.equipment', 'Équipement du livreur');
        $this->assertSame('Stock de départ', $item->movements()->sole()->note);
    }

    public function test_two_items_cannot_share_a_name(): void
    {
        $this->item();

        $this->postJson('/api/v1/supplies', ['category' => 'part', 'name' => 'Plaquettes de frein', 'unit' => 'paire'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_receipt_updates_the_average_cost_and_keeps_the_invoice(): void
    {
        $item = $this->item(['quantity' => 10]);

        $response = $this->post("/api/v1/supplies/{$item->id}/movements", [
            'type' => 'receipt', 'quantity' => 10, 'unit_cost' => 3000, 'supplier' => 'Moto Pièces Adjamé',
            'receipt' => UploadedFile::fake()->image('facture.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.quantity', 20)
            ->assertJsonPath('data.unit_cost', 2500)
            ->assertJsonPath('movement.amount', 30000)
            ->assertJsonPath('movement.supplier', 'Moto Pièces Adjamé');

        $movement = SupplyMovement::findOrFail($response->json('movement.id'));
        Storage::disk('local')->assertExists($movement->receipt_path);
        $this->get("/api/v1/supplies/movements/{$movement->id}/receipt")->assertOk();
    }

    public function test_issue_needs_a_reason_and_enough_stock(): void
    {
        $item = $this->item(['quantity' => 5]);

        $this->move($item, ['type' => 'issue', 'quantity' => 2])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->move($item, ['type' => 'issue', 'quantity' => 6, 'note' => 'Moto AB-4521-CI'])->assertStatus(422)->assertJsonValidationErrors('quantity');
        $this->move($item, ['type' => 'issue', 'quantity' => 2, 'note' => 'Moto AB-4521-CI'])->assertCreated()
            ->assertJsonPath('data.quantity', 3)
            ->assertJsonPath('movement.quantity_change', -2)
            ->assertJsonPath('movement.amount', 4000);
        $this->move($item, ['type' => 'loss', 'quantity' => 1, 'note' => 'Cassée au montage'])->assertCreated()
            ->assertJsonPath('data.quantity', 2)->assertJsonPath('movement.type_label', 'Perte ou casse');
    }

    public function test_inventory_replaces_the_quantity_and_writes_nothing_without_a_gap(): void
    {
        $item = $this->item(['quantity' => 5]);

        $this->move($item, ['type' => 'adjustment', 'quantity' => 5])->assertCreated()->assertJsonPath('movement', null);
        $this->move($item, ['type' => 'adjustment', 'quantity' => 8])->assertCreated()
            ->assertJsonPath('data.quantity', 8)->assertJsonPath('movement.quantity_change', 3)->assertJsonPath('movement.note', 'Inventaire');

        $this->getJson("/api/v1/supplies/movements?item={$item->id}")->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.type', 'adjustment')->assertJsonPath('types.issue', 'Sortie');
        $this->getJson('/api/v1/supplies/movements?type=receipt')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_team_is_alerted_once_when_stock_gets_low_then_runs_out(): void
    {
        Notification::fake();
        $item = $this->item(['quantity' => 5]);

        $this->move($item, ['type' => 'issue', 'quantity' => 2, 'note' => 'Atelier'])->assertCreated();
        Notification::assertNothingSent();

        $this->move($item, ['type' => 'issue', 'quantity' => 1, 'note' => 'Atelier'])->assertCreated()->assertJsonPath('data.is_low', true);
        Notification::assertSentTo($this->fleetManager, SupplyAlert::class, fn (SupplyAlert $a) => str_starts_with($a->title, 'Stock bas au magasin'));
        Notification::assertNotSentTo($this->courierA->user, SupplyAlert::class);

        // Toujours sous le seuil : pas de nouvelle alerte avant la rupture
        $this->move($item, ['type' => 'issue', 'quantity' => 1, 'note' => 'Atelier'])->assertCreated();
        Notification::assertSentToTimes($this->fleetManager, SupplyAlert::class, 1);
        $this->move($item, ['type' => 'issue', 'quantity' => 1, 'note' => 'Atelier'])->assertCreated();
        Notification::assertSentTo($this->fleetManager, SupplyAlert::class, fn (SupplyAlert $a) => str_starts_with($a->title, 'Rupture au magasin'));

        $this->getJson('/api/v1/supplies')->assertJsonPath('summary.out', 1)->assertJsonPath('summary.low', 0);
    }

    public function test_item_is_edited_and_archived(): void
    {
        $item = $this->item(['quantity' => 4]);

        $this->patchJson("/api/v1/supplies/{$item->id}", [
            'category' => 'equipment', 'name' => 'Casque intégral', 'unit' => 'pièce', 'unit_cost' => 9000, 'low_stock_threshold' => null, 'is_active' => false,
        ])->assertOk()->assertJsonPath('data.category_label', 'Équipement du livreur')->assertJsonPath('data.quantity', 4)->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/supplies')->assertJsonPath('summary.items', 0)->assertJsonPath('summary.value', 0);
    }

    public function test_levels_are_rebuilt_from_the_journal(): void
    {
        $item = $this->item(['quantity' => 7]);
        $this->move($item, ['type' => 'issue', 'quantity' => 3, 'note' => 'Atelier'])->assertCreated();
        SupplyLevel::where('supply_item_id', $item->id)->update(['quantity' => 99]);

        app(SupplyRoom::class)->rebuild($item);

        $this->assertSame(4, SupplyLevel::where('supply_item_id', $item->id)->sole()->quantity);
    }

    public function test_store_is_reserved_to_the_supplies_permission(): void
    {
        $item = $this->item();

        foreach ([$this->userWithRole(Role::Dispatcher), $this->userWithRole(Role::Mechanic), $this->courierA->user, $this->merchantUser] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/supplies')->assertForbidden();
            $this->move($item, ['type' => 'receipt', 'quantity' => 1])->assertForbidden();
        }

        Sanctum::actingAs($this->userWithRole(Role::Admin));
        $this->getJson('/api/v1/supplies')->assertOk();
    }

    public function test_another_company_does_not_see_the_store(): void
    {
        $item = $this->item(['quantity' => 3]);
        $other = $this->userWithRole(Role::Admin, [], Company::factory()->create());
        Sanctum::actingAs($other);

        $this->getJson('/api/v1/supplies')->assertOk()->assertJsonCount(0, 'data');
        $this->move($item, ['type' => 'receipt', 'quantity' => 1])->assertNotFound();
    }
}
