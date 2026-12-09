@extends('api-tester::layout')

@section('content')
    <section class="panel unlock">
        <h1>API Tester</h1>
        <form method="post" action="{{ route('api-tester.unlock') }}">
            @csrf
            <label for="tester-password">Access password</label>
            <input id="tester-password" name="password" type="password" autocomplete="current-password" required maxlength="4096">
            @error('password') <p class="error" role="alert">{{ $message }}</p> @enderror
            <button type="submit" class="submit">Unlock tester</button>
        </form>
    </section>
@endsection
