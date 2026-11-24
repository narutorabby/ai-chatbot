@extends('support.layout')
@section('title', $article ? 'Edit article' : 'New article')

@section('content')
    <a href="{{ route('support.knowledge.index') }}" class="text-sm font-semibold text-emerald-900 underline">Back to knowledge base</a>
    <h1 class="my-4 text-3xl font-semibold">{{ $article ? 'Edit article' : 'New article' }}</h1>
    <form method="post" action="{{ $article ? route('support.knowledge.update', $article->id) : route('support.knowledge.store') }}"
        class="space-y-4 rounded-xl border border-stone-200 bg-white p-5">
        @csrf
        @if ($article)
            @method('PUT')
        @endif
        <label class="block text-sm font-semibold">
            Title
            <input name="title" type="text" value="{{ old('title', $article?->title) }}" maxlength="150" required
                class="mt-1 block w-full rounded-lg border border-stone-300 px-3 py-2 font-normal">
        </label>
        @error('title')
            <p role="alert" class="text-sm text-red-800">{{ $message }}</p>
        @enderror
        <label class="block text-sm font-semibold">
            Content
            <textarea name="body" rows="9" maxlength="2000" required
                class="mt-1 block w-full rounded-lg border border-stone-300 px-3 py-2 font-normal">{{ old('body', $article?->body) }}</textarea>
        </label>
        @error('body')
            <p role="alert" class="text-sm text-red-800">{{ $message }}</p>
        @enderror
        <label class="block text-sm font-semibold">
            Status
            <select name="status" class="ml-2 rounded-lg border border-stone-300 px-3 py-2 font-normal">
                @foreach (['draft', 'published', 'archived'] as $status)
                    <option value="{{ $status }}" @selected(old('status', $article?->status ?? 'draft') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
        </label>
        @error('status')
            <p role="alert" class="text-sm text-red-800">{{ $message }}</p>
        @enderror
        <button class="rounded-lg bg-emerald-900 px-4 py-2 text-sm font-semibold text-white">Save article</button>
    </form>
    @if ($article)
        <section aria-label="Semantic search indexing" class="mt-4 rounded-xl border border-stone-200 bg-white p-5">
            <h2 class="font-semibold">Semantic search</h2>
            <p class="my-2 text-sm text-stone-600">{{ $embeddingStatus }}</p>
            @error('embedding')
                <p role="alert" class="mb-2 text-sm text-red-800">{{ $message }}</p>
            @enderror
            @if ($canIndex)
                <form method="post" action="{{ route('support.knowledge.reindex', $article->id) }}">
                    @csrf
                    <button class="rounded-lg border border-stone-300 px-4 py-2 text-sm font-semibold">Index saved article</button>
                </form>
            @else
                <p class="text-sm text-stone-600">Indexing requires a published article and a configured embedding provider.</p>
            @endif
        </section>
    @endif
@endsection
