@php
    // Three states: Claude is writing, Claude failed before there was anything to edit, or the editor.
    $writing = $article->isBeingWritten();
    $failedEmpty = $article->writing_status === 'failed' && blank($article->body) && ! request()->boolean('editor');
@endphp

<x-admin.layout :title="$article->exists ? $article->title : 'Add article'" :breadcrumb="['Articles', $writing ? 'Writing' : ($article->exists ? 'Edit' : 'Add new')]">
    @if ($writing)
        @include('admin.articles.partials.writing')
    @elseif ($failedEmpty)
        @include('admin.articles.partials.failed')
    @else
        @include('admin.articles.partials.editor')
    @endif
</x-admin.layout>
