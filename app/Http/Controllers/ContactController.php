<?php

namespace App\Http\Controllers;

use App\Models\ContactField;
use App\Models\ContactForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * /contact shows the "Contact us" form; every form, wherever its shortcode puts it, sends here.
 * After sending, the visitor goes back to the page they were on, scrolled to the form.
 */
class ContactController extends Controller
{
    public function show(): View
    {
        return view('contact.index', ['form' => ContactForm::main()?->load('fields')]);
    }

    /** POST /contact, from pages still open since before forms had their own address. */
    public function sendMain(Request $request): RedirectResponse
    {
        return $this->send($request, ContactForm::main() ?? abort(404));
    }

    public function send(Request $request, ContactForm $form): RedirectResponse
    {
        $back = $this->backTo($request, $form);

        // Bots fill every field; people never see this one.
        if (filled($request->input('website'))) {
            return redirect()->to($back)->with('form_sent', $form->key);
        }

        $fields = $form->fields()->shown()->get();
        // Labels are written by the team, so the messages don't repeat them back ("The what's it about? field...").
        $validator = Validator::make(
            $request->all(),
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
        if ($validator->fails()) {
            // Each form has its own error bag, so a second form on the page stays clean.
            return redirect()->to($back)->withErrors($validator, $form->key)->withInput();
        }

        $answers = $fields->map(fn (ContactField $field) => [
            'key' => $field->key,
            'label' => $field->label,
            'type' => $field->type,
            'value' => $field->display($request->input("fields.{$field->key}")),
        ]);
        // The "name" field (if the form has one) and the first email field say who wrote in.
        $name = $answers->firstWhere('key', 'name')['value'] ?? '';
        $email = $answers->firstWhere('type', 'email')['value'] ?? '';

        $message = $form->messages()->create([
            'fields' => $answers->all(),
            'name' => $name !== '' ? $name : null,
            'email' => $email !== '' ? $email : null,
            'page' => strtok($back, '#'),
            'user_id' => $request->user()?->id,
            'ip_hash' => hash('sha256', $request->ip().config('app.key')),
        ]);
        $message->setRelation('form', $form);
        $message->deliver();
        $message->sendAutoReply();

        return redirect()->to($back)->with('form_sent', $form->key);
    }

    /** The page the form was on (only ever this site), scrolled to the form. */
    private function backTo(Request $request, ContactForm $form): string
    {
        $previous = (string) $request->headers->get('referer');
        $sameSite = $previous !== '' && parse_url($previous, PHP_URL_HOST) === $request->getHost();
        $page = $sameSite ? strtok($previous, '#') : ($form->isMain() ? route('contact') : url('/'));

        return $page.'#form-'.$form->key;
    }
}
