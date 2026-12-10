@extends('layouts.app')

@section('title', 'Create Project')

@section('content')
<x-page-header title="Create project" subtitle="Fields marked * are required.">
    <x-slot:breadcrumbs>
        <li class="breadcrumb-item"><a href="{{ route($indexRoute ?? 'projects.index') }}">{{ $sectionTitle ?? 'Projects' }}</a></li>
        <li class="breadcrumb-item active" aria-current="page">New</li>
    </x-slot:breadcrumbs>
</x-page-header>

<form method="post" action="{{ route($storeRoute ?? 'projects.store') }}">
    @csrf
    @if ($category ?? null)
        <input type="hidden" name="category" value="{{ $category }}">
    @endif
    @include('projects.form')
    <x-form.actions :cancel="route($indexRoute ?? 'projects.index')" submit="Create Project" />
</form>
@endsection
