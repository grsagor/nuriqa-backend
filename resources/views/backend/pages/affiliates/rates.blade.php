@extends('backend.pages.affiliates._layout')
@section('heading', 'Commission rates')
@section('subtitle', 'Changes apply to new sales. Existing commission keeps the rate it was sold at.')
@section('body')
<div class="surface mb-3">
    <h5>Programme settings</h5>
    <form method="POST" action="{{ route('admin.affiliates.settings') }}">
        @csrf
        <div class="row g-3">
            @foreach([
                'standard_rate' => ['Standard commission (%)', '0.01'], 'max_rate' => ['Highest rate allowed (%)', '0.01'],
                'attribution_days' => ['Days a link click counts', '1'], 'holding_days' => ['Returns period (days after delivery)', '1'],
                'founding_limit' => ['Founding places', '1'], 'minimum_payout' => ['Minimum withdrawal (£)', '0.01'], 'payout_day' => ['Payment day of the month', '1'],
            ] as $field => [$label, $step])
                <div class="col-md-3"><label class="form-label" for="{{ $field }}">{{ $label }}</label><input class="form-control" id="{{ $field }}" type="number" step="{{ $step }}" name="{{ $field }}" value="{{ old($field, $settings->$field) }}" required></div>
            @endforeach
        </div>
        <div class="mt-3">
            @foreach(['programme_enabled' => 'Programme is open', 'merchandise_eligible' => 'Origin products earn commission', 'hajra_eligible' => 'Hajra products earn commission', 'seller_eligible' => 'Member items earn commission'] as $field => $label)
                <div class="form-check"><input class="form-check-input" type="checkbox" id="{{ $field }}" name="{{ $field }}" value="1" @checked($settings->$field)><label class="form-check-label" for="{{ $field }}">{{ $label }}</label></div>
            @endforeach
            <div class="alert alert-warning mt-2 mb-2">
                Nuriqa keeps only £{{ number_format(\App\Services\PlatformFeeService::adminFeeAmount(), 2) }} on a member item, and pays the commission itself. At {{ $settings->standard_rate }}%, a £50 sale would lose £{{ number_format($service->lossPerSale('seller', 50, $settings->standard_rate), 2) }}.
                <div class="form-check"><input class="form-check-input" type="checkbox" id="confirm_loss" name="confirm_loss" value="1"><label class="form-check-label" for="confirm_loss">I understand, switch member items on anyway</label></div>
            </div>
        </div>
        <button class="btn btn-primary">Save settings</button>
    </form>
</div>
<div class="surface">
    <h5>Product rates</h5>
    <form class="row g-2 mb-3">
        <div class="col-md-4"><select class="form-select" name="type" aria-label="Product group">@foreach(['merchandise' => 'Origin', 'hajra' => 'Hajra', 'seller' => 'Member items'] as $value => $label)<option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-5"><input class="form-control" name="search" value="{{ request('search') }}" placeholder="Product name" aria-label="Product name"></div>
        <div class="col-md-3"><button class="btn btn-primary">Show</button></div>
    </form>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Product</th><th>Earns commission</th><th>Rate %</th><th>Founding rate %</th><th>Now pays</th><th></th></tr></thead>
            <tbody>
            @forelse($products as $product)
                @php($standard = $service->rateFor($product, false, $settings))
                @php($founding = $service->rateFor($product, true, $settings))
                @php($loss = $founding === null ? 0 : $service->lossPerSale($product->type, (float) $product->price, $founding))
                <tr>
                    <td>{{ $product->title }}<div class="small text-muted">£{{ number_format((float) $product->price, 2) }}</div></td>
                    <td><select form="rate-{{ $product->id }}" class="form-select form-select-sm" name="affiliate_eligible" aria-label="Earns commission"><option value="">Follow group</option><option value="1" @selected($product->affiliate_eligible === true)>Yes</option><option value="0" @selected($product->affiliate_eligible === false)>No</option></select></td>
                    <td><input form="rate-{{ $product->id }}" class="form-control form-control-sm" type="number" step="0.01" min="0" max="{{ $settings->max_rate }}" name="affiliate_rate" value="{{ $product->affiliate_rate }}" placeholder="{{ $settings->standard_rate }}" aria-label="Rate"></td>
                    <td><input form="rate-{{ $product->id }}" class="form-control form-control-sm" type="number" step="0.01" min="0" max="{{ $settings->max_rate }}" name="affiliate_founding_rate" value="{{ $product->affiliate_founding_rate }}" placeholder="Same" aria-label="Founding rate"></td>
                    <td>{{ $standard === null ? 'Nothing' : $standard.'%'.($founding !== $standard ? ' / '.$founding.'% founding' : '') }}@if($loss > 0)<div class="small text-danger">Loses up to £{{ number_format($loss, 2) }} a sale</div>@endif</td>
                    <td>
                        <form id="rate-{{ $product->id }}" method="POST" action="{{ route('admin.affiliates.rates.update', $product->id) }}">@csrf
                            @if(! in_array($product->type, ['merchandise', 'hajra'], true))<div class="form-check small"><input class="form-check-input" type="checkbox" id="loss-{{ $product->id }}" name="confirm_loss" value="1"><label class="form-check-label" for="loss-{{ $product->id }}">Accept loss</label></div>@endif
                            <button class="btn btn-sm btn-primary">Save</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-muted text-center py-4">No products match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $products->links('pagination::bootstrap-5') }}
</div>
@endsection
