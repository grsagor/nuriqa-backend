<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\AffiliateMail;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayout;
use App\Models\Product;
use App\Models\SellerPaymentMethod;
use App\Models\User;
use App\Services\AffiliateService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AffiliateController extends Controller
{
    private const CODE_MINUTES = 15;

    private const CODE_ATTEMPTS = 5;

    /** Codes that would look like Nuriqa itself. */
    private const RESERVED = ['NURIQA', 'HAJRA', 'ADMIN', 'OFFICIAL', 'SUPPORT'];

    public function __construct(private AffiliateService $affiliates) {}

    // -------------------------------------------------------------- public

    public function programme(): JsonResponse
    {
        $settings = $this->affiliates->settings();

        return $this->ok([
            'enabled' => $settings->programme_enabled,
            'standard_rate' => $settings->standard_rate,
            'max_rate' => $settings->max_rate,
            'attribution_days' => $settings->attribution_days,
            'holding_days' => $settings->holding_days,
            'minimum_payout' => $settings->minimum_payout,
            'founding_limit' => $settings->founding_limit,
            'founding_places_left' => $this->affiliates->foundingPlacesLeft(),
        ]);
    }

    public function click(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => 'required|string|max:64', 'path' => 'nullable|string|max:1000']);
        $affiliate = $this->affiliates->settings()->programme_enabled ? Affiliate::findApproved($data['code']) : null;
        $isBot = preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless/i', (string) $request->userAgent());

        if (! $affiliate || $isBot) {
            return $this->ok(null);
        }

        return $this->ok([
            'token' => $this->affiliates->recordClick($affiliate, $request, $data['path'] ?? null)->token,
            'days' => $this->affiliates->settings()->attribution_days,
        ]);
    }

    public function checkCode(string $code): JsonResponse
    {
        $affiliate = $this->affiliates->settings()->programme_enabled ? Affiliate::findApproved($code) : null;

        return $affiliate
            ? $this->ok(['code' => $affiliate->code])
            : $this->fail('We don\'t recognise that code.', 404);
    }

    // --------------------------------------------------------- application

    public function me(): JsonResponse
    {
        $affiliate = $this->current();

        return $this->ok($affiliate ? $this->profile($affiliate) : null);
    }

    public function apply(Request $request): JsonResponse
    {
        if (! $this->affiliates->settings()->programme_enabled) {
            return $this->fail('Applications are closed at the moment.', 422);
        }

        $user = $this->user();
        $affiliate = $this->current();
        if ($affiliate && ! in_array($affiliate->status, [Affiliate::UNVERIFIED, Affiliate::REJECTED], true)) {
            return $this->fail('You have already applied.', 422);
        }

        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => [
                'required', 'string', 'regex:/^[A-Z0-9]{4,20}$/',
                Rule::unique('affiliates', 'code')->ignore($affiliate?->id),
                // Links accept a code or an affiliate ID, so one person's code can never be another's ID.
                Rule::unique('affiliates', 'public_id'),
                function ($attribute, $value, $fail) {
                    foreach (self::RESERVED as $word) {
                        if (str_contains((string) $value, $word)) {
                            $fail('Please choose a code that does not include "'.$word.'".');

                            return;
                        }
                    }
                },
            ],
            ...$this->profileRules(),
            'agree_terms' => 'required|accepted',
        ], [
            'code.regex' => 'Use 4 to 20 letters and numbers, with no spaces.',
            'code.unique' => 'That code is already taken.',
        ]);

        $verified = $affiliate?->verified_email !== null && $affiliate->verified_email === $user->email;
        $values = [
            'code' => $data['code'],
            'social_profiles' => array_values($data['social_profiles'] ?? []),
            'promotion_plan' => $data['promotion_plan'],
            'status' => $verified ? Affiliate::PENDING : Affiliate::UNVERIFIED,
            'status_reason' => null,
            'terms_accepted_at' => now(),
            'ip_hash' => $this->affiliates->ipHash($request->ip()),
        ];

        if ($affiliate) {
            $affiliate->update($values);
        } else {
            $affiliate = Affiliate::query()->create($values + ['user_id' => $user->id, 'public_id' => Affiliate::newPublicId()]);
        }

        $sent = $verified || $this->sendCode($affiliate);

        return $this->ok($this->profile($affiliate->refresh()), match (true) {
            $verified => 'Application received.',
            $sent => 'We have emailed you a verification code.',
            default => 'Your application is saved, but the email could not be sent. Please request a new code.',
        }, 201);
    }

    public function resendCode(): JsonResponse
    {
        $affiliate = $this->current();
        if ($affiliate?->status !== Affiliate::UNVERIFIED) {
            return $this->fail('There is nothing to verify.', 422);
        }

        return $this->sendCode($affiliate)
            ? $this->ok(null, 'We have emailed you a new code.')
            : $this->fail('The email could not be sent. Please try again shortly.', 503);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => 'required|digits:6']);
        $affiliate = $this->current();
        if ($affiliate?->status !== Affiliate::UNVERIFIED) {
            return $this->fail('There is nothing to verify.', 422);
        }

        // Count the try before checking it, so parallel guesses cannot slip past the limit.
        $allowed = Affiliate::query()->whereKey($affiliate->id)
            ->where('email_code_attempts', '<', self::CODE_ATTEMPTS)
            ->where('email_code_expires_at', '>', now())
            ->increment('email_code_attempts');

        if (! $allowed || ! $affiliate->email_code_hash || ! Hash::check($data['code'], $affiliate->email_code_hash)) {
            return $this->fail($allowed ? 'That code is not right.' : 'That code has expired. Please request a new one.', 422);
        }

        $affiliate->update([
            'status' => Affiliate::PENDING,
            'verified_email' => $this->user()->email,
            'email_code_hash' => null,
            'email_code_expires_at' => null,
            'email_code_attempts' => 0,
        ]);

        return $this->ok($this->profile($affiliate), 'Email verified. We will review your application.');
    }

    public function update(Request $request): JsonResponse
    {
        $affiliate = $this->current();
        if (! $affiliate) {
            return $this->fail('You have not applied yet.', 404);
        }
        $affiliate->update($request->validate($this->profileRules()));

        return $this->ok($this->profile($affiliate), 'Details saved.');
    }

    // ----------------------------------------------------------- dashboard

    public function dashboard(): JsonResponse
    {
        $affiliate = $this->activeOrFail();
        $confirmed = fn () => $affiliate->commissions()->confirmed();
        $clicks = $affiliate->clicks()->count();
        $orders = $confirmed()->distinct()->count('transaction_id');
        $linkOrders = $confirmed()->where('source', 'link')->distinct()->count('transaction_id');
        $settings = $this->affiliates->settings();

        return $this->ok([
            'affiliate' => $this->profile($affiliate),
            'clicks' => $clicks,
            'orders' => $orders,
            'conversion_rate' => $clicks > 0 ? round($linkOrders / $clicks * 100, 1) : 0,
            'sales' => round((float) $confirmed()->where('status', '!=', AffiliateCommission::REVERSED)->sum('base_amount'), 2),
            'balances' => $this->affiliates->balances($affiliate),
            'minimum_payout' => $settings->minimum_payout,
            'holding_days' => $settings->holding_days,
            'next_payout_date' => $this->affiliates->nextPayoutDate()->toDateString(),
        ]);
    }

    public function commissions(): JsonResponse
    {
        $page = $this->activeOrFail()->commissions()->confirmed()
            ->with(['transaction.shipments', 'transaction.latestPayment'])
            ->latest('id')->paginate(15);

        return $this->page($page, fn (AffiliateCommission $c) => [
            'id' => $c->id,
            'date' => $c->created_at->toDateString(),
            'product' => $c->product_title,
            'source' => $c->source,
            'sale' => $c->base_amount,
            'rate' => $c->rate,
            'commission' => $c->netAmount(),
            'status' => $c->status,
            'under_review' => $c->is_flagged,
            'clears_on' => $c->status === AffiliateCommission::PENDING ? $this->affiliates->clearsAt($c)?->toDateString() : null,
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $request->validate(['search' => 'nullable|string|max:100']);
        $affiliate = $this->activeOrFail();
        $settings = $this->affiliates->settings();
        if (! $settings->programme_enabled) {
            return $this->ok([]);
        }

        $groups = array_keys(array_filter(['merchandise' => $settings->merchandise_eligible, 'hajra' => $settings->hajra_eligible]));
        $page = Product::query()
            ->where('active_listing', true)
            ->where('approval_status', Product::APPROVAL_APPROVED)
            ->where('is_free', false)
            ->where('stock', '>', 0)
            ->where('owner_id', '!=', $affiliate->user_id)
            ->where(function ($q) use ($groups, $settings) {
                $q->where('affiliate_eligible', true)->orWhere(function ($q) use ($groups, $settings) {
                    $q->whereNull('affiliate_eligible')->where(function ($q) use ($groups, $settings) {
                        $q->whereIn('type', $groups);
                        if ($settings->seller_eligible) {
                            $q->orWhereNull('type')->orWhereNotIn('type', ['merchandise', 'hajra']);
                        }
                    });
                });
            })
            ->when($request->query('search'), fn ($q, $search) => $q->where('title', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->latest('id')->paginate(12);

        return $this->page($page, fn (Product $product) => [
            'id' => $product->id,
            'title' => $product->title,
            'type' => $product->type,
            'price' => (float) $product->price,
            'image' => $product->thumbnail_url,
            'rate' => $this->affiliates->rateFor($product, $affiliate->is_founding, $settings),
        ]);
    }

    public function payouts(): JsonResponse
    {
        return $this->page($this->activeOrFail()->payouts()->latest('id')->paginate(15), fn (AffiliatePayout $p) => [
            'id' => $p->id,
            'date' => $p->created_at->toDateString(),
            'amount' => $p->amount,
            'status' => $p->status,
            'reference' => $p->reference,
            'reason' => $p->rejection_reason,
            'paid_on' => $p->status === AffiliatePayout::PAID ? $p->processed_at?->toDateString() : null,
        ]);
    }

    public function requestPayout(Request $request): JsonResponse
    {
        $affiliate = $this->activeOrFail();
        $data = $request->validate([
            'amount' => 'required|numeric|decimal:0,2|min:0.01',
            'payment_method_id' => 'required|integer',
        ]);

        $method = SellerPaymentMethod::query()
            ->where('user_id', $affiliate->user_id)->where('status', 'active')->find($data['payment_method_id']);
        if (! $method) {
            throw ValidationException::withMessages(['payment_method_id' => 'Please choose one of your payment methods.']);
        }

        $payout = $this->affiliates->requestPayout($affiliate, (float) $data['amount'], $method);

        return $this->ok(['id' => $payout->id, 'amount' => $payout->amount], 'Withdrawal requested.', 201);
    }

    public function cancelPayout(int $id): JsonResponse
    {
        // One conditional update, so a cancel can never overwrite a payment made at the same moment.
        $cancelled = $this->activeOrFail()->payouts()->whereKey($id)
            ->where('status', AffiliatePayout::REQUESTED)
            ->update(['status' => AffiliatePayout::CANCELLED, 'processed_at' => now()]);

        return $cancelled ? $this->ok(null, 'Withdrawal cancelled.') : $this->fail('That withdrawal can no longer be cancelled.', 422);
    }

    public function statement(Request $request): StreamedResponse
    {
        $data = $request->validate(['month' => 'required|date_format:Y-m']);
        $affiliate = $this->activeOrFail();
        $month = Carbon::createFromFormat('!Y-m', $data['month']);
        $statement = $this->affiliates->statement($affiliate, $month);

        return response()->streamDownload(function () use ($affiliate, $month, $statement) {
            $out = fopen('php://output', 'w');
            $row = fn (array $cells) => fputcsv($out, $cells, ',', '"', '');
            $row(['Nuriqa affiliate earnings statement']);
            $row(['Affiliate', AffiliateService::csvText($affiliate->user?->name)]);
            $row(['Affiliate ID', $affiliate->public_id]);
            $row(['Month', $month->format('F Y')]);
            $row([]);
            $row(['Date', 'Type', 'Description', 'Amount (GBP)']);
            $row([$month->copy()->startOfMonth()->toDateString(), 'Opening balance', '', number_format($statement['opening'], 2, '.', '')]);
            foreach ($statement['entries'] as $entry) {
                $row([$entry->created_at->toDateString(), ucfirst($entry->type), AffiliateService::csvText($entry->description), number_format($entry->amount, 2, '.', '')]);
            }
            $row([$month->copy()->endOfMonth()->toDateString(), 'Closing balance', '', number_format($statement['closing'], 2, '.', '')]);
            fclose($out);
        }, 'nuriqa-affiliate-statement-'.$data['month'].'.csv', ['Content-Type' => 'text/csv']);
    }

    // ------------------------------------------------------------- helpers

    /** @return array<string, mixed> */
    private function profileRules(): array
    {
        return [
            'social_profiles' => 'nullable|array|max:6',
            'social_profiles.*' => 'array:platform,url',
            'social_profiles.*.platform' => ['required', Rule::in(Affiliate::PLATFORMS)],
            'social_profiles.*.url' => 'required|url:http,https|max:255',
            'promotion_plan' => 'required|string|min:10|max:2000',
        ];
    }

    private function sendCode(Affiliate $affiliate): bool
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $affiliate->update([
            'email_code_hash' => Hash::make($code),
            'email_code_expires_at' => now()->addMinutes(self::CODE_MINUTES),
            'email_code_attempts' => 0,
        ]);

        return AffiliateMail::deliver($affiliate, 'Verify your email for the Nuriqa affiliate programme', [
            'Enter this code on Nuriqa to finish your application. It works for '.self::CODE_MINUTES.' minutes.',
            'If you did not apply, you can ignore this email.',
        ], $code);
    }

    private function user(): User
    {
        return Auth::user();
    }

    private function current(): ?Affiliate
    {
        return Affiliate::query()->with('user')->where('user_id', $this->user()->id)->first();
    }

    /** Suspended affiliates can still see their record; only approved ones can withdraw. */
    private function activeOrFail(): Affiliate
    {
        $affiliate = $this->current();
        abort_unless($affiliate && in_array($affiliate->status, [Affiliate::APPROVED, Affiliate::SUSPENDED], true), 403, 'Your affiliate account is not active yet.');

        return $affiliate;
    }

    /** @return array<string, mixed> */
    private function profile(Affiliate $affiliate): array
    {
        return [
            'public_id' => $affiliate->public_id,
            'code' => $affiliate->code,
            'status' => $affiliate->status,
            'status_reason' => $affiliate->status_reason,
            'is_founding' => $affiliate->is_founding,
            'email' => $affiliate->user?->email,
            'social_profiles' => $affiliate->social_profiles ?? [],
            'promotion_plan' => $affiliate->promotion_plan,
        ];
    }

    private function ok(mixed $data, ?string $message = null, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    private function fail(string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }

    private function page($page, callable $map): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map($map)->values(),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
