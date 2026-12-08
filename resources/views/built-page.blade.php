{{-- A page made entirely in the page builder (BuiltPageController). All of it is the layout. --}}
<x-site :title="$page->title" :description="$page->description" :canonical="url($page->path)"
    :breadcrumbs="[['Home', route('home')], [$page->title, url($page->path)]]" :layout="$page->key" />
