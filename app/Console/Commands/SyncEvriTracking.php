<?php

namespace App\Console\Commands;

use App\Models\Shipment;
use App\Services\EVRiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncEvriTracking extends Command
{
    protected $signature = 'evri:sync-tracking';

    protected $description = 'Update the delivery status of open Evri parcels';

    public function handle(EVRiService $evri): int
    {
        $open = Shipment::query()
            ->where('carrier', 'evri')
            ->whereNotNull('tracking_number')
            ->whereNotIn('status', ['delivered', 'cancelled']);

        if (! (clone $open)->exists()) {
            return self::SUCCESS;
        }

        // A refused login fails once here rather than once per parcel.
        try {
            $evri->getAccessToken();
        } catch (Throwable $e) {
            Log::error('EVRi tracking sync could not sign in', ['error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $moved = 0;

        foreach ($open->lazyById() as $shipment) {
            try {
                $moved += (int) $evri->syncTracking($shipment);
            } catch (Throwable $e) {
                Log::warning('EVRi tracking sync failed for a parcel', [
                    'shipment_id' => $shipment->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Updated {$moved} parcel(s).");

        return self::SUCCESS;
    }
}
