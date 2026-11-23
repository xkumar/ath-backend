<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Departure;
use App\Models\Payment;
use App\Payments\CheckoutService;
use App\Payments\Pricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    private function rules(): array
    {
        return [
            'departure_id' => ['required', 'integer', 'exists:departures,id'],
            'pax' => ['required', 'integer', 'min:1', 'max:14'],
            'addons' => ['nullable', 'array'],
            'addons.*.id' => ['required', 'integer'],
            'addons.*.qty' => ['required', 'integer', 'min:0', 'max:20'],
            'promo_code' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** The price for a choice of departure, group size, add-ons and promo code. The page shows this, it never works prices out itself. */
    public function quote(Request $request): JsonResponse
    {
        $d = $request->validate($this->rules());
        $departure = Departure::with('trip.destination')->findOrFail($d['departure_id']);
        $q = Pricing::quote($departure, (int) $d['pax'], collect($d['addons'] ?? [])->pluck('qty', 'id')->all(), $d['promo_code'] ?? null);

        return response()->json(['quote' => $q->toArray()]);
    }

    /** Creates the booking and returns where to send the customer to pay. */
    public function store(Request $request, CheckoutService $checkout): JsonResponse
    {
        $d = $request->validate($this->rules() + [
            'travelers' => ['required', 'array', 'min:1', 'max:14'],
            'travelers.*.name' => ['required', 'string', 'min:2', 'max:120', 'regex:/\p{L}/u'],
            'travelers.*.email' => ['required', 'email:rfc', 'max:190'],
            'travelers.*.gender' => ['required', 'in:Female,Male,Other,Prefer not to say'],
            'travelers.*.date_of_birth' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'travelers.*.phone' => ['required', 'string', 'min:6', 'max:40'],
            'travelers.*.nationality' => ['required', 'string', 'max:80'],
            'travelers.*.passport_number' => ['required', 'regex:/^[A-Za-z0-9]{5,20}$/'],
            'source' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['accepted'],
        ]);
        if (count($d['travelers']) !== (int) $d['pax']) {
            return response()->json(['message' => 'The number of travelers does not match.', 'errors' => ['travelers' => ['Enter the details of every traveler.']]], 422);
        }
        $r = $checkout->start($d, $request->ip());

        return response()->json(['booking' => $r['booking']->reference, 'payment' => $r['payment']->reference, 'pay_url' => $r['url'], 'pay_now_cents' => $r['payment']->total_cents], 201);
    }

    /** Lets the thank-you page show the real result. Only the references, never personal details. */
    public function status(string $reference, \App\Payments\Gateway $gateway, \App\Payments\PaymentProcessor $processor): JsonResponse
    {
        $p = Payment::where('reference', $reference)->with('booking')->firstOrFail();

        // The customer is back from the bank's page. If the bank's own notification has not reached us yet, ask the bank now
        // (at most every 8 seconds for a payment), so the result shows within seconds. The bank's answer, not the customer's redirect, decides.
        if ($p->status === 'initiated' && $p->provider === 'hbl' && $gateway->name() === 'hbl' && (! $p->last_inquiry_at || $p->last_inquiry_at->lt(now()->subSeconds(8)))) {
            $p->update(['last_inquiry_at' => now()]);
            try {
                $processor->apply($gateway->inquire($p), 'inquiry');
                $p->refresh();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'payment' => $p->status, 'kind' => $p->kind, 'purpose' => $p->kind === 'pay_page' ? $p->purpose : null, 'failure_reason' => $p->failure_reason, 'booking' => $p->booking?->reference, 'trip' => $p->booking?->snapshot['trip'] ?? null, 'trip_slug' => $p->booking?->snapshot['trip_slug'] ?? null,
            'paid_cents' => $p->status === 'captured' ? $p->total_cents : 0, 'currency' => $p->currency,
        ]);
    }
}
