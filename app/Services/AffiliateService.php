<?php

namespace App\Services;

use App\Models\Affiliate;
use App\Models\AffiliateClick;
use App\Models\AffiliateCommission;
use App\Models\AffiliateEntry;
use App\Models\AffiliatePayout;
use App\Models\AffiliateSetting;
use App\Models\Product;
use App\Models\SellerPaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AffiliateService
{
    /** Orders from one network, for one affiliate, in a day before we ask an admin to look. */
    private const REPEAT_NETWORK_LIMIT = 5;

    public function settings(): AffiliateSetting
    {
        return AffiliateSetting::current();
    }

    // ---------------------------------------------------------------- rates

    public function isEligible(Product $product, ?AffiliateSetting $settings = null): bool
    {
        $settings ??= $this->settings();

        return $settings->programme_enabled
            && ! $product->is_free
            && ($product->affiliate_eligible ?? $settings->groupEligible($product->type));
    }

    /** Commission percentage for this product, or null when it earns nothing. */
    public function rateFor(Product $product, bool $founding, ?AffiliateSetting $settings = null): ?float
    {
        $settings ??= $this->settings();
        if (! $this->isEligible($product, $settings)) {
            return null;
        }

        $rate = (float) ($product->affiliate_rate ?? $settings->standard_rate);
        if ($founding && $product->affiliate_founding_rate !== null) {
            $rate = max($rate, (float) $product->affiliate_founding_rate);
        }

        return min($rate, $settings->max_rate);
    }

    /**
     * What Nuriqa loses per sale at this price, or 0. Only member listings can lose money this way:
     * the seller keeps the item price and Nuriqa earns just the administration fee.
     */
    public function lossPerSale(?string $type, float $price, float $rate): float
    {
        if (in_array($type, ['merchandise', 'hajra'], true)) {
            return 0.0;
        }

        return max(0.0, round($price * $rate / 100 - PlatformFeeService::adminFeeAmount(), 2));
    }

    public function foundingPlacesLeft(): int
    {
        return max(0, $this->settings()->founding_limit - Affiliate::query()->where('is_founding', true)->count());
    }

    // ------------------------------------------------------------- tracking

    /** One-way fingerprint of a public IP address; null when the address tells us nothing. */
    public function ipHash(?string $ip): ?string
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        return hash_hmac('sha256', 'ip|'.$ip, (string) config('app.key'));
    }

    public function recordClick(Affiliate $affiliate, Request $request, ?string $path): AffiliateClick
    {
        $visitor = hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), (string) config('app.key'));

        // Refreshing the page is not a second visit.
        $recent = $affiliate->clicks()
            ->where('visitor_hash', $visitor)
            ->where('created_at', '>', now()->subMinutes(30))
            ->latest('id')
            ->first();

        return $recent ?? $affiliate->clicks()->create([
            'token' => (string) Str::uuid(),
            'visitor_hash' => $visitor,
            'landing_path' => $path === null ? null : Str::limit($path, 250, ''),
        ]);
    }

    /**
     * Who earns from a checkout. A typed code beats a link; a link only counts inside the attribution window.
     *
     * @return array{0: Affiliate, 1: string, 2: ?AffiliateClick}|null
     */
    public function attribution(?string $code, ?string $clickToken): ?array
    {
        if ($affiliate = Affiliate::findApproved($code)) {
            return [$affiliate, 'code', null];
        }

        if (! $clickToken || ! Str::isUuid($clickToken)) {
            return null;
        }

        $click = AffiliateClick::query()
            ->with('affiliate')
            ->where('token', $clickToken)
            ->where('created_at', '>=', now()->subDays($this->settings()->attribution_days))
            ->first();

        return $click?->affiliate?->isApproved() ? [$click->affiliate, 'link', $click] : null;
    }

    // ---------------------------------------------------------- commissions

    /**
     * Record pending commission for each eligible line of an order.
     *
     * @return Collection<int, AffiliateCommission>
     */
    public function recordOrder(Transaction $transaction, ?string $code, ?string $clickToken, ?string $postcode = null, ?string $ip = null): Collection
    {
        $settings = $this->settings();
        $attribution = $settings->programme_enabled ? $this->attribution($code, $clickToken) : null;
        if ($attribution === null) {
            return collect();
        }

        [$affiliate, $source, $click] = $attribution;
        $transaction->loadMissing(['sellLines.product', 'user']);

        if ($this->isSelfReferral($affiliate, $transaction)) {
            return collect();
        }

        $ipHash = $this->ipHash($ip);
        $flags = $this->orderFlags($affiliate, $ipHash, $postcode);

        return DB::transaction(function () use ($transaction, $affiliate, $source, $click, $settings, $flags, $ipHash) {
            $created = collect();

            foreach ($transaction->sellLines as $line) {
                $product = $line->product;
                // Affiliates cannot earn commission by promoting their own listings.
                if (! $product || (int) $product->owner_id === (int) $affiliate->user_id) {
                    continue;
                }

                $rate = $this->rateFor($product, $affiliate->is_founding, $settings);
                // Item price only: fees, delivery, voluntary donations and the cause share are excluded.
                $base = round((float) $line->subtotal - (float) ($line->donation_amount ?? 0), 2);
                $amount = round($base * (float) $rate / 100, 2);
                if ($rate === null || $amount <= 0) {
                    continue;
                }

                $created->push(AffiliateCommission::query()->firstOrCreate(
                    ['transaction_sell_line_id' => $line->id],
                    [
                        'affiliate_id' => $affiliate->id,
                        'transaction_id' => $transaction->id,
                        'product_id' => $product->id,
                        'affiliate_click_id' => $click?->id,
                        'invoice_no' => $transaction->invoice_no,
                        'product_title' => $product->title,
                        'source' => $source,
                        'base_amount' => $base,
                        'rate' => $rate,
                        'amount' => $amount,
                        'status' => AffiliateCommission::PENDING,
                        'is_flagged' => $flags !== [],
                        'flags' => $flags ?: null,
                        'buyer_ip_hash' => $ipHash,
                    ],
                ));
            }

            return $created;
        });
    }

    private function isSelfReferral(Affiliate $affiliate, Transaction $transaction): bool
    {
        if ((int) $transaction->user_id === (int) $affiliate->user_id) {
            return true;
        }

        $owner = $affiliate->user;
        $emails = array_filter(array_map($this->normaliseEmail(...), [$transaction->billing_email, $transaction->user?->email]));
        $ownEmails = array_filter(array_map($this->normaliseEmail(...), [$owner?->email, $affiliate->verified_email]));
        if (array_intersect($emails, $ownEmails) !== []) {
            return true;
        }

        $ownPhone = $this->phoneKey($owner?->phone);

        return $ownPhone !== null
            && in_array($ownPhone, [$this->phoneKey($transaction->billing_phone), $this->phoneKey($transaction->user?->phone)], true);
    }

    /** a.b+tag@gmail.com and ab@gmail.com are one inbox. */
    private function normaliseEmail(?string $email): ?string
    {
        $email = strtolower(trim((string) $email));
        if (! str_contains($email, '@')) {
            return null;
        }
        [$local, $domain] = explode('@', $email, 2);
        $local = explode('+', $local, 2)[0];
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local.'@'.$domain;
    }

    /** Last nine digits, so +44 7700 900123 and 07700 900123 match. Too short to judge: null. */
    private function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 9 ? substr($digits, -9) : null;
    }

    /** @return list<string> */
    private function orderFlags(Affiliate $affiliate, ?string $ipHash, ?string $postcode): array
    {
        $flags = [];
        $clean = fn (?string $value): string => strtoupper(preg_replace('/\s+/', '', (string) $value));

        if ($ipHash !== null && $ipHash === $affiliate->ip_hash) {
            $flags[] = 'same_network';
        }
        if ($clean($postcode) !== '' && $clean($postcode) === $clean($affiliate->user?->postal_code)) {
            $flags[] = 'same_postcode';
        }
        if ($ipHash !== null && $affiliate->commissions()
            ->where('buyer_ip_hash', $ipHash)
            ->where('created_at', '>', now()->subDay())
            ->distinct()->count('transaction_id') >= self::REPEAT_NETWORK_LIMIT) {
            $flags[] = 'repeat_network';
        }

        return $flags;
    }

    /** The day a pending commission clears its returns period, or null while the order is still open. */
    public function clearsAt(AffiliateCommission $commission): ?Carbon
    {
        $transaction = $commission->transaction;
        if (! $transaction || $transaction->status !== 'completed') {
            return null;
        }

        $payment = $transaction->latestPayment;
        if ($payment && in_array($payment->payment_method, ['stripe', 'paypal'], true) && ! in_array($payment->status, ['succeeded', 'refunded'], true)) {
            return null;
        }

        $shipments = $transaction->shipments->where('status', '!=', 'cancelled');
        if ($shipments->contains(fn ($shipment) => $shipment->delivered_at === null)) {
            return null;
        }

        $from = $shipments->max('delivered_at') ?? $transaction->completed_at;

        return $from ? Carbon::parse($from)->addDays($this->settings()->holding_days) : null;
    }

    /** Approve every pending commission whose returns period has passed. Returns how many were approved. */
    public function approveDue(): int
    {
        $approved = 0;

        AffiliateCommission::query()
            ->where('status', AffiliateCommission::PENDING)
            ->where('is_flagged', false)
            ->whereHas('affiliate', fn ($q) => $q->where('status', Affiliate::APPROVED))
            ->whereHas('transaction', fn ($q) => $q->where('status', 'completed'))
            ->with(['transaction.shipments', 'transaction.latestPayment', 'affiliate.user'])
            ->chunkById(200, function ($commissions) use (&$approved) {
                foreach ($commissions as $commission) {
                    $clears = $this->clearsAt($commission);
                    if ($clears === null || $clears->isFuture()) {
                        continue;
                    }
                    if ($this->paidByAffiliate($commission)) {
                        $commission->update([
                            'is_flagged' => true,
                            'flags' => array_values(array_unique([...($commission->flags ?? []), 'payment_match'])),
                        ]);

                        continue;
                    }
                    $approved += $this->approve($commission) ? 1 : 0;
                }
            });

        return $approved;
    }

    private function paidByAffiliate(AffiliateCommission $commission): bool
    {
        $payer = $this->normaliseEmail($commission->transaction?->latestPayment?->metadata['paypal_payer_email'] ?? null);
        if ($payer === null || ! $commission->affiliate->user_id) {
            return false;
        }

        $own = SellerPaymentMethod::query()->where('user_id', $commission->affiliate->user_id)->get()
            ->map(fn ($method) => $this->normaliseEmail($method->account_details['email'] ?? null))
            ->push($this->normaliseEmail($commission->affiliate->user?->email));

        return $own->contains($payer);
    }

    public function approve(AffiliateCommission $commission, ?User $actor = null): bool
    {
        return DB::transaction(function () use ($commission, $actor) {
            $locked = AffiliateCommission::query()->lockForUpdate()->findOrFail($commission->id);
            if ($locked->status !== AffiliateCommission::PENDING) {
                return false;
            }

            $locked->update(['status' => AffiliateCommission::APPROVED, 'is_flagged' => false, 'approved_at' => now()]);
            $this->entry($locked->affiliate_id, AffiliateEntry::COMMISSION, $locked->netAmount(), 'Commission on '.$locked->product_title.' ('.$locked->invoice_no.')', $actor, $locked->id);

            return true;
        });
    }

    /** Take back commission up to $target in total. Safe to call again with the same figure. */
    public function reverseTo(AffiliateCommission $commission, float $target, string $reason, ?User $actor = null): void
    {
        DB::transaction(function () use ($commission, $target, $reason, $actor) {
            $locked = AffiliateCommission::query()->lockForUpdate()->findOrFail($commission->id);
            $target = min($locked->amount, round($target, 2));
            $delta = round($target - $locked->reversed_amount, 2);
            if ($delta <= 0) {
                return;
            }

            $wasApproved = $locked->approved_at !== null;
            $locked->update([
                'reversed_amount' => $target,
                'reversal_reason' => Str::limit($reason, 250, ''),
                'status' => $target >= $locked->amount ? AffiliateCommission::REVERSED : $locked->status,
            ]);

            // Only approved commission ever reached the balance. Money already withdrawn leaves the balance negative.
            if ($wasApproved) {
                $this->entry($locked->affiliate_id, AffiliateEntry::REVERSAL, -$delta, $reason.': '.$locked->product_title.' ('.$locked->invoice_no.')', $actor, $locked->id);
            }
        });
    }

    /** Bring an order's commissions in line with its cancellation or refund. */
    public function syncOrder(Transaction $transaction): void
    {
        $commissions = AffiliateCommission::query()->where('transaction_id', $transaction->id)->get();
        if ($commissions->isEmpty()) {
            return;
        }

        if ($transaction->status === 'cancelled') {
            $commissions->each(fn ($c) => $this->reverseTo($c, $c->amount, 'Order cancelled'));

            return;
        }

        $refunded = (float) $transaction->refunded_amount;
        if ($refunded <= 0) {
            return;
        }

        // A refund is taken from the items first, so refunding the goods but not delivery still reverses in full.
        $items = (float) $transaction->sellLines()->sum('subtotal');
        $share = $items > 0 ? min(1, $refunded / $items) : 1;
        $commissions->each(fn ($c) => $this->reverseTo($c, $c->amount * $share, 'Order refunded'));
    }

    // ---------------------------------------------------------------- money

    public function entry(int $affiliateId, string $type, float $amount, string $description, ?User $actor = null, ?int $commissionId = null, ?int $payoutId = null): AffiliateEntry
    {
        return AffiliateEntry::query()->create([
            'affiliate_id' => $affiliateId,
            'affiliate_commission_id' => $commissionId,
            'affiliate_payout_id' => $payoutId,
            'type' => $type,
            'amount' => round($amount, 2),
            'description' => Str::limit($description, 250, ''),
            'created_by' => $actor?->id,
        ]);
    }

    /** @return array{pending: float, approved: float, paid: float, requested: float, available: float} */
    public function balances(Affiliate $affiliate): array
    {
        $requested = round((float) $affiliate->payouts()->where('status', AffiliatePayout::REQUESTED)->sum('amount'), 2);
        $net = DB::raw('amount - reversed_amount');

        return [
            'pending' => round((float) $affiliate->commissions()->where('status', AffiliateCommission::PENDING)->confirmed()->sum($net), 2),
            'approved' => round((float) $affiliate->entries()->where('type', '!=', AffiliateEntry::PAYOUT)->sum('amount'), 2),
            'paid' => round((float) $affiliate->payouts()->where('status', AffiliatePayout::PAID)->sum('amount'), 2),
            'requested' => $requested,
            'available' => round((float) $affiliate->entries()->sum('amount') - $requested, 2),
        ];
    }

    public function requestPayout(Affiliate $affiliate, float $amount, SellerPaymentMethod $method): AffiliatePayout
    {
        return DB::transaction(function () use ($affiliate, $amount, $method) {
            // Locking the affiliate stops two quick requests both spending the same balance.
            $affiliate = Affiliate::query()->lockForUpdate()->findOrFail($affiliate->id);
            $amount = round($amount, 2);
            $minimum = $this->settings()->minimum_payout;

            $problem = match (true) {
                ! $affiliate->isApproved() => 'Your affiliate account is not active.',
                $affiliate->payouts()->where('status', AffiliatePayout::REQUESTED)->exists() => 'You already have a withdrawal waiting to be paid.',
                $amount < $minimum => 'The minimum withdrawal is £'.number_format($minimum, 2).'.',
                $amount > $this->balances($affiliate)['available'] => 'That is more than your available balance.',
                default => null,
            };
            if ($problem !== null) {
                throw ValidationException::withMessages(['amount' => $problem]);
            }

            return $affiliate->payouts()->create([
                'amount' => $amount,
                'status' => AffiliatePayout::REQUESTED,
                'payment_details' => [
                    'type' => $method->type,
                    'provider' => $method->provider,
                    'account_name' => $method->account_name,
                    'account_details' => $method->account_details,
                ],
            ]);
        });
    }

    /** Record that an admin has sent the money. Nothing is transferred from here. */
    public function markPaid(AffiliatePayout $payout, User $actor, ?string $reference): bool
    {
        return DB::transaction(function () use ($payout, $actor, $reference) {
            $affiliate = Affiliate::query()->lockForUpdate()->findOrFail($payout->affiliate_id);
            $payout = AffiliatePayout::query()->lockForUpdate()->findOrFail($payout->id);
            // A refund since the request may have left too little to cover it.
            if ($payout->status !== AffiliatePayout::REQUESTED || $this->balances($affiliate)['available'] < 0) {
                return false;
            }

            $payout->update(['status' => AffiliatePayout::PAID, 'reference' => $reference, 'processed_by' => $actor->id, 'processed_at' => now()]);
            $this->entry($affiliate->id, AffiliateEntry::PAYOUT, -$payout->amount, 'Payment sent'.($reference ? ' (ref '.$reference.')' : ''), $actor, null, $payout->id);

            return true;
        });
    }

    public function nextPayoutDate(): Carbon
    {
        $date = today()->day($this->settings()->payout_day);

        return $date->isPast() ? $date->addMonthNoOverflow() : $date;
    }

    /** @return array{opening: float, closing: float, entries: Collection<int, AffiliateEntry>} */
    public function statement(Affiliate $affiliate, Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $opening = round((float) $affiliate->entries()->where('created_at', '<', $start)->sum('amount'), 2);
        $entries = $affiliate->entries()->whereBetween('created_at', [$start, $end])->orderBy('id')->get();

        return ['opening' => $opening, 'closing' => round($opening + $entries->sum('amount'), 2), 'entries' => $entries];
    }

    /** Stop spreadsheet programs running text such as "=HYPERLINK(...)" as a formula. */
    public static function csvText(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
