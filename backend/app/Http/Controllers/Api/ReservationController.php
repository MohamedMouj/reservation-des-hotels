<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationActionResult;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReservationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($request->user()->role !== User::ROLE_CLIENT) {
            return response()->json(['message' => 'Accès réservé aux clients.'], 403);
        }

        $reservations = Reservation::with(['room.photos', 'room.hotel.photos', 'payment'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();
        $reservations->each(function (Reservation $reservation): void {
            $reservation->setAttribute('can_cancel', $reservation->peutEtreAnnulee());
        });

        return response()->json($reservations);
    }

    public function store(Request $request, ReservationService $reservations): JsonResponse
    {
        if ($request->user()->role !== User::ROLE_CLIENT) {
            return response()->json(['message' => 'Seuls les clients peuvent réserver.'], 403);
        }

        $validated = $request->validate([
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'date_arrivee' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'date_depart' => ['required', 'date_format:Y-m-d', 'after:date_arrivee'],
            'nombre_personnes' => ['required', 'integer', 'min:1', 'max:5'],
            'payment_method' => ['required', 'in:'.Payment::METHOD_DEMO],
        ]);

        $result = $reservations->create($request->user(), $validated);

        if ($result === ReservationActionResult::ROOM_UNAVAILABLE) {
            return response()->json([
                'message' => 'Cette chambre n’est pas disponible pour les dates et le nombre de personnes choisis.',
            ], 409);
        }

        return response()->json([
            'message' => 'Réservation confirmée. Paiement de démonstration enregistré, aucun paiement réel effectué.',
            'reservation' => $result,
        ], 201);
    }

    public function cancel(
        Request $request,
        Reservation $reservation,
        ReservationService $reservations
    ): JsonResponse {
        if ($request->user()->role !== User::ROLE_CLIENT) {
            return response()->json(['message' => 'Accès réservé aux clients.'], 403);
        }

        if ((int) $reservation->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => 'Réservation introuvable.'], 404);
        }

        $result = $reservations->cancelForClient($reservation, (int) $request->user()->id);

        if ($result === ReservationActionResult::NOT_CANCELLABLE) {
            return response()->json([
                'message' => 'Seule une réservation confirmée peut être annulée avant la date d’arrivée.',
            ], 409);
        }

        return response()->json([
            'message' => 'Réservation annulée. Aucun débit ou remboursement réel n’a été effectué.',
            'reservation' => $result,
        ]);
    }
}
