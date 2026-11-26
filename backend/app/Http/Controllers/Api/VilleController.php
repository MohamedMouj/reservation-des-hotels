<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Ville;
use App\Services\RoomAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class VilleController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            Ville::query()
                ->orderBy('nom')
                ->get(['id', 'nom', 'slug', 'monument_celebre', 'image_path'])
        );
    }

    public function show(
        Request $request,
        Ville $ville,
        RoomAvailabilityService $availability
    ): JsonResponse {
        $validated = $request->validate([
            'date_arrivee' => [
                'required_with:date_depart',
                'required_if:disponible,1',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ],
            'date_depart' => [
                'required_with:date_arrivee',
                'required_if:disponible,1',
                'date_format:Y-m-d',
                'after:date_arrivee',
            ],
            'nombre_personnes' => ['sometimes', 'integer', 'between:1,5'],
            'type' => ['sometimes', 'nullable', 'string', 'max:80'],
            'prix_max' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'distance_max' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'disponible' => ['sometimes', 'boolean'],
        ]);

        $guests = (int) ($validated['nombre_personnes'] ?? 1);
        $availabilityRequested = $request->boolean('disponible');
        $rooms = $availabilityRequested
            ? $availability->chambresDisponiblesPourDates(
                $validated['date_arrivee'],
                $validated['date_depart'],
                $guests
            )
            : $availability->chambresEligiblesPourVoyageurs($guests);

        $rooms->whereHas('hotel', fn ($query) => $query->where('ville_id', $ville->id));

        if (!empty($validated['type'])) {
            $rooms->where('type', $validated['type']);
        }

        if (isset($validated['prix_max'])) {
            $rooms->where('tarif_nuit', '<=', $validated['prix_max']);
        }

        $roomsByHotel = $rooms
            ->with(['hotel', 'photos'])
            ->orderBy('tarif_nuit')
            ->get()
            ->groupBy('hotel_id');

        $hotelsQuery = Hotel::query()
            ->with(['villeCatalogue', 'photos'])
            ->where('ville_id', $ville->id);

        if (isset($validated['distance_max'])) {
            $hotelsQuery->whereNotNull('distance_monument_km')
                ->where('distance_monument_km', '<=', $validated['distance_max']);
        }

        $hotels = $hotelsQuery->get();
        $roomFiltersApplied = $availabilityRequested
            || !empty($validated['type'])
            || isset($validated['prix_max'])
            || array_key_exists('nombre_personnes', $validated);

        $hotels->each(function (Hotel $hotel) use ($roomsByHotel): void {
            $hotel->setRelation(
                'chambres',
                $roomsByHotel->get($hotel->id, new Collection())
            );
        });

        if ($roomFiltersApplied) {
            $hotels = $hotels->filter(fn (Hotel $hotel) => $hotel->chambres->isNotEmpty())->values();
        }

        return response()->json([
            'ville' => $ville,
            'hotels' => $hotels,
        ]);
    }
}
