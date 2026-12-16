<?php

namespace App\Services;

use App\Models\Shipment;
use App\Models\Transaction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class EVRiService
{
    private const TOKEN_CACHE_KEY = 'evri_tracking_token';

    protected string $storageDisk;

    public function __construct(protected EVRiRoutingService $routing)
    {
        $this->storageDisk = (string) config('services.evri.storage_disk', 'public');
    }

    /**
     * Token for the Tracking API. Booking labels uses Basic authentication instead.
     *
     * @return array{access_token: string, expires_in: int, token_type: string}
     */
    public function authenticate(): array
    {
        $url = (string) config('services.evri.tracking_token_url');
        $authId = (string) config('services.evri.auth_id');
        $authSecret = (string) config('services.evri.auth_secret');

        if ($url === '' || $authId === '' || $authSecret === '') {
            throw new RuntimeException('EVRi tracking is not configured. Set EVRI_AUTH_ID, EVRI_AUTH_SECRET and EVRI_API_KEY.');
        }

        $response = Http::acceptJson()->timeout(30)->post($url, [
            'grant_type' => 'client_credentials',
            'client_id' => $authId,
            'client_secret' => $authSecret,
            'audience' => (string) config('services.evri.tracking_audience'),
        ]);

        $accessToken = $response->json('access_token');

        if (! $response->successful() || ! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('EVRi authentication failed: '.$response->body());
        }

        $expiresIn = max(120, (int) ($response->json('expires_in') ?? 3600));
        cache()->put(self::TOKEN_CACHE_KEY, $accessToken, $expiresIn - 60);

        return [
            'access_token' => $accessToken,
            'expires_in' => $expiresIn,
            'token_type' => (string) ($response->json('token_type') ?? 'Bearer'),
        ];
    }

    public function getAccessToken(): string
    {
        return cache()->get(self::TOKEN_CACHE_KEY) ?? $this->authenticate()['access_token'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function trackingEvents(string $trackingNumber): array
    {
        $response = Http::withToken($this->getAccessToken())
            ->withHeaders(['apikey' => (string) config('services.evri.api_key')])
            ->acceptJson()
            ->timeout(30)
            ->get(rtrim((string) config('services.evri.tracking_url'), '/').'/events', [
                'barcode' => $trackingNumber,
                'descriptionType' => 'CLIENT',
            ]);

        // Evri has nothing on a parcel until it is first scanned.
        if ($response->status() === 404) {
            return [];
        }

        if ($response->status() === 401) {
            cache()->forget(self::TOKEN_CACHE_KEY);
        }

        if (! $response->successful()) {
            throw new RuntimeException('EVRi tracking failed: HTTP '.$response->status().' '.$response->body());
        }

        return $response->json() ?? [];
    }

    /**
     * Read Evri's event wording. Anything unrecognised counts as on its way, never as delivered.
     *
     * @param  array<int, array<string, mixed>>  $events
     */
    public function statusFromEvents(array $events): ?string
    {
        if ($events === []) {
            return null;
        }

        usort($events, fn (array $a, array $b) => strcmp((string) ($b['dateTime'] ?? ''), (string) ($a['dateTime'] ?? '')));
        $descriptions = array_map(
            fn (array $event) => strtolower((string) ($event['trackingPoint']['description'] ?? '')),
            $events,
        );

        foreach ($descriptions as $description) {
            if (preg_match('/\bdelivered\b/', $description) && ! preg_match('/\b(not|will be|to be|parcelshop|locker)\b/', $description)) {
                return 'delivered';
            }
        }

        return match (true) {
            (bool) preg_match('/unable to deliver|not delivered|could not be delivered|delivery unsuccessful|return(ed)? to sender/', $descriptions[0]) => 'failed',
            (bool) preg_match('/expecting|pre-?advice/', $descriptions[0]) => 'created',
            default => 'in_transit',
        };
    }

    /**
     * Bring one shipment up to date with Evri. Returns true when its status moved.
     */
    public function syncTracking(Shipment $shipment): bool
    {
        $status = $this->statusFromEvents($this->trackingEvents((string) $shipment->tracking_number));
        $goingBackwards = $status === 'created' && $shipment->status !== 'pending';

        if ($status === null || $status === $shipment->status || $goingBackwards) {
            return false;
        }

        $this->updateShipmentStatus($shipment, ['status' => $status]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $addressTo
     * @param  array<string, mixed>  $addressFrom
     * @param  array<string, mixed>  $packageDetails
     * @return array{shipment: Shipment, tracking_number: string, label_url: ?string}
     */
    public function createLabel(Transaction $transaction, array $addressTo, array $addressFrom, array $packageDetails): array
    {
        $transaction->loadMissing('sellLines.product.owner');

        $productTitle = 'Product';
        $sellerId = null;

        if ($transaction->sellLines->count() > 0) {
            $firstLine = $transaction->sellLines->first();
            $productTitle = $firstLine->product->title ?? 'Product';
            $sellerId = $firstLine->product->owner_id ?? null;
        }

        return $this->createParcelAndShipment(
            $transaction,
            $sellerId,
            $addressTo,
            $addressFrom,
            $packageDetails,
            $productTitle,
            null,
        );
    }

    /**
     * Create an EVRi parcel for one seller within a multi-seller transaction.
     *
     * @param  array<string, mixed>  $addressTo
     * @param  array<string, mixed>  $addressFrom
     * @param  array<string, mixed>  $packageDetails
     * @return array{shipment: Shipment, tracking_number: string, label_url: ?string}
     */
    public function createLabelForSeller(
        Transaction $transaction,
        \App\Models\User $seller,
        array $addressTo,
        array $addressFrom,
        array $packageDetails,
        string $productTitle,
        ?float $shippingFee = null,
    ): array {
        return $this->createParcelAndShipment(
            $transaction,
            $seller->id,
            $addressTo,
            $addressFrom,
            $packageDetails,
            $productTitle,
            $shippingFee,
        );
    }

    /**
     * @param  array<string, mixed>  $addressTo
     * @param  array<string, mixed>  $addressFrom
     * @param  array<string, mixed>  $packageDetails
     * @return array{shipment: Shipment, tracking_number: string, label_url: ?string}
     */
    private function createParcelAndShipment(
        Transaction $transaction,
        ?int $sellerId,
        array $addressTo,
        array $addressFrom,
        array $packageDetails,
        string $productTitle,
        ?float $shippingFee,
    ): array {
        $result = $this->routing->bookParcel(
            $transaction,
            'NQ-'.$transaction->id.'-'.($sellerId ?? 'x'),
            $addressTo,
            $addressFrom,
            $packageDetails,
            $productTitle,
        );

        $barcode = $result['barcode'];
        $labelUrl = $this->storeLabel($result['label'], $barcode, $transaction->id);

        // Fill the parcel checkout left waiting instead of adding a second one.
        $shipment = Shipment::query()
            ->where('transaction_id', $transaction->id)
            ->where('carrier', 'evri')
            ->where('status', 'pending')
            ->whereNull('tracking_number')
            ->where(fn ($query) => $query->where('seller_id', $sellerId)->orWhereNull('seller_id'))
            ->first() ?? new Shipment(['transaction_id' => $transaction->id, 'carrier' => 'evri']);

        $shipment->fill([
            'seller_id' => $sellerId,
            'tracking_number' => $barcode,
            'label_url' => $labelUrl,
            'status' => 'created',
            'shipping_fee' => $shippingFee ?? $shipment->shipping_fee,
            'address_to' => $addressTo,
            'address_from' => $addressFrom,
            'weight_g' => $packageDetails['weight_g'],
            'dimensions_cm' => [
                'length' => $packageDetails['length_cm'],
                'width' => $packageDetails['width_cm'],
                'height' => $packageDetails['height_cm'],
            ],
        ])->save();

        Log::info('EVRi label created successfully', [
            'transaction_id' => $transaction->id,
            'seller_id' => $sellerId,
            'tracking_number' => $barcode,
            'shipment_id' => $shipment->id,
        ]);

        return [
            'shipment' => $shipment,
            'tracking_number' => $barcode,
            'label_url' => $labelUrl,
        ];
    }

    /**
     * The public tracking page plus the status last synced or set by hand.
     *
     * @return array{tracking_number: string, status: string, tracking_url: string, carrier: string}
     */
    public function getTrackingInfo(string $trackingNumber): array
    {
        return [
            'tracking_number' => $trackingNumber,
            'status' => Shipment::query()->where('tracking_number', $trackingNumber)->value('status') ?? 'created',
            'tracking_url' => 'https://www.evri.com/track-a-parcel/'.urlencode($trackingNumber),
            'carrier' => 'evri',
        ];
    }

    /**
     * @param  array<string, mixed>  $trackingData
     */
    public function updateShipmentStatus(Shipment $shipment, array $trackingData): void
    {
        $status = $this->mapEVRiStatusToInternal((string) $trackingData['status']);

        $shipment->update([
            'status' => $status,
        ]);

        $transaction = $shipment->transaction;

        if ($status === 'delivered' && in_array($transaction->status, ['processing', 'completed'], true)) {
            $transaction->update(['status' => 'completed']);
        }

        Log::info('Shipment status updated', [
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'status' => $status,
            'transaction_status' => $transaction->fresh()->status,
        ]);
    }

    public function cancelLabel(Shipment $shipment): bool
    {
        $shipment->update(['status' => 'cancelled']);

        return true;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array{valid: bool, formatted_address: ?string, suggestions: array<int, mixed>}
     */
    public function validateAddress(array $address): array
    {
        $postcode = strtoupper(preg_replace('/\s+/', '', (string) ($address['postcode'] ?? '')) ?? '');
        $formattedPostcode = $this->formatUkPostcode($postcode);
        $valid = $this->isValidUkPostcode($postcode)
            && filled($address['address_line_1'] ?? null)
            && filled($address['city'] ?? null)
            && (($address['country'] ?? 'GB') === 'GB' || ($address['country'] ?? 'GB') === 'UK');

        $formatted = null;
        if ($valid) {
            $formatted = trim(implode(', ', array_filter([
                $address['name'] ?? null,
                $address['address_line_1'] ?? null,
                $address['address_line_2'] ?? null,
                $address['city'] ?? null,
                $formattedPostcode,
                $address['country'] ?? 'GB',
            ])));
        }

        return [
            'valid' => $valid,
            'formatted_address' => $formatted,
            'suggestions' => [],
        ];
    }

    /**
     * Buyer-facing rate for a single seller→buyer postcode pair.
     * EVRi Classic bills the Nuriqa account; distance bands set the buyer charge.
     *
     * @param  array<string, mixed>  $packageDetails
     * @return array{rates: array<int, array<string, mixed>>}
     */
    public function getServiceRates(array $packageDetails, string $fromPostcode, string $toPostcode): array
    {
        $weightG = (int) ($packageDetails['weight_g'] ?? 0);
        $service = $this->parcelTypeFromPackage($packageDetails);
        $distanceService = app(PostcodeDistanceService::class);
        $quoteService = app(ShippingQuoteService::class);

        $distance = $distanceService->distanceMiles($fromPostcode, $toPostcode);
        [$fee, $band] = $quoteService->feeForDistance($distance['distance_miles']);

        return [
            'rates' => [
                [
                    'service' => $service,
                    'name' => $service === 'POSTABLE' ? 'EVRi Postable' : 'EVRi Standard',
                    'currency' => (string) config('shipping.currency', 'GBP'),
                    'amount' => $fee,
                    'band' => $band,
                    'distance_miles' => $distance['distance_miles'],
                    'charged_to' => 'buyer',
                    'from_postcode' => $distance['from']['postcode'],
                    'to_postcode' => $distance['to']['postcode'],
                    'weight_g' => $weightG,
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $packageDetails
     */
    private function parcelTypeFromPackage(array $packageDetails): string
    {
        $weightG = (int) ($packageDetails['weight_g'] ?? 0);
        $length = (int) ($packageDetails['length_cm'] ?? 0);
        $width = (int) ($packageDetails['width_cm'] ?? 0);
        $height = (int) ($packageDetails['height_cm'] ?? 0);

        $sorted = [$length, $width, $height];
        sort($sorted);

        if ($weightG <= 1000 && $sorted[0] <= 3 && $sorted[1] <= 23 && $sorted[2] <= 35) {
            return 'POSTABLE';
        }

        return 'STANDARD';
    }

    /** The label shows a home address, so its file name is not derived from the barcode alone. */
    private function storeLabel(?string $label, string $barcode, int $transactionId): ?string
    {
        if ($label === null) {
            return null;
        }

        $path = "labels/transaction-{$transactionId}/{$barcode}-".Str::random(24).'.pdf';
        Storage::disk($this->storageDisk)->put($path, $label);

        return Storage::disk($this->storageDisk)->url($path);
    }

    private function mapEVRiStatusToInternal(string $evriStatus): string
    {
        $normalized = strtolower($evriStatus);

        $statusMap = [
            'pending' => 'pending',
            'created' => 'created',
            'collected' => 'in_transit',
            'in_transit' => 'in_transit',
            'out_for_delivery' => 'in_transit',
            'delivered' => 'delivered',
            'failed' => 'failed',
            'cancelled' => 'cancelled',
        ];

        return $statusMap[$normalized] ?? 'pending';
    }

    private function isValidUkPostcode(string $postcode): bool
    {
        $compact = strtoupper(preg_replace('/\s+/', '', $postcode) ?? '');

        return (bool) preg_match('/^[A-Z]{1,2}\d[A-Z\d]?\d[A-Z]{2}$/', $compact);
    }

    private function formatUkPostcode(string $compactPostcode): string
    {
        $compact = strtoupper(preg_replace('/\s+/', '', $compactPostcode) ?? '');

        if (strlen($compact) < 5) {
            return $compact;
        }

        return substr($compact, 0, -3).' '.substr($compact, -3);
    }
}
