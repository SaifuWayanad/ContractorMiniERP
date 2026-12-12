@extends('layouts.app')

@section('title', 'Add Employee Expense')

@section('content')
<x-page-header title="Add Employee Expense" subtitle="Fields marked * are required.">
    <x-slot:breadcrumbs>
        <li class="breadcrumb-item"><a href="{{ route('employee-expenses.index') }}">Employee Expenses</a></li>
        <li class="breadcrumb-item active" aria-current="page">New</li>
    </x-slot:breadcrumbs>
</x-page-header>

<form method="post" action="{{ route('employee-expenses.store') }}">
    @csrf
    @include('employee-expenses.form')
    <x-form.actions :cancel="route('employee-expenses.index')" submit="Add Expense" />
</form>
@endsection
