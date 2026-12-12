<?php

namespace App\Http\Controllers;

use App\Models\ContactField;
use App\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** /contact: a form built from the fields set up in Contact > Form and email. */
class ContactController extends Controller
{
    public function show(Request $request): View
    {
        return view('contact.index', [
            'fields' => ContactField::shown()->get(),
            'user' => $request->user(),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        // Bots fill every field; people never see this one.
        if (filled($request->input('website'))) {
            return redirect()->route('contact')->with('contact_sent', true);
        }

        $fields = ContactField::shown()->get();
        // Labels are written by the team, so the messages don't repeat them back ("The what's it about? field...").
        $request->validate(
            $fields->mapWithKeys(fn (ContactField $field) => ["fields.{$field->key}" => $field->rules()])->all(),
            [
                ...$fields->where('type', 'select')->mapWithKeys(fn (ContactField $field) => ["fields.{$field->key}.required" => 'Please choose one.'])->all(),
                'fields.*.required' => 'Please fill this in.',
                'fields.*.accepted' => 'Tick this box to send.',
                'fields.*.email' => 'Enter a full email address, with an @ and a domain.',
                'fields.*.regex' => 'Enter a phone number, like 0400 000 000.',
                'fields.*.in' => 'Please choose one from the list.',
                'fields.*.max' => 'That’s too long. Please keep it under :max characters.',
            ],
        );

        $answers = $fields->map(fn (ContactField $field) => [
            'key' => $field->key,
            'label' => $field->label,
            'type' => $field->type,
            'value' => $field->display($request->input("fields.{$field->key}")),
        ]);
        // The "name" field (if the form still has one) and the first email field say who wrote in.
        $name = $answers->firstWhere('key', 'name')['value'] ?? '';
        $email = $answers->firstWhere('type', 'email')['value'] ?? '';

        $message = ContactMessage::create([
            'fields' => $answers->all(),
            'name' => $name !== '' ? $name : null,
            'email' => $email !== '' ? $email : null,
            'user_id' => $request->user()?->id,
            'ip_hash' => hash('sha256', $request->ip().config('app.key')),
        ]);
        $message->deliver();

        return redirect()->route('contact')->with('contact_sent', true);
    }
}
