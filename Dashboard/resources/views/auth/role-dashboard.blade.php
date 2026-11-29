@extends('layouts.app')
@section('title','Dashboard')
@section('body')
<main class="login-wrap"><section class="login-card">
<h1>Dashboard {{ ucfirst(auth()->user()->role) }}</h1>
<p>Selamat datang, {{ auth()->user()->name }}.</p>
<p>Login berhasil. Fitur dashboard role ini belum tersedia.</p>
<form method="POST" action="{{ route('logout') }}">@csrf<button class="btn-primary block" type="submit">Logout</button></form>
</section></main>
@endsection
