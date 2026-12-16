@extends('layouts.admin')
@section('content')
<div class="card">
    <div class="card-header"><p>{{ isset($plan) ? 'Edit' : 'Create' }} subscription plan</p></div>
    <div class="card-body">
        @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ isset($plan) ? route('admin.plans.update', $plan) : route('admin.plans.store') }}">
            @csrf
            @isset($plan) @method('PUT') @endisset
            <input type="hidden" name="management_mode" value="offering">
            @php
                $format = old('format', isset($plan) && $plan->both_price !== null ? 'both' : 'digital');
                $monthly = $periods['months'] ?? null;
                $annual = $periods['years'] ?? null;
                $description = isset($plan) ? $plan->formatContent($plan->both_price !== null ? 'both' : 'digital')['description'] : '';
            @endphp
            <div class="form-group"><label for="name">Plan name</label><input required class="form-control" id="name" name="name" maxlength="255" value="{{ old('name', $plan->name ?? '') }}"></div>
            <div class="form-group"><label for="format">Format</label><select required class="form-control" id="format" name="format"><option value="digital" @selected($format === 'digital')>Digital</option><option value="both" @selected($format === 'both')>Print + Digital</option></select><small>Determines digital access and whether a delivery address is required.</small></div>
            <div class="form-group"><label for="monthly_price">Monthly price (USD)</label><input required class="form-control" type="number" min="0.01" step="0.01" id="monthly_price" name="monthly_price" value="{{ old('monthly_price', $monthly?->price) }}"></div>
            <div class="form-group"><label for="annual_price">Annual price (USD)</label><input required class="form-control" type="number" min="0.01" step="0.01" id="annual_price" name="annual_price" value="{{ old('annual_price', $annual?->price) }}"></div>
            <div class="form-group"><label for="description">Description</label><textarea class="form-control plan-description-editor" id="description" name="description">{{ old('description', $description) }}</textarea></div>
            <div class="form-group"><label for="status">Status</label><select class="form-control" id="status" name="status"><option value="1" @selected((string) old('status', $plan->status ?? 1) === '1')>Active</option><option value="0" @selected((string) old('status', $plan->status ?? 1) === '0')>Inactive</option></select></div>
            <button class="btn btn-success" type="submit">Save plan</button>
        </form>
    </div>
</div>
@endsection
@section('scripts') @include('admin.plans.description-editor-scripts') @endsection
