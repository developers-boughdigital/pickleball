<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\Setting;
use App\Support\MailProviders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Contact: the messages people send through the forms, and the email provider the site sends
 * with. The forms themselves (fields, emails, shortcodes) are in ContactFormController.
 */
class ContactController extends Controller
{
    /** Mail settings shown on the form page. Blank means "use the .env value". */
    private const MAIL = ['mail_mailer', 'mail_host', 'mail_port', 'mail_scheme', 'mail_username', 'mail_from_address', 'mail_from_name'];

    public function index(Request $request): View
    {
        $show = in_array($request->query('show'), ['unread', 'failed'], true) ? $request->query('show') : 'all';
        $search = $request->string('search')->trim()->value() ?: null;
        $forms = ContactForm::ordered()->get(['id', 'key', 'name']);
        $form = $forms->firstWhere('key', $request->query('form'));

        return view('admin.contact.index', [
            'messages' => ContactMessage::query()->with('form:id,name')
                ->when($form, fn ($query) => $query->where('contact_form_id', $form->id))
                ->when($show === 'unread', fn ($query) => $query->unread())
                ->when($show === 'failed', fn ($query) => $query->whereNotNull('mail_error'))
                ->when($search, fn ($query) => $query->where(fn ($query) => $query->whereLike('name', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")->orWhereLike('fields', "%{$search}%")))
                ->latest()->paginate(25)->withQueryString(),
            'show' => $show,
            'search' => $search,
            'forms' => $forms,
            'form' => $form,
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

        return view('admin.contact.show', ['message' => $message->load('user', 'form')]);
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
            ? 'Email sent to '.implode(', ', $message->recipients()).'.'
            : 'The email still didn’t send: '.$message->mail_error);
    }

    public function destroy(ContactMessage $message): RedirectResponse
    {
        $message->delete();
        ActivityLog::record('contact.message.deleted', 'Deleted a contact message'.($message->name ? " from {$message->name}" : ''));

        return redirect()->route('admin.contact')->with('status', 'Message deleted.');
    }

    /** Contact > Email provider: how every email from the site goes out. */
    public function email(): View
    {
        $saved = Setting::whereIn('key', [...self::MAIL, 'mail_password', MailProviders::SETTING])->pluck('value', 'key');
        $mail = collect(self::MAIL)->mapWithKeys(fn (string $key) => [$key => config(Setting::CONFIG[$key])])->all();

        return view('admin.contact.email', [
            // What's in use now, and which of those came from the dashboard rather than .env.
            'mail' => $mail,
            'savedMail' => $saved->keys()->all(),
            'hasPassword' => filled(config('mail.mailers.smtp.password')),
            'provider' => MailProviders::current($saved[MailProviders::SETTING] ?? null, $mail['mail_mailer'], $mail['mail_host']),
            'providers' => MailProviders::ALL,
        ]);
    }

    /** Blank fields go back to the .env value; a blank password keeps the saved one. */
    public function mail(Request $request): RedirectResponse
    {
        // Picking a provider decides the sending: "log" writes to the log file, the rest send by SMTP.
        $provider = $request->input('mail_provider');
        if ($request->has('mail_provider')) {
            $request->merge(['mail_mailer' => match (true) {
                blank($provider) => null,
                $provider === 'log' => 'log',
                default => 'smtp',
            }]);
        }

        $data = $request->validate([
            'mail_provider' => ['nullable', Rule::in(['log', ...array_keys(MailProviders::ALL)])],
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

        if (filled($data['mail_provider'] ?? null)) {
            $put[MailProviders::SETTING] = $data['mail_provider'];
        } elseif ($request->has('mail_provider')) {
            $forget[] = MailProviders::SETTING;
        }

        Setting::put($put);
        Setting::whereIn('key', $forget)->delete();
        ActivityLog::record('settings.mail', 'Changed how the site sends email', changes: collect($put)->except('mail_password')
            ->map(fn ($value) => ['from' => null, 'to' => $value])->all() ?: null);

        return redirect()->to(route('admin.contact.email'))->with('status', 'Email settings saved. Send a check email to make sure they work.');
    }

    /** Sends a short email to whoever pressed the button, with the settings in use now. */
    public function testMail(Request $request): RedirectResponse
    {
        Setting::applyToConfig();
        Mail::forgetMailers();

        try {
            Mail::raw("This is a check email from {$request->getHost()}. If you can read it, the site can send email.", function ($mail) use ($request) {
                $mail->to($request->user()->email)->subject('Email settings check from '.config('app.name'));
            });
        } catch (Throwable $e) {
            return redirect()->to(route('admin.contact.email'))->with('error', 'The check email didn’t send: '.Str::limit($e->getMessage(), 300));
        }

        return redirect()->to(route('admin.contact.email'))->with('status', config('mail.default') === 'log'
            ? 'Written to the log file only, because sending is set to “Don’t send yet”. Pick your email provider to send for real.'
            : "Check email sent to {$request->user()->email}. Check your inbox (and spam).");
    }
}
