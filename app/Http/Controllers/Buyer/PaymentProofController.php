<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** B-07: a buyer opens the proof of a payment on their own order; anyone else's is 403. */
class PaymentProofController extends Controller
{
    public function __invoke(Payment $payment): StreamedResponse
    {
        Gate::authorize('viewProof', $payment);

        return PaymentController::proofResponse($payment);
    }
}
