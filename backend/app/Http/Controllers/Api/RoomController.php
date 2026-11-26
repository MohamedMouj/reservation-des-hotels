<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Room;
use App\Services\GalleryCleanupService;
use App\Services\RoomAvailabilityService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RoomController extends Controller
{
    public function availability(Request $request, RoomAvailabilityService $availability): JsonResponse
    {
        $validated = $request->validate([
            'date_arrivee' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'date_depart' => ['required', 'date_format:Y-m-d', 'after:date_arrivee'],
            'nombre_personnes' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        $rooms = $availability->chambresDisponiblesPourDates(
            $validated['date_arrivee'],
            $validated['date_depart'],
            (int) $validated['nombre_personnes']
        )
            ->with(['hotel.villeCatalogue', 'hotel.photos', 'photos'])
            ->orderBy('tarif_nuit')
            ->get();

        return response()->json($rooms);
    }

    public function index(Hotel $hotel): JsonResponse
    {
        if ($hotel->ville_id === null) {
            return response()->json(['message' => 'Cet hôtel n’est pas rattaché au catalogue des villes.'], 404);
        }

        return response()->json($hotel->chambres()->with('photos')->orderBy('numero')->get());
    }

    public function store(Request $request, Hotel $hotel): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'max:80'],
            'numero' => ['required', 'integer', 'min:1'],
            'capacite' => ['required', 'integer', 'between:1,5'],
            'tarif_nuit' => ['required', 'integer', 'min:0'],
            'estDisponible' => ['sometimes', 'boolean'],
        ]);

        $room = $hotel->chambres()->create($validated + ['estDisponible' => true]);

        return response()->json($room->load('photos'), 201);
    }

    public function update(Request $request, Hotel $hotel, Room $room): JsonResponse
    {
        if ((int) $room->hotel_id !== (int) $hotel->id) {
            return response()->json(['message' => 'Chambre introuvable pour cet hôtel.'], 404);
        }

        $validated = $request->validate([
            'type' => ['sometimes', 'required', 'string', 'max:80'],
            'numero' => ['sometimes', 'required', 'integer', 'min:1'],
            'capacite' => ['sometimes', 'required', 'integer', 'between:1,5'],
            'tarif_nuit' => ['sometimes', 'required', 'integer', 'min:0'],
            'estDisponible' => ['sometimes', 'boolean'],
        ]);

        $room->update($validated);

        return response()->json($room->fresh());
    }

    public function destroy(
        Hotel $hotel,
        Room $room,
        GalleryCleanupService $galleryCleanup
    ): JsonResponse
    {
        if ((int) $room->hotel_id !== (int) $hotel->id) {
            return response()->json(['message' => 'Chambre introuvable pour cet hôtel.'], 404);
        }

        try {
            $photoPaths = DB::transaction(function () use ($room, $galleryCleanup) {
                $paths = $galleryCleanup->deleteRoomGalleryRows($room);
                if (!$room->delete()) {
                    throw new RuntimeException('Impossible de supprimer cette chambre.');
                }

                return $paths;
            });
        } catch (QueryException) {
            return response()->json([
                'message' => 'Cette chambre ne peut pas être supprimée car elle possède un historique de réservations.',
            ], 409);
        }

        $galleryCleanup->deleteStoredFiles($photoPaths);

        return response()->json(null, 204);
    }
}
