<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Models\OrderEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Modification d'une course : ce qui reste modifiable selon le statut, aperçu du nouveau prix.
 */
class OrderEditTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
    }

    public function test_order_says_everything_is_editable_before_pickup(): void
    {
        $order = $this->createOrder();
        Sanctum::actingAs($this->dispatcher);

        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.edit.allowed', true)
            ->assertJsonPath('data.edit.reason', null)
            ->assertJsonPath('data.edit.locked', []);
    }

    public function test_after_pickup_only_delivery_stays_editable(): void
    {
        $order = $this->createOrder();
        $order->forceFill(['status' => OrderStatus::PickedUp])->save();
        Sanctum::actingAs($this->dispatcher);

        $locked = $this->getJson("/api/v1/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.edit.allowed', true)
            ->json('data.edit.locked');

        $this->assertArrayHasKey('pickup_address', $locked);
        $this->assertArrayHasKey('items_amount', $locked);
        $this->assertArrayHasKey('weight_kg', $locked);
        $this->assertArrayNotHasKey('recipient_phone', $locked);
        $this->assertArrayNotHasKey('delivery_zone_id', $locked);

        $this->patchJson("/api/v1/orders/{$order->id}", ['items_amount' => 1])->assertUnprocessable();
        $this->patchJson("/api/v1/orders/{$order->id}", ['recipient_name' => 'Awa Koné'])->assertOk()
            ->assertJsonPath('data.recipient.name', 'Awa Koné');
    }

    public function test_finished_order_is_not_editable(): void
    {
        $order = $this->createOrder();
        $order->forceFill(['status' => OrderStatus::Delivered])->save();
        Sanctum::actingAs($this->admin);

        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.edit.allowed', false)
            ->assertJsonPath('data.edit.reason', 'Une course « '.OrderStatus::Delivered->label().' » ne peut plus être modifiée.');
        $this->patchJson("/api/v1/orders/{$order->id}", ['recipient_name' => 'x'])->assertUnprocessable();
    }

    public function test_preview_gives_the_new_amounts_without_saving(): void
    {
        $order = $this->createOrder(['fee_payer' => 'merchant']);
        $fees = $order->totalFees();
        Sanctum::actingAs($this->dispatcher);

        $this->postJson("/api/v1/orders/{$order->id}/edit-preview", ['items_amount' => 25000, 'fee_payer' => 'recipient'])
            ->assertOk()
            ->assertJsonPath('data.before.cod_amount', 10000)
            ->assertJsonPath('data.after.total_fees', $fees)
            ->assertJsonPath('data.after.cod_amount', 25000 + $fees);

        $order->refresh();
        $this->assertSame(10000, (int) $order->items_amount);
        $this->assertSame(10000, (int) $order->cod_amount);
        $this->assertSame(0, OrderEvent::where('order_id', $order->id)->where('type', 'edited')->count());
    }

    public function test_preview_follows_the_same_rules_as_the_update(): void
    {
        $order = $this->createOrder();
        $order->forceFill(['status' => OrderStatus::PickedUp])->save();
        Sanctum::actingAs($this->dispatcher);

        $this->postJson("/api/v1/orders/{$order->id}/edit-preview", ['items_amount' => 1])->assertUnprocessable();
    }

    public function test_client_edits_parcel_and_amounts_before_pickup_only_on_its_own_orders(): void
    {
        $order = $this->createOrder(['fee_payer' => 'merchant']);
        Sanctum::actingAs($this->merchantUser);

        $this->patchJson("/api/v1/orders/{$order->id}", [
            'description' => '2 robes',
            'pickup_address' => 'Boutique, rue des Jardins',
            'items_amount' => 15000,
        ])->assertOk()
            ->assertJsonPath('data.package.description', '2 robes')
            ->assertJsonPath('data.pickup.address', 'Boutique, rue des Jardins')
            ->assertJsonPath('data.amounts.cod_amount', 15000);

        $this->assertSame(1, OrderEvent::where('order_id', $order->id)->where('type', 'edited')->count());
    }
}
