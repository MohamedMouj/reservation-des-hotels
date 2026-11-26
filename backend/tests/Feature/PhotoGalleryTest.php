<?php

namespace Tests\Feature;

use App\Models\Hotel;
use App\Models\GalleryPhoto;
use App\Models\Room;
use App\Models\User;
use App\Models\Ville;
use App\Services\GalleryCleanupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhotoGalleryTest extends TestCase
{
    use RefreshDatabase;

    private const PNG_BYTES = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r9sAAAAASUVORK5CYII=';

    public function test_gerant_can_upload_select_cover_reorder_and_delete_hotel_photos(): void
    {
        Storage::fake('public');
        $hotel = $this->createHotel();
        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));

        $upload = $this->post("/api/gerant/hotels/{$hotel->id}/photos", [
            'photos' => [
                $this->fakePng('cover.png'),
                $this->fakePng('detail.png'),
            ],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonCount(2, 'photos');
        $photos = $upload->json('photos');
        $this->assertTrue($photos[0]['is_cover']);
        $this->assertFalse($photos[1]['is_cover']);
        Storage::disk('public')->assertExists($photos[0]['path']);
        Storage::disk('public')->assertExists($photos[1]['path']);

        $this->patchJson("/api/gerant/hotels/{$hotel->id}/photos/{$photos[1]['id']}/cover")
            ->assertOk()
            ->assertJsonPath('photos.0.is_cover', false)
            ->assertJsonPath('photos.1.is_cover', true);

        $this->patchJson("/api/gerant/hotels/{$hotel->id}/photos/order", [
            'photo_ids' => [$photos[1]['id'], $photos[0]['id']],
        ])->assertOk()->assertJsonPath('photos.0.id', $photos[1]['id']);

        $this->deleteJson("/api/gerant/hotels/{$hotel->id}/photos/{$photos[0]['id']}")
            ->assertOk()
            ->assertJsonCount(1, 'photos');
        Storage::disk('public')->assertMissing($photos[0]['path']);
    }

    public function test_upload_failure_uses_shared_cleanup_and_rethrows_the_original_exception(): void
    {
        Storage::fake('public');
        $hotel = $this->createHotel();
        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));
        $storedPaths = [];
        $this->mock(GalleryCleanupService::class, function ($mock) use (&$storedPaths): void {
            $mock->shouldReceive('deleteStoredFiles')
                ->once()
                ->with(\Mockery::on(function (array $paths) use (&$storedPaths): bool {
                    $storedPaths = $paths;

                    return count($paths) === 1;
                }))
                ->andReturnUsing(
                    fn (array $paths) => (new GalleryCleanupService())->deleteStoredFiles($paths)
                );
        });
        GalleryPhoto::creating(static function (GalleryPhoto $photo): void {
            throw new \RuntimeException('Original gallery insert failure.');
        });

        try {
            $this->withoutExceptionHandling();
            $this->post('/api/gerant/hotels/'.$hotel->id.'/photos', [
                'photos' => [$this->fakePng('failed-upload.png')],
            ], ['Accept' => 'application/json']);
            $this->fail('The original upload exception should be rethrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Original gallery insert failure.', $exception->getMessage());
        } finally {
            GalleryPhoto::flushEventListeners();
        }

        $this->assertCount(1, $storedPaths);
        Storage::disk('public')->assertMissing($storedPaths[0]);
        $this->assertDatabaseCount('gallery_photos', 0);
    }

    public function test_deleting_a_room_removes_its_gallery_rows_and_files(): void
    {
        Storage::fake('public');
        $hotel = $this->createHotel();
        $room = $this->createRoom($hotel);
        $path = "rooms/{$room->id}/room.png";
        Storage::disk('public')->put($path, 'photo contents');
        $photo = $room->photos()->create([
            'path' => $path,
            'position' => 0,
            'is_cover' => true,
        ]);
        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));

        $this->deleteJson("/api/gerant/hotels/{$hotel->id}/rooms/{$room->id}")->assertNoContent();

        $this->assertDatabaseMissing('gallery_photos', ['id' => $photo->id]);
        $this->assertDatabaseHas('hotels', ['id' => $hotel->id]);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_deleting_a_hotel_removes_its_and_its_rooms_gallery_rows_and_files(): void
    {
        Storage::fake('public');
        $hotel = $this->createHotel();
        $room = $this->createRoom($hotel);
        $hotelPath = "hotels/{$hotel->id}/cover.png";
        $roomPath = "rooms/{$room->id}/cover.png";
        Storage::disk('public')->put($hotelPath, 'hotel photo');
        Storage::disk('public')->put($roomPath, 'room photo');
        $hotelPhoto = $hotel->photos()->create([
            'path' => $hotelPath,
            'position' => 0,
            'is_cover' => true,
        ]);
        $roomPhoto = $room->photos()->create([
            'path' => $roomPath,
            'position' => 0,
            'is_cover' => true,
        ]);
        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));

        $this->deleteJson("/api/gerant/hotels/{$hotel->id}")->assertNoContent();

        $this->assertDatabaseMissing('gallery_photos', ['id' => $hotelPhoto->id]);
        $this->assertDatabaseMissing('gallery_photos', ['id' => $roomPhoto->id]);
        $this->assertDatabaseMissing('hotels', ['id' => $hotel->id]);
        $this->assertDatabaseMissing('rooms', ['id' => $room->id]);
        Storage::disk('public')->assertMissing($hotelPath);
        Storage::disk('public')->assertMissing($roomPath);
    }

    public function test_database_deletion_succeeds_and_logs_when_stored_file_deletion_fails(): void
    {
        $hotel = $this->createHotel();
        $path = "hotels/{$hotel->id}/missing.png";
        $photo = $hotel->photos()->create([
            'path' => $path,
            'position' => 0,
            'is_cover' => true,
        ]);
        $disk = \Mockery::mock();
        $disk->shouldReceive('delete')->once()->with($path)->andReturn(false);
        Storage::shouldReceive('disk')->once()->with('public')->andReturn($disk);
        Log::shouldReceive('warning')->once()->with(
            'Unable to delete gallery photo file.',
            ['path' => $path]
        );
        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));

        $this->deleteJson("/api/gerant/hotels/{$hotel->id}")->assertNoContent();

        $this->assertDatabaseMissing('gallery_photos', ['id' => $photo->id]);
        $this->assertDatabaseMissing('hotels', ['id' => $hotel->id]);
    }

    public function test_photo_actions_are_gerant_only_and_reject_non_image_uploads(): void
    {
        Storage::fake('public');
        $hotel = $this->createHotel();
        $client = User::factory()->create(['role' => 'client']);
        Sanctum::actingAs($client);

        $this->post("/api/gerant/hotels/{$hotel->id}/photos", [
            'photos' => [$this->fakePng('photo.png')],
        ], ['Accept' => 'application/json'])->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->post("/api/gerant/hotels/{$hotel->id}/photos", [
            'photos' => [$this->fakePng('admin.png')],
        ], ['Accept' => 'application/json'])->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));
        $this->post("/api/gerant/hotels/{$hotel->id}/photos", [
            'photos' => [UploadedFile::fake()->create('notes.txt', 10, 'text/plain')],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['photos.0']);
        $this->post("/api/gerant/hotels/{$hotel->id}/photos", [
            'photos' => [$this->fakePng('large.png', 5121 * 1024)],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['photos.0']);

        $this->assertDatabaseCount('gallery_photos', 0);
    }

    public function test_room_gallery_is_scoped_to_its_hotel(): void
    {
        Storage::fake('public');
        $hotel = $this->createHotel();
        $otherHotel = $this->createHotel();
        $room = $this->createRoom($hotel);
        $gerant = User::factory()->create(['role' => 'gerant']);
        Sanctum::actingAs($gerant);

        $upload = $this->post("/api/gerant/hotels/{$hotel->id}/rooms/{$room->id}/photos", [
            'photos' => [$this->fakePng('room.png')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $photoId = $upload->json('photos.0.id');

        $this->patchJson("/api/gerant/hotels/{$otherHotel->id}/rooms/{$room->id}/photos/{$photoId}/cover")
            ->assertNotFound();
    }

    public function test_gallery_management_actions_are_gerant_only(): void
    {
        Storage::fake('public');
        $hotel = $this->createHotel();
        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));
        $upload = $this->post("/api/gerant/hotels/{$hotel->id}/photos", [
            'photos' => [$this->fakePng('cover.png')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $photoId = $upload->json('photos.0.id');

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->patchJson("/api/gerant/hotels/{$hotel->id}/photos/{$photoId}/cover")->assertForbidden();
        $this->deleteJson("/api/gerant/hotels/{$hotel->id}/photos/{$photoId}")->assertForbidden();
        $this->patchJson("/api/gerant/hotels/{$hotel->id}/photos/order", [
            'photo_ids' => [$photoId],
        ])->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => 'client']));
        $this->patchJson("/api/gerant/hotels/{$hotel->id}/photos/{$photoId}/cover")->assertForbidden();
        $this->deleteJson("/api/gerant/hotels/{$hotel->id}/photos/{$photoId}")->assertForbidden();
    }

    private function createHotel(): Hotel
    {
        $city = Ville::create([
            'nom' => 'Rabat '.uniqid(),
            'slug' => 'rabat-'.uniqid(),
            'monument_celebre' => 'Kasbah des Oudayas',
            'image_path' => 'images/cities/rabat.jpg',
        ]);

        return Hotel::create([
            'nom' => 'Hôtel galerie',
            'address' => 'Centre-ville',
            'description' => 'Hôtel de test.',
            'ville' => $city->nom,
            'ville_id' => $city->id,
        ]);
    }

    private function fakePng(string $name, int $size = 0): UploadedFile
    {
        $bytes = base64_decode(self::PNG_BYTES, true);
        if ($bytes === false) {
            throw new \RuntimeException('The embedded PNG fixture is invalid.');
        }

        if ($size > strlen($bytes)) {
            $bytes .= str_repeat("\0", $size - strlen($bytes));
        }

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function createRoom(Hotel $hotel): Room
    {
        return Room::create([
            'hotel_id' => $hotel->id,
            'type' => 'Standard',
            'numero' => 101,
            'capacite' => 2,
            'tarif_nuit' => 120,
            'estDisponible' => true,
        ]);
    }
}
