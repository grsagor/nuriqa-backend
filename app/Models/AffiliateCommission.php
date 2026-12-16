<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AffiliateCommission extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REVERSED = 'reversed';

    public const FLAG_LABELS = [
        'same_network' => 'Buyer ordered from the affiliate\'s own network',
        'same_postcode' => 'Delivery postcode matches the affiliate\'s',
        'repeat_network' => 'Many orders from one network within a day',
        'payment_match' => 'Paid from the affiliate\'s PayPal account',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['buyer_ip_hash'];

    protected function casts(): array
    {
        return [
            'base_amount' => 'float',
            'rate' => 'float',
            'amount' => 'float',
            'reversed_amount' => 'float',
            'is_flagged' => 'boolean',
            'flags' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function netAmount(): float
    {
        return round($this->amount - $this->reversed_amount, 2);
    }

    /** Real sales only: checkouts that were abandoned or whose payment failed do not count. */
    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('status', self::APPROVED)
                ->orWhereHas('transaction', function (Builder $t) {
                    $t->where('status', '!=', 'failed')->where(function (Builder $paid) {
                        $paid->where('status', 'completed')
                            ->orWhereHas('payments', fn (Builder $p) => $p->whereIn('status', ['succeeded', 'refunded']));
                    });
                });
        });
    }
}
