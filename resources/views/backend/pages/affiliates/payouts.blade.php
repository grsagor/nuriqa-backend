@extends('backend.pages.affiliates._layout')
@section('heading', 'Affiliate payments')
@section('subtitle', '£'.number_format($requestedTotal, 2).' requested · next payment date '.$nextDate->format('d M Y'))
@section('body')
<div class="surface">
    <div class="mb-3">@foreach(['requested', 'paid', 'rejected', 'cancelled', 'all'] as $option)<a class="btn btn-sm {{ $status === $option ? 'btn-secondary' : 'btn-outline-secondary' }}" href="{{ route('admin.affiliates.payouts', ['status' => $option]) }}">{{ ucfirst($option) }}</a> @endforeach</div>
    <p class="text-muted">Send the money yourself first, then record it here. Nothing is transferred automatically.</p>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Affiliate</th><th>Amount</th><th>Pay to</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            @forelse($payouts as $payout)
                <tr>
                    <td><a href="{{ route('admin.affiliates.show', $payout->affiliate_id) }}">{{ $payout->affiliate->user?->name ?? 'Deleted account' }}</a><div class="small text-muted">{{ $payout->created_at->format('d M Y') }}</div></td>
                    <td>£{{ number_format($payout->amount, 2) }}</td>
                    <td>
                        {{ $payout->payment_details['account_name'] ?? '' }} ({{ str_replace('_', ' ', $payout->payment_details['type'] ?? '') }})
                        @if($payout->status === 'requested')@foreach($payout->payment_details['account_details'] ?? [] as $key => $value)@if(is_scalar($value))<div class="small">{{ ucfirst(str_replace('_', ' ', $key)) }}: {{ $value }}</div>@endif @endforeach @endif
                    </td>
                    <td>{{ ucfirst($payout->status) }}<div class="small text-muted">{{ $payout->reference ?? $payout->rejection_reason }}</div></td>
                    <td>
                        @if($payout->status === 'requested')
                            <form class="mb-1" method="POST" action="{{ route('admin.affiliates.payouts.update', $payout->id) }}">@csrf<input type="hidden" name="action" value="paid"><div class="input-group input-group-sm"><input class="form-control" name="reference" maxlength="100" placeholder="Payment reference" aria-label="Payment reference"><button class="btn btn-success" onclick="return confirm('Have you already sent this payment?')">Mark paid</button></div></form>
                            <form method="POST" action="{{ route('admin.affiliates.payouts.update', $payout->id) }}">@csrf<input type="hidden" name="action" value="reject"><div class="input-group input-group-sm"><input class="form-control" name="reason" placeholder="Reason" aria-label="Reason for rejecting" required><button class="btn btn-outline-danger">Reject</button></div></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted text-center py-4">No payments here.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $payouts->links('pagination::bootstrap-5') }}
</div>
@endsection
