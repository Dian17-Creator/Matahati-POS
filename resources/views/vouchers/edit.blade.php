@extends('layouts.app')

@section('title', 'Ubah Voucher - ' . $voucher->ckode)

@section('content')
<form action="{{ route('vouchers.update', $voucher->nid) }}" method="POST">
    @csrf
    @method('PUT')
    @include('vouchers._form', ['voucher' => $voucher])
</form>
@endsection
