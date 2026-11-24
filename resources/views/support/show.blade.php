@extends('support.layout')
@section('title', 'Support conversation')

@section('content')
    <a href="{{ route('support.index', $case->resolved_at ? ['status' => 'resolved'] : []) }}" class="text-sm font-semibold text-emerald-900 underline">Back to inbox</a>
    <h1 class="mt-3 text-3xl font-semibold">Support conversation</h1>
    <p class="mt-2 break-all text-sm text-stone-600">{{ $case->public_id }}</p>
    <p class="mb-5 mt-1 text-sm text-stone-600">{{ $case->resolved_at ? 'Resolved' : 'Open' }} · {{ ucfirst(str_replace('_', ' ', $case->escalation_reason)) }}</p>

    <ol class="space-y-3">
        @foreach ($messages as $message)
            <li class="rounded-xl border border-stone-200 bg-white p-4">
                <p class="mb-1 text-sm font-semibold text-emerald-900">{{ ucfirst($message->role) }}</p>
                <p class="whitespace-pre-wrap break-words text-sm leading-6">{{ $message->body }}</p>
            </li>
        @endforeach
    </ol>
    <div class="mt-4">{{ $messages->links() }}</div>

    @if (! $case->resolved_at)
        <form method="post" action="{{ route('support.reply', $case->public_id) }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-4">
            @csrf
            <label for="reply" class="block text-sm font-semibold">Reply to customer</label>
            <textarea id="reply" name="message" rows="4" maxlength="2000" required class="my-2 w-full rounded-lg border border-stone-300 px-3 py-2">{{ old('message') }}</textarea>
            @error('message')
                <p role="alert" class="mb-2 text-sm text-red-800">{{ $message }}</p>
            @enderror
            <button class="rounded-lg bg-emerald-900 px-4 py-2 text-sm font-semibold text-white">Send reply</button>
        </form>
        <form method="post" action="{{ route('support.resolve', $case->public_id) }}" class="mt-4">
            @csrf
            <button class="rounded-lg border border-stone-300 px-4 py-2 text-sm font-semibold">Resolve conversation</button>
        </form>
    @endif
@endsection
