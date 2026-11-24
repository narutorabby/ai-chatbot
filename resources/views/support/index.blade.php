@extends('support.layout')
@section('title', 'Support inbox')

@section('content')
    <h1 class="mb-5 text-3xl font-semibold">Support inbox</h1>
    <nav aria-label="Conversation status" class="mb-4 flex gap-4 text-sm font-semibold text-emerald-900">
        <a href="{{ route('support.index') }}" @if (! $resolved) aria-current="page" class="underline" @endif>Open</a>
        <a href="{{ route('support.index', ['status' => 'resolved']) }}" @if ($resolved) aria-current="page" class="underline" @endif>Resolved</a>
    </nav>
    <ul class="divide-y divide-stone-200 rounded-2xl border border-stone-200 bg-white">
        @forelse ($conversations as $conversation)
            <li>
                <a href="{{ route('support.show', $conversation->public_id) }}" class="block rounded-xl p-4 hover:bg-stone-50">
                    <span class="block break-all font-semibold text-emerald-900">{{ $conversation->public_id }}</span>
                    <span class="mt-1 block text-sm text-stone-600">{{ ucfirst(str_replace('_', ' ', $conversation->escalation_reason)) }} · {{ $conversation->updated_at }} UTC</span>
                </a>
            </li>
        @empty
            <li class="p-4 text-sm text-stone-600">No {{ $resolved ? 'resolved' : 'open' }} conversations.</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $conversations->links() }}</div>
@endsection
