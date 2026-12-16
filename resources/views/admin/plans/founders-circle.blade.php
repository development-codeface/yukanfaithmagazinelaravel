@extends('layouts.admin')
@section('content')
<div class="card"><div class="card-header"><p>Founders Circle settings</p></div><div class="card-body">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <p>Price changes apply to new enrollments. Existing subscriptions retain their agreed price. Founders Circle includes digital access.</p>
    <form method="POST" action="{{ route('admin.founders-circle.update') }}">@csrf @method('PUT')
        <div class="form-group"><label for="monthly_price">Monthly price (USD)</label><input class="form-control" type="number" step="0.01" min="0.01" max="999999.99" id="monthly_price" name="monthly_price" required value="{{ old('monthly_price', number_format($setting->monthly_amount_minor / 100, 2, '.', '')) }}"></div>
        <div class="form-group"><label for="annual_price">Annual price (USD)</label><input class="form-control" type="number" step="0.01" min="0.01" max="999999.99" id="annual_price" name="annual_price" required value="{{ old('annual_price', number_format($setting->annual_amount_minor / 100, 2, '.', '')) }}"></div>
        <div class="form-group"><label for="is_active">Status</label><select class="form-control" id="is_active" name="is_active"><option value="1" @selected(old('is_active', $setting->is_active) == 1)>Active</option><option value="0" @selected(old('is_active', $setting->is_active) == 0)>Inactive</option></select></div>
        <button class="btn btn-primary" type="submit">Save</button> <a href="{{ route('admin.plans.index') }}" class="btn btn-secondary">Back to plans</a>
    </form>
</div></div>
@endsection
