@extends('backend.pages.affiliates._layout')
@section('heading', 'Affiliate reports')
@section('subtitle', $from->format('d M Y').' to '.$to->format('d M Y'))
@section('body')
<div class="surface mb-3">
    <form class="row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="{{ $from->toDateString() }}"></div>
        <div class="col-md-3"><label class="form-label" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="{{ $to->toDateString() }}"></div>
        <div class="col-md-6"><button class="btn btn-primary">Show</button> <button class="btn btn-outline-secondary" name="export" value="1">Download CSV</button></div>
    </form>
</div>
<div class="row g-3 mb-3">
    @foreach(['Clicks' => number_format($rows->sum('clicks')), 'Orders' => number_format($rows->sum('orders')), 'Sales' => '£'.number_format($rows->sum('sales'), 2), 'Commission, less reversals' => '£'.number_format($rows->sum('earned') - $rows->sum('reversed'), 2), 'Paid out' => '£'.number_format($rows->sum('paid'), 2), 'Owed today' => '£'.number_format($owed, 2), 'Pending today' => '£'.number_format($pending, 2)] as $label => $value)
        <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card__label">{{ $label }}</div><div class="stat-card__value">{{ $value }}</div></div></div>
    @endforeach
</div>
<div class="surface mb-3">
    <h5>By affiliate</h5>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Affiliate</th><th>Code</th><th>Clicks</th><th>Orders</th><th>Sales</th><th>Commission</th><th>Reversed</th><th>Paid</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr><td><a href="{{ route('admin.affiliates.show', $row['id']) }}">{{ $row['name'] }}</a></td><td>{{ $row['code'] }}</td><td>{{ $row['clicks'] }}</td><td>{{ $row['orders'] }}</td><td>£{{ number_format($row['sales'], 2) }}</td><td>£{{ number_format($row['earned'], 2) }}</td><td>£{{ number_format($row['reversed'], 2) }}</td><td>£{{ number_format($row['paid'], 2) }}</td></tr>
        @empty
            <tr><td colspan="8" class="text-muted text-center py-4">No activity in these dates.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
<div class="surface">
    <h5>Top products</h5>
    <table class="table"><thead><tr><th>Product</th><th>Order lines</th><th>Sales</th><th>Commission</th></tr></thead><tbody>
        @forelse($topProducts as $product)
            <tr><td>{{ $product->title }}</td><td>{{ $product->lines_sold }}</td><td>£{{ number_format($product->sales, 2) }}</td><td>£{{ number_format($product->commission, 2) }}</td></tr>
        @empty
            <tr><td colspan="4" class="text-muted text-center">Nothing sold through affiliates yet.</td></tr>
        @endforelse
    </tbody></table>
</div>
@endsection
