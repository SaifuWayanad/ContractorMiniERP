@extends('layouts.app')

@section('title', 'Edit Site Worker')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('site-workers.index') }}">Site Workers</a></li>
                <li class="breadcrumb-item active">Edit</li>
            </ol>
        </nav>
        <h1 class="page-title mb-0">Edit: {{ $worker->name }}</h1>
    </div>
</div>

<form method="post" action="{{ route('site-workers.update', $worker) }}">
    @csrf
    @method('PUT')
    @include('site-workers._form')
    <div class="d-flex gap-2 mt-3">
        <button type="submit" class="btn btn-primary">Save Changes</button>
        <a href="{{ route('site-workers.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection
