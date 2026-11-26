<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GalleryPhoto;
use App\Models\Hotel;
use App\Models\Room;
use App\Services\GalleryCleanupService;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class PhotoGalleryController extends Controller
{
    public function __construct(private readonly GalleryCleanupService $galleryCleanup)
    {
    }

    public function uploadHotel(Request $request, Hotel $hotel): JsonResponse
    {
        return $this->upload($request, $hotel, 'hotels/'.$hotel->id);
    }

    public function uploadRoom(Request $request, Hotel $hotel, Room $room): JsonResponse
    {
        $this->assertRoomBelongsToHotel($hotel, $room);

        return $this->upload($request, $room, 'rooms/'.$room->id);
    }

    public function deleteHotel(Hotel $hotel, GalleryPhoto $photo): JsonResponse
    {
        return $this->delete($hotel, $photo);
    }

    public function deleteRoom(Hotel $hotel, Room $room, GalleryPhoto $photo): JsonResponse
    {
        $this->assertRoomBelongsToHotel($hotel, $room);

        return $this->delete($room, $photo);
    }

    public function setHotelCover(Hotel $hotel, GalleryPhoto $photo): JsonResponse
    {
        return $this->setCover($hotel, $photo);
    }

    public function setRoomCover(Hotel $hotel, Room $room, GalleryPhoto $photo): JsonResponse
    {
        $this->assertRoomBelongsToHotel($hotel, $room);

        return $this->setCover($room, $photo);
    }

    public function reorderHotel(Request $request, Hotel $hotel): JsonResponse
    {
        return $this->reorder($request, $hotel);
    }

    public function reorderRoom(Request $request, Hotel $hotel, Room $room): JsonResponse
    {
        $this->assertRoomBelongsToHotel($hotel, $room);

        return $this->reorder($request, $room);
    }

    private function upload(Request $request, Hotel|Room $owner, string $directory): JsonResponse
    {
        $validated = $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $storedPaths = [];

        try {
            $photos = DB::transaction(function () use ($owner, $directory, $validated, &$storedPaths) {
                $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();
                $gallery = $this->gallery($owner);
                $nextPosition = (int) $this->gallery($owner)->max('position') + 1;
                $hasCover = $this->gallery($owner)->where('is_cover', true)->exists();

                foreach ($validated['photos'] as $index => $file) {
                    $path = $file->store($directory, 'public');
                    if ($path === false) {
                        throw new RuntimeException('Impossible d’enregistrer une photo.');
                    }

                    $storedPaths[] = $path;
                    $gallery->create([
                        'path' => $path,
                        'position' => $nextPosition + $index,
                        'is_cover' => !$hasCover && $index === 0,
                    ]);
                }

                return $gallery->get();
            });
        } catch (Throwable $exception) {
            $this->galleryCleanup->deleteStoredFiles($storedPaths);
            throw $exception;
        }

        return response()->json(['photos' => $photos], 201);
    }

    private function delete(Hotel|Room $owner, GalleryPhoto $photo): JsonResponse
    {
        $ownedPhoto = $this->gallery($owner)->whereKey($photo->id)->firstOrFail();
        $wasCover = $ownedPhoto->is_cover;

        DB::transaction(function () use ($ownedPhoto, $owner, $wasCover): void {
            $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();
            $ownedPhoto->delete();

            if ($wasCover) {
                $replacement = $this->gallery($owner)->orderBy('position')->first();
                if ($replacement) {
                    $replacement->is_cover = true;
                    $replacement->save();
                }
            }
        });

        $this->galleryCleanup->deleteStoredFiles([$ownedPhoto->path]);

        return response()->json(['photos' => $this->gallery($owner)->get()]);
    }

    private function setCover(Hotel|Room $owner, GalleryPhoto $photo): JsonResponse
    {
        $ownedPhoto = $this->gallery($owner)->whereKey($photo->id)->firstOrFail();

        DB::transaction(function () use ($owner, $ownedPhoto): void {
            $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();
            $this->gallery($owner)->update(['is_cover' => false]);
            $ownedPhoto->is_cover = true;
            $ownedPhoto->save();
        });

        return response()->json(['photos' => $this->gallery($owner)->get()]);
    }

    private function reorder(Request $request, Hotel|Room $owner): JsonResponse
    {
        $validated = $request->validate([
            'photo_ids' => ['required', 'array'],
            'photo_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $photos = $this->gallery($owner)->get();
        $photoIds = array_map('intval', $validated['photo_ids']);

        if (
            count($photoIds) !== $photos->count()
            || count(array_diff($photoIds, $photos->modelKeys())) > 0
        ) {
            return response()->json([
                'message' => 'L’ordre doit contenir exactement les photos de cette galerie.',
            ], 422);
        }

        DB::transaction(function () use ($photoIds, $owner): void {
            foreach ($photoIds as $position => $photoId) {
                $this->gallery($owner)->whereKey($photoId)->update(['position' => $position]);
            }
        });

        return response()->json(['photos' => $this->gallery($owner)->get()]);
    }

    private function gallery(Hotel|Room $owner): MorphMany
    {
        return $owner->photos();
    }

    private function assertRoomBelongsToHotel(Hotel $hotel, Room $room): void
    {
        abort_unless((int) $room->hotel_id === (int) $hotel->id, 404);
    }
}
