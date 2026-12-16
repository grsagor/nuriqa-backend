@extends('backend.pages.affiliates._layout')
@section('heading', $affiliate->user?->name ?? 'Deleted account')
@section('subtitle', $affiliate->public_id.' · code '.$affiliate->code.' · '.$affiliate->status.($affiliate->is_founding ? ' · founding' : ''))
@section('body')
<div class="row g-3 mb-3">
    @foreach(['Clicks' => number_format($clicks), 'Pending' => '£'.number_format($balances['pending'], 2), 'Approved' => '£'.number_format($balances['approved'], 2), 'Paid' => '£'.number_format($balances['paid'], 2), 'Available' => '£'.number_format($balances['available'], 2)] as $label => $value)
        <div class="col-6 col-lg"><div class="stat-card"><div class="stat-card__label">{{ $label }}</div><div class="stat-card__value">{{ $value }}</div></div></div>
    @endforeach
</div>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="surface h-100">
            <h5>Application</h5>
            <p><strong>Email:</strong> {{ $affiliate->user?->email }} {{ $affiliate->verified_email ? '(verified)' : '(not verified)' }}</p>
            <p><strong>Plan:</strong> {{ $affiliate->promotion_plan }}</p>
            <ul>
                @forelse($affiliate->social_profiles ?? [] as $profile)
                    <li>{{ ucfirst($profile['platform']) }}: <a href="{{ $profile['url'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ $profile['url'] }}</a></li>
                @empty
                    <li class="text-muted">No social profiles given</li>
                @endforelse
            </ul>
            @if($affiliate->status_reason)<p><strong>Reason given:</strong> {{ $affiliate->status_reason }}</p>@endif
            <a href="{{ route('admin.affiliates.commissions', ['affiliate' => $affiliate->id]) }}">See commissions</a>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="surface h-100">
            <h5>Manage</h5>
            <form method="POST" action="{{ route('admin.affiliates.status', $affiliate->id) }}">
                @csrf
                @if(in_array($affiliate->status, ['pending', 'approved']))
                    <label class="form-label" for="reason">Reason (needed to {{ $affiliate->status === 'pending' ? 'reject' : 'suspend' }}; the affiliate sees it)</label>
                    <textarea class="form-control mb-2" id="reason" name="reason" maxlength="1000" rows="2">{{ old('reason') }}</textarea>
                @endif
                @if($affiliate->status === 'pending')
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="is_founding" name="is_founding" value="1" @checked($foundingLeft > 0) @disabled($foundingLeft < 1)>
                        <label class="form-check-label" for="is_founding">Founding affiliate ({{ $foundingLeft }} places left)</label>
                    </div>
                @endif
                @if(in_array($affiliate->status, ['pending', 'suspended']))<button class="btn btn-success" name="status" value="approved">{{ $affiliate->status === 'pending' ? 'Approve' : 'Reactivate' }}</button>@endif
                @if($affiliate->status === 'pending')<button class="btn btn-danger" name="status" value="rejected">Reject</button>@endif
                @if($affiliate->status === 'approved')<button class="btn btn-danger" name="status" value="suspended">Suspend</button>@endif
            </form>
            @if($affiliate->status === 'approved')
                <form class="mt-2" method="POST" action="{{ route('admin.affiliates.founding', $affiliate->id) }}">@csrf<button class="btn btn-outline-secondary btn-sm">{{ $affiliate->is_founding ? 'Remove founding status' : 'Make founding affiliate' }}</button></form>
            @endif
            <hr>
            <h6>Adjust balance</h6>
            <form class="row g-2" method="POST" action="{{ route('admin.affiliates.adjust', $affiliate->id) }}">
                @csrf
                <div class="col-4"><input class="form-control" type="number" step="0.01" name="amount" placeholder="-5.00" aria-label="Amount, negative to deduct" required></div>
                <div class="col-8"><input class="form-control" name="reason" maxlength="200" placeholder="Reason (shown on the statement)" aria-label="Reason" required></div>
                <div class="col-12"><button class="btn btn-primary btn-sm">Save adjustment</button></div>
            </form>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="surface">
            <h5>Money record</h5>
            <table class="table"><thead><tr><th>Date</th><th>What</th><th class="text-end">Amount</th></tr></thead><tbody>
                @forelse($entries as $entry)
                    <tr><td>{{ $entry->created_at->format('d M Y') }}</td><td>{{ $entry->description }}<div class="small text-muted">{{ ucfirst($entry->type) }}</div></td><td class="text-end">{{ $entry->amount < 0 ? '-' : '' }}£{{ number_format(abs($entry->amount), 2) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-muted text-center">Nothing yet.</td></tr>
                @endforelse
            </tbody></table>
            {{ $entries->links('pagination::bootstrap-5') }}
        </div>
    </div>
    <div class="col-lg-5">
        <div class="surface">
            <h5>Latest clicks</h5>
            <table class="table"><tbody>
                @forelse($recentClicks as $click)
                    <tr><td>{{ $click->created_at->format('d M Y H:i') }}</td><td class="text-break">{{ $click->landing_path ?? '/' }}</td></tr>
                @empty
                    <tr><td class="text-muted text-center">No clicks yet.</td></tr>
                @endforelse
            </tbody></table>
        </div>
    </div>
</div>
@endsection
