@extends('layouts.admin')
@section('content')

<div class="card w_80">
    <div class="card-header">
        <p>
            <i class="fi fi-br-edit mr_15_icc"></i>
            Edit Magazine Issue
        </p>
    </div>

    <div class="card-body">
        <form method="POST"
              action="{{ route('admin.magazine-issues.update', $magazineIssue->id) }}"
              enctype="multipart/form-data">
            @csrf
            @method('PUT')

            {{-- Title --}}
            <div class="form-group">
                <label class="required">Title</label>
                <input type="text"
                       name="title"
                       class="form-control {{ $errors->has('title') ? 'is-invalid' : '' }}"
                       value="{{ old('title', $magazineIssue->title) }}"
                       required>
                @if($errors->has('title'))
                    <div class="invalid-feedback">{{ $errors->first('title') }}</div>
                @endif
            </div>

            @include('admin.magazine_issues.homepage-fields')
            <div class="form-group"><label for="cover_image">Magazine cover image</label>@if($magazineIssue->cover_image)<div class="mb-2"><img src="{{ \App\Support\VersionedAsset::url($magazineIssue->cover_image) }}" alt="Current cover" style="max-width:150px; height:auto"></div>@endif<input type="file" name="cover_image" id="cover_image" class="form-control" accept="image/*">@error('cover_image')<div class="text-danger">{{ $message }}</div>@enderror</div>
            <div class="form-group">
                <label>Display date</label>
                <input type="text" name="display_date" class="form-control" maxlength="100" value="{{ old('display_date', $magazineIssue->display_date) }}" placeholder="e.g. OCT/NOV 2025">
                <small>Optional. Leave blank to use the issue date.</small>
            </div>
            {{-- Issue Date --}}
            <div class="form-group">
                <label>Issue Date</label>
                <input type="date"
                       name="issue_date"
                       class="form-control"
                       value="{{ old('issue_date', $magazineIssue->issue_date?->format('Y-m-d')) }}">
            </div>

            {{-- Magazine embed URL --}}
            <div class="form-group">
                <label>External magazine reader URL</label>
                <input type="text"
                       name="pdf_url"
                       placeholder="https://publuu.com/flip-book/1047251/2431742/page/1#embed"
                       class="form-control"
                       value="{{ old('pdf_url', $magazineIssue->pdf_url) }}">
            </div>

            @include('admin.magazine_issues.purchase-fields')
            {{-- Submit --}}
            <div class="form-group">
                <button class="btn btn-success min-w-200" type="submit">
                    {{ trans('global.save') ?? 'Save' }}
                </button>
            </div>
        </form>
    </div>
</div>

@endsection
