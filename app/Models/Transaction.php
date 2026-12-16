<?php

namespace App\Models;

use App\Services\AffiliateService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    protected $fillable = [
        'user_id',
        'invoice_no',
        'status',
        'subtotal',
        'platform_fee_total',
        'donation_total',
        'tax',
        'delivery_fee',
        'delivery_payer',
        'coupon_discount',
        'total',
        'admin_fee_total',
        'processor_fee_total',
        'cause_allocation_total',
        'refund_status',
        'refunded_amount',
        'cancelled_at',
        'completed_at',
        'billing_first_name',
        'billing_last_name',
        'billing_email',
        'billing_phone',
        'billing_address',
        'additional_info',
        'donate_anonymous',
        'payment_method',
        'keep_updated',
    ];

    protected static function booted(): void
    {
        static::saving(function (Transaction $transaction): void {
            if ($transaction->status === 'completed' && $transaction->completed_at === null) {
                $transaction->completed_at = now();
            }
        });

        static::updated(function (Transaction $transaction): void {
            if ($transaction->wasChanged(['status', 'refund_status', 'refunded_amount'])) {
                app(AffiliateService::class)->syncOrder($transaction);
            }
        });

        static::deleting(function (Transaction $transaction): void {
            $affiliates = app(AffiliateService::class);
            AffiliateCommission::query()->where('transaction_id', $transaction->id)->get()
                ->each(fn ($commission) => $affiliates->reverseTo($commission, $commission->amount, 'Order removed'));
        });
    }

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'platform_fee_total' => 'decimal:2',
            'donation_total' => 'decimal:2',
            'tax' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'coupon_discount' => 'decimal:2',
            'total' => 'decimal:2',
            'admin_fee_total' => 'decimal:2',
            'processor_fee_total' => 'decimal:2',
            'cause_allocation_total' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'donate_anonymous' => 'boolean',
            'keep_updated' => 'boolean',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function sellLines(): HasMany
    {
        return $this->hasMany(TransactionSellLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(TransactionPayment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(TransactionPayment::class)->latestOfMany();
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }
}
