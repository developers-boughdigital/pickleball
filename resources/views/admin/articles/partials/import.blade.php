{{--
    Import panel for the Categories and Calendar pages. $type is categories or calendar.
    Opens by itself after an import, so the result and any skipped rows are in view.
--}}
@php
    $result = session('import');
    $result = ($result['type'] ?? null) === $type ? $result : null;
    $failed = $errors->import->any();
    $sheet = $type === 'categories' ? 'Categories' : 'Calendar';
@endphp

<details class="card group mt-4 p-0" @if ($result || $failed) open @endif>
    <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-semibold [&::-webkit-details-marker]:hidden">
        <x-icon name="upload" class="size-4 text-muted" />
        Import from a spreadsheet
        <span class="font-normal text-muted">· .xlsx or .csv</span>
        <x-icon name="chevron-down" class="ml-auto size-4 text-muted transition group-open:rotate-180" />
    </summary>

    <div class="space-y-3 border-t border-line px-4 py-3">
        <p class="text-sm text-muted">{{ $hint }}</p>

        <form method="POST" action="{{ route('admin.articles.import', $type) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
            @csrf
            <input type="file" name="file" accept=".xlsx,.csv" required aria-label="Spreadsheet to import"
                class="field h-auto max-w-full py-1.5 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-surface file:px-3 file:py-1 file:text-sm file:font-medium">
            <button class="btn-gold"><x-icon name="upload" class="size-4" /> Import</button>
            <span class="text-xs text-muted">
                Blank template:
                <a href="{{ route('admin.articles.import.template', [$type, 'format' => 'xlsx']) }}" class="font-medium text-brand-600 hover:underline">.xlsx</a> ·
                <a href="{{ route('admin.articles.import.template', [$type, 'format' => 'csv']) }}" class="font-medium text-brand-600 hover:underline">.csv</a>
            </span>
        </form>
        @error('file', 'import') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
        <p class="text-xs text-muted">From the whole workbook we read the “{{ $sheet }}” sheet. A .csv should be that one sheet saved as CSV. Rows already in the studio are skipped, never changed, so it’s safe to import again.</p>

        @if ($result)
            <div class="rounded-lg bg-surface p-3" x-data="{ show: '' }">
                <p class="text-sm font-semibold">{{ $result['file'] }}</p>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                    <span class="badge-success">{{ $result['created'] }} added</span>
                    @isset($result['planned']) <span class="badge-muted">{{ $result['planned'] }} on the calendar</span> @endisset
                    @if ($result['duplicates'])
                        <button type="button" class="badge-muted hover:underline" @click="show = show === 'duplicates' ? '' : 'duplicates'">{{ $result['duplicate_count'] }} duplicates skipped</button>
                    @endif
                    @if ($result['errors'])
                        <button type="button" class="badge-pending hover:underline" @click="show = show === 'errors' ? '' : 'errors'">{{ $result['error_count'] }} rows not imported</button>
                    @endif
                </div>
                @foreach (['duplicates' => 'bg-white text-navy', 'errors' => 'bg-amber-50 text-amber-900'] as $list => $colours)
                    @if ($result[$list])
                        <ul x-show="show === @js($list)" x-cloak class="mt-3 max-h-64 space-y-1 overflow-auto rounded-lg p-3 text-xs {{ $colours }}">
                            @foreach ($result[$list] as $line)
                                <li>{{ $line }}</li>
                            @endforeach
                        </ul>
                    @endif
                @endforeach
            </div>
        @endif
    </div>
</details>
