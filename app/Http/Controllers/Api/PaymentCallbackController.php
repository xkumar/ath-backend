<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Payments\Gateway;
use App\Payments\InvalidCallback;
use App\Payments\PaymentProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The bank's server-to-server callback. It is the only thing that marks a payment paid; the customer's redirect never does. */
class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request, Gateway $gateway, PaymentProcessor $processor): Response
    {
        try {
            $result = $gateway->parseCallback($request);
        } catch (InvalidCallback $e) {
            // keep a record of the rejected call (without trusting any of its content), then refuse it
            $p = Payment::where('reference', (string) ($request->input('reference') ?? $request->input('orderNo')))->first();
            $p?->logs()->create(['direction' => 'callback', 'http_status' => 400, 'payload' => ['rejected' => $e->getMessage()]]);

            return response('invalid', 400);
        }
        $processor->apply($result, 'callback');

        return response('ok', 200);
    }
}
