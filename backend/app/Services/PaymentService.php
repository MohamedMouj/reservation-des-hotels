<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PaymentService
{
    public function processForClient(Payment $payment, int $userId): Payment|PaymentActionResult
    {
        return DB::transaction(function () use ($payment, $userId) {
            $reservation = Reservation::query()
                ->whereKey($payment->reservation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $reservation->user_id !== $userId) {
                return PaymentActionResult::NOT_OWNER;
            }

            if ($reservation->statut !== Reservation::STATUS_CONFIRMED) {
                return PaymentActionResult::RESERVATION_NOT_CONFIRMED;
            }

            if (! $lockedPayment->processPayment()) {
                return PaymentActionResult::INVALID_PAYMENT;
            }

            return $lockedPayment;
        });
    }

    public function refundForActor(Payment $payment, ?int $clientId): Payment|PaymentActionResult
    {
        return DB::transaction(function () use ($payment, $clientId) {
            $reservation = Reservation::query()
                ->whereKey($payment->reservation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($clientId !== null && (int) $reservation->user_id !== $clientId) {
                return PaymentActionResult::NOT_OWNER;
            }

            if ($reservation->statut !== Reservation::STATUS_CANCELLED) {
                return PaymentActionResult::RESERVATION_NOT_CANCELLED;
            }

            if (! $lockedPayment->refund()) {
                return PaymentActionResult::INVALID_PAYMENT;
            }

            return $lockedPayment;
        });
    }

    public function processBookingPayment(Payment $payment): void
    {
        if (! $payment->processPayment()) {
            throw new RuntimeException('Impossible d’enregistrer le paiement de démonstration.');
        }
    }

    public function refundForCancelledReservation(Reservation $reservation): void
    {
        $payment = $reservation->payment()->lockForUpdate()->first();

        if (
            $payment
            && $payment->payment_method === Payment::METHOD_DEMO
            && $payment->payment_status === Payment::STATUS_DEMO_PAID
            && ! $payment->refund()
        ) {
            throw new RuntimeException('Impossible de mettre à jour le statut de remboursement.');
        }
    }
}
