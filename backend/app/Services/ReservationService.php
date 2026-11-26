<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReservationService
{
    public function __construct(
        private readonly RoomAvailabilityService $availability,
        private readonly PaymentService $payments
    ) {}

    public function create(User $user, array $validated): Reservation|ReservationActionResult
    {
        return DB::transaction(function () use ($user, $validated) {
            $room = Room::with('hotel')
                ->whereKey($validated['room_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->availability->estDisponiblePourDates(
                $room->id,
                $validated['date_arrivee'],
                $validated['date_depart'],
                (int) $validated['nombre_personnes']
            )) {
                return ReservationActionResult::ROOM_UNAVAILABLE;
            }

            $reservation = new Reservation([
                'room_id' => $room->id,
                'date_arrivee' => $validated['date_arrivee'],
                'date_depart' => $validated['date_depart'],
                'nombre_personnes' => $validated['nombre_personnes'],
                'prix_nuit' => (float) $room->tarif_nuit,
                'prix_total' => 0,
                'statut' => Reservation::STATUS_CONFIRMED,
            ]);
            $reservation->prix_total = $reservation->calculerPrixTotal();
            $user->reservations()->save($reservation);

            $payment = Payment::create([
                'reservation_id' => $reservation->id,
                'amount' => $reservation->prix_total,
                'payment_method' => $validated['payment_method'],
                'payment_status' => Payment::STATUS_PENDING,
            ]);

            $this->payments->processBookingPayment($payment);

            return $reservation->load(['room.hotel', 'payment']);
        });
    }

    public function cancelForClient(Reservation $reservation, int $clientId): Reservation|ReservationActionResult
    {
        return DB::transaction(function () use ($reservation, $clientId) {
            $locked = Reservation::query()
                ->where('user_id', $clientId)
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->peutEtreAnnulee() || ! $locked->cancelBooking()) {
                return ReservationActionResult::NOT_CANCELLABLE;
            }

            $this->payments->refundForCancelledReservation($locked);

            return $locked->load(['room.photos', 'room.hotel.photos', 'payment']);
        });
    }

    public function updateStatus(Reservation $reservation, string $status): Reservation|ReservationActionResult
    {
        return DB::transaction(function () use ($reservation, $status) {
            $locked = Reservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($status === Reservation::STATUS_CANCELLED) {
                if (! $locked->peutEtreAnnulee() || ! $locked->cancelBooking()) {
                    return ReservationActionResult::NOT_CANCELLABLE;
                }

                $this->payments->refundForCancelledReservation($locked);
            } elseif (
                $status === Reservation::STATUS_CONFIRMED
                && (! $locked->confirmBooking())
            ) {
                return ReservationActionResult::CANNOT_REACTIVATE;
            }

            return $locked->load([
                'user:id,name,email',
                'room.photos',
                'room.hotel.photos',
                'payment',
            ]);
        });
    }
}
