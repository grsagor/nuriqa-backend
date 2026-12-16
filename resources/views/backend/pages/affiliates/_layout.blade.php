@extends('backend.layout.app')

@section('content')
<div class="page-shell">
    <div class="page-top">
        <div>
            <h1 class="page-heading">@yield('heading')</h1>
            <p class="page-subtitle">@yield('subtitle')</p>
        </div>
    </div>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @yield('body')
</div>
@endsection
