@extends('api-tester::layout')

@section('content')
    <header>
        <h1>API Tester</h1>
        <form method="post" action="{{ route('api-tester.lock') }}">
            @csrf
            <button type="submit" class="secondary">Lock tester</button>
        </form>
    </header>
    @livewire('worxstream-api-tester')
@endsection
