<?php

namespace Tests\Feature;

use App\Mail\AffiliateMail;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayout;
use App\Models\AffiliateSetting;
use App\Models\Cart;
use App\Models\Product;
use App\Models\SellerPaymentMethod;
use App\Models\Shipment;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AffiliateService;
use App\Services\CheckoutShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class AffiliateProgrammeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    private User $seller;

    private Affiliate $affiliate;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        DB::table('roles')->delete();
        DB::table('roles')->insert([['id' => 1, 'name' => 'Admin'], ['id' => 3, 'name' => 'Individual']]);
        $this->admin = User::factory()->create(['role_id' => 1]);
        $this->buyer = User::factory()->create(['role_id' => 3, 'phone' => '+447700900111']);
        $this->seller = User::factory()->create(['role_id' => 3]);
        $this->affiliate = $this->makeAffiliate('AMINA20');

        $this->mock(CheckoutShippingService::class, function ($mock) {
            $mock->shouldReceive('quote')->andReturn(['total_fee' => 4.0, 'quote' => ['total_fee' => 4.0]]);
            $mock->shouldReceive('shippingAddressFromCheckout')->andReturn([]);
            $mock->shouldReceive('createShipmentsForTransaction')->andReturn([]);
        });
    }

    private function makeAffiliate(string $code, array $extra = []): Affiliate
    {
        $user = User::factory()->create(['role_id' => 3, 'phone' => '+447700900'.random_int(200, 999), 'postal_code' => 'M1 1AE']);

        return Affiliate::query()->create($extra + [
            'user_id' => $user->id, 'public_id' => Affiliate::newPublicId(), 'code' => $code,
            'status' => 'approved', 'promotion_plan' => 'Videos', 'verified_email' => $user->email,
        ]);
    }

    private function product(array $extra = []): Product
    {
        return Product::query()->create($extra + [
            'owner_id' => $this->admin->id, 'title' => 'Tee', 'condition' => 'new', 'price' => 50, 'is_free' => false,
            'stock' => 50, 'type' => 'merchandise', 'active_listing' => true, 'approval_status' => 'approved',
        ]);
    }

    private function as(User $user): static
    {
        auth('api')->forgetUser();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user));
    }

    private function order(Product $product, array $extra = [], ?User $buyer = null): Transaction
    {
        $buyer ??= $this->buyer;
        $cart = Cart::query()->create(['user_id' => $buyer->id, 'product_id' => $product->id, 'quantity' => 1]);
        $this->as($buyer)->postJson('/api/v1/orders/checkout', $extra + [
            'billing_first_name' => 'A', 'billing_last_name' => 'B', 'billing_email' => 'buyer@example.com', 'billing_phone' => '07700900111',
            'shipping_address_line_1' => '1 Road', 'shipping_city' => 'London', 'shipping_postcode' => 'E1 6AN',
            'payment_method' => 'cod', 'agree_terms' => true, 'cart_items' => [['id' => $cart->id, 'quantity' => 1]],
        ])->assertCreated();

        return Transaction::query()->latest('id')->first();
    }

    private function approvedCommission(Product $product): AffiliateCommission
    {
        $this->order($product, ['affiliate_code' => 'AMINA20'])->update(['status' => 'completed']);
        $commission = AffiliateCommission::query()->latest('id')->first();
        app(AffiliateService::class)->approve($commission);

        return $commission->fresh();
    }

    private function method(): SellerPaymentMethod
    {
        return SellerPaymentMethod::query()->create([
            'user_id' => $this->affiliate->user_id, 'type' => 'bank_account', 'provider' => 'Bank', 'account_name' => 'Amina',
            'account_details' => ['account_number' => '12345678'], 'status' => 'active',
        ]);
    }

    public function test_code_earns_twenty_percent_of_the_item_price_only(): void
    {
        $this->order($this->product(), ['affiliate_code' => 'amina20']);

        $commission = AffiliateCommission::query()->sole();
        $this->assertSame([50.0, 20.0, 10.0, 'pending', 'code'], [$commission->base_amount, $commission->rate, $commission->amount, $commission->status, $commission->source]);
    }

    public function test_link_click_earns_until_the_attribution_window_ends(): void
    {
        $token = $this->postJson('/api/v1/affiliates/click', ['code' => $this->affiliate->public_id, 'path' => '/items'])->assertOk()->json('data.token');
        $this->order($this->product(), ['affiliate_click' => $token]);
        $this->assertSame('link', AffiliateCommission::query()->sole()->source);

        $this->travel(31)->days();
        $this->order($this->product(), ['affiliate_click' => $token]);
        $this->assertSame(1, AffiliateCommission::query()->count());
    }

    public function test_code_beats_link_and_bad_tracking_never_blocks_a_sale(): void
    {
        $other = $this->makeAffiliate('OTHER10');
        $token = $this->postJson('/api/v1/affiliates/click', ['code' => 'AMINA20'])->json('data.token');
        $this->order($this->product(), ['affiliate_click' => $token, 'affiliate_code' => 'OTHER10']);
        $this->assertSame($other->id, AffiliateCommission::query()->sole()->affiliate_id);

        $this->order($this->product(), ['affiliate_click' => 'rubbish', 'affiliate_code' => 'NOPE']);
        $this->assertSame(1, AffiliateCommission::query()->count());
    }

    public function test_member_and_hajra_items_earn_nothing_until_switched_on(): void
    {
        $member = $this->product(['type' => 'seller', 'owner_id' => $this->seller->id]);
        $this->order($member, ['affiliate_code' => 'AMINA20']);
        $this->order($this->product(['type' => 'hajra']), ['affiliate_code' => 'AMINA20']);
        $this->assertSame(0, AffiliateCommission::query()->count());

        $this->actingAs($this->admin)->post("/admin/affiliates/rates/{$member->id}", ['affiliate_eligible' => '1'])->assertSessionHas('error');
        $this->assertNull($member->fresh()->affiliate_eligible);
        $this->actingAs($this->admin)->post("/admin/affiliates/rates/{$member->id}", ['affiliate_eligible' => '1', 'confirm_loss' => 1])->assertSessionHas('success');
        $this->order($member, ['affiliate_code' => 'AMINA20']);
        $this->assertSame(1, AffiliateCommission::query()->count());
    }

    public function test_founding_rate_applies_to_founding_affiliates_on_chosen_products(): void
    {
        $product = $this->product();
        $this->actingAs($this->admin)->post("/admin/affiliates/rates/{$product->id}", ['affiliate_founding_rate' => 31])->assertSessionHasErrors();
        $this->actingAs($this->admin)->post("/admin/affiliates/rates/{$product->id}", ['affiliate_founding_rate' => 30])->assertSessionHas('success');
        $this->makeAffiliate('FOUNDER', ['is_founding' => true]);

        $this->order($product, ['affiliate_code' => 'FOUNDER']);
        $this->order($product, ['affiliate_code' => 'AMINA20']);
        $this->order($this->product(), ['affiliate_code' => 'FOUNDER']);
        $this->assertSame([30.0, 20.0, 20.0], AffiliateCommission::query()->orderBy('id')->pluck('rate')->all());
    }

    public function test_self_referrals_earn_nothing(): void
    {
        $owner = $this->affiliate->user;
        $this->order($this->product(), ['affiliate_code' => 'AMINA20'], $owner);
        $this->order($this->product(), ['affiliate_code' => 'AMINA20', 'billing_email' => str_replace('@', '+x@', $owner->email)]);
        $this->order($this->product(), ['affiliate_code' => 'AMINA20', 'billing_phone' => '0'.substr($owner->phone, 3)]);
        $this->order($this->product(['owner_id' => $owner->id, 'affiliate_eligible' => null]), ['affiliate_code' => 'AMINA20']);
        $this->assertSame(0, AffiliateCommission::query()->count());
    }

    public function test_suspicious_orders_are_held_until_an_admin_clears_them(): void
    {
        $this->order($this->product(), ['affiliate_code' => 'AMINA20', 'shipping_postcode' => 'm11ae'])->update(['status' => 'completed']);
        $commission = AffiliateCommission::query()->sole();
        $this->assertSame(['same_postcode'], $commission->flags);

        $this->travel(31)->days();
        $this->artisan('affiliates:approve-commissions');
        $this->assertSame('pending', $commission->fresh()->status);

        $this->actingAs($this->admin)->post("/admin/affiliates/commissions/{$commission->id}", ['action' => 'clear'])->assertSessionHas('success');
        $this->artisan('affiliates:approve-commissions');
        $this->assertSame('approved', $commission->fresh()->status);
    }

    public function test_commission_waits_for_delivery_and_the_returns_period(): void
    {
        $order = $this->order($this->product(), ['affiliate_code' => 'AMINA20']);
        $shipment = Shipment::query()->create(['transaction_id' => $order->id, 'seller_id' => $this->admin->id, 'carrier' => 'evri', 'status' => 'in_transit', 'address_to' => [], 'address_from' => []]);
        $order->update(['status' => 'completed']);
        $commission = AffiliateCommission::query()->sole();

        $this->travel(40)->days();
        $this->artisan('affiliates:approve-commissions');
        $this->assertSame('pending', $commission->fresh()->status);

        $shipment->update(['status' => 'delivered']);
        $this->travel(29)->days();
        $this->artisan('affiliates:approve-commissions');
        $this->assertSame('pending', $commission->fresh()->status);

        $this->travel(2)->days();
        $this->artisan('affiliates:approve-commissions');
        $this->artisan('affiliates:approve-commissions');
        $this->assertSame('approved', $commission->fresh()->status);
        $this->assertSame(10.0, app(AffiliateService::class)->balances($this->affiliate)['available']);
    }

    public function test_cancelled_and_refunded_orders_lose_their_commission(): void
    {
        $this->order($this->product(), ['affiliate_code' => 'AMINA20'])->update(['status' => 'cancelled']);
        $this->assertSame('reversed', AffiliateCommission::query()->sole()->status);

        $commission = $this->approvedCommission($this->product());
        $this->actingAs($this->admin)->postJson("/admin/transactions/refund/{$commission->transaction_id}", ['amount' => 25])->assertOk();
        $this->assertSame([5.0, 'approved'], [$commission->fresh()->netAmount(), $commission->fresh()->status]);
        $this->assertSame(5.0, app(AffiliateService::class)->balances($this->affiliate)['available']);
    }

    public function test_refund_after_payment_leaves_a_negative_balance(): void
    {
        $commission = $this->approvedCommission($this->product());
        $service = app(AffiliateService::class);
        $payout = $service->requestPayout($this->affiliate, 10, $this->method());
        $this->assertTrue($service->markPaid($payout, $this->admin, 'REF1'));
        $this->assertFalse($service->markPaid($payout, $this->admin, 'REF1'));

        $commission->transaction->update(['refund_status' => 'refunded', 'refunded_amount' => 54.75]);
        $this->assertSame(-10.0, $service->balances($this->affiliate)['available']);
    }

    public function test_buyers_cannot_record_their_own_refund(): void
    {
        $order = $this->order($this->product(), ['affiliate_code' => 'AMINA20']);
        $this->as($this->buyer)->postJson("/api/v1/orders/{$order->id}/refund")->assertForbidden();
        $this->assertSame('pending', AffiliateCommission::query()->sole()->status);
        $this->as($this->admin)->postJson("/api/v1/orders/{$order->id}/refund")->assertOk();
        $this->assertSame('reversed', AffiliateCommission::query()->sole()->status);
    }

    public function test_application_needs_the_emailed_code_then_admin_approval(): void
    {
        $user = User::factory()->create(['role_id' => 3]);
        $form = ['code' => 'newbie1', 'promotion_plan' => 'I will post weekly videos', 'agree_terms' => true, 'social_profiles' => [['platform' => 'tiktok', 'url' => 'https://tiktok.com/@n']]];
        $this->as($user)->postJson('/api/v1/affiliates/apply', ['code' => 'NURIQA1'] + $form)->assertUnprocessable();
        $this->as($user)->postJson('/api/v1/affiliates/apply', ['code' => 'AMINA20'] + $form)->assertUnprocessable();
        $this->as($user)->postJson('/api/v1/affiliates/apply', ['social_profiles' => [['platform' => 'tiktok', 'url' => 'javascript:alert(1)']]] + $form)->assertUnprocessable();
        $this->as($user)->postJson('/api/v1/affiliates/apply', $form)->assertCreated()->assertJsonPath('data.status', 'unverified');

        $code = null;
        Mail::assertSent(AffiliateMail::class, function ($mail) use (&$code) {
            $code = $mail->highlight;

            return true;
        });
        $wrong = $code === '000000' ? '000001' : '000000';
        $this->as($user)->postJson('/api/v1/affiliates/verify-email', ['code' => $wrong])->assertUnprocessable();
        $this->as($user)->postJson('/api/v1/affiliates/verify-email', ['code' => $code])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->as($user)->getJson('/api/v1/affiliates/dashboard')->assertForbidden();

        $affiliate = Affiliate::query()->where('code', 'NEWBIE1')->sole();
        $this->getJson('/api/v1/affiliates/codes/NEWBIE1')->assertNotFound();
        $this->actingAs($this->admin)->post("/admin/affiliates/{$affiliate->id}/status", ['status' => 'approved', 'is_founding' => 1])->assertSessionHas('success');
        $this->assertTrue($affiliate->fresh()->is_founding);
        $this->getJson('/api/v1/affiliates/codes/NEWBIE1')->assertOk();
    }

    public function test_email_code_locks_after_five_wrong_tries(): void
    {
        $this->affiliate->update(['status' => 'unverified', 'email_code_hash' => bcrypt('123456'), 'email_code_expires_at' => now()->addMinutes(10)]);
        foreach (range(1, 5) as $_) {
            $this->as($this->affiliate->user)->postJson('/api/v1/affiliates/verify-email', ['code' => '999999'])->assertUnprocessable();
        }
        $this->as($this->affiliate->user)->postJson('/api/v1/affiliates/verify-email', ['code' => '123456'])->assertUnprocessable();
        $this->assertSame('unverified', $this->affiliate->fresh()->status);
    }

    public function test_withdrawal_rules_and_statement(): void
    {
        $this->approvedCommission($this->product(['price' => 100]));
        $user = $this->affiliate->user;
        $method = $this->method();
        $foreign = SellerPaymentMethod::query()->create(['user_id' => $this->buyer->id, 'type' => 'paypal', 'provider' => 'PayPal', 'account_name' => 'B', 'account_details' => ['email' => 'b@b.com'], 'status' => 'active']);
        $request = fn ($amount, $id) => $this->as($user)->postJson('/api/v1/affiliates/payouts', ['amount' => $amount, 'payment_method_id' => $id]);

        $request(20.01, $method->id)->assertUnprocessable();
        $request(5, $method->id)->assertUnprocessable();
        $request(20, $foreign->id)->assertUnprocessable();
        $request(20, $method->id)->assertCreated();
        $request(10, $method->id)->assertUnprocessable();
        $this->assertStringNotContainsString('12345678', (string) DB::table('affiliate_payouts')->value('payment_details'));

        $payout = AffiliatePayout::query()->sole();
        $this->actingAs($this->admin)->post("/admin/affiliates/payouts/{$payout->id}", ['action' => 'paid', 'reference' => 'BACS1'])->assertSessionHas('success');
        $this->as($user)->postJson("/api/v1/affiliates/payouts/{$payout->id}/cancel")->assertUnprocessable();
        $this->as($user)->getJson('/api/v1/affiliates/dashboard')->assertOk()
            ->assertJsonPath('data.orders', 1)->assertJsonPath('data.balances.paid', 20)->assertJsonPath('data.balances.available', 0);

        $csv = $this->as($user)->get('/api/v1/affiliates/statement?month='.now()->format('Y-m'))->assertOk()->streamedContent();
        $this->assertStringContainsString('-20.00', $csv);
        $this->assertStringContainsString('BACS1', $csv);
    }

    public function test_abandoned_card_checkouts_do_not_show_as_sales(): void
    {
        $order = $this->order($this->product(), ['affiliate_code' => 'AMINA20', 'payment_method' => 'card', 'payment_intent_id' => 'pi_1']);
        $this->as($this->affiliate->user)->getJson('/api/v1/affiliates/dashboard')->assertJsonPath('data.orders', 0)->assertJsonPath('data.balances.pending', 0);
        $order->payments()->first()->update(['status' => 'succeeded']);
        $this->as($this->affiliate->user)->getJson('/api/v1/affiliates/dashboard')->assertJsonPath('data.orders', 1)->assertJsonPath('data.balances.pending', 10);
    }

    public function test_suspended_affiliates_stop_earning_and_withdrawing(): void
    {
        $this->approvedCommission($this->product());
        $this->actingAs($this->admin)->post("/admin/affiliates/{$this->affiliate->id}/status", ['status' => 'suspended'])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post("/admin/affiliates/{$this->affiliate->id}/status", ['status' => 'suspended', 'reason' => 'Spam'])->assertSessionHas('success');
        $this->order($this->product(), ['affiliate_code' => 'AMINA20']);
        $this->assertSame(1, AffiliateCommission::query()->count());
        $this->as($this->affiliate->user)->postJson('/api/v1/affiliates/payouts', ['amount' => 10, 'payment_method_id' => $this->method()->id])->assertUnprocessable();
    }

    public function test_admin_pages_load_and_are_admin_only(): void
    {
        $commission = $this->approvedCommission($this->product());
        $this->order($this->product(), ['affiliate_code' => 'AMINA20', 'shipping_postcode' => 'M1 1AE'])->update(['status' => 'completed']);
        app(AffiliateService::class)->requestPayout($this->affiliate, 10, $this->method());
        $pages = ['', '/show/'.$this->affiliate->id, '/commissions', '/payouts', '/rates', '/rates?type=seller', '/reports', '/reports?export=1'];
        foreach ($pages as $page) {
            $this->actingAs($this->admin)->get('/admin/affiliates'.$page)->assertOk();
            $this->actingAs($this->buyer)->get('/admin/affiliates'.$page)->assertRedirect();
        }
        $this->actingAs($this->admin)->post("/admin/affiliates/{$this->affiliate->id}/adjust", ['amount' => '-2.50', 'reason' => 'Correction'])->assertSessionHas('success');
        $this->assertSame(7.5, app(AffiliateService::class)->balances($this->affiliate)['approved']);
        $this->actingAs($this->admin)->post("/admin/affiliates/commissions/{$commission->id}", ['action' => 'reverse', 'reason' => 'Fraud'])->assertSessionHas('success');
        $this->assertSame('reversed', $commission->fresh()->status);
    }

    public function test_settings_need_confirmation_before_member_items_go_live(): void
    {
        $settings = ['standard_rate' => 20, 'max_rate' => 30, 'attribution_days' => 30, 'holding_days' => 30, 'founding_limit' => 100, 'minimum_payout' => 10, 'payout_day' => 1, 'programme_enabled' => 1, 'merchandise_eligible' => 1, 'seller_eligible' => 1];
        $this->actingAs($this->admin)->post('/admin/affiliates/settings', $settings)->assertSessionHas('error');
        $this->assertFalse(AffiliateSetting::current()->seller_eligible);
        $this->actingAs($this->admin)->post('/admin/affiliates/settings', $settings + ['confirm_loss' => 1])->assertSessionHas('success');
        $this->assertTrue(AffiliateSetting::current()->seller_eligible);
    }

    public function test_product_list_shows_only_what_the_affiliate_can_earn_from(): void
    {
        $this->product(['title' => 'Origin hoodie']);
        $this->product(['title' => 'Member coat', 'type' => 'seller', 'owner_id' => $this->seller->id]);
        $this->product(['title' => 'Switched off', 'affiliate_eligible' => null])->forceFill(['affiliate_eligible' => false])->save();
        $this->as($this->affiliate->user)->getJson('/api/v1/affiliates/products')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Origin hoodie')->assertJsonPath('data.0.rate', 20);
    }

    public function test_public_products_do_not_reveal_commission_settings(): void
    {
        $product = $this->product();
        $body = $this->getJson('/api/v1/products/details/'.$product->id)->getContent();
        $this->assertFalse(Str::contains($body, 'affiliate_'));
    }
}
