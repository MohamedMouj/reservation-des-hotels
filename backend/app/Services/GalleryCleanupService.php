<?php

namespace App\Services;

use App\Models\GalleryPhoto;
use App\Models\Hotel;
use App\Models\Room;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GalleryCleanupService
{
    public function deleteHotelGalleryRows(Hotel $hotel): array
    {
        $roomIds = $hotel->chambres()->pluck('id');
        $roomPhotos = GalleryPhoto::query()
            ->where('imageable_type', (new Room())->getMorphClass())
            ->whereIn('imageable_id', $roomIds);
        $paths = array_merge(
            $hotel->photos()->pluck('path')->all(),
            $roomPhotos->pluck('path')->all()
        );

        $hotel->photos()->delete();
        $roomPhotos->delete();

        return $paths;
    }

    public function deleteRoomGalleryRows(Room $room): array
    {
        $paths = $room->photos()->pluck('path')->all();
        $room->photos()->delete();

        return $paths;
    }

    public function deleteStoredFiles(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                if (!Storage::disk('public')->delete($path)) {
                    Log::warning('Unable to delete gallery photo file.', ['path' => $path]);
                }
            } catch (Throwable $exception) {
                Log::error('Unable to delete gallery photo file.', [
                    'path' => $path,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }
    }
}
