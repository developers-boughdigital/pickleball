{{-- Studio settings: which shortcodes render live, the banned words list, and the launch batch. --}}
@php($canEdit = auth()->user()->can('articles.publish'))

<x-admin.layout title="Studio settings" :breadcrumb="['Articles', 'Studio settings']">
    <x-admin.page-header title="Studio settings" subtitle="Shortcodes, the house style’s banned words, and when the launch batch goes live." />

    <form method="POST" action="{{ route('admin.articles.settings.update') }}" class="mt-4 space-y-3" x-data="{ dirty: false }" @change="dirty = true" @input="dirty = true">
        @csrf
        @method('PUT')

        <fieldset @disabled(! $canEdit) class="space-y-3">
            <section class="card overflow-hidden">
                <div class="p-4">
                    <h2 class="text-sm font-semibold">Shortcodes</h2>
                    <p class="text-xs text-slate-500">A shortcode that’s off, or whose tool isn’t built yet, shows a short “coming soon” card instead of breaking the page.</p>
                </div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr><th class="px-4 py-2 font-medium">Shortcode</th><th class="px-4 py-2 font-medium">What it shows</th><th class="px-4 py-2 font-medium">Live</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 border-t border-slate-200">
                        @foreach ($shortcodes as $name => $code)
                            <tr>
                                <td class="px-4 py-2"><span class="font-medium">{{ $code['label'] }}</span><span class="block font-mono text-xs text-slate-500">{{ $code['insert'] }}</span></td>
                                <td class="px-4 py-2 text-slate-700">{{ $code['about'] }}</td>
                                <td class="px-4 py-2">
                                    @if ($code['built'])
                                        <input type="hidden" name="shortcodes[{{ $name }}]" value="0">
                                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="shortcodes[{{ $name }}]" value="1" class="size-4 accent-brand-500" @checked(\App\Support\Articles\Shortcodes::isOn($name))> On</label>
                                    @else
                                        <span class="badge-muted" title="Its tool isn’t built yet">Coming soon</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <section class="card p-4">
                <label for="banned_words" class="text-sm font-semibold">Banned words</label>
                <p class="mb-2 text-xs text-slate-500">One word or phrase per line. {{ $ai }} is told never to use them, and the editor flags any that slip in. Em dashes are always flagged.</p>
                <textarea id="banned_words" name="banned_words" rows="8" class="field h-auto w-full py-2 font-mono text-xs" placeholder="delve&#10;game-changer&#10;in today's world">{{ old('banned_words', $bannedWords) }}</textarea>
            </section>
        </fieldset>

        @if ($canEdit)
            <x-admin.form-actions>
                <button class="btn-gold"><x-icon name="check" class="size-4" /> Save settings</button>
            </x-admin.form-actions>
        @endif
    </form>

    <section class="card mt-3 p-4">
        <h2 class="text-sm font-semibold">Launch batch</h2>
        <p class="text-sm text-slate-700">
            {{ $launchCount }} {{ str('article')->plural($launchCount) }} {{ $launchCount === 1 ? 'is' : 'are' }} waiting to go live with the site{{ $launchAt ? ', on '.$launchAt->format('l j F Y, g:i a') : '. The launch time isn’t set yet' }}.
        </p>
        @if ($canEdit)
            <form method="POST" action="{{ route('admin.articles.launch') }}" class="mt-2 flex flex-wrap items-end gap-2">
                @csrf
                <div>
                    <label for="launch_at" class="mb-1 block text-xs font-medium">Launch time ({{ str_replace('_', ' ', config('app.timezone')) }})</label>
                    <input id="launch_at" type="datetime-local" name="launch_at" value="{{ $launchAt?->format('Y-m-d\TH:i') }}" required class="field">
                </div>
                <button class="btn-gold">Set the launch time</button>
            </form>
            @error('launch_at') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            <p class="mt-2 text-xs text-slate-500">Every article in the batch is scheduled for this moment. Articles added to the batch later get the same time.</p>
        @endif
    </section>
</x-admin.layout>
