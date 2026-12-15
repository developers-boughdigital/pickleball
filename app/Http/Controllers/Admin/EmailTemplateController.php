<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ContactMessageMail;
use App\Mail\DesignedMail;
use App\Models\ActivityLog;
use App\Models\ContactField;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\EmailTemplate;
use App\Support\Articles\Images;
use App\Support\PageBuilder\Sanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * Contact > Email templates: email designs made with drag and drop, the way the page builder
 * makes pages. A form's email to the team and its automatic reply can each use one
 * (the form's Emails tab). What's sent is built by App\Support\Email\EmailDesign.
 */
class EmailTemplateController extends Controller
{
    public function index(): View
    {
        $templates = EmailTemplate::orderBy('name')->get();

        return view('admin.contact.templates', [
            'templates' => $templates,
            'uses' => $templates->mapWithKeys(fn (EmailTemplate $template) => [$template->id => $template->uses()]),
        ]);
    }

    /** A new template starts blank or as a copy of another. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('newTemplate', [
            'name' => ['required', 'string', 'max:120'],
            'from' => ['nullable', Rule::exists('email_templates', 'id')],
        ]);

        $from = isset($data['from']) ? EmailTemplate::find($data['from']) : null;
        $template = EmailTemplate::create([
            'name' => $data['name'],
            'preheader' => $from?->preheader,
            'html' => $from?->html ?? static::blank(),
            'css' => $from?->css ?? '',
            'project' => $from?->project,
        ]);
        ActivityLog::record('email.template.created', "Added the email template “{$template->name}”");

        return redirect()->route('admin.contact.templates.build', $template);
    }

    /** A new email already has the logo header, a stripe of colour and the footer: only the middle is to write. */
    private static function blank(): string
    {
        $piece = EmailTemplate::pieces();

        return EmailTemplate::page(
            $piece['header'].$piece['stripe']
            .EmailTemplate::section('<h1 class="em-title">Your heading</h1><p class="em-text">Write your email here. Double-click any text to change it, and add more from the left.</p>', 'padding:32px 32px 16px;')
            .$piece['footer']
        );
    }

    public function copy(EmailTemplate $template): RedirectResponse
    {
        $copy = $template->replicate();
        $copy->name = Str::limit('Copy of '.$template->name, 120, '');
        $copy->save();
        ActivityLog::record('email.template.created', "Copied the email template “{$template->name}”");

        return redirect()->route('admin.contact.templates')->with('status', "Made “{$copy->name}”. Change it as you like: the original stays as it is.");
    }

    public function destroy(EmailTemplate $template): RedirectResponse
    {
        $uses = $template->uses();
        $template->delete();
        ActivityLog::record('email.template.deleted', "Deleted the email template “{$template->name}”");

        return redirect()->route('admin.contact.templates')->with('status', "Deleted “{$template->name}”."
            .($uses->isNotEmpty() ? ' The emails that used it are sent plain again, with their own text.' : ''));
    }

    /** The email builder, full screen. */
    public function build(EmailTemplate $template): View
    {
        [$form, $which] = $this->previewFor($template);
        $message = $this->previewMessage($form);

        return view('admin.contact.template-build', [
            'template' => $template,
            'tags' => $this->tags(),
            'previewAnswers' => collect($message->fields)->map(fn (array $field) => ['label' => $field['label'], 'value' => (string) $field['value']])->values(),
            'previewText' => $form->render($which === 'notify' ? $form->notify_body : $form->autoreply_body, $message),
            'uses' => $template->uses(),
            'forms' => ContactForm::ordered()->get(),
            'previewForm' => $form,
            'previewWhich' => $which,
        ]);
    }

    /** Saves the builder's work (JSON, from resources/js/email-builder.js). */
    public function save(Request $request, EmailTemplate $template): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'preheader' => ['nullable', 'string', 'max:200'],
            'project' => ['required', 'array'],
            'html' => ['required', 'string', 'max:500000'],
            'css' => ['nullable', 'string', 'max:200000'],
        ]);

        $template->update([
            'name' => $data['name'],
            'preheader' => $data['preheader'] ?? null,
            'project' => $data['project'],
            'html' => Sanitizer::html($data['html']),
            'css' => Sanitizer::css($data['css'] ?? ''),
        ]);
        ActivityLog::record('email.template.updated', "Changed the email template “{$template->name}”");

        $uses = $template->uses();

        return response()->json(['message' => $uses->isEmpty()
            ? 'Saved. Choose it on a form’s Emails tab to start sending it.'
            : 'Saved. '.Str::ucfirst($uses->map(fn (array $use) => "{$use[0]->name}’s {$use[1]}")->join(', ', ' and ')).' now '.($uses->count() > 1 ? 'look' : 'looks').' like this.']);
    }

    /** The email as it will arrive, with a real message (or a made-up one) filled in. */
    public function preview(Request $request, EmailTemplate $template): Response
    {
        [$form, $which] = $this->previewFor($template, $request->query('form'), $request->query('which'));
        $message = $this->previewMessage($form);
        $design = $form->designedEmail($which, $message, $which === 'notify' ? ContactMessageMail::footer($message) : [], $template);

        return response($design['html'])->header('Content-Type', 'text/html; charset=utf-8');
    }

    /** Sends the email to whoever is signed in, to see it in a real inbox and on their phone. */
    public function send(Request $request, EmailTemplate $template): JsonResponse
    {
        [$form, $which] = $this->previewFor($template, $request->input('form'), $request->input('which'));
        $message = $this->previewMessage($form);
        $design = $form->designedEmail($which, $message, $which === 'notify' ? ContactMessageMail::footer($message) : [], $template);
        $subject = $form->render($which === 'notify' ? $form->notify_subject : ($form->autoreply_subject ?: 'Thanks for your message'), $message);
        $to = $request->user()->email;

        try {
            Mail::forgetMailers();
            Mail::to($to)->send(new DesignedMail($subject, $design['html'], $design['text']));
        } catch (Throwable $error) {
            report($error);

            return response()->json(['message' => 'The email couldn’t be sent: '.Str::limit($error->getMessage(), 300).' Check Contact › Email provider.'], 422);
        }

        return response()->json(['message' => "Sent to {$to}. Open it on your phone too, to see how it fits."]);
    }

    /** Pictures for emails stay JPEG or PNG: Outlook can't show WebP. */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate(['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:8192']]);

        try {
            $path = Images::storeForEmail($request->file('image'));
        } catch (RuntimeException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }

        return response()->json(['data' => ['/'.$path]]);
    }

    /**
     * Which form and which of its emails to show: the one asked for, else the first that uses
     * this template, else the Contact us form's email to the team.
     *
     * @return array{0: ContactForm, 1: string}
     */
    private function previewFor(EmailTemplate $template, ?string $formKey = null, ?string $which = null): array
    {
        $form = $formKey ? ContactForm::firstWhere('key', $formKey) : null;
        if (! $form && ($use = $template->uses()->first())) {
            [$form, $label] = $use;
            $which ??= $label === 'automatic reply' ? 'autoreply' : 'notify';
        }
        $form ??= ContactForm::main() ?? ContactForm::ordered()->first() ?? new ContactForm(['name' => 'Contact us', ...ContactForm::defaultEmails()]);
        $form->loadMissing('fields');

        return [$form, in_array($which, ['notify', 'autoreply'], true) ? $which : 'notify'];
    }

    /** The form's latest message, or a made-up one with an answer in every field. */
    private function previewMessage(ContactForm $form): ContactMessage
    {
        $latest = $form->exists ? $form->messages()->latest()->first() : null;
        if ($latest) {
            return $latest->setRelation('form', $form);
        }

        $fields = $form->fields->where('active', true)->map(fn (ContactField $field) => [
            'key' => $field->key,
            'label' => $field->label,
            'type' => $field->type,
            'value' => match (true) {
                $field->type === 'email' => 'sam.taylor@outlook.com',
                $field->type === 'phone' => '0412 345 678',
                $field->type === 'select' => $field->options[0] ?? '',
                $field->type === 'checkbox' => 'Yes',
                $field->type === 'textarea' => "Hi! Is there a beginners’ session on Saturday mornings? I’ve played a few times and would love to join a group.\n\nThanks, Sam",
                Str::contains(Str::lower($field->key.' '.$field->label), 'name') => 'Sam Taylor',
                default => 'Brisbane',
            },
        ])->values();

        $message = new ContactMessage([
            'fields' => $fields->all(),
            'name' => $fields->firstWhere('key', 'name')['value'] ?? 'Sam Taylor',
            'email' => $fields->firstWhere('type', 'email')['value'] ?? null,
            'page' => $form->isMain() ? route('contact') : url('/'),
        ]);
        $message->created_at = now();

        return $message->setRelation('form', $form)->setRelation('user', null);
    }

    /**
     * Every tag a template can use. Field tags come from all the forms, since one template can
     * serve several; a form without that field leaves it blank.
     *
     * @return array<string, string>
     */
    private function tags(): array
    {
        $fields = ContactField::query()->where('active', true)->orderBy('position')->get(['key', 'label'])->unique('key')
            ->mapWithKeys(fn (ContactField $field) => ["[{$field->key}]" => $field->label])->all();

        return [
            ...collect(EmailTemplate::BLOCK_TAGS)->mapWithKeys(fn (string $meaning, string $tag) => ["[{$tag}]" => $meaning])->all(),
            ...$fields,
            '[form-name]' => 'The form’s name',
            '[site-name]' => config('app.name'),
            '[page-url]' => 'The page it was sent from',
            '[date]' => 'When it was sent',
        ];
    }
}
