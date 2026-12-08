<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingSessionResource;
use App\Http\Resources\ParkingTicketResource;
use App\Services\Parking\ParkingPricingEngine;
use App\Services\Parking\ParkingTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ParkingTicketApiController extends Controller
{
    public function __construct(
        protected ParkingTicketService $ticketService,
        protected ParkingPricingEngine $pricingEngine,
    ) {}

    public function validateTicket(Request $request, string $token): JsonResponse
    {
        $result = $this->ticketService->validateToken($token, $request->user());

        if (! $result['valid']) {
            return response()->json([
                'status' => 'error',
                'valid' => false,
                'reason_code' => $result['reason_code'],
                'message' => $result['message'],
            ], 422);
        }

        $session = $result['session'];
        $estimate = $this->pricingEngine->estimate($session);

        return response()->json([
            'status' => 'success',
            'valid' => true,
            'reason_code' => $result['reason_code'],
            'message' => $result['message'],
            'data' => [
                'ticket' => (new ParkingTicketResource($result['ticket']))->resolve($request),
                'session' => (new ParkingSessionResource($session))->resolve($request),
                'estimate' => $estimate,
            ],
        ]);
    }
}
