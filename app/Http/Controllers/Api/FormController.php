<?php

namespace App\Http\Controllers\Api;

use App\Forms\FormSubmitter;
use App\Forms\SpamGuard;
use App\Http\Controllers\Controller;
use App\Models\Form;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public form endpoints used by the Next.js site. Nothing secret leaves here. */
class FormController extends Controller
{
    private function form(string $slug): Form
    {
        return Form::where('slug', $slug)->where('is_active', true)->firstOrFail();
    }

    public function show(string $slug): JsonResponse
    {
        $form = $this->form($slug);

        return response()->json(['data' => [
            'name' => $form->name,
            'slug' => $form->slug,
            'description' => $form->description,
            'fields' => $form->fields,
            'settings' => [
                'submit_label' => $form->setting('submit_label', 'Submit'),
                'success_title' => $form->setting('success_title', 'Thank you'),
                'success_message' => $form->setting('success_message', 'We have received your message and will reply soon.'),
                'turnstile_site_key' => SpamGuard::turnstileEnabled($form) ? config('services.turnstile.site_key') : null,
                'honeypot' => SpamGuard::HONEYPOT,
            ],
        ]]);
    }

    /** A signed timestamp: bots that post without opening the form (or instantly) are caught by it. */
    public function session(string $slug): JsonResponse
    {
        return response()->json(['token' => SpamGuard::issueToken($this->form($slug))]);
    }

    public function submit(string $slug, Request $request, FormSubmitter $submitter): JsonResponse
    {
        $form = $this->form($slug);
        $result = $submitter->submit($form, $request);   // validation errors become a 422 response

        // Bots get the same friendly answer as people, so they learn nothing about why they were blocked.
        $sub = $result['submission'];
        $say = fn (string $t) => $sub ? \App\Forms\MergeTags::render($t, $sub) : $t;

        return response()->json([
            'ok' => true,
            'title' => $say($form->setting('success_title', 'Thank you')),
            'message' => $say($form->setting('success_message', 'We have received your message and will reply soon.')),
            'reference' => $sub ? 'ATH-'.$sub->id : null,
        ]);
    }
}
