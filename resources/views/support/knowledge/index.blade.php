@extends('support.layout')
@section('title', 'Knowledge base')

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-semibold">Knowledge base</h1>
        <a href="{{ route('support.knowledge.create') }}" class="rounded-lg bg-emerald-900 px-4 py-2 text-sm font-semibold text-white">New article</a>
    </div>
    <ul class="divide-y divide-stone-200 rounded-2xl border border-stone-200 bg-white">
        @forelse ($articles as $article)
            <li>
                <a href="{{ route('support.knowledge.edit', $article->id) }}" class="flex flex-wrap justify-between gap-2 p-4 hover:bg-stone-50">
                    <span class="font-semibold text-emerald-900">{{ $article->title }}</span>
                    <span class="text-sm text-stone-600">{{ ucfirst($article->status) }}</span>
                </a>
            </li>
        @empty
            <li class="p-4 text-sm text-stone-600">No articles yet.</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $articles->links() }}</div>
@endsection
