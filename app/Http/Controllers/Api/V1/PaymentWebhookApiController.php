<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\TransactionResource;
use App\Services\Payment\ParkingPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookApiController extends Controller
{
    public function __construct(
        protected ParkingPaymentService $paymentService,
    ) {}

    public function handle(Request $request, string $provider): JsonResponse
    {
        $rawBody = $request->getContent();
        $payload = $request->all();

        $signature = $request->header('X-NusaPark-Signature')
            ?? $request->header('X-Webhook-Signature');

        $result = $this->paymentService->handleWebhook(
            $provider,
            $rawBody,
            $payload,
            $signature,
            $request->headers->all()
        );

        $response = [
            'status' => $result['status'],
            'message' => $result['message'],
            'duplicate' => $result['duplicate'],
        ];

        if ($result['payment']) {
            $response['data'] = [
                'payment' => (new PaymentResource($result['payment']))->resolve($request),
                'transaction' => $result['transaction']
                    ? (new TransactionResource($result['transaction']))->resolve($request)
                    : null,
            ];
        }

        return response()->json($response, $result['http_status']);
    }
}
