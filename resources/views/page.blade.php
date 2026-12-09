@extends('api-tester::layout')

@section('content')
    <header>
        <h1>API Tester</h1>
        @if ((string) config('api-tester.password') !== '')
            <form method="post" action="{{ route('api-tester.submit') }}">
                @csrf
                <button type="submit" class="secondary" name="action" value="lock">Log out of tester</button>
            </form>
        @endif
    </header>
    @livewire('laravel-api-tester-workbench')
@endsection
