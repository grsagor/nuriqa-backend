<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Shipment;
use App\Models\Transaction;
use App\Models\User;
use App\Services\EVRiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class EVRiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const ROUTING = 'https://routing.example.test/rest/v4/routeDeliveryCreatePreadviceAndLabel';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.evri.routing_url' => 'https://routing.example.test/rest/v4',
            'services.evri.routing_username' => 'Nuriqa-sit',
            'services.evri.routing_password' => 'routing-pass',
            'services.evri.client_id' => '10917',
            'services.evri.client_name' => 'Nuriqa',
            'services.evri.tracking_token_url' => 'https://auth.example.test/oauth/token',
            'services.evri.tracking_audience' => 'client-tracking-api',
            'services.evri.tracking_url' => 'https://track.example.test/client-tracking-api/v1',
            'services.evri.auth_id' => 'test-auth-id',
            'services.evri.auth_secret' => 'test-auth-secret',
            'services.evri.api_key' => 'test-api-key',
            'services.evri.storage_disk' => 'public',
        ]);

        cache()->forget('evri_tracking_token');
        Http::preventStrayRequests();
    }

    private function token(): array
    {
        return ['access_token' => 'fake-evri-token', 'expires_in' => 86400, 'token_type' => 'Bearer'];
    }

    public function test_authenticate_requests_a_tracking_token(): void
    {
        Http::fake(['https://auth.example.test/oauth/token' => Http::response($this->token())]);

        $this->getJson('/api/v1/evri/authenticate')->assertOk()->assertJsonPath('expires_in', 86400);

        Http::assertSent(fn (Request $request) => $request['grant_type'] === 'client_credentials'
            && $request['client_id'] === 'test-auth-id'
            && $request['client_secret'] === 'test-auth-secret'
            && $request['audience'] === 'client-tracking-api');
    }

    public function test_authenticate_fails_when_token_request_is_rejected(): void
    {
        Http::fake(['https://auth.example.test/oauth/token' => Http::response(['error' => 'access_denied'], 403)]);

        $this->getJson('/api/v1/evri/authenticate')->assertStatus(500);
    }

    public function test_authenticate_fails_when_credentials_are_missing(): void
    {
        config(['services.evri.auth_id' => '', 'services.evri.auth_secret' => '']);

        $this->getJson('/api/v1/evri/authenticate')->assertStatus(500);
    }

    public function test_validate_address_accepts_uk_postcode(): void
    {
        $this->postJson('/api/v1/evri/validate-address', [
            'name' => 'Jane Buyer',
            'address_line_1' => '1 Test Street',
            'city' => 'London',
            'postcode' => 'e11aa',
            'country' => 'GB',
        ])->assertOk()->assertJsonPath('valid', true);
    }

    public function test_validate_address_rejects_invalid_postcode(): void
    {
        $this->postJson('/api/v1/evri/validate-address', [
            'name' => 'Jane Buyer',
            'address_line_1' => '1 Test Street',
            'city' => 'London',
            'postcode' => 'NOPE',
        ])->assertOk()->assertJsonPath('valid', false);
    }

    public function test_get_rates_returns_distance_based_buyer_fee(): void
    {
        Http::fake(['*' => Http::response(['result' => ['postcode' => 'SW1A 1AA', 'latitude' => 51.5, 'longitude' => -0.1]])]);

        $this->getJson('/api/v1/evri/rates?weight_g=500&length_cm=30&width_cm=20&height_cm=10&from_postcode=SW1A1AA&to_postcode=E16AN')
            ->assertOk()
            ->assertJsonPath('rates.0.charged_to', 'buyer')
            ->assertJsonPath('rates.0.currency', 'GBP');
    }

    public function test_guest_cannot_create_label(): void
    {
        $this->postJson('/api/v1/evri/transactions/'.$this->createTransaction()->id.'/create-label', $this->labelPayload())
            ->assertUnauthorized();
    }

    public function test_label_is_booked_with_an_xml_request_and_saved(): void
    {
        Storage::fake('public');
        Http::fake([self::ROUTING => Http::response($this->routingResponse(), 200, ['Content-Type' => 'text/xml'])]);

        $admin = $this->admin();
        $transaction = $this->createTransaction($admin);

        $response = $this->createLabel($admin, $transaction)
            ->assertCreated()
            ->assertJsonPath('tracking_number', 'H00IMA0014926664');

        $shipment = Shipment::query()->firstOrFail();
        $this->assertSame('created', $shipment->status);

        $files = Storage::disk('public')->files('labels/transaction-'.$transaction->id);
        $this->assertCount(1, $files);
        $this->assertSame('%PDF-1.4 fake-label', Storage::disk('public')->get($files[0]));
        // The label carries a home address, so its file name must not be guessable from the barcode.
        $this->assertNotSame('H00IMA0014926664.pdf', basename($files[0]));

        Http::assertSent(function (Request $request): bool {
            $xml = simplexml_load_string($request->body());
            $entry = $xml->deliveryRoutingRequestEntries->deliveryRoutingRequestEntry;

            return $request->url() === self::ROUTING
                && $request->hasHeader('Authorization', 'Basic '.base64_encode('Nuriqa-sit:routing-pass'))
                && str_starts_with($request->header('Content-Type')[0], 'text/xml')
                && $xml->getName() === 'deliveryRoutingRequest'
                && (string) $xml->clientId === '10917'
                && (string) $xml->clientName === 'Nuriqa'
                && (string) $xml->sourceOfRequest === 'CLIENTWS'
                && (string) $entry->customer->address->lastName === 'Buyer & Sons'
                && (string) $entry->customer->address->houseNo === '1'
                && (string) $entry->customer->address->streetName === 'Test Street'
                && (string) $entry->customer->address->postCode === 'E1 1AA'
                && (string) $entry->parcel->weight === '1500'
                && (string) $entry->parcel->length === '30'
                && (string) $entry->parcel->width === '20'
                && (string) $entry->parcel->depth === '10'
                && (string) $entry->parcel->girth === '60'
                && (string) $entry->parcel->combinedDimension === '90'
                && (string) $entry->parcel->volume === '6000'
                && (string) $entry->parcel->value === '2550';
        });
    }

    public function test_booking_fills_the_parcel_already_waiting_on_the_order(): void
    {
        Storage::fake('public');
        Http::fake([self::ROUTING => Http::response($this->routingResponse())]);

        $admin = $this->admin();
        $transaction = $this->createTransaction($admin);
        $waiting = Shipment::query()->create([
            'transaction_id' => $transaction->id,
            'carrier' => 'evri',
            'status' => 'pending',
            'shipping_fee' => 3.99,
        ]);

        $this->createLabel($admin, $transaction)->assertCreated();

        $this->assertSame(1, Shipment::query()->count());
        $this->assertSame('H00IMA0014926664', $waiting->fresh()->tracking_number);
        $this->assertEquals(3.99, (float) $waiting->fresh()->shipping_fee);
    }

    public function test_create_label_reports_evri_error_messages(): void
    {
        Http::fake([self::ROUTING => Http::response(
            '<routingResponse><routingResponseEntries><routingResponseEntry><errorMessages>'
            .'<errorCode>10023</errorCode><errorDescription>Invalid Postcode</errorDescription>'
            .'</errorMessages></routingResponseEntry></routingResponseEntries></routingResponse>'
        )]);

        $admin = $this->admin();
        $response = $this->createLabel($admin, $this->createTransaction($admin))->assertStatus(500);

        $this->assertStringContainsString('Invalid Postcode', $response->json('message'));
        $this->assertSame(0, Shipment::query()->count());
    }

    public function test_create_label_explains_a_blocked_server(): void
    {
        Http::fake([self::ROUTING => Http::response('Forbidden', 403)]);

        $admin = $this->admin();
        $response = $this->createLabel($admin, $this->createTransaction($admin))->assertStatus(500);

        $this->assertStringContainsString('HTTP 403', $response->json('message'));
    }

    public function test_live_site_never_books_on_the_evri_test_system(): void
    {
        Http::fake();
        config(['services.evri.routing_url' => 'https://sit.hermes-europe.co.uk/routing/service/rest/v4']);
        $this->app['env'] = 'production';

        try {
            app(\App\Services\EVRiRoutingService::class)->bookParcel($this->createTransaction(), 'REF1', [], [], [], 'Parcel');
            $this->fail('Expected the booking to be refused.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('test system', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }

        Http::assertNothingSent();
    }

    public function test_sync_moves_parcels_on_from_evri_events(): void
    {
        $onItsWay = $this->trackedShipment('H-ON-THE-WAY');
        $arrived = $this->trackedShipment('H-ARRIVED');
        $unknown = $this->trackedShipment('H-UNKNOWN');

        Http::fake([
            'https://auth.example.test/oauth/token' => Http::response($this->token()),
            '*barcode=H-ON-THE-WAY*' => Http::response([
                $this->event('2026-12-01T10:00:00Z', 'We are expecting your parcel'),
                $this->event('2026-12-02T10:00:00Z', 'Your parcel is out for delivery and will be delivered today'),
            ]),
            '*barcode=H-ARRIVED*' => Http::response([
                $this->event('2026-12-03T09:00:00Z', 'Delivered to a secure location'),
                $this->event('2026-12-02T10:00:00Z', 'Parcel at depot'),
            ]),
            '*barcode=H-UNKNOWN*' => Http::response([], 404),
        ]);

        $this->artisan('evri:sync-tracking')->assertSuccessful();

        $this->assertSame('in_transit', $onItsWay->fresh()->status);
        $this->assertSame('delivered', $arrived->fresh()->status);
        $this->assertSame('created', $unknown->fresh()->status);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/events?barcode=H-ARRIVED')
            && $request->hasHeader('Authorization', 'Bearer fake-evri-token')
            && $request->hasHeader('apikey', 'test-api-key'));
        // One token serves every parcel.
        Http::assertSentCount(4);
    }

    public function test_tracking_wording_is_read_cautiously(): void
    {
        $status = fn (string $description) => app(EVRiService::class)
            ->statusFromEvents([$this->event('2026-12-01T10:00:00Z', $description)]);

        $this->assertSame('delivered', $status('Your parcel has been delivered'));
        $this->assertSame('in_transit', $status('Your parcel will be delivered tomorrow'));
        $this->assertSame('in_transit', $status('Delivered to ParcelShop, awaiting collection'));
        $this->assertSame('failed', $status('Unable to deliver your parcel'));
        $this->assertSame('failed', $status('Returned to sender'));
        $this->assertSame('created', $status('We are expecting it'));
        $this->assertNull(app(EVRiService::class)->statusFromEvents([]));
    }

    public function test_tracking_returns_public_evri_url(): void
    {
        $buyer = User::factory()->create();
        $shipment = Shipment::query()->create([
            'transaction_id' => $this->createTransaction($buyer)->id,
            'carrier' => 'evri',
            'tracking_number' => 'H01TRACKME',
            'status' => 'created',
        ]);

        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($buyer))
            ->getJson('/api/v1/evri/shipments/'.$shipment->id.'/tracking')
            ->assertOk()
            ->assertJsonPath('tracking_data.tracking_url', 'https://www.evri.com/track-a-parcel/H01TRACKME');
    }

    private function event(string $dateTime, string $description): array
    {
        return ['dateTime' => $dateTime, 'trackingPoint' => ['description' => $description, 'trackingPointId' => '1']];
    }

    private function trackedShipment(string $barcode): Shipment
    {
        return Shipment::query()->create([
            'transaction_id' => $this->createTransaction(User::factory()->create())->id,
            'carrier' => 'evri',
            'tracking_number' => $barcode,
            'status' => 'created',
        ]);
    }

    private function routingResponse(): string
    {
        return '<?xml version="1.0"?><ns2:routingResponse xmlns:ns2="http://v4.web.domain.routing.hermes.co.uk/">'
            .'<routingResponseEntries><routingResponseEntry><outboundCarriers><carrier1><barcode1>'
            .'<barcodeNumber>H00IMA0014926664</barcodeNumber></barcode1>'
            .'<labelImage>'.base64_encode('%PDF-1.4 fake-label').'</labelImage>'
            .'</carrier1></outboundCarriers></routingResponseEntry></routingResponseEntries></ns2:routingResponse>';
    }

    private function createLabel(User $user, Transaction $transaction)
    {
        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user))
            ->postJson('/api/v1/evri/transactions/'.$transaction->id.'/create-label', $this->labelPayload());
    }

    private function admin(): User
    {
        if (! Role::query()->find(1)) {
            Role::query()->forceCreate(['id' => 1, 'name' => 'admin']);
        }

        return User::factory()->create(['role_id' => 1]);
    }

    private function createTransaction(?User $user = null): Transaction
    {
        $user ??= User::factory()->create();

        return Transaction::query()->create([
            'user_id' => $user->id,
            'invoice_no' => 'INV-EVRI-'.uniqid(),
            'status' => 'processing',
            'subtotal' => 20,
            'total' => 25.50,
            'billing_first_name' => 'Jane',
            'billing_last_name' => 'Buyer',
            'billing_email' => 'jane@example.com',
            'billing_phone' => '07123456789',
            'payment_method' => 'cod',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function labelPayload(): array
    {
        return [
            'address_to' => [
                'name' => 'Jane Buyer & Sons',
                'address_line_1' => '1 Test Street',
                'city' => 'London',
                'postcode' => 'e1 1aa',
                'country' => 'GB',
                'phone' => '07123 456789',
                'email' => 'jane@example.com',
            ],
            'address_from' => [
                'name' => 'Nuriqa Warehouse',
                'address_line_1' => '12 Sender Road',
                'city' => 'Manchester',
                'postcode' => 'M1 1AE',
                'country' => 'GB',
            ],
            'package_details' => [
                'weight_g' => 1500,
                'length_cm' => 20,
                'width_cm' => 30,
                'height_cm' => 10,
            ],
        ];
    }
}
