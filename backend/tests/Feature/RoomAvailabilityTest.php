<?php

namespace Tests\Feature;

use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Models\Ville;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_capacity_migration_preserves_existing_enum_values_as_integers(): void
    {
        $connectionName = 'capacity_migration_test';
        $defaultConnection = config('database.default');
        config([
            "database.connections.{$connectionName}" => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);

        $connection = DB::connection($connectionName);
        $connection->statement(
            "CREATE TABLE rooms (id INTEGER PRIMARY KEY AUTOINCREMENT, capacite VARCHAR NOT NULL CHECK (capacite IN ('1', '2', '3', '4', '5')))"
        );
        foreach (['1', '2', '3', '4', '5'] as $capacity) {
            $connection->insert('INSERT INTO rooms (capacite) VALUES (?)', [$capacity]);
        }

        try {
            config(['database.default' => $connectionName]);
            $migration = require database_path(
                'migrations/2026_11_23_234000_change_rooms_capacite_to_unsigned_tiny_integer.php'
            );
            $migration->up();

            $rows = $connection->select('SELECT capacite, typeof(capacite) AS capacity_type FROM rooms ORDER BY id');
            $this->assertSame([1, 2, 3, 4, 5], array_map(
                fn ($row) => (int) $row->capacite,
                $rows
            ));
            $this->assertSame(
                ['integer', 'integer', 'integer', 'integer', 'integer'],
                array_map(fn ($row) => $row->capacity_type, $rows)
            );
        } finally {
            config(['database.default' => $defaultConnection]);
            DB::purge($connectionName);
            config(["database.connections.{$connectionName}" => null]);
        }
    }

    public function test_gerant_room_capacity_is_stored_as_an_integer_and_rejects_invalid_values(): void
    {
        $hotel = $this->createHotel();
        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));

        $response = $this->postJson("/api/gerant/hotels/{$hotel->id}/rooms", [
            'type' => 'Standard',
            'numero' => 101,
            'capacite' => 4,
            'tarif_nuit' => 120,
        ]);
        $response->assertCreated()
            ->assertJsonPath('capacite', 4)
            ->assertJsonCount(0, 'photos');

        $storedType = DB::selectOne(
            'SELECT typeof(capacite) AS capacity_type FROM rooms WHERE id = ?',
            [$response->json('id')]
        )->capacity_type;
        $this->assertSame('integer', $storedType);

        foreach ([0, 6, 2.5] as $invalidCapacity) {
            $this->postJson("/api/gerant/hotels/{$hotel->id}/rooms", [
                'type' => 'Standard',
                'numero' => 200 + (int) ($invalidCapacity * 10),
                'capacite' => $invalidCapacity,
                'tarif_nuit' => 120,
            ])->assertUnprocessable()->assertJsonValidationErrors(['capacite']);
        }

        $this->putJson("/api/gerant/hotels/{$hotel->id}/rooms/{$response->json('id')}", [
            'capacite' => 6,
        ])->assertUnprocessable()->assertJsonValidationErrors(['capacite']);
    }

    public function test_hotel_and_room_models_expose_their_diagram_operations(): void
    {
        $hotel = $this->createHotel();
        $availableRoom = Room::create([
            'hotel_id' => $hotel->id,
            'type' => 'Standard',
            'numero' => 101,
            'capacite' => 2,
            'tarif_nuit' => 120,
            'estDisponible' => true,
        ]);
        Room::create([
            'hotel_id' => $hotel->id,
            'type' => 'Standard',
            'numero' => 102,
            'capacite' => 2,
            'tarif_nuit' => 180,
            'estDisponible' => false,
        ]);

        $this->assertSame(1, $hotel->getChambreDisponible()->count());
        $this->assertSame(150, $hotel->getRateMoyenne());
        $this->assertTrue($availableRoom->estDisponible());

        $this->assertTrue($availableRoom->changeStatus(false));
        $this->assertFalse($availableRoom->fresh()->estDisponible());
    }

    public function test_maintenance_and_guest_capacity_block_search_and_booking(): void
    {
        $client = User::factory()->create();
        $room = $this->createRoom(capacity: 2, operational: false);
        $arrival = now()->addDays(5)->toDateString();
        $departure = now()->addDays(7)->toDateString();
        Sanctum::actingAs($client);

        $this->availability($arrival, $departure, 1)->assertOk()->assertJsonCount(0);
        $this->booking($room, $arrival, $departure, 1)->assertConflict();

        $room->update(['estDisponible' => true]);
        $this->availability($arrival, $departure, 3)->assertOk()->assertJsonCount(0);
        $this->booking($room, $arrival, $departure, 3)->assertConflict();

        $this->availability($arrival, $departure, 2)->assertOk()->assertJsonCount(1);
        $this->booking($room, $arrival, $departure, 2)->assertCreated();
    }

    public function test_search_and_booking_share_overlap_and_adjacent_date_rules(): void
    {
        $client = User::factory()->create();
        $room = $this->createRoom();
        $arrival = now()->addDays(5)->toDateString();
        $departure = now()->addDays(7)->toDateString();

        $this->createReservation($client, $room, $arrival, $departure);
        Sanctum::actingAs($client);

        $overlapArrival = now()->addDays(6)->toDateString();
        $overlapDeparture = now()->addDays(8)->toDateString();
        $this->availability($overlapArrival, $overlapDeparture, 1)->assertOk()->assertJsonCount(0);
        $this->booking($room, $overlapArrival, $overlapDeparture, 1)->assertConflict();

        $adjacentDeparture = now()->addDays(9)->toDateString();
        $this->availability($departure, $adjacentDeparture, 1)->assertOk()->assertJsonCount(1);
        $this->booking($room, $departure, $adjacentDeparture, 1)->assertCreated();
    }

    public function test_cancelled_reservation_does_not_block_search_or_booking(): void
    {
        $client = User::factory()->create();
        $room = $this->createRoom();
        $arrival = now()->addDays(5)->toDateString();
        $departure = now()->addDays(7)->toDateString();
        $this->createReservation($client, $room, $arrival, $departure, Reservation::STATUS_CANCELLED);
        Sanctum::actingAs($client);

        $this->availability($arrival, $departure, 1)->assertOk()->assertJsonCount(1);
        $this->booking($room, $arrival, $departure, 1)->assertCreated();
    }

    public function test_unmapped_hotel_is_excluded_from_search_and_booking(): void
    {
        $client = User::factory()->create();
        $room = $this->createRoom(mapped: false);
        $arrival = now()->addDays(5)->toDateString();
        $departure = now()->addDays(7)->toDateString();
        Sanctum::actingAs($client);

        $this->availability($arrival, $departure, 1)->assertOk()->assertJsonCount(0);
        $this->booking($room, $arrival, $departure, 1)->assertConflict();
    }

    private function createHotel(bool $mapped = true): Hotel
    {
        $ville = $mapped ? Ville::create([
            'nom' => 'Rabat',
            'slug' => 'rabat',
            'monument_celebre' => 'Kasbah des Oudayas à Rabat',
            'image_path' => 'images/cities/rabat.jpg',
        ]) : null;

        return Hotel::create([
            'nom' => 'Hôtel de test',
            'address' => 'Centre-ville',
            'description' => 'Description de test.',
            'ville' => $ville?->nom ?? 'Ville inconnue',
            'ville_id' => $ville?->id,
        ]);
    }

    private function createRoom(int $capacity = 2, bool $operational = true, bool $mapped = true): Room
    {
        $hotel = $this->createHotel($mapped);

        return Room::create([
            'hotel_id' => $hotel->id,
            'type' => 'Standard',
            'numero' => 101,
            'capacite' => $capacity,
            'tarif_nuit' => 120,
            'estDisponible' => $operational,
        ]);
    }

    private function createReservation(
        User $client,
        Room $room,
        string $arrival,
        string $departure,
        string $status = Reservation::STATUS_CONFIRMED
    ): Reservation {
        return Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => $arrival,
            'date_depart' => $departure,
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 120 * (new \DateTimeImmutable($arrival))->diff(new \DateTimeImmutable($departure))->days,
            'statut' => $status,
        ]);
    }

    private function availability(string $arrival, string $departure, int $guests)
    {
        return $this->getJson('/api/rooms/availability?'.http_build_query([
            'date_arrivee' => $arrival,
            'date_depart' => $departure,
            'nombre_personnes' => $guests,
        ]));
    }

    private function booking(Room $room, string $arrival, string $departure, int $guests)
    {
        return $this->postJson('/api/reservations', [
            'room_id' => $room->id,
            'date_arrivee' => $arrival,
            'date_depart' => $departure,
            'nombre_personnes' => $guests,
            'payment_method' => Payment::METHOD_DEMO,
        ]);
    }
}
