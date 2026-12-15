<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ContactField;
use App\Models\ContactForm;
use App\Models\EmailTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Contact > Forms, like WordPress contact forms: each form has its own fields, who gets its
 * emails, what those emails say and an optional automatic reply. Its shortcode puts it on a page.
 */
class ContactFormController extends Controller
{
    public function index(): View
    {
        $forms = ContactForm::ordered()->withCount([
            'fields' => fn ($query) => $query->where('active', true),
            'messages',
            'messages as unread_count' => fn ($query) => $query->whereNull('read_at'),
        ])->get();

        return view('admin.contact.forms', [
            'forms' => $forms,
            'usedOn' => $forms->mapWithKeys(fn (ContactForm $form) => [$form->id => $form->usedOn()]),
        ]);
    }

    /** A new form starts with name, email and message, the same as WordPress does. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('newForm', ['name' => ['required', 'string', 'max:120']]);

        $form = ContactForm::create(['name' => $data['name']]);
        foreach ([
            ['label' => 'Your name', 'type' => 'text', 'required' => true, 'half' => true],
            ['label' => 'Email', 'type' => 'email', 'required' => true, 'half' => true, 'help' => 'We reply to this address.', 'placeholder' => 'Your email address'],
            ['label' => 'Message', 'type' => 'textarea', 'required' => true],
        ] as $field) {
            $form->fields()->create($field);
        }
        // The first field's key comes from its label; "name" reads better in the email tags.
        $form->fields()->where('key', 'your_name')->update(['key' => 'name']);

        ActivityLog::record('contact.form.created', "Added the form “{$form->name}”");

        return redirect()->route('admin.contact.forms.edit', $form)
            ->with('status', "Added “{$form->name}”. Change its fields here, then paste {$form->shortcode()} where you want it to show.");
    }

    public function edit(ContactForm $form): View
    {
        $form->load('fields');

        return view('admin.contact.form-edit', [
            'form' => $form,
            'usedOn' => $form->usedOn(),
            'templates' => EmailTemplate::orderBy('name')->get(['id', 'name', 'html']),
        ]);
    }

    /** The Settings tab: name and what people see after sending. */
    public function update(Request $request, ContactForm $form): RedirectResponse
    {
        $data = $request->validateWithBag('settings', [
            'name' => ['required', 'string', 'max:120'],
            'button_label' => ['nullable', 'string', 'max:60'],
            'success_title' => ['nullable', 'string', 'max:160'],
            'success_text' => ['nullable', 'string', 'max:500'],
        ]);

        $form->update($data);
        ActivityLog::record('contact.form.updated', "Changed the form “{$form->name}”");

        return redirect()->to(route('admin.contact.forms.edit', $form).'#settings')->with('status', 'Saved.');
    }

    /** The Emails tab: who gets them, the team's email and the automatic reply. */
    public function emails(Request $request, ContactForm $form): RedirectResponse
    {
        $request->merge(['recipients' => Str::of((string) $request->input('recipients'))->replace([';', "\n", ' '], ',')->explode(',')->map(fn ($email) => trim($email))->filter()->unique()->values()->all()]);
        $data = $request->validateWithBag('emails', [
            'recipients' => ['array', 'max:10'],
            'recipients.*' => ['email', 'max:255'],
            'notify_subject' => ['required', 'string', 'max:200'],
            'notify_body' => ['required', 'string', 'max:10000'],
            'notify_template_id' => ['nullable', Rule::exists('email_templates', 'id')],
            'autoreply_template_id' => ['nullable', Rule::exists('email_templates', 'id')],
            'autoreply' => ['nullable', 'boolean'],
            'autoreply_subject' => ['nullable', 'required_if_accepted:autoreply', 'string', 'max:200'],
            'autoreply_body' => ['nullable', 'required_if_accepted:autoreply', 'string', 'max:10000'],
        ], [
            'recipients.*.email' => '“:input” isn’t an email address.',
            'autoreply_subject.required_if_accepted' => 'The automatic reply needs a subject.',
            'autoreply_body.required_if_accepted' => 'The automatic reply needs some text.',
        ], ['notify_subject' => 'subject', 'notify_body' => 'email text']);

        $form->update([
            ...collect($data)->only(['notify_subject', 'notify_body', 'autoreply_subject', 'autoreply_body'])->all(),
            'notify_template_id' => $data['notify_template_id'] ?? null,
            'autoreply_template_id' => $data['autoreply_template_id'] ?? null,
            'recipients' => implode(', ', $data['recipients']) ?: null,
            'autoreply' => $request->boolean('autoreply'),
        ]);
        ActivityLog::record('contact.form.emails', "Changed the emails for the form “{$form->name}”");

        $to = implode(', ', $form->recipientList() ?: ['nobody yet']);
        $reply = $form->autoreply ? ($form->fields()->where('type', 'email')->where('active', true)->exists()
            ? ' The sender gets the automatic reply.'
            : ' The automatic reply is on, but the form has no email field, so it can’t be sent. Add one on the Fields tab.') : '';

        return redirect()->to(route('admin.contact.forms.edit', $form).'#emails')->with('status', "Saved. New messages go to {$to}.{$reply}");
    }

    public function destroy(ContactForm $form): RedirectResponse
    {
        abort_if($form->isMain(), 422, 'The Contact us form is the one on /contact, so it can’t be deleted.');

        // Its messages stay in the inbox.
        $form->delete();
        ActivityLog::record('contact.form.deleted', "Deleted the form “{$form->name}”");

        return redirect()->route('admin.contact.forms')->with('status', "Deleted “{$form->name}”. Its messages are still in Messages. Pages that had its shortcode now show nothing there.");
    }

    public function storeField(Request $request, ContactForm $form): RedirectResponse
    {
        $field = $form->fields()->create($this->fieldData($request, 'newField'));
        ActivityLog::record('contact.field.created', "Added “{$field->label}” to the form “{$form->name}”");

        return redirect()->to(route('admin.contact.forms.edit', $form).'#fields')->with('status', "Added “{$field->label}”.");
    }

    public function updateField(Request $request, ContactField $field): RedirectResponse
    {
        $field->update($this->fieldData($request, "field{$field->id}"));
        ActivityLog::record('contact.field.updated', "Changed “{$field->label}” on the form “{$field->form?->name}”");

        return redirect()->to(route('admin.contact.forms.edit', $field->contact_form_id).'#field-'.$field->id)->with('status', "Saved “{$field->label}”.");
    }

    /** Swaps the field with the one above or below it, then renumbers the form's fields. */
    public function moveField(Request $request, ContactField $field): RedirectResponse
    {
        $fields = ContactField::where('contact_form_id', $field->contact_form_id)->orderBy('position')->orderBy('id')->get()->values();
        $from = $fields->search(fn (ContactField $other) => $other->is($field));
        $to = $from + ($request->input('direction') === 'up' ? -1 : 1);

        if (isset($fields[$to])) {
            [$fields[$from], $fields[$to]] = [$fields[$to], $fields[$from]];
            $fields->each(fn (ContactField $other, int $i) => $other->update(['position' => $i + 1]));
        }

        return redirect()->to(route('admin.contact.forms.edit', $field->contact_form_id).'#fields');
    }

    public function destroyField(ContactField $field): RedirectResponse
    {
        // Old messages keep their copy of this field's answers.
        $field->delete();
        ActivityLog::record('contact.field.deleted', "Removed “{$field->label}” from the form “{$field->form?->name}”");

        return redirect()->to(route('admin.contact.forms.edit', $field->contact_form_id).'#fields')
            ->with('status', "Removed “{$field->label}”. Messages already sent still show it.");
    }

    private function fieldData(Request $request, string $bag): array
    {
        $request->merge(['options' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $request->input('options_text')))))]);

        $data = $request->validateWithBag($bag, [
            'label' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(ContactField::TYPES))],
            'options' => ['array', 'max:30', Rule::requiredIf($request->input('type') === 'select')],
            'options.*' => ['string', 'max:120'],
            'placeholder' => ['nullable', 'string', 'max:200'],
            'help' => ['nullable', 'string', 'max:300'],
            'required' => ['nullable', 'boolean'],
            'half' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
        ], ['options.required' => 'A dropdown needs at least one choice, one per line.']);

        return [
            ...collect($data)->only(['label', 'type', 'placeholder', 'help'])->all(),
            'options' => $data['type'] === 'select' ? $data['options'] : null,
            'required' => $request->boolean('required'),
            'half' => $request->boolean('half'),
            'active' => $request->boolean('active'),
        ];
    }
}
