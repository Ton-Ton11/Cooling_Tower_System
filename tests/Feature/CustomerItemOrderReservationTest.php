<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerItemOrderReservationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('roles')->insertOrIgnore([
            ['role_id' => 3, 'role_name' => 'Admin Assistant', 'is_system' => true],
            ['role_id' => 6, 'role_name' => 'Customer', 'is_system' => true],
        ]);
    }

    private function makeUser(int $roleId, string $givenName, string $lastName): User
    {
        return User::factory()->create([
            'role_id' => $roleId,
            'given_name' => $givenName,
            'last_name' => $lastName,
            'address' => 'Canelar, Zamboanga City',
            'contact_number' => '09171234567',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function makeForSaleItem(string $type, string $name, float $price, int $qty = 10, ?string $toolSubtype = null): int
    {
        return (int) DB::table('inventory_items')->insertGetId([
            'item_name' => $name,
            'item_type' => $type,
            'tool_subtype' => $toolSubtype,
            'inventory_mode' => 'sale',
            'sub_category' => $type === 'Spare Part' ? 'Capacitors' : ($type === 'Tool' ? 'Hand Tools' : 'Copper & Tubing'),
            'quantity_on_hand' => $qty,
            'initial_stock' => $qty,
            'reorder_level' => 2,
            'unit' => $type === 'Material' ? 'roll' : 'pc',
            'capital' => max(10, $price - 50),
            'profit' => 50,
            'selling_price' => $price,
            'status' => 'Available',
            'is_archived' => false,
            'created_at' => now(),
            'last_updated' => now(),
        ], 'item_id');
    }

    public function test_customer_can_reserve_and_cancel_material_pickup_reservation(): void
    {
        $customer = $this->makeUser(6, 'Juan', 'Dela Cruz');
        $adminAssistant = $this->makeUser(3, 'Ana', 'Staff');
        $materialId = $this->makeForSaleItem('Material', 'Copper Pipe Coil 3/8" (Test)', 2750.00, 8);

        // 1. Place store pickup reservation (1-5 qty, no GCash needed)
        $storeRes = $this->actingAs($customer)->postJson('/customer/item-orders', [
            'item_id' => $materialId,
            'quantity' => 2,
        ]);

        $storeRes->assertCreated();
        $orderId = (int) $storeRes->json('data.order_id');
        $this->assertSame('Ready for Pickup', $storeRes->json('data.order_status'));
        $this->assertSame('material', $storeRes->json('data.item_category'));
        $this->assertEquals(0.0, (float) $storeRes->json('data.amount_paid'));

        // 2. Another customer cannot cancel this reservation
        $otherCustomer = $this->makeUser(6, 'Other', 'Buyer');
        $this->actingAs($otherCustomer)
            ->patchJson("/customer/item-orders/{$orderId}/cancel")
            ->assertNotFound();

        // 3. Owner cancels pickup reservation
        $cancelRes = $this->actingAs($customer)
            ->patchJson("/customer/item-orders/{$orderId}/cancel");

        $cancelRes->assertOk();
        $this->assertSame('Cancelled', $cancelRes->json('data.order_status'));
        $this->assertSame('Cancelled by customer.', $cancelRes->json('data.cancellation_reason'));

        $this->assertDatabaseHas('item_orders', [
            'order_id' => $orderId,
            'order_status' => 'Cancelled',
            'cancellation_reason' => 'Cancelled by customer.',
        ]);

        // 4. Cannot cancel an already cancelled reservation
        $this->actingAs($customer)
            ->patchJson("/customer/item-orders/{$orderId}/cancel")
            ->assertStatus(422);

        // 5. Admin Assistant cannot release a cancelled order
        $this->actingAs($adminAssistant)
            ->postJson("/admin-assistant/item-orders/{$orderId}/confirm-pickup", [
                'payment_method' => 'Cash',
            ])
            ->assertStatus(422);
    }

    public function test_customer_cannot_self_cancel_paid_spare_part_order_and_item_orders_index_returns_all_categories(): void
    {
        $customer = $this->makeUser(6, 'Maria', 'Santos');
        $materialId = $this->makeForSaleItem('Material', 'Armaflex Tube (Test)', 130.00, 10);
        $toolId = $this->makeForSaleItem('Tool', 'Pipe Flaring Tool (Test)', 850.00, 5, 'hand');
        $sparePartId = $this->makeForSaleItem('Spare Part', 'Capacitor 35uF (Test)', 600.00, 5);

        $this->actingAs($customer)->postJson('/customer/item-orders', [
            'item_id' => $materialId,
            'quantity' => 1,
        ])->assertCreated();

        $this->actingAs($customer)->postJson('/customer/item-orders', [
            'item_id' => $toolId,
            'quantity' => 1,
        ])->assertCreated();

        $spareRes = $this->actingAs($customer)->postJson('/customer/item-orders', [
            'item_id' => $sparePartId,
            'quantity' => 1,
            'technician_consulted_acknowledged' => true,
            'amount_paid' => 300.00,
            'reference_number' => 'GCASH1234567',
        ]);
        $spareRes->assertCreated();
        $spareOrderId = (int) $spareRes->json('data.order_id');

        // Paid spare part order cannot be cancelled via pickup reservation cancel
        $this->actingAs($customer)
            ->patchJson("/customer/item-orders/{$spareOrderId}/cancel")
            ->assertStatus(422);

        // Item orders endpoint returns material, tool, and spare_part orders for My Orders tab
        $listRes = $this->actingAs($customer)->getJson('/customer/item-orders');
        $listRes->assertOk();

        $categories = collect($listRes->json('orders'))->pluck('item_category')->all();
        $this->assertContains('material', $categories);
        $this->assertContains('tool', $categories);
        $this->assertContains('spare_part', $categories);
    }
}
