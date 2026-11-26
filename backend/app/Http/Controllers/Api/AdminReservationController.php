<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\ReservationActionResult;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class AdminReservationController extends Controller
{
    public function index(): JsonResponse
    {
        $reservations = Reservation::with([
            'user:id,name,email',
            'room.photos',
            'room.hotel.photos',
            'payment',
        ])
            ->latest()
            ->paginate(25);
        $reservations->getCollection()->each(function (Reservation $reservation): void {
            $reservation->setAttribute('can_cancel', $reservation->peutEtreAnnulee());
        });

        return response()->json($reservations);
    }

    public function update(
        Request $request,
        Reservation $reservation,
        ReservationService $reservations
    ): JsonResponse {
        $validated = $request->validate([
            'statut' => ['required', 'in:'.Reservation::STATUS_CONFIRMED.','.Reservation::STATUS_CANCELLED],
            'envoyer_email' => ['sometimes', 'boolean'],
        ]);

        $updated = $reservations->updateStatus($reservation, $validated['statut']);

        if ($updated === ReservationActionResult::NOT_CANCELLABLE) {
            return response()->json([
                'message' => 'Seule une réservation confirmée avant la date d’arrivée peut être annulée.',
            ], 409);
        }

        if ($updated === ReservationActionResult::CANNOT_REACTIVATE) {
            return response()->json([
                'message' => 'Une réservation annulée est conservée dans l’historique et ne peut pas être réactivée.',
            ], 409);
        }

        if ($request->boolean('envoyer_email')) {
            $reservation = $updated;
            Mail::raw(
                "Bonjour {$reservation->user->name},\n\n"
                ."Le statut de votre réservation à l’hôtel {$reservation->room->hotel->nom} "
                ."du {$reservation->date_arrivee->format('d/m/Y')} au {$reservation->date_depart->format('d/m/Y')} "
                ."est maintenant « {$reservation->statut} ».\n\n"
                .'L’équipe de réservation',
                function ($message) use ($reservation) {
                    $message->to($reservation->user->email)
                        ->subject('Mise à jour de votre réservation');
                }
            );
        }

        $message = 'Réservation mise à jour.';
        if ($request->boolean('envoyer_email')) {
            $message = in_array(config('mail.default'), ['log', 'array'], true)
                ? 'Réservation mise à jour. L’e-mail a été consigné par le transport local; configurez un transport de livraison pour l’envoyer.'
                : 'Réservation mise à jour et e-mail transmis au transport configuré.';
        }

        return response()->json([
            'message' => $message,
            'reservation' => $updated,
        ]);
    }
}
