<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\Size;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\PostcodeDistanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class DeliveryPayerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(PostcodeDistanceService::class, function ($mock) {
            $mock->shouldReceive('normalize')->andReturnUsing(
                fn (string $p) => strtoupper(preg_replace('/\s+/', '', $p) ?? '')
            );
            $mock->shouldReceive('format')->andReturnUsing(fn (string $p) => strtoupper($p));
            $mock->shouldReceive('distanceMiles')->andReturn([
                'distance_miles' => 15.0,
                'from' => ['postcode' => 'SW1A 1AA', 'latitude' => 51.5, 'longitude' => -0.1],
                'to' => ['postcode' => 'E1 6AN', 'latitude' => 51.52, 'longitude' => -0.07],
            ]);
        });

        config([
            'services.evri.routing_username' => '',
            'shipping.distance_bands' => [['max_miles' => null, 'fee' => 3.99]],
        ]);
    }

    private function seller(): User
    {
        return User::factory()->create(['postal_code' => 'SW1A 1AA', 'address' => '1 Road', 'city' => 'London']);
    }

    private function product(User $owner, string $payer, float $price = 100): Product
    {
        return Product::query()->create([
            'owner_id' => $owner->id,
            'title' => 'Item '.uniqid(),
            'description' => 'd',
            'size_id' => Size::query()->create(['name' => 'M'.uniqid(), 'type' => 'general'])->id,
            'category_id' => Category::query()->create(['name' => 'Cat'.uniqid()])->id,
            'condition' => 'new',
            'price' => $price,
            'is_free' => false,
            'platform_donation' => false,
            'donation_percentage' => 0,
            'stock' => 5,
            'type' => 'seller',
            'active_listing' => true,
            'delivery_payer' => $payer,
        ]);
    }

    private function checkout(User $buyer, Product ...$products)
    {
        $items = array_map(function (Product $product) use ($buyer) {
            $cart = Cart::query()->create(['user_id' => $buyer->id, 'product_id' => $product->id, 'quantity' => 1]);

            return ['id' => $cart->id, 'quantity' => 1];
        }, $products);

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($buyer))
            ->postJson('/api/v1/orders/checkout', [
                'billing_first_name' => 'A',
                'billing_last_name' => 'B',
                'billing_email' => 'a@a.com',
                'billing_phone' => '1',
                'shipping_address_line_1' => '1 Test Street',
                'shipping_city' => 'London',
                'shipping_postcode' => 'E1 6AN',
                'shipping_country' => 'GB',
                'payment_method' => 'cod',
                'agree_terms' => true,
                'cart_items' => $items,
            ]);
    }

    private function admin(): User
    {
        if (! Role::query()->find(1)) {
            Role::query()->forceCreate(['id' => 1, 'name' => 'admin']);
        }

        return User::factory()->create(['role_id' => 1]);
    }

    public function test_buyer_is_not_charged_when_the_lister_funds_delivery(): void
    {
        $seller = $this->seller();

        $this->checkout(User::factory()->create(), $this->product($seller, 'donor'))->assertStatus(201);

        $transaction = Transaction::query()->firstOrFail();
        $this->assertEquals(0, (float) $transaction->delivery_fee);
        $this->assertEquals(100.75, (float) $transaction->total);
        $this->assertSame('donor', $transaction->delivery_payer);
        // The parcel still has a cost, which the lister owes.
        $this->assertEquals(3.99, (float) Shipment::query()->firstOrFail()->shipping_fee);
    }

    public function test_buyer_pays_only_the_parcels_that_are_not_funded(): void
    {
        $this->checkout(
            User::factory()->create(),
            $this->product($this->seller(), 'donor'),
            $this->product($this->seller(), 'buyer'),
        )->assertStatus(201);

        $transaction = Transaction::query()->firstOrFail();
        $this->assertEquals(3.99, (float) $transaction->delivery_fee);
        $this->assertSame('mixed', $transaction->delivery_payer);
    }

    public function test_buyer_pays_a_shared_parcel_unless_every_item_in_it_is_funded(): void
    {
        $seller = $this->seller();

        $this->checkout(
            User::factory()->create(),
            $this->product($seller, 'donor'),
            $this->product($seller, 'buyer'),
        )->assertStatus(201);

        $transaction = Transaction::query()->firstOrFail();
        $this->assertEquals(3.99, (float) $transaction->delivery_fee);
        $this->assertSame('buyer', $transaction->delivery_payer);
    }

    public function test_completing_an_order_takes_funded_delivery_from_the_lister(): void
    {
        $funding = $this->seller();
        $other = $this->seller();
        $this->checkout(
            User::factory()->create(),
            $this->product($funding, 'donor'),
            $this->product($other, 'buyer'),
        )->assertStatus(201);

        $this->actingAs($this->admin(), 'web')
            ->get(route('admin.transactions.complete', Transaction::query()->value('id')))
            ->assertSessionHas('success');

        $this->assertEquals(96.01, (float) Wallet::getOrCreateForUser($funding->id)->available_balance);
        $this->assertEquals(100.00, (float) Wallet::getOrCreateForUser($other->id)->available_balance);
    }
}
