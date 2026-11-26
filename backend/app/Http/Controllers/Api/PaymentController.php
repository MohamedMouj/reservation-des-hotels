<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentActionResult;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    public function process(
        Request $request,
        Payment $payment,
        PaymentService $payments
    ): JsonResponse {
        $result = $payments->processForClient($payment, (int) $request->user()->id);

        if ($result === PaymentActionResult::NOT_OWNER) {
            return response()->json(['message' => 'Paiement introuvable.'], Response::HTTP_NOT_FOUND);
        }

        if ($result instanceof PaymentActionResult) {
            return response()->json([
                'message' => 'Ce paiement ne peut pas être traité dans son état actuel.',
            ], Response::HTTP_CONFLICT);
        }

        return response()->json([
            'message' => 'Paiement de démonstration enregistré; aucun paiement réel effectué.',
            'payment' => $result,
        ]);
    }

    public function refund(
        Request $request,
        Payment $payment,
        PaymentService $payments
    ): JsonResponse {
        $clientId = $request->user()->role === User::ROLE_CLIENT
            ? (int) $request->user()->id
            : null;
        $result = $payments->refundForActor($payment, $clientId);

        if ($result === PaymentActionResult::NOT_OWNER) {
            return response()->json(['message' => 'Paiement introuvable.'], Response::HTTP_NOT_FOUND);
        }

        if ($result === PaymentActionResult::RESERVATION_NOT_CANCELLED) {
            return response()->json([
                'message' => 'La réservation doit être annulée avant le remboursement.',
            ], Response::HTTP_CONFLICT);
        }

        if ($result instanceof PaymentActionResult) {
            return response()->json([
                'message' => 'Ce paiement ne peut pas être remboursé dans son état actuel.',
            ], Response::HTTP_CONFLICT);
        }

        return response()->json([
            'message' => 'Remboursement de démonstration enregistré; aucun remboursement réel effectué.',
            'payment' => $result,
        ]);
    }
}
