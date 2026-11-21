<?php

namespace App\Forms;

use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Trip;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class FormSubmitter
{
    /**
     * @return array{submission: ?FormSubmission, spam: bool, duplicate: bool}
     *
     * @throws ValidationException when the answers are wrong, the session has expired or the "I am human" check failed
     */
    public function submit(Form $form, Request $request): array
    {
        $fields = collect($form->fields);
        $input = (array) $request->input('data', []);
        $context = (array) $request->input('context', []);

        // fill hidden fields from the page context before validating
        foreach ($fields->where('type', 'hidden') as $f) {
            $input[$f['name']] = match ($f['prefill'] ?? null) {
                'trip_title' => $context['trip_title'] ?? '',
                'trip_slug' => $context['trip_slug'] ?? '',
                'page_url' => $context['page_url'] ?? '',
                default => $input[$f['name']] ?? '',
            };
        }

        $rules = [];
        $names = [];
        foreach ($fields as $f) {
            $rules['data.'.$f['name']] = FieldTypes::rules($f);
            if ($item = FieldTypes::itemRules($f)) {
                $rules['data.'.$f['name'].'.*'] = $item;
            }
            $names['data.'.$f['name']] = mb_strtolower($f['label']);
        }
        $request->merge(['data' => $input]);
        Validator::make($request->all(), $rules, [], $names)->validate();

        // ---- spam layers ----
        $reason = null;
        if (filled($request->input(SpamGuard::HONEYPOT))) {
            $reason = 'honeypot field was filled in';
        }

        if ($form->setting('time_check', true)) {
            $token = SpamGuard::checkToken($form, $request->input('_t'));
            if ($token['expired']) {
                throw ValidationException::withMessages(['form' => ['This form was open for too long. Please reload the page and try again.']]);
            }
            $reason ??= $token['reason'];
        }

        if (SpamGuard::turnstileEnabled($form) && ! SpamGuard::verifyTurnstile($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages(['turnstile' => ['Please confirm that you are not a robot and try again.']]);
        }

        $texts = $fields->whereIn('type', ['text', 'textarea'])->map(fn ($f) => (string) ($input[$f['name']] ?? ''))->all();
        $reason ??= SpamGuard::contentReason($form, $texts);

        // ---- build the entry ----
        $snapshot = $fields->map(fn ($f) => [
            'name' => $f['name'], 'label' => $f['label'], 'type' => $f['type'],
            'value' => $input[$f['name']] ?? null, 'display' => FieldTypes::display($f, $input[$f['name']] ?? null),
        ])->values()->all();

        $pick = fn (string $role, array $types = []) => optional(
            $fields->firstWhere('role', $role) ?? ($types ? $fields->first(fn ($f) => in_array($f['type'], $types, true)) : null)
        )['name'] ?? null;
        $col = fn (?string $name) => $name ? (string) ($input[$name] ?? '') : null;
        $email = $col($pick('email', ['email']));

        // the same person sending the same text twice within 10 minutes is a double click, not a new inquiry
        // MySQL keeps JSON keys in its own order, so compare with the keys sorted
        $normalise = fn ($a) => md5(json_encode(collect($a)->sortKeys()->all()));
        $fingerprint = $normalise($input);
        $dup = FormSubmission::where('form_id', $form->id)->where('email', $email)->where('created_at', '>=', now()->subMinutes(10))->get()
            ->first(fn ($s) => $normalise($s->payload) === $fingerprint);
        if ($dup) {
            return ['submission' => $dup, 'spam' => false, 'duplicate' => true];
        }

        $tripSlug = $context['trip_slug'] ?? null;
        $submission = FormSubmission::create([
            'form_id' => $form->id,
            'type' => $form->slug,
            'name' => $col($pick('name')),
            'email' => $email,
            'phone' => $col($pick('phone', ['tel'])),
            'country' => $col($pick('country')),
            'trip_id' => $tripSlug ? Trip::where('slug', $tripSlug)->value('id') : null,
            'payload' => $input,
            'fields' => $snapshot,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'source_url' => mb_substr((string) ($context['page_url'] ?? ''), 0, 500),
            'status' => $reason ? 'spam' : 'new',
            'is_spam' => (bool) $reason,
            'spam_reason' => $reason,
        ]);

        if (! $reason) {
            FormMailer::sendFor($submission);
        }

        return ['submission' => $submission, 'spam' => (bool) $reason, 'duplicate' => false];
    }
}
