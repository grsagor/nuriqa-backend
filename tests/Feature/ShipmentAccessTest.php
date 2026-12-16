<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\Size;
use App\Models\Transaction;
use App\Models\TransactionSellLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class ShipmentAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private User $seller;

    private User $stranger;

    private Transaction $transaction;

    private Shipment $shipment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buyer = User::factory()->create();
        $this->seller = User::factory()->create();
        $this->stranger = User::factory()->create();

        $this->transaction = Transaction::query()->create([
            'user_id' => $this->buyer->id,
            'invoice_no' => 'INV-ACCESS-1',
            'status' => 'pending',
            'subtotal' => 10,
            'tax' => 0,
            'delivery_fee' => 3.99,
            'coupon_discount' => 0,
            'total' => 13.99,
            'billing_first_name' => 'A',
            'billing_last_name' => 'B',
            'billing_email' => 'a@a.com',
            'billing_phone' => '1',
            'payment_method' => 'cod',
        ]);

        $product = Product::query()->create([
            'owner_id' => $this->seller->id,
            'title' => 'Item',
            'description' => 'd',
            'size_id' => Size::query()->create(['name' => 'M', 'type' => 'general'])->id,
            'category_id' => Category::query()->create(['name' => 'Cat'])->id,
            'condition' => 'new',
            'price' => 10,
            'stock' => 1,
            'type' => 'seller',
        ]);

        TransactionSellLine::create([
            'transaction_id' => $this->transaction->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 10,
            'subtotal' => 10,
        ]);

        $this->shipment = Shipment::query()->create([
            'transaction_id' => $this->transaction->id,
            'seller_id' => $this->seller->id,
            'carrier' => 'evri',
            'tracking_number' => 'H01ACCESS',
            'status' => 'created',
            'shipping_fee' => 3.99,
        ]);
    }

    private function as(User $user): static
    {
        // Forget the user resolved for the previous request.
        auth()->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user));
    }

    private function url(string $suffix = ''): string
    {
        return '/api/v1/evri/shipments/'.$this->shipment->id.$suffix;
    }

    public function test_a_stranger_cannot_touch_someone_elses_shipment(): void
    {
        $this->as($this->stranger)->getJson($this->url('/tracking'))->assertForbidden();
        $this->as($this->stranger)->postJson($this->url('/cancel'))->assertForbidden();
        $this->as($this->stranger)->putJson($this->url(), ['status' => 'delivered'])->assertForbidden();
        $this->as($this->stranger)->postJson('/api/v1/evri/tracking/update', [
            'tracking_number' => 'H01ACCESS',
            'status' => 'delivered',
            'timestamp' => now()->toIso8601String(),
        ])->assertForbidden();
        $this->as($this->stranger)
            ->postJson('/api/v1/evri/transactions/'.$this->transaction->id.'/create-label', [])
            ->assertForbidden();

        $this->assertSame('created', $this->shipment->fresh()->status);
    }

    public function test_the_buyer_can_follow_a_parcel_but_not_change_it(): void
    {
        $this->as($this->buyer)->getJson($this->url('/tracking'))->assertOk();
        $this->as($this->buyer)->putJson($this->url(), ['status' => 'delivered'])->assertForbidden();
        $this->as($this->buyer)->postJson($this->url('/cancel'))->assertForbidden();

        $this->assertSame('created', $this->shipment->fresh()->status);
    }

    public function test_the_seller_can_add_tracking_but_not_change_the_delivery_cost(): void
    {
        $this->as($this->seller)->putJson($this->url(), [
            'status' => 'in_transit',
            'tracking_number' => 'H01NEW',
            'shipping_fee' => 0,
        ])->assertOk();

        $shipment = $this->shipment->fresh();
        $this->assertSame('in_transit', $shipment->status);
        $this->assertSame('H01NEW', $shipment->tracking_number);
        $this->assertEquals(3.99, (float) $shipment->shipping_fee);
    }

    public function test_an_admin_can_manage_any_shipment(): void
    {
        if (! Role::query()->find(1)) {
            Role::query()->forceCreate(['id' => 1, 'name' => 'admin']);
        }
        $admin = User::factory()->create(['role_id' => 1]);

        $this->as($admin)->putJson($this->url(), ['shipping_fee' => 2.50])->assertOk();
        $this->as($admin)->postJson($this->url('/cancel'))->assertOk();

        $this->assertEquals(2.50, (float) $this->shipment->fresh()->shipping_fee);
        $this->assertSame('cancelled', $this->shipment->fresh()->status);
    }

    public function test_a_seller_only_sees_their_own_parcels_on_an_order(): void
    {
        Shipment::query()->create([
            'transaction_id' => $this->transaction->id,
            'seller_id' => $this->stranger->id,
            'carrier' => 'evri',
            'status' => 'pending',
        ]);

        $this->as($this->seller)->getJson('/api/v1/orders/seller')
            ->assertOk()
            ->assertJsonCount(1, 'data.data.0.shipments')
            ->assertJsonPath('data.data.0.shipments.0.id', $this->shipment->id);
    }
}
