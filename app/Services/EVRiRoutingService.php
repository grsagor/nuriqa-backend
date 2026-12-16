<?php

namespace App\Services;

use App\Models\Transaction;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use SimpleXMLElement;

/**
 * Evri Routing API: books a parcel and returns its barcode and PDF label.
 * XML over Basic authentication; Evri only answers calls from approved IP addresses.
 */
class EVRiRoutingService
{
    private const METHOD = 'routeDeliveryCreatePreadviceAndLabel';

    /**
     * @param  array<string, mixed>  $addressTo
     * @param  array<string, mixed>  $addressFrom
     * @param  array<string, mixed>  $packageDetails
     * @return array{barcode: string, label: ?string}
     */
    public function bookParcel(
        Transaction $transaction,
        string $reference,
        array $addressTo,
        array $addressFrom,
        array $packageDetails,
        string $description,
    ): array {
        $url = rtrim((string) config('services.evri.routing_url'), '/');
        $username = (string) config('services.evri.routing_username');
        $password = (string) config('services.evri.routing_password');

        if ($url === '' || $username === '' || $password === '') {
            throw new RuntimeException('EVRi labels are not configured. Set EVRI_ROUTING_URL, EVRI_USERNAME and EVRI_PASSWORD.');
        }

        if (app()->isProduction() && str_contains($url, '://sit.')) {
            throw new RuntimeException('EVRi is still set to its test system, so no parcel was booked. Set EVRI_ROUTING_URL to the live address.');
        }

        if (blank($addressFrom['postcode'] ?? null) || ($addressFrom['address_line_1'] ?? '') === 'Address pending') {
            throw new RuntimeException('EVRi label creation failed: the seller has not saved a full sending address.');
        }

        $body = $this->buildRequest($transaction, $reference, $addressTo, $addressFrom, $packageDetails, $description);

        $response = Http::withBasicAuth($username, $password)
            ->timeout(30)
            ->withBody($body, 'text/xml')
            ->post($url.'/'.self::METHOD);

        $xml = $this->parse($response->body());
        $errors = $xml ? $this->texts($xml, "//*[local-name()='errorMessages']//*[local-name()='errorDescription']") : [];

        if ($errors !== []) {
            throw new RuntimeException('EVRi label creation failed: '.implode('; ', $errors));
        }

        if (! $response->successful() || ! $xml) {
            $hint = $response->status() === 403 ? ' Check that Evri has approved this server\'s IP address.' : '';
            throw new RuntimeException('EVRi label creation failed: HTTP '.$response->status().'.'.$hint);
        }

        $barcode = $this->texts($xml, "//*[local-name()='outboundCarriers']/*[local-name()='carrier1']/*[local-name()='barcode1']/*[local-name()='barcodeNumber']")[0] ?? '';

        if ($barcode === '') {
            throw new RuntimeException('EVRi label creation failed: no barcode in the response.');
        }

        $label = base64_decode($this->texts($xml, "//*[local-name()='labelImage']")[0] ?? '', true);

        if (! $label) {
            Log::warning('EVRi booked a parcel without a label', ['barcode' => $barcode]);
        }

        return ['barcode' => $barcode, 'label' => $label ?: null];
    }

    /**
     * @param  array<string, mixed>  $addressTo
     * @param  array<string, mixed>  $addressFrom
     * @param  array<string, mixed>  $packageDetails
     */
    private function buildRequest(
        Transaction $transaction,
        string $reference,
        array $addressTo,
        array $addressFrom,
        array $packageDetails,
        string $description,
    ): string {
        $document = new DOMDocument('1.0', 'UTF-8');
        $request = $document->appendChild($document->createElement('deliveryRoutingRequest'));

        $this->add($request, [
            'clientId' => (string) config('services.evri.client_id'),
            'clientName' => (string) config('services.evri.client_name'),
            'childClientId' => (string) config('services.evri.child_client_id'),
            'creationDate' => now('UTC')->format('Y-m-d\TH:i:s'),
            'sourceOfRequest' => 'CLIENTWS',
            'deliveryRoutingRequestEntries' => [
                'deliveryRoutingRequestEntry' => [
                    'addressValidationRequired' => 'false',
                    'customer' => $this->customer($addressTo, $reference, (string) $transaction->invoice_no),
                    'parcel' => $this->parcel($packageDetails, (float) $transaction->total, $description),
                    'senderAddress' => [
                        'addressLine1' => $this->clean($addressFrom['name'] ?? '', 32),
                        'addressLine2' => $this->clean($addressFrom['address_line_1'] ?? '', 32),
                        'addressLine3' => $this->clean($addressFrom['city'] ?? '', 32),
                        'addressLine4' => strtoupper($this->clean($addressFrom['postcode'] ?? '', 10)),
                    ],
                    'expectedDespatchDate' => now()->addDay()->toDateString(),
                    'countryOfOrigin' => 'GB',
                ],
            ],
        ]);

        return (string) $document->saveXML();
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private function customer(array $address, string $reference, string $orderNumber): array
    {
        $name = preg_split('/\s+/', trim((string) ($address['name'] ?? '')), 2) ?: [];
        $firstName = ($name[0] ?? '') ?: 'Customer';
        $street = trim((string) ($address['address_line_1'] ?? ''));
        $houseNo = '';

        if (preg_match('/^(\d+[A-Za-z]?)[\s,]+(.+)$/', $street, $parts)) {
            [, $houseNo, $street] = $parts;
        }

        // Evri rejects mobile numbers that are not UK numbers.
        $phone = preg_replace('/[^\d+]/', '', (string) ($address['phone'] ?? '')) ?? '';

        return [
            'address' => [
                'firstName' => $this->clean($firstName, 50),
                'lastName' => $this->clean($name[1] ?? $firstName, 50),
                'houseNo' => $this->clean($houseNo, 10),
                'streetName' => $this->clean($street, 32),
                'addressLine1' => $this->clean($address['address_line_2'] ?? '', 32),
                'city' => $this->clean($address['city'] ?? '', 32),
                'region' => $this->clean($address['county'] ?? '', 32),
                'postCode' => strtoupper($this->clean($address['postcode'] ?? '', 10)),
                'countryCode' => 'GB',
            ],
            'mobilePhoneNo' => preg_match('/^(07|\+?44)/', $phone) ? substr($phone, 0, 15) : '',
            'email' => $this->clean($address['email'] ?? '', 80),
            'customerReference1' => $this->clean($reference, 20),
            'customerReference2' => $this->clean($orderNumber, 20),
        ];
    }

    /**
     * @param  array<string, mixed>  $packageDetails
     * @return array<string, mixed>
     */
    private function parcel(array $packageDetails, float $value, string $description): array
    {
        $sides = [
            (int) $packageDetails['length_cm'],
            (int) $packageDetails['width_cm'],
            (int) $packageDetails['height_cm'],
        ];
        rsort($sides);
        [$length, $width, $depth] = $sides;
        $girth = 2 * $width + 2 * $depth;

        return [
            'weight' => (int) $packageDetails['weight_g'],
            'length' => $length,
            'width' => $width,
            'depth' => $depth,
            'girth' => $girth,
            'combinedDimension' => $length + $girth,
            'volume' => $length * $width * $depth,
            'currency' => 'GBP',
            'value' => (int) round($value * 100),
            'numberOfItems' => 1,
            'description' => $this->clean($description, 32),
        ];
    }

    /**
     * Append nested values as XML elements, leaving out empty optional ones.
     *
     * @param  array<string, mixed>  $values
     */
    private function add(DOMElement $parent, array $values): void
    {
        foreach ($values as $name => $value) {
            if ($value === '' || $value === null) {
                continue;
            }

            $element = $parent->appendChild($parent->ownerDocument->createElement($name));

            if (is_array($value)) {
                $this->add($element, $value);
            } else {
                $element->appendChild($parent->ownerDocument->createTextNode((string) $value));
            }
        }
    }

    /** Evri asks for no colons, semicolons, pipes or control characters. */
    private function clean(mixed $value, int $length): string
    {
        $text = preg_replace('/[:;|\p{C}]+/u', ' ', (string) $value) ?? '';

        return trim(mb_substr(trim($text), 0, $length));
    }

    private function parse(string $body): ?SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, options: LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $xml ?: null;
    }

    /**
     * @return array<int, string>
     */
    private function texts(SimpleXMLElement $xml, string $path): array
    {
        return array_values(array_filter(array_map(
            fn (SimpleXMLElement $node) => trim((string) $node),
            $xml->xpath($path) ?: [],
        )));
    }
}
