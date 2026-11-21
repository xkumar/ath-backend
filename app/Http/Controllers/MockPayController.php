<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Payments\GatewayResult;
use App\Payments\MockGateway;
use App\Payments\PaymentProcessor;
use Illuminate\Http\Request;

/** A stand-in for the bank's payment page, only while PAYMENT_GATEWAY=mock. */
class MockPayController extends Controller
{
    public function show(string $reference)
    {
        $p = Payment::where('reference', $reference)->with('booking')->firstOrFail();
        abort_unless(config('payments.gateway') === 'mock' && ! app()->isProduction(), 404);

        return view('mock-pay', ['p' => $p]);
    }

    public function decide(Request $request, string $reference, PaymentProcessor $processor)
    {
        abort_unless(config('payments.gateway') === 'mock' && ! app()->isProduction(), 404);
        $p = Payment::where('reference', $reference)->firstOrFail();
        $status = in_array($request->input('outcome'), ['paid', 'failed', 'cancelled'], true) ? $request->input('outcome') : 'failed';

        // what the real bank does: tell our server first (signed), then send the customer back
        $p->update(['provider_data' => ($p->provider_data ?? []) + ['mock_outcome' => $status]]);
        $amount = $p->total_cents;
        $processor->apply(app(MockGateway::class)->parseCallback(new Request([
            'reference' => $reference, 'status' => $status, 'amount_cents' => $amount, 'reason' => $status === 'failed' ? 'Card declined' : null,
            'signature' => MockGateway::sign($reference, $status, $amount),
        ])), 'callback');

        $front = rtrim(config('services.frontend.url'), '/');

        return redirect($front.'/booking/result/?ref='.$reference);
    }
}
