@extends('layouts.admin')
@section('content')
    <div class="card">
        <div class="card-header">
            <p><i class="fi fi-br-edit mr_15_icc"></i>
                Edit Plan
            </p>
        </div>

        <div class="card-body">
            <form method="POST" action="{{ route('admin.plans.update', $plan->id) }}">
                @csrf
                @method('PUT')

                <div class="form-group">
                    <label class="required" for="name">Name</label>
                    <input class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
                        type="text"
                        name="name"
                        id="name"
                        value="{{ old('name', $plan->name) }}"
                        required>
                </div>


                <div class="form-group">
                    <label class="required">Duration</label>

                    <div class="d-flex gap-2">
                        <input class="form-control"
                            type="number"
                            name="duration"
                            min="1"
                            @if($plan->isTrial()) max="730" @endif
                            value="{{ old('duration', $plan->duration) }}">

                        <select class="form-control" name="duration_type">
                            <option value="days" @selected(old('duration_type', $plan->duration_type) == 'days')>Days</option>
                            @if(!$plan->isTrial())
                            <option value="months" @selected(old('duration_type', $plan->duration_type) == 'months')>Months</option>
                            <option value="years" @selected(old('duration_type', $plan->duration_type) == 'years')>Years</option>
                            @endif
                        </select>
                    </div>
                </div>

                @include('admin.plans.format-prices')
                <div class="form-group" hidden>
                    <label>Description</label>
                    <textarea class="form-control"
                        name="description"
                        rows="3">{{ old('description', $plan->description) }}</textarea>
                </div>

                <div class="form-group" hidden>
                    <label>Features</label>
                    <textarea class="form-control"
                        name="features"
                        rows="4"
                        placeholder="Enter one feature per line">{{ old('features', $plan->features) }}</textarea>
                </div>

                <div class="form-group">
                    <button class="btn btn-success min-w-200" type="submit">
                        Update
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection
@section('scripts')
    @include('admin.plans.description-editor-scripts')
@endsection
