<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Affiliate extends Model
{
    public const UNVERIFIED = 'unverified';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const SUSPENDED = 'suspended';

    public const PLATFORMS = ['tiktok', 'instagram', 'youtube', 'facebook', 'x', 'other'];

    protected $guarded = ['id'];

    protected $hidden = ['email_code_hash', 'email_code_expires_at', 'email_code_attempts', 'ip_hash'];

    protected function casts(): array
    {
        return [
            'is_founding' => 'boolean',
            'social_profiles' => 'array',
            'email_code_expires_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(AffiliateClick::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(AffiliateCommission::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(AffiliatePayout::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(AffiliateEntry::class);
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED && $this->user_id !== null;
    }

    public static function newPublicId(): string
    {
        do {
            $id = 'NQ'.strtoupper(Str::random(8));
        } while (static::query()->where('public_id', $id)->exists());

        return $id;
    }

    /** Find the approved affiliate behind a promo code or affiliate ID. */
    public static function findApproved(?string $code): ?self
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '' || strlen($code) > 20) {
            return null;
        }

        return static::query()
            ->where('status', self::APPROVED)
            ->whereNotNull('user_id')
            ->where(fn ($q) => $q->where('code', $code)->orWhere('public_id', $code))
            ->first();
    }
}
