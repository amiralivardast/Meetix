<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Booking\CompleteMockPayment;
use App\Actions\V1\Booking\CreateMockPayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Booking\SimulateMockPaymentRequest;
use App\Http\Requests\Api\V1\Booking\StoreMockPaymentRequest;
use App\Http\Resources\Api\V1\PaymentResource;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;

class PaymentController extends Controller
{
    public function store(StoreMockPaymentRequest $request, Booking $booking, CreateMockPayment $action): JsonResponse
    {
        $payment = $action->execute($booking);

        return (new PaymentResource($payment->load('booking')))->response()->setStatusCode(201);
    }

    public function simulate(
        SimulateMockPaymentRequest $request,
        Booking $booking,
        Payment $payment,
        CompleteMockPayment $action
    ): PaymentResource {
        $payment = $action->execute($booking, $payment, $request->boolean('succeeds'));

        return new PaymentResource($payment->load('booking'));
    }
}
