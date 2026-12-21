@extends('layouts.admin')
@section('content')

<style>
    td .action-buttons {
        display: flex;
        gap: 5px;
    }
    .plans-header-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 10px;
    }
    .card-header .plans-header-actions .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: auto;
        float: none;
        margin: 0;
    }
</style>

<div class="card">
    <div class="card-header">
        <p>
            <i class="fi fi-br-list mr_15_icc"></i>
           Subscription Plans
        </p>

        <div class="plans-header-actions">
                <a class="btn btn-success" href="{{ route('admin.plans.create') }}">
                    {{-- <i class="fi fi-br-plus-small mr_5"></i> --}}
                    Add Plan
                </a>
                @unless($foundersSetting?->is_active)
                    <a class="btn btn-primary" href="{{ route('admin.founders-circle.edit') }}">Founders Circle settings</a>
                @endunless
        </div>
    </div>

    {{-- Success Message --}}
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show m-3" role="alert">
            <i class="fi fi-br-check mr-1"></i>
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Format</th>
                        <th>Monthly price</th>
                        <th>Annual price</th>
                        <th>Status</th>
                        <th width="150">Actions</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($plans as $plan)
                        <tr>
                            <td>{{ $plan->id }}</td>
                            <td>{{ $plan->name }}</td>
                            @if($plan->offering_key)
                                @php $periods = \App\Models\Plan::where('offering_key', $plan->offering_key)->get()->keyBy('duration_type'); @endphp
                                <td>{{ $plan->both_price !== null ? 'Print + Digital' : 'Digital' }}</td>
                                <td>{{ isset($periods['months']) ? 'USD '.number_format((float) $periods['months']->price, 2) : 'Not offered' }}</td>
                                <td>{{ isset($periods['years']) ? 'USD '.number_format((float) $periods['years']->price, 2) : 'Not offered' }}</td>
                            @else
                                <td>{{ $plan->isTrial() ? 'Trial' : 'Legacy plan' }}</td>
                                <td colspan="2">{{ $plan->duration }} {{ $plan->duration_type }}</td>
                            @endif

                            {{-- Status Toggle --}}
                          <td>
                                <form action="{{ route('admin.plans.status', $plan->id) }}" method="GET">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input"
                                            type="checkbox"
                                            role="switch"
                                            onchange="this.form.submit()"
                                            {{ $plan->status ? 'checked' : '' }}>
                                    </div>
                                </form>
                            </td>


                            {{-- Actions --}}
                            <td>
                                <div class="action-buttons">

                                    {{-- Edit --}}
                                    <a class="btn btn-xs btn-info"
                                       href="{{ route('admin.plans.edit', $plan->id) }}">
                                        <i class="fi fi-br-edit"></i>
                                    </a>

                                    {{-- Delete --}}
                                    <form action="{{ route('admin.plans.destroy', $plan->id) }}"
                                          method="POST"
                                          onsubmit="return confirm('{{ $plan->offering_key ? 'Deactivate this plan?' : 'Are you sure?' }}')">
                                        @csrf
                                        @method('DELETE')

                                        <button type="submit" class="btn btn-xs btn-danger">
                                            <i class="fi fi-br-trash"></i>
                                        </button>
                                    </form>

                                </div>
                            </td>
                        </tr>
                    @endforeach
                    @if($foundersSetting?->is_active)
                        <tr>
                            <td>&mdash;</td>
                            <td>Founders Circle</td>
                            <td>Digital</td>
                            <td>USD {{ number_format($foundersSetting->monthly_amount_minor / 100, 2) }}</td>
                            <td>USD {{ number_format($foundersSetting->annual_amount_minor / 100, 2) }}</td>
                            <td>Active</td>
                            <td><a class="btn btn-xs btn-info" href="{{ route('admin.founders-circle.edit') }}" aria-label="Edit Founders Circle settings"><i class="fi fi-br-edit"></i></a></td>
                        </tr>
                    @endif
                    @if($plans->isEmpty() && !($foundersSetting?->is_active ?? false))
                        <tr>
                            <td colspan="7" class="text-center">
                                No Plans Found
                            </td>
                        </tr>
                    @endif
                </tbody>

            </table>
        </div>
    </div>
</div>
@endsection
<style>
.form-check-input {
    width: 45px;
    height: 22px;
    cursor: pointer;
}
 </style>
