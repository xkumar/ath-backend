<?php

namespace App\Http\Controllers\Api;

use App\Forms\SpamGuard;
use App\Http\Controllers\Controller;
use App\Payments\CustomPayment;
use App\Payments\Pricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The public /pay/ page: what the form needs, and the payment it creates. */
class PayController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => [
            'trips' => CustomPayment::trips(),
            'fee_percent' => Pricing::feePercent(),
            'min' => CustomPayment::minUsd(),
            'max' => CustomPayment::maxUsd(),
            'turnstile_site_key' => filled(config('services.turnstile.secret')) ? config('services.turnstile.site_key') : null,
        ]]);
    }

    public function store(Request $request, CustomPayment $pay): JsonResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120', 'regex:/\p{L}/u'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'paying_for' => ['required', 'string', 'max:20'],
            'other_text' => ['nullable', 'required_if:paying_for,other', 'string', 'max:300'],
            'amount' => ['required', 'numeric', 'min:'.CustomPayment::minUsd(), 'max:'.CustomPayment::maxUsd()],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ], [
            'other_text.required_if' => 'Please tell us what you are paying for.',
            'amount.min' => 'The smallest payment is USD '.CustomPayment::minUsd().'.',
            'amount.max' => 'The largest payment on this page is USD '.CustomPayment::maxUsd().'. Please contact us for a bigger one.',
        ]);
        if (filled(config('services.turnstile.secret')) && ! SpamGuard::verifyTurnstile($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages(['turnstile' => ['Please confirm that you are not a robot and try again.']]);
        }
        $r = $pay->start($d);

        return response()->json([
            'payment' => $r['payment']->reference, 'pay_url' => $r['url'],
            'amount_cents' => $r['payment']->amount_cents, 'fee_cents' => $r['payment']->fee_cents, 'total_cents' => $r['payment']->total_cents,
        ], 201);
    }
}
