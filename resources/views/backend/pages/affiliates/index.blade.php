@extends('backend.pages.affiliates._layout')
@section('heading', 'Affiliates')
@section('subtitle', 'Founding places: '.($foundingLimit - $foundingLeft).' of '.$foundingLimit.' taken')
@section('body')
@php($badges = ['pending' => 'warning text-dark', 'approved' => 'success', 'rejected' => 'danger', 'suspended' => 'secondary', 'unverified' => 'light text-dark'])
<div class="surface">
    <form class="row g-2 mb-3">
        <div class="col-md-5"><input class="form-control" name="search" value="{{ request('search') }}" placeholder="Name, email, code or affiliate ID" aria-label="Search affiliates"></div>
        <div class="col-md-4">
            <select class="form-select" name="status" aria-label="Status">
                <option value="">All statuses</option>
                @foreach($badges as $status => $badge)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status === 'unverified' ? 'Email not verified' : ucfirst($status) }} ({{ $counts[$status] ?? 0 }})</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3"><button class="btn btn-primary">Filter</button></div>
    </form>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Affiliate</th><th>ID</th><th>Code</th><th>Status</th><th>Clicks</th><th>Applied</th><th></th></tr></thead>
            <tbody>
            @forelse($affiliates as $affiliate)
                <tr>
                    <td>{{ $affiliate->user?->name ?? 'Deleted account' }}<div class="small text-muted">{{ $affiliate->user?->email }}</div></td>
                    <td>{{ $affiliate->public_id }}</td>
                    <td>{{ $affiliate->code }}</td>
                    <td><span class="badge bg-{{ $badges[$affiliate->status] }}">{{ ucfirst($affiliate->status) }}</span> @if($affiliate->is_founding)<span class="badge bg-info text-dark">Founding</span>@endif</td>
                    <td>{{ number_format($affiliate->clicks_count) }}</td>
                    <td>{{ $affiliate->created_at->format('d M Y') }}</td>
                    <td><a class="btn btn-sm btn-info" href="{{ route('admin.affiliates.show', $affiliate->id) }}">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-muted text-center py-4">No affiliates match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $affiliates->links('pagination::bootstrap-5') }}
</div>
@endsection
