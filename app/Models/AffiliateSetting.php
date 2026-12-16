<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AffiliateSetting extends Model
{
    protected $fillable = [
        'programme_enabled', 'standard_rate', 'max_rate', 'attribution_days', 'holding_days', 'founding_limit',
        'minimum_payout', 'payout_day', 'merchandise_eligible', 'hajra_eligible', 'seller_eligible',
    ];

    protected function casts(): array
    {
        return [
            'programme_enabled' => 'boolean',
            'standard_rate' => 'float',
            'max_rate' => 'float',
            'minimum_payout' => 'float',
            'attribution_days' => 'integer',
            'holding_days' => 'integer',
            'founding_limit' => 'integer',
            'payout_day' => 'integer',
            'merchandise_eligible' => 'boolean',
            'hajra_eligible' => 'boolean',
            'seller_eligible' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create([])->refresh();
    }

    /** Whether products of this type earn commission unless a product says otherwise. */
    public function groupEligible(?string $productType): bool
    {
        return match ($productType) {
            'merchandise' => $this->merchandise_eligible,
            'hajra' => $this->hajra_eligible,
            default => $this->seller_eligible,
        };
    }
}
