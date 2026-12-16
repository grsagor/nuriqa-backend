<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AffiliateEntry extends Model
{
    public const COMMISSION = 'commission';

    public const REVERSAL = 'reversal';

    public const ADJUSTMENT = 'adjustment';

    public const PAYOUT = 'payout';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'float'];
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }
}
