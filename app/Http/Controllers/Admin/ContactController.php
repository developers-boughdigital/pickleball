<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ContactField;
use App\Models\ContactMessage;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/** Contact: the messages people send, the form's fields, who gets the emails and how they're sent. */
class ContactController extends Controller
{
    /** Mail settings shown on the form page. Blank means "use the .env value". */
    private const MAIL = ['mail_mailer', 'mail_host', 'mail_port', 'mail_scheme', 'mail_username', 'mail_from_address', 'mail_from_name'];

    public function index(Request $request): View
    {
        $show = in_array($request->query('show'), ['unread', 'failed'], true) ? $request->query('show') : 'all';
        $search = $request->string('search')->trim()->value() ?: null;

        return view('admin.contact.index', [
            'messages' => ContactMessage::query()
                ->when($show === 'unread', fn ($query) => $query->unread())
                ->when($show === 'failed', fn ($query) => $query->whereNotNull('mail_error'))
                ->when($search, fn ($query) => $query->where(fn ($query) => $query->whereLike('name', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")->orWhereLike('fields', "%{$search}%")))
                ->latest()->paginate(25)->withQueryString(),
            'show' => $show,
            'search' => $search,
            'stats' => [
                'total' => ContactMessage::count(),
                'unread' => ContactMessage::unread()->count(),
                'failed' => ContactMessage::whereNotNull('mail_error')->count(),
            ],
        ]);
    }

    public function show(ContactMessage $message): View
    {
        // Opening a message marks it read.
        if (! $message->read_at) {
            $message->update(['read_at' => now()]);
        }

        return view('admin.contact.show', ['message' => $message->load('user')]);
    }

    public function unread(ContactMessage $message): RedirectResponse
    {
        $message->update(['read_at' => null]);

        return redirect()->route('admin.contact')->with('status', 'Marked as unread.');
    }

    public function resend(ContactMessage $message): RedirectResponse
    {
        $sent = $message->deliver();

        return back()->with($sent ? 'status' : 'error', $sent
            ? 'Email sent to '.implode(', ', ContactMessage::recipients()).'.'
            : 'The email still didn’t send: '.$message->mail_error);
    }

    public function destroy(ContactMessage $message): RedirectResponse
    {
        $message->delete();
        ActivityLog::record('contact.message.deleted', 'Deleted a contact message'.($message->name ? " from {$message->name}" : ''));

        return redirect()->route('admin.contact')->with('status', 'Message deleted.');
    }

    public function form(): View
    {
        $saved = Setting::whereIn('key', [...self::MAIL, 'mail_password'])->pluck('value', 'key');

        return view('admin.contact.form', [
            'fields' => ContactField::orderBy('position')->orderBy('id')->get(),
            'recipients' => (string) Setting::find(ContactMessage::RECIPIENTS)?->value,
            'fallback' => config('mail.from.address'),
            // What's in use now, and which of those came from the dashboard rather than .env.
            'mail' => collect(self::MAIL)->mapWithKeys(fn (string $key) => [$key => config(Setting::CONFIG[$key])])->all(),
            'savedMail' => $saved->keys()->all(),
            'hasPassword' => filled(config('mail.mailers.smtp.password')),
        ]);
    }

    public function storeField(Request $request): RedirectResponse
    {
        $field = ContactField::create($this->fieldData($request, 'newField'));
        ActivityLog::record('contact.field.created', "Added “{$field->label}” to the contact form");

        return redirect()->to(route('admin.contact.form').'#fields')->with('status', "Added “{$field->label}”.");
    }

    public function updateField(Request $request, ContactField $field): RedirectResponse
    {
        $field->update($this->fieldData($request, "field{$field->id}"));
        ActivityLog::record('contact.field.updated', "Changed “{$field->label}” on the contact form");

        return redirect()->to(route('admin.contact.form').'#field-'.$field->id)->with('status', "Saved “{$field->label}”.");
    }

    /** Swaps the field with the one above or below it, then renumbers them all. */
    public function moveField(Request $request, ContactField $field): RedirectResponse
    {
        $fields = ContactField::orderBy('position')->orderBy('id')->get()->values();
        $from = $fields->search(fn (ContactField $other) => $other->is($field));
        $to = $from + ($request->input('direction') === 'up' ? -1 : 1);

        if (isset($fields[$to])) {
            [$fields[$from], $fields[$to]] = [$fields[$to], $fields[$from]];
            $fields->each(fn (ContactField $other, int $i) => $other->update(['position' => $i + 1]));
        }

        return redirect()->to(route('admin.contact.form').'#fields');
    }

    public function destroyField(ContactField $field): RedirectResponse
    {
        // Old messages keep their copy of this field's answers.
        $field->delete();
        ActivityLog::record('contact.field.deleted', "Removed “{$field->label}” from the contact form");

        return redirect()->to(route('admin.contact.form').'#fields')->with('status', "Removed “{$field->label}”. Messages already sent still show it.");
    }

    public function recipients(Request $request): RedirectResponse
    {
        $request->merge(['recipients' => Str::of((string) $request->input('recipients'))->replace([';', "\n", ' '], ',')->explode(',')->map(fn ($email) => trim($email))->filter()->unique()->values()->all()]);
        $data = $request->validate(['recipients' => ['array', 'max:10'], 'recipients.*' => ['email', 'max:255']], ['recipients.*.email' => '“:input” isn’t an email address.']);

        Setting::put([ContactMessage::RECIPIENTS => implode(', ', $data['recipients']) ?: null]);
        ActivityLog::record('contact.recipients', 'Changed who gets contact form emails', changes: ['recipients' => ['from' => null, 'to' => implode(', ', $data['recipients'])]]);

        return redirect()->to(route('admin.contact.form').'#recipients')->with('status', 'Saved. New messages go to '.implode(', ', ContactMessage::recipients() ?: ['nobody yet']).'.');
    }

    /** Blank fields go back to the .env value; a blank password keeps the saved one. */
    public function mail(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mail_mailer' => ['nullable', Rule::in(['smtp', 'log'])],
            'mail_host' => ['nullable', 'string', 'max:255', 'required_if:mail_mailer,smtp'],
            'mail_port' => ['nullable', 'integer', 'between:1,65535', 'required_if:mail_mailer,smtp'],
            'mail_scheme' => ['nullable', Rule::in(['smtp', 'smtps'])],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'remove_password' => ['nullable', 'boolean'],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:100'],
        ], [], ['mail_host' => 'server', 'mail_port' => 'port', 'mail_from_address' => 'from address']);

        $put = [];
        $forget = [];
        foreach (self::MAIL as $key) {
            filled($data[$key] ?? null) ? $put[$key] = (string) $data[$key] : $forget[] = $key;
        }
        if ($request->boolean('remove_password')) {
            $forget[] = 'mail_password';
        } elseif (filled($data['mail_password'] ?? null)) {
            $put['mail_password'] = $data['mail_password'];
        }

        Setting::put($put);
        Setting::whereIn('key', $forget)->delete();
        ActivityLog::record('settings.mail', 'Changed how the site sends email', changes: collect($put)->except('mail_password')
            ->map(fn ($value) => ['from' => null, 'to' => $value])->all() ?: null);

        return redirect()->to(route('admin.contact.form').'#mail')->with('status', 'Email settings saved. Send a check email to make sure they work.');
    }

    /** Sends a short email to whoever pressed the button, with the settings in use now. */
    public function testMail(Request $request): RedirectResponse
    {
        Setting::applyToConfig();
        Mail::forgetMailers();

        try {
            Mail::raw("This is a test from {$request->getHost()}. If you can read it, the site can send email.", function ($mail) use ($request) {
                $mail->to($request->user()->email)->subject('Email settings check from '.config('app.name'));
            });
        } catch (Throwable $e) {
            return redirect()->to(route('admin.contact.form').'#mail')->with('error', 'The check email didn’t send: '.Str::limit($e->getMessage(), 300));
        }

        return redirect()->to(route('admin.contact.form').'#mail')->with('status', config('mail.default') === 'log'
            ? 'Test written to the log file only. Choose “Send real email (SMTP)” to send it for real.'
            : "Check email sent to {$request->user()->email}. Check your inbox (and spam).");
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
