@extends('layouts.app')

@section('title', 'Edit Employee Expense')

@section('content')
<x-page-header title="Edit Employee Expense" subtitle="Fields marked * are required.">
    <x-slot:breadcrumbs>
        <li class="breadcrumb-item"><a href="{{ route('employee-expenses.index') }}">Employee Expenses</a></li>
        <li class="breadcrumb-item active" aria-current="page">Edit</li>
    </x-slot:breadcrumbs>
</x-page-header>

<form method="post" action="{{ route('employee-expenses.update', $expense) }}">
    @csrf
    @method('PUT')
    @include('employee-expenses.form')
    <x-form.actions :cancel="route('employee-expenses.index')" submit="Save Changes" />
</form>
@endsection
