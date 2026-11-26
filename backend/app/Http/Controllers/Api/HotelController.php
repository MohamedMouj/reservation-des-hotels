<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Hotel;
use App\Models\Ville;
use App\Services\GalleryCleanupService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class HotelController extends Controller
{
    //
    public function index()
    {
        $hotels = Hotel::with(['chambres.photos', 'photos', 'villeCatalogue'])
            ->withCount('avis')
            ->whereNotNull('ville_id')
            ->get();
        
        return response()->json($hotels, 200);
    }

    public function indexAdmin()
    {
        $hotels = Hotel::with(['chambres.photos', 'photos', 'villeCatalogue'])
            ->withCount('avis')
            ->get();

        return response()->json($hotels, 200);
    }

    public function getHotelById($id)
    {
        $hotel = Hotel::with(['chambres.photos', 'photos', 'villeCatalogue'])
            ->withCount('avis')
            ->whereNotNull('ville_id')
            ->findOrFail($id);
        return response()->json($hotel, 200);
    }

    public function getHotelByIdAdmin($id)
    {
        $hotel = Hotel::with(['chambres.photos', 'photos', 'villeCatalogue'])
            ->withCount('avis')
            ->findOrFail($id);

        return response()->json($hotel, 200);
    }

    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'nom' => 'required|string|max:255',
            'address' => 'required|string|max:255',
            'ville_id' => 'required|integer|exists:villes,id',
            'distance_monument_km' => 'nullable|numeric|decimal:0,2|min:0|max:999999.99',
            'description' => 'required|string',
        ]);
        $ville = Ville::findOrFail($validatedData['ville_id']);
        $validatedData['ville'] = $ville->nom;
        $hotel = Hotel::create($validatedData);

        return response()->json($hotel->load(['villeCatalogue', 'photos']), 201);
    }

    public function update(Request $request, $id)
    {
        $validatedData = $request->validate([
            'nom' => 'sometimes|required|string|max:255',
            'address' => 'sometimes|required|string|max:255',
            'ville_id' => 'required|integer|exists:villes,id',
            'distance_monument_km' => 'sometimes|nullable|numeric|decimal:0,2|min:0|max:999999.99',
            'description' => 'sometimes|required|string',
        ]);

        $hotel = Hotel::findOrFail($id);
        if (array_key_exists('ville_id', $validatedData)) {
            $validatedData['ville'] = Ville::findOrFail($validatedData['ville_id'])->nom;
        }
        $hotel->update($validatedData);

        return response()->json($hotel->load('villeCatalogue'), 200);
    }

    public function destroy($id, GalleryCleanupService $galleryCleanup)
    {
        $hotel = Hotel::findOrFail($id);

        try {
            $photoPaths = DB::transaction(function () use ($hotel, $galleryCleanup) {
                $paths = $galleryCleanup->deleteHotelGalleryRows($hotel);
                if (!$hotel->delete()) {
                    throw new RuntimeException('Impossible de supprimer cet hôtel.');
                }

                return $paths;
            });
        } catch (QueryException) {
            return response()->json([
                'message' => 'Cet hôtel ne peut pas être supprimé car il possède des réservations ou des avis associés.',
            ], 409);
        }

        $galleryCleanup->deleteStoredFiles($photoPaths);

        return response()->json(null, 204);
    }
}
