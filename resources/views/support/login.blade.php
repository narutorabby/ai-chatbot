@extends('support.layout')
@section('title', 'Support sign-in')

@section('content')
    <div class="mx-auto max-w-md rounded-2xl border border-stone-200 bg-white p-6">
        <h1 class="mb-5 text-2xl font-semibold">Support sign-in</h1>
        <form method="post" action="{{ route('login') }}" class="space-y-4">
            @csrf
            <label class="block text-sm font-medium">
                Email
                <input name="email" type="email" value="{{ old('email') }}" autocomplete="username" required
                    class="mt-1 block w-full rounded-lg border border-stone-300 px-3 py-2">
            </label>
            <label class="block text-sm font-medium">
                Password
                <input name="password" type="password" autocomplete="current-password" required
                    class="mt-1 block w-full rounded-lg border border-stone-300 px-3 py-2">
            </label>
            @foreach ($errors->all() as $error)
                <p role="alert" class="text-sm text-red-800">{{ $error }}</p>
            @endforeach
            <button class="rounded-lg bg-emerald-900 px-4 py-2 text-sm font-semibold text-white">Sign in</button>
        </form>
    </div>
@endsection
