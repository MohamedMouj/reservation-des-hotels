<?php

namespace Tests\Feature;

use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Models\Ville;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReservationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_cancellation_uses_moroccan_local_date_at_the_utc_day_boundary(): void
    {
        $this->assertSame('Africa/Casablanca', config('app.timezone'));
        Carbon::setTestNow(Carbon::parse('2026-11-24 00:30:00', 'Africa/Casablanca'));

        try {
            $client = User::factory()->create();
            $room = $this->createRoom();
            $reservation = Reservation::create([
                'user_id' => $client->id,
                'room_id' => $room->id,
                'date_arrivee' => '2026-11-24',
                'date_depart' => '2026-11-26',
                'nombre_personnes' => 1,
                'prix_nuit' => 120,
                'prix_total' => 240,
            ]);

            Sanctum::actingAs($client);
            $this->postJson("/api/reservations/{$reservation->id}/cancel")
                ->assertConflict();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_booking_uses_server_owned_price_and_creates_demo_payment(): void
    {
        $client = User::factory()->create();
        $attacker = User::factory()->create();
        $room = $this->createRoom();
        Sanctum::actingAs($client);

        $arrival = now()->addDays(3)->toDateString();
        $departure = now()->addDays(5)->toDateString();

        $response = $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'date_arrivee' => $arrival,
            'date_depart' => $departure,
            'nombre_personnes' => 2,
            'payment_method' => Payment::METHOD_DEMO,
            'user_id' => $attacker->id,
            'prix_nuit' => 1,
            'prix_total' => 2,
            'statut' => Reservation::STATUS_CANCELLED,
            'payment_status' => 'payee',
        ]);

        $response->assertCreated()
            ->assertJsonPath('reservation.user_id', $client->id)
            ->assertJsonPath('reservation.prix_nuit', '120.00')
            ->assertJsonPath('reservation.prix_total', '240.00')
            ->assertJsonPath('reservation.statut', Reservation::STATUS_CONFIRMED)
            ->assertJsonPath('reservation.payment.amount', '240.00')
            ->assertJsonPath('reservation.payment.payment_status', Payment::STATUS_DEMO_PAID);

        $this->assertDatabaseHas('reservations', [
            'user_id' => $client->id,
            'room_id' => $room->id,
            'prix_total' => 240,
            'statut' => Reservation::STATUS_CONFIRMED,
        ]);
        $this->assertDatabaseMissing('reservations', ['user_id' => $attacker->id]);
    }

    public function test_availability_excludes_overlaps_and_allows_adjacent_dates(): void
    {
        $client = User::factory()->create();
        $room = $this->createRoom();
        $arrival = now()->addDays(5)->toDateString();
        $departure = now()->addDays(7)->toDateString();

        Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => $arrival,
            'date_depart' => $departure,
            'nombre_personnes' => 2,
            'prix_nuit' => 120,
            'prix_total' => 240,
        ]);

        $overlapStart = now()->addDays(6)->toDateString();
        $overlapEnd = now()->addDays(8)->toDateString();
        $this->getJson('/api/rooms/availability?'.http_build_query([
            'date_arrivee' => $overlapStart,
            'date_depart' => $overlapEnd,
            'nombre_personnes' => 1,
        ]))->assertOk()->assertJsonCount(0);

        $adjacentEnd = now()->addDays(9)->toDateString();
        $this->getJson('/api/rooms/availability?'.http_build_query([
            'date_arrivee' => $departure,
            'date_depart' => $adjacentEnd,
            'nombre_personnes' => 1,
        ]))->assertOk()->assertJsonCount(1);
    }

    public function test_booking_validates_dates_and_room_capacity(): void
    {
        $client = User::factory()->create();
        $room = $this->createRoom(1);
        Sanctum::actingAs($client);

        $arrival = now()->addDays(3)->toDateString();
        $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'date_arrivee' => $arrival,
            'date_depart' => $arrival,
            'nombre_personnes' => 2,
            'payment_method' => Payment::METHOD_DEMO,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['date_depart']);

        $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'date_arrivee' => $arrival,
            'date_depart' => now()->addDays(4)->toDateString(),
            'nombre_personnes' => 2,
            'payment_method' => Payment::METHOD_DEMO,
        ])->assertConflict()
            ->assertJsonPath(
                'message',
                'Cette chambre n’est pas disponible pour les dates et le nombre de personnes choisis.'
            );

        $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'date_arrivee' => $arrival,
            'date_depart' => now()->addDays(4)->toDateString(),
            'nombre_personnes' => 1,
            'payment_method' => 'especes',
        ])->assertUnprocessable()->assertJsonValidationErrors(['payment_method']);
    }

    public function test_only_owner_can_cancel_before_arrival_and_demo_payment_is_refunded(): void
    {
        $owner = User::factory()->create();
        $otherClient = User::factory()->create();
        $room = $this->createRoom();
        $arrival = now()->addDays(4)->toDateString();
        $reservation = Reservation::create([
            'user_id' => $owner->id,
            'room_id' => $room->id,
            'date_arrivee' => $arrival,
            'date_depart' => now()->addDays(6)->toDateString(),
            'nombre_personnes' => 2,
            'prix_nuit' => 120,
            'prix_total' => 240,
        ]);
        Payment::create([
            'reservation_id' => $reservation->id,
            'amount' => 240,
            'payment_method' => Payment::METHOD_DEMO,
            'payment_status' => Payment::STATUS_DEMO_PAID,
            'payment_date' => now()->toDateString(),
        ]);

        Sanctum::actingAs($owner);
        $this->getJson('/api/reservations')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.can_cancel', true);

        Sanctum::actingAs($otherClient);
        $this->postJson("/api/reservations/{$reservation->id}/cancel")->assertNotFound();

        Sanctum::actingAs($owner);
        $this->postJson("/api/reservations/{$reservation->id}/cancel")
            ->assertOk()
            ->assertJsonPath('reservation.statut', Reservation::STATUS_CANCELLED)
            ->assertJsonPath('reservation.payment.payment_status', Payment::STATUS_REFUNDED);

        $this->getJson('/api/rooms/availability?'.http_build_query([
            'date_arrivee' => $arrival,
            'date_depart' => now()->addDays(6)->toDateString(),
            'nombre_personnes' => 1,
        ]))->assertOk()->assertJsonCount(1);
    }

    public function test_client_and_gerant_reservation_lists_include_hotel_and_room_photos(): void
    {
        $client = User::factory()->create();
        $gerant = User::factory()->create(['role' => 'gerant']);
        $room = $this->createRoom();
        $hotelPhoto = "hotels/{$room->hotel_id}/cover.jpg";
        $roomPhoto = "rooms/{$room->id}/cover.jpg";
        $room->hotel->photos()->create([
            'path' => $hotelPhoto,
            'position' => 0,
            'is_cover' => true,
        ]);
        $room->photos()->create([
            'path' => $roomPhoto,
            'position' => 0,
            'is_cover' => true,
        ]);
        Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => now()->addDays(3)->toDateString(),
            'date_depart' => now()->addDays(4)->toDateString(),
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 120,
        ]);

        Sanctum::actingAs($client);
        $this->getJson('/api/reservations')
            ->assertOk()
            ->assertJsonPath('0.room.photos.0.path', $roomPhoto)
            ->assertJsonPath('0.room.hotel.photos.0.path', $hotelPhoto);

        Sanctum::actingAs($gerant);
        $this->getJson('/api/gerant/reservations')
            ->assertOk()
            ->assertJsonPath('data.0.room.photos.0.path', $roomPhoto)
            ->assertJsonPath('data.0.room.hotel.photos.0.path', $hotelPhoto);
    }

    public function test_client_cannot_cancel_on_or_after_arrival(): void
    {
        $client = User::factory()->create();
        $room = $this->createRoom();
        $reservation = Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => now()->toDateString(),
            'date_depart' => now()->addDays(2)->toDateString(),
            'nombre_personnes' => 2,
            'prix_nuit' => 120,
            'prix_total' => 240,
        ]);

        Sanctum::actingAs($client);
        $this->postJson("/api/reservations/{$reservation->id}/cancel")
            ->assertConflict()
            ->assertJsonPath('message', 'Seule une réservation confirmée peut être annulée avant la date d’arrivée.');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'statut' => Reservation::STATUS_CONFIRMED,
        ]);
    }

    public function test_gerant_cannot_cancel_after_the_arrival_date(): void
    {
        $client = User::factory()->create();
        $gerant = User::factory()->create(['role' => 'gerant']);
        $room = $this->createRoom();
        $reservation = Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => now()->subDays(3)->toDateString(),
            'date_depart' => now()->subDay()->toDateString(),
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 240,
        ]);

        Sanctum::actingAs($gerant);
        $this->getJson('/api/gerant/reservations')
            ->assertOk()
            ->assertJsonPath('data.0.can_cancel', false);

        $this->patchJson("/api/gerant/reservations/{$reservation->id}", [
            'statut' => Reservation::STATUS_CANCELLED,
        ])->assertConflict()
            ->assertJsonPath('message', 'Seule une réservation confirmée avant la date d’arrivée peut être annulée.');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'statut' => Reservation::STATUS_CONFIRMED,
        ]);
    }

    public function test_gerant_cannot_cancel_on_the_arrival_date(): void
    {
        $client = User::factory()->create();
        $gerant = User::factory()->create(['role' => 'gerant']);
        $room = $this->createRoom();
        $reservation = Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => now()->toDateString(),
            'date_depart' => now()->addDays(2)->toDateString(),
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 240,
        ]);

        Sanctum::actingAs($gerant);
        $this->patchJson("/api/gerant/reservations/{$reservation->id}", [
            'statut' => Reservation::STATUS_CANCELLED,
        ])->assertConflict()
            ->assertJsonPath('message', 'Seule une réservation confirmée avant la date d’arrivée peut être annulée.');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'statut' => Reservation::STATUS_CONFIRMED,
        ]);
    }

    public function test_cash_payment_method_is_rejected(): void
    {
        $client = User::factory()->create();
        $room = $this->createRoom();

        Sanctum::actingAs($client);
        $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'date_arrivee' => now()->addDays(8)->toDateString(),
            'date_depart' => now()->addDays(10)->toDateString(),
            'nombre_personnes' => 1,
            'payment_method' => 'especes',
        ])->assertUnprocessable()->assertJsonValidationErrors(['payment_method']);

        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_client_can_review_after_completed_stay_and_duplicate_reviews_are_allowed(): void
    {
        $client = User::factory()->create();
        $anotherClient = User::factory()->create();
        $room = $this->createRoom();
        $hotel = $room->hotel;
        $reservation = Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => now()->subDays(3)->toDateString(),
            'date_depart' => now()->subDay()->toDateString(),
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 240,
        ]);
        Sanctum::actingAs($client);

        $payload = [
            'rate' => 5,
            'commentaire' => 'Très bon séjour.',
            'user_id' => $anotherClient->id,
            'date' => '2000-01-01',
        ];

        $this->postJson("/api/hotels/{$hotel->id}/avis", $payload)
            ->assertCreated()
            ->assertJsonPath('avis.user_id', $client->id)
            ->assertJsonPath('avis.reservation_id', $reservation->id)
            ->assertJsonPath('avis.date', now()->startOfDay()->toJSON());
        $this->postJson("/api/hotels/{$hotel->id}/avis", $payload)->assertCreated();

        $this->assertDatabaseHas('avis', [
            'hotel_id' => $hotel->id,
            'user_id' => $client->id,
            'rate' => 5,
        ]);
        $this->assertDatabaseCount('avis', 2);
    }

    public function test_review_requires_an_owned_non_cancelled_completed_stay_at_the_hotel(): void
    {
        $client = User::factory()->create();
        $otherClient = User::factory()->create();
        $room = $this->createRoom();
        $hotel = $room->hotel;
        Reservation::create([
            'user_id' => $otherClient->id,
            'room_id' => $room->id,
            'date_arrivee' => now()->subDays(3)->toDateString(),
            'date_depart' => now()->subDay()->toDateString(),
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 240,
        ]);
        Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => now()->subDays(4)->toDateString(),
            'date_depart' => now()->subDays(2)->toDateString(),
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 240,
            'statut' => Reservation::STATUS_CANCELLED,
        ]);
        Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => now()->subDay()->toDateString(),
            'date_depart' => now()->toDateString(),
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 120,
        ]);
        $otherHotel = Hotel::create([
            'nom' => 'Autre hôtel',
            'address' => 'Autre adresse',
            'description' => 'Autre hôtel de test.',
            'ville' => $hotel->ville,
            'ville_id' => $hotel->ville_id,
        ]);
        $otherRoom = Room::create([
            'hotel_id' => $otherHotel->id,
            'type' => 'Standard',
            'numero' => 102,
            'capacite' => 2,
            'tarif_nuit' => 120,
            'estDisponible' => true,
        ]);
        Reservation::create([
            'user_id' => $client->id,
            'room_id' => $otherRoom->id,
            'date_arrivee' => now()->subDays(5)->toDateString(),
            'date_depart' => now()->subDays(3)->toDateString(),
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 240,
        ]);

        Sanctum::actingAs($client);
        $this->postJson("/api/hotels/{$hotel->id}/avis", [
            'rate' => 4,
            'commentaire' => 'Séjour en cours.',
        ])->assertForbidden();

        $this->assertDatabaseCount('avis', 0);
    }

    public function test_reservation_history_prevents_room_and_hotel_deletion(): void
    {
        Storage::fake('public');
        $client = User::factory()->create();
        $gerant = User::factory()->create(['role' => 'gerant']);
        $room = $this->createRoom();
        $hotelPhotoPath = "hotels/{$room->hotel_id}/cover.png";
        $roomPhotoPath = "rooms/{$room->id}/cover.png";
        Storage::disk('public')->put($hotelPhotoPath, 'hotel photo');
        Storage::disk('public')->put($roomPhotoPath, 'room photo');
        $hotelPhoto = $room->hotel->photos()->create([
            'path' => $hotelPhotoPath,
            'position' => 0,
            'is_cover' => true,
        ]);
        $roomPhoto = $room->photos()->create([
            'path' => $roomPhotoPath,
            'position' => 0,
            'is_cover' => true,
        ]);
        $reservation = Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => now()->addDays(3)->toDateString(),
            'date_depart' => now()->addDays(4)->toDateString(),
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 120,
        ]);

        Sanctum::actingAs($gerant);
        $this->deleteJson("/api/gerant/hotels/{$room->hotel_id}/rooms/{$room->id}")
            ->assertConflict();
        $this->deleteJson("/api/gerant/hotels/{$room->hotel_id}")->assertConflict();

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id]);
        $this->assertDatabaseHas('rooms', ['id' => $room->id]);
        $this->assertDatabaseHas('hotels', ['id' => $room->hotel_id]);
        $this->assertDatabaseHas('gallery_photos', ['id' => $hotelPhoto->id]);
        $this->assertDatabaseHas('gallery_photos', ['id' => $roomPhoto->id]);
        Storage::disk('public')->assertExists($hotelPhotoPath);
        Storage::disk('public')->assertExists($roomPhotoPath);
    }

    private function createRoom(int $capacity = 2): Room
    {
        $ville = Ville::create([
            'nom' => 'Rabat',
            'slug' => 'rabat',
            'monument_celebre' => 'Kasbah of the Udayas in Rabat',
            'image_path' => 'images/cities/rabat.jpg',
        ]);
        $hotel = Hotel::create([
            'nom' => 'Hôtel Atlas',
            'address' => '12 rue Centrale',
            'description' => 'Un hôtel de test.',
            'ville' => 'Rabat',
            'ville_id' => $ville->id,
        ]);

        return Room::create([
            'hotel_id' => $hotel->id,
            'type' => 'Standard',
            'numero' => 101,
            'capacite' => (string) $capacity,
            'tarif_nuit' => 120,
            'estDisponible' => true,
        ]);
    }
}
