@extends('backend.pages.affiliates._layout')
@section('heading', 'Affiliate commissions')
@section('subtitle', $flaggedCount.' waiting for a fraud check')
@section('body')
<div class="surface">
    <div class="mb-3">
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.affiliates.commissions') }}">All</a>
        <a class="btn btn-sm btn-outline-warning" href="{{ route('admin.affiliates.commissions', ['flagged' => 1]) }}">Needs a check ({{ $flaggedCount }})</a>
        @foreach(['pending', 'approved', 'reversed'] as $status)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.affiliates.commissions', ['status' => $status]) }}">{{ ucfirst($status) }}</a>@endforeach
    </div>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Order</th><th>Affiliate</th><th>Item</th><th>Sale</th><th>Commission</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            @forelse($commissions as $commission)
                <tr>
                    <td>{{ $commission->invoice_no }}<div class="small text-muted">{{ $commission->created_at->format('d M Y') }}, by {{ $commission->source }}</div></td>
                    <td><a href="{{ route('admin.affiliates.show', $commission->affiliate_id) }}">{{ $commission->affiliate->user?->name ?? 'Deleted account' }}</a></td>
                    <td>{{ $commission->product_title }}</td>
                    <td>£{{ number_format($commission->base_amount, 2) }}</td>
                    <td>£{{ number_format($commission->netAmount(), 2) }} <span class="small text-muted">({{ $commission->rate }}%)</span></td>
                    <td>
                        {{ ucfirst($commission->status) }}
                        @if($commission->status === 'pending')<div class="small text-muted">{{ ($clears = $service->clearsAt($commission)) ? 'Clears '.$clears->format('d M Y') : 'Waiting for delivery' }}</div>@endif
                        @if($commission->reversal_reason)<div class="small text-muted">{{ $commission->reversal_reason }}</div>@endif
                        @foreach($commission->flags ?? [] as $flag)<div class="small {{ $commission->is_flagged ? 'text-danger' : 'text-muted' }}">{{ \App\Models\AffiliateCommission::FLAG_LABELS[$flag] ?? $flag }}</div>@endforeach
                    </td>
                    <td>
                        @if($commission->status !== 'reversed')
                        <form method="POST" action="{{ route('admin.affiliates.commissions.update', $commission->id) }}">
                            @csrf
                            @if($commission->status === 'pending')
                                @if($commission->is_flagged)<button class="btn btn-sm btn-success mb-1" name="action" value="clear">Genuine</button>@endif
                                <button class="btn btn-sm btn-outline-success mb-1" name="action" value="approve" onclick="return confirm('Approve now, before the returns period ends?')">Approve now</button>
                            @endif
                            <div class="input-group input-group-sm"><input class="form-control" name="reason" maxlength="200" placeholder="Reason" aria-label="Reason for reversing"><button class="btn btn-outline-danger" name="action" value="reverse">Reverse</button></div>
                        </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-muted text-center py-4">No commissions here.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $commissions->links('pagination::bootstrap-5') }}
</div>
@endsection
