{{--
    The drag and drop email builder, full screen. The editor is GrapesJS, set up for email in
    resources/js/email-builder.js; what's sent is built by App\Support\Email\EmailDesign.
--}}
@php
    $canEdit = auth()->user()->can('contact.update');
    $canDelete = auth()->user()->can('contact.delete');
    $fonts = 'https://fonts.bunny.net/css?family=atkinson-hyperlegible:400,700|barlow-semi-condensed:600,700&display=swap';
    $previewChoices = $forms->flatMap(fn ($form) => [
        ['form' => $form->key, 'which' => 'notify', 'label' => "{$form->name}: email to the team"],
        ['form' => $form->key, 'which' => 'autoreply', 'label' => "{$form->name}: automatic reply"],
    ]);

    $config = [
        'saveUrl' => route('admin.contact.templates.save', $template),
        'uploadUrl' => route('admin.contact.templates.images'),
        'previewUrl' => route('admin.contact.templates.preview', $template),
        'sendUrl' => route('admin.contact.templates.send', $template),
        'project' => $template->project,
        'html' => $template->html,
        'css' => $template->css,
        'canEdit' => $canEdit,
        'tags' => $tags,
        'answers' => $previewAnswers,
        'formText' => $previewText,
        'pieces' => \App\Models\EmailTemplate::pieces(),
        'siteLogo' => config('app.logo') ? asset(config('app.logo')) : null,
    ];
@endphp
<!DOCTYPE html>
<html lang="en-AU" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Email: {{ $template->name }} · {{ config('app.name') }}</title>
    <x-favicon />
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="{{ $fonts }}" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/email-builder.js'])
</head>
<body class="flex h-full flex-col bg-surface font-read text-navy">
    <header class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-line bg-white px-3 py-2">
        <a href="{{ route('admin.contact.templates') }}" class="btn-outline"><x-icon name="chevron-left" class="size-4" /> Email templates</a>
        <div class="min-w-0">
            <label for="template-name" class="sr-only">Template name</label>
            <input id="template-name" data-name value="{{ $template->name }}" maxlength="120" required @disabled(! $canEdit)
                class="w-56 rounded-md border border-transparent bg-transparent px-1.5 py-0.5 font-display text-lg leading-6 font-bold hover:border-line focus:border-court focus:outline-none">
            <p class="truncate px-1.5 text-xs text-muted">
                @if ($uses->isNotEmpty())
                    Used for {{ $uses->map(fn ($use) => "{$use[0]->name}’s {$use[1]}")->join(', ', ' and ') }}.
                @else
                    Not used yet: choose it on a form’s Emails tab.
                @endif
            </p>
        </div>

        <div class="mx-auto flex items-center gap-1" role="group" aria-label="Screen size">
            @foreach (['Computer' => 'Desktop', 'Tablet' => 'Tablet', 'Phone' => 'Mobile portrait'] as $label => $device)
                <button type="button" class="btn-quiet" data-device="{{ $device }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn-quiet" data-command="core:undo" title="Undo (Ctrl+Z)">Undo</button>
            <button type="button" class="btn-quiet" data-command="core:redo" title="Redo (Ctrl+Shift+Z)">Redo</button>
            <a href="{{ route('admin.contact.templates.preview', ['template' => $template, 'form' => $previewForm->key, 'which' => $previewWhich]) }}" target="_blank" class="btn-outline" data-preview title="Opens the saved email as it arrives, with a real message filled in"><x-icon name="eye" class="size-4" /> Preview</a>
            @if ($canEdit)
                <button type="button" class="btn-outline" data-send title="Saves, then emails it to {{ auth()->user()->email }}"><x-icon name="mail" class="size-4" /> Send me a copy</button>
                <button type="button" class="btn-gold" data-save>Save</button>
            @endif
            <details class="relative">
                <summary class="btn-quiet cursor-pointer list-none" aria-label="More"><x-icon name="ellipsis" class="size-4" /></summary>
                <div class="absolute right-0 z-50 mt-1 w-80 space-y-3 rounded-xl bg-white p-3 text-sm shadow-xl ring-1 ring-line">
                    <div>
                        <label class="block font-bold" for="preview-as">Preview and copies show</label>
                        <select id="preview-as" data-preview-as class="field mt-1 w-full">
                            @foreach ($previewChoices as $choice)
                                <option value="{{ $choice['form'] }}|{{ $choice['which'] }}" @selected($choice['form'] === $previewForm->key && $choice['which'] === $previewWhich)>{{ $choice['label'] }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-muted">Filled in with that form’s latest message, or made-up answers if it has none yet.</p>
                    </div>
                    <div>
                        <label class="block font-bold" for="preheader">Preview text</label>
                        <input id="preheader" data-preheader value="{{ $template->preheader }}" maxlength="200" @disabled(! $canEdit) class="field mt-1 w-full" placeholder="We’ve got your message and will reply soon.">
                        <p class="mt-1 text-muted">The grey line inboxes show after the subject. Tags work here too.</p>
                    </div>
                    @if ($canDelete)
                        <form method="POST" action="{{ route('admin.contact.templates.destroy', $template) }}" class="border-t border-line pt-3" data-confirm="Delete this template?{{ $uses->isNotEmpty() ? ' The emails using it go back to plain emails with their own text.' : '' }}">
                            @csrf
                            @method('DELETE')
                            <button class="btn-outline w-full text-[#b42318]"><x-icon name="trash" class="size-4" /> Delete template</button>
                        </form>
                    @endif
                </div>
            </details>
        </div>
    </header>

    <p data-status role="status" class="hidden bg-court px-4 py-2 text-sm font-bold text-white"></p>

    <div id="builder" class="min-h-0 flex-1">
        <p class="p-8 text-muted">Loading the email builder…</p>
    </div>

    <script type="application/json" id="builder-config">@json($config)</script>
</body>
</html>
