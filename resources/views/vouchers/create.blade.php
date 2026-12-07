@extends('layouts.app')

@section('title', 'Tambah Voucher')

@section('content')
<form action="{{ route('vouchers.store') }}" method="POST">
    @csrf
    @include('vouchers._form')
</form>
@endsection
