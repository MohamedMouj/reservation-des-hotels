<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AvisController extends Controller
{
    public function index(Hotel $hotel): JsonResponse
    {
        return response()->json(
            $hotel->avis()->with('user:id,name')->latest('date')->paginate(10)
        );
    }

    public function store(Request $request, Hotel $hotel): JsonResponse
    {
        if ($request->user()->role !== 'client') {
            return response()->json(['message' => 'Seuls les clients peuvent évaluer un hôtel.'], 403);
        }

        $validated = $request->validate([
            'rate' => ['required', 'integer', 'between:1,5'],
            'commentaire' => ['required', 'string', 'max:2000'],
        ]);

        $reservation = Reservation::query()
            ->where('user_id', $request->user()->id)
            ->where('statut', '!=', Reservation::STATUS_CANCELLED)
            ->whereDate('date_depart', '<', Carbon::today()->toDateString())
            ->whereHas('room', fn ($query) => $query->where('hotel_id', $hotel->id))
            ->latest('date_depart')
            ->first();

        if (!$reservation) {
            return response()->json([
                'message' => 'Un séjour terminé dans cet hôtel est nécessaire pour publier un avis.',
            ], 403);
        }

        $avis = $hotel->avis()->create([
            'user_id' => $request->user()->id,
            'reservation_id' => $reservation->id,
            'rate' => $validated['rate'],
            'commentaire' => $validated['commentaire'],
            'date' => now()->toDateString(),
        ]);

        return response()->json([
            'message' => 'Votre avis a été publié.',
            'avis' => $avis->load('user:id,name'),
        ], 201);
    }
}
