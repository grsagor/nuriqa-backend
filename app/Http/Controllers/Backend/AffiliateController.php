<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Mail\AffiliateMail;
use App\Models\Affiliate;
use App\Models\AffiliateClick;
use App\Models\AffiliateCommission;
use App\Models\AffiliateEntry;
use App\Models\AffiliatePayout;
use App\Models\Product;
use App\Services\AffiliateService;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AffiliateController extends Controller
{
    public function __construct(private AffiliateService $affiliates, private AuditLogService $audit) {}

    // ---------------------------------------------------------- affiliates

    public function index(Request $request): View
    {
        $affiliates = Affiliate::query()->with('user')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('search'), function ($q, $search) {
                $like = '%'.addcslashes((string) $search, '%_\\').'%';
                $q->where(fn ($q) => $q->where('code', 'like', $like)->orWhere('public_id', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            ->withCount('clicks')
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
            ->latest('id')->paginate(25)->withQueryString();

        return view('backend.pages.affiliates.index', [
            'affiliates' => $affiliates,
            'counts' => Affiliate::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'foundingLeft' => $this->affiliates->foundingPlacesLeft(),
            'foundingLimit' => $this->affiliates->settings()->founding_limit,
        ]);
    }

    public function show(int $id): View
    {
        $affiliate = Affiliate::query()->with('user')->findOrFail($id);

        return view('backend.pages.affiliates.show', [
            'affiliate' => $affiliate,
            'balances' => $this->affiliates->balances($affiliate),
            'clicks' => $affiliate->clicks()->count(),
            'recentClicks' => $affiliate->clicks()->latest('id')->limit(10)->get(),
            'entries' => $affiliate->entries()->latest('id')->paginate(20),
            'foundingLeft' => $this->affiliates->foundingPlacesLeft(),
        ]);
    }

    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([Affiliate::APPROVED, Affiliate::REJECTED, Affiliate::SUSPENDED])],
            'reason' => ['nullable', 'required_unless:status,'.Affiliate::APPROVED, 'string', 'max:1000'],
            'is_founding' => 'nullable|boolean',
        ], ['reason.required_unless' => 'Please give a reason. The affiliate will see it.']);

        $allowedFrom = [
            Affiliate::APPROVED => [Affiliate::PENDING, Affiliate::SUSPENDED],
            Affiliate::REJECTED => [Affiliate::PENDING],
            Affiliate::SUSPENDED => [Affiliate::APPROVED],
        ][$data['status']];

        $affiliate = DB::transaction(function () use ($id, $data, $allowedFrom, $request) {
            $affiliate = Affiliate::query()->with('user')->lockForUpdate()->findOrFail($id);
            if (! in_array($affiliate->status, $allowedFrom, true) || ! $affiliate->user) {
                return null;
            }

            $from = $affiliate->status;
            $affiliate->update([
                'status' => $data['status'],
                'status_reason' => $data['status'] === Affiliate::APPROVED ? null : $data['reason'],
                'approved_at' => $data['status'] === Affiliate::APPROVED ? ($affiliate->approved_at ?? now()) : $affiliate->approved_at,
                'is_founding' => $affiliate->is_founding || ($from === Affiliate::PENDING && $data['status'] === Affiliate::APPROVED && $request->boolean('is_founding') && $this->affiliates->foundingPlacesLeft() > 0),
                'reviewed_by' => $request->user()->id,
            ]);
            $this->audit->record('affiliate.'.$data['status'], $affiliate, $request->user(), $from, $data['status'], $data['reason'] ?? null);

            return $affiliate;
        });

        if (! $affiliate) {
            return back()->with('error', 'That change is not possible from the current status.');
        }

        [$subject, $lines] = match ($data['status']) {
            Affiliate::APPROVED => ['Your Nuriqa affiliate account is active', ['You can now share your links and promo code '.$affiliate->code.'.', 'Open the affiliate section of your Nuriqa account to get started.']],
            Affiliate::REJECTED => ['About your Nuriqa affiliate application', ['We could not approve your application this time.', 'Reason: '.$data['reason'], 'You can update your details and apply again.']],
            default => ['Your Nuriqa affiliate account is paused', ['Your links and code have stopped earning commission for now.', 'Reason: '.$data['reason']]],
        };
        $sent = AffiliateMail::deliver($affiliate, $subject, $lines);

        return back()->with('success', 'Affiliate updated.'.($sent ? '' : ' The notification email could not be sent.'));
    }

    public function toggleFounding(Request $request, int $id): RedirectResponse
    {
        $affiliate = Affiliate::query()->findOrFail($id);
        if (! $affiliate->is_founding && $this->affiliates->foundingPlacesLeft() < 1) {
            return back()->with('error', 'All founding places are taken.');
        }

        $affiliate->update(['is_founding' => ! $affiliate->is_founding]);
        $this->audit->record('affiliate.founding', $affiliate, $request->user(), null, $affiliate->is_founding ? 'founding' : 'standard');

        return back()->with('success', 'Founding status updated. It applies to new sales only.');
    }

    public function adjust(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'amount' => 'required|numeric|decimal:0,2|between:-100000,100000|not_in:0',
            'reason' => 'required|string|max:200',
        ]);
        $affiliate = Affiliate::query()->findOrFail($id);

        DB::transaction(function () use ($affiliate, $data, $request) {
            $entry = $this->affiliates->entry($affiliate->id, AffiliateEntry::ADJUSTMENT, (float) $data['amount'], $data['reason'], $request->user());
            $this->audit->record('affiliate.adjustment', $affiliate, $request->user(), null, null, $data['reason'], ['amount' => $entry->amount, 'entry_id' => $entry->id]);
        });

        return back()->with('success', 'Balance adjusted.');
    }

    // --------------------------------------------------------- commissions

    public function commissions(Request $request): View
    {
        $commissions = AffiliateCommission::query()
            ->with(['affiliate.user', 'transaction.shipments', 'transaction.latestPayment'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->boolean('flagged'), fn ($q) => $q->where('is_flagged', true)->where('status', AffiliateCommission::PENDING))
            ->when($request->query('affiliate'), fn ($q, $affiliate) => $q->where('affiliate_id', (int) $affiliate))
            ->confirmed()->latest('id')->paginate(25)->withQueryString();

        return view('backend.pages.affiliates.commissions', [
            'commissions' => $commissions,
            'service' => $this->affiliates,
            'flaggedCount' => AffiliateCommission::query()->where('is_flagged', true)->where('status', AffiliateCommission::PENDING)->confirmed()->count(),
        ]);
    }

    public function updateCommission(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:clear,approve,reverse',
            'reason' => 'nullable|required_if:action,reverse|string|max:200',
        ], ['reason.required_if' => 'Please give a reason for reversing this commission.']);
        $commission = AffiliateCommission::query()->with(['transaction.latestPayment'])->findOrFail($id);
        $from = $commission->status;

        if ($data['action'] === 'reverse') {
            $this->affiliates->reverseTo($commission, $commission->amount, $data['reason'], $request->user());
            $message = 'Commission reversed.';
        } elseif ($commission->status !== AffiliateCommission::PENDING) {
            return back()->with('error', 'This commission has already been decided.');
        } elseif ($data['action'] === 'clear') {
            $commission->update(['is_flagged' => false]);
            $message = 'Marked as genuine. It will be approved when the returns period ends.';
        } else {
            if ($commission->transaction?->status !== 'completed') {
                return back()->with('error', 'The order must be completed before its commission can be approved.');
            }
            $this->affiliates->approve($commission, $request->user());
            $message = 'Commission approved early.';
        }

        $this->audit->record('affiliate.commission.'.$data['action'], $commission, $request->user(), $from, $commission->fresh()->status, $data['reason'] ?? null);

        return back()->with('success', $message);
    }

    // ------------------------------------------------------------- payouts

    public function payouts(Request $request): View
    {
        $status = $request->query('status', AffiliatePayout::REQUESTED);

        return view('backend.pages.affiliates.payouts', [
            'payouts' => AffiliatePayout::query()->with('affiliate.user')
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(25)->withQueryString(),
            'status' => $status,
            'requestedTotal' => (float) AffiliatePayout::query()->where('status', AffiliatePayout::REQUESTED)->sum('amount'),
            'nextDate' => $this->affiliates->nextPayoutDate(),
        ]);
    }

    public function updatePayout(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:paid,reject',
            'reference' => 'nullable|string|max:100',
            'reason' => 'nullable|required_if:action,reject|string|max:1000',
        ], ['reason.required_if' => 'Please give a reason. The affiliate will see it.']);
        $payout = AffiliatePayout::query()->with('affiliate.user')->findOrFail($id);
        $amount = '£'.number_format($payout->amount, 2);

        if ($data['action'] === 'paid') {
            if (! $this->affiliates->markPaid($payout, $request->user(), $data['reference'] ?? null)) {
                return back()->with('error', 'This cannot be marked as paid: it was already handled, or a refund has reduced the balance below the amount requested.');
            }
            $mail = ['Your Nuriqa affiliate payment is on its way', ['We have sent '.$amount.' to your chosen payment method.']];
        } else {
            $rejected = AffiliatePayout::query()->whereKey($id)->where('status', AffiliatePayout::REQUESTED)->update([
                'status' => AffiliatePayout::REJECTED,
                'rejection_reason' => $data['reason'],
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);
            if (! $rejected) {
                return back()->with('error', 'This withdrawal was already handled.');
            }
            $mail = ['About your Nuriqa affiliate withdrawal', ['We could not pay your '.$amount.' withdrawal. The money is back in your affiliate balance.', 'Reason: '.$data['reason']]];
        }

        $this->audit->record('affiliate.payout.'.$data['action'], $payout, $request->user(), AffiliatePayout::REQUESTED, $payout->fresh()->status, $data['reason'] ?? null, ['amount' => $payout->amount]);
        AffiliateMail::deliver($payout->affiliate, ...$mail);

        return back()->with('success', $data['action'] === 'paid' ? 'Recorded as paid.' : 'Withdrawal rejected.');
    }

    // --------------------------------------------------------------- rates

    public function rates(Request $request): View
    {
        $type = $request->query('type', 'merchandise');
        $products = Product::query()
            ->when(in_array($type, ['merchandise', 'hajra'], true), fn ($q) => $q->where('type', $type))
            ->when($type === 'seller', fn ($q) => $q->where(fn ($q) => $q->whereNull('type')->orWhereNotIn('type', ['merchandise', 'hajra'])))
            ->when($request->query('search'), fn ($q, $search) => $q->where('title', 'like', '%'.addcslashes((string) $search, '%_\\').'%'))
            ->latest('id')->paginate(25)->withQueryString();

        return view('backend.pages.affiliates.rates', [
            'settings' => $this->affiliates->settings(),
            'products' => $products,
            'type' => $type,
            'service' => $this->affiliates,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'standard_rate' => 'required|numeric|min:0|lte:max_rate',
            'max_rate' => 'required|numeric|min:0|max:100',
            'attribution_days' => 'required|integer|between:1,365',
            'holding_days' => 'required|integer|between:14,365',
            'founding_limit' => 'required|integer|between:0,60000',
            'minimum_payout' => 'required|numeric|min:1|max:10000',
            'payout_day' => 'required|integer|between:1,28',
        ], ['holding_days.between' => 'The returns period must be at least 14 days.']);
        $settings = $this->affiliates->settings();
        foreach (['programme_enabled', 'merchandise_eligible', 'hajra_eligible', 'seller_eligible'] as $switch) {
            $data[$switch] = $request->boolean($switch);
        }

        if ($data['seller_eligible'] && ! $request->boolean('confirm_loss')
            && (! $settings->seller_eligible || (float) $data['standard_rate'] > $settings->standard_rate)) {
            return back()->withInput()->with('error', 'Not saved. Member items earn Nuriqa only the administration fee, so most sales would lose money. Tick the confirmation box to go ahead.');
        }

        $before = $settings->only(array_keys($data));
        $settings->update($data);
        $this->audit->record('affiliate.settings', $settings, $request->user(), null, null, null, ['before' => $before, 'after' => $data]);

        return back()->with('success', 'Settings saved. New rates apply to new sales only.');
    }

    public function updateProductRate(Request $request, int $id): RedirectResponse
    {
        $settings = $this->affiliates->settings();
        $data = $request->validate([
            'affiliate_eligible' => 'nullable|in:0,1',
            'affiliate_rate' => 'nullable|numeric|min:0|max:'.$settings->max_rate,
            'affiliate_founding_rate' => 'nullable|numeric|min:0|max:'.$settings->max_rate,
        ], ['max' => 'Rates cannot be above the '.$settings->max_rate.'% maximum.']);
        $product = Product::query()->findOrFail($id);
        $before = $product->only(array_keys($data));

        $product->affiliate_eligible = isset($data['affiliate_eligible']) ? (bool) $data['affiliate_eligible'] : null;
        $product->affiliate_rate = $data['affiliate_rate'] ?? null;
        $product->affiliate_founding_rate = $data['affiliate_founding_rate'] ?? null;

        $rate = $this->affiliates->rateFor($product, true, $settings);
        $loss = $rate === null ? 0.0 : $this->affiliates->lossPerSale($product->type, (float) $product->price, $rate);
        if ($loss > 0 && ! $request->boolean('confirm_loss')) {
            return back()->with('error', 'Not saved. At '.$rate.'%, Nuriqa would lose £'.number_format($loss, 2).' each time "'.$product->title.'" sells through an affiliate. Tick "Accept loss" on that row to go ahead.');
        }

        $product->save();
        $this->audit->record('affiliate.product_rate', $product, $request->user(), null, null, null, ['before' => $before, 'after' => $data]);

        return back()->with('success', 'Commission updated for "'.$product->title.'".');
    }

    // ------------------------------------------------------------- reports

    public function reports(Request $request): View|StreamedResponse
    {
        $data = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'export' => 'nullable|boolean']);
        $from = Carbon::parse($data['from'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($data['to'] ?? now())->endOfDay();

        $sales = AffiliateCommission::query()->confirmed()->whereBetween('created_at', [$from, $to])
            ->selectRaw('affiliate_id, COUNT(DISTINCT transaction_id) as orders, SUM(base_amount) as sales, SUM(amount) as earned, SUM(reversed_amount) as reversed')
            ->groupBy('affiliate_id')->get()->keyBy('affiliate_id');
        $clicks = AffiliateClick::query()->whereBetween('created_at', [$from, $to])
            ->selectRaw('affiliate_id, COUNT(*) as total')->groupBy('affiliate_id')->pluck('total', 'affiliate_id');
        $paid = AffiliatePayout::query()->where('status', AffiliatePayout::PAID)->whereBetween('processed_at', [$from, $to])
            ->selectRaw('affiliate_id, SUM(amount) as total')->groupBy('affiliate_id')->pluck('total', 'affiliate_id');

        $ids = $sales->keys()->merge($clicks->keys())->merge($paid->keys())->unique();
        $rows = Affiliate::query()->with('user')->whereIn('id', $ids)->get()->map(fn (Affiliate $a) => [
            'id' => $a->id,
            'name' => $a->user?->name ?? 'Deleted account',
            'public_id' => $a->public_id,
            'code' => $a->code,
            'clicks' => (int) ($clicks[$a->id] ?? 0),
            'orders' => (int) ($sales[$a->id]->orders ?? 0),
            'sales' => round((float) ($sales[$a->id]->sales ?? 0), 2),
            'earned' => round((float) ($sales[$a->id]->earned ?? 0), 2),
            'reversed' => round((float) ($sales[$a->id]->reversed ?? 0), 2),
            'paid' => round((float) ($paid[$a->id] ?? 0), 2),
        ])->sortByDesc('sales')->values();

        if ($request->boolean('export')) {
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Affiliate', 'ID', 'Code', 'Clicks', 'Orders', 'Sales (GBP)', 'Commission (GBP)', 'Reversed (GBP)', 'Paid (GBP)'], ',', '"', '');
                foreach ($rows as $row) {
                    fputcsv($out, [AffiliateService::csvText($row['name']), ...array_values(array_slice($row, 2))], ',', '"', '');
                }
                fclose($out);
            }, 'affiliate-report-'.$from->toDateString().'-to-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv']);
        }

        return view('backend.pages.affiliates.reports', [
            'rows' => $rows,
            'from' => $from,
            'to' => $to,
            'topProducts' => AffiliateCommission::query()->confirmed()->whereBetween('created_at', [$from, $to])
                ->selectRaw('product_id, MAX(product_title) as title, COUNT(*) as lines_sold, SUM(base_amount) as sales, SUM(amount - reversed_amount) as commission')
                ->groupBy('product_id')->orderByDesc('sales')->limit(10)->get(),
            // What Nuriqa owes today, whatever dates are chosen.
            'owed' => round((float) AffiliateEntry::query()->sum('amount'), 2),
            'pending' => round((float) AffiliateCommission::query()->where('status', AffiliateCommission::PENDING)->confirmed()->sum(DB::raw('amount - reversed_amount')), 2),
        ]);
    }
}
