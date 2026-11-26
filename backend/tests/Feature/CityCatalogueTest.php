<?php

namespace Tests\Feature;

use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Models\Ville;
use Database\Seeders\VilleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CityCatalogueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(VilleSeeder::class);
    }

    public function test_catalogue_contains_the_approved_cities_and_relative_image_paths(): void
    {
        $expectedCities = [
            'Agadir',
            'Casablanca',
            'Chefchaouen',
            'Dakhla',
            'El Jadida',
            'Essaouira',
            'Fès',
            'Ifrane',
            'Marrakech',
            'Meknès',
            'Ouarzazate',
            'Rabat',
            'Tanger',
            'Taroudant',
            'Tétouan',
        ];

        $this->getJson('/api/villes')
            ->assertOk()
            ->assertJsonCount(15)
            ->assertJsonMissing(['nom' => 'Paris']);

        $this->assertSame($expectedCities, Ville::query()->orderBy('nom')->pluck('nom')->all());

        foreach (Ville::all() as $ville) {
            $this->assertStringStartsWith('images/cities/', $ville->image_path);
        }
    }

    public function test_gerant_hotel_creation_requires_a_catalogue_city_and_allows_unknown_distance(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));
        $ville = Ville::where('slug', 'agadir')->firstOrFail();

        $createdHotel = $this->postJson('/api/gerant/hotels', [
            'nom' => 'Hôtel de test',
            'address' => 'Centre-ville',
            'description' => 'Description de test.',
            'ville_id' => $ville->id,
            'distance_monument_km' => 3.25,
        ]);
        $createdHotel->assertCreated()
            ->assertJsonPath('ville', 'Agadir')
            ->assertJsonPath('ville_id', $ville->id)
            ->assertJsonPath('ville_catalogue.slug', 'agadir')
            ->assertJsonPath('distance_monument_km', '3.25')
            ->assertJsonCount(0, 'photos');

        $this->putJson('/api/gerant/hotels/'.$createdHotel->json('id'), [
            'nom' => 'Hôtel modifié',
            'address' => 'Centre-ville',
            'description' => 'Description modifiée.',
            'ville_id' => $ville->id,
        ])->assertOk()
            ->assertJsonPath('distance_monument_km', '3.25');

        $invalidCity = $this->postJson('/api/gerant/hotels', [
            'nom' => 'Hôtel sans ville catalogue',
            'address' => 'Centre-ville',
            'description' => 'Description de test.',
            'ville_id' => 99999,
            'distance_monument_km' => 1,
        ]);
        $invalidCity->assertUnprocessable()->assertJsonValidationErrors(['ville_id']);

        $invalidDistance = $this->postJson('/api/gerant/hotels', [
            'nom' => 'Hôtel avec distance invalide',
            'address' => 'Centre-ville',
            'description' => 'Description de test.',
            'ville_id' => $ville->id,
            'distance_monument_km' => -1,
        ]);
        $invalidDistance->assertUnprocessable()->assertJsonValidationErrors(['distance_monument_km']);

        $missingDistance = $this->postJson('/api/gerant/hotels', [
            'nom' => 'Hôtel sans distance',
            'address' => 'Centre-ville',
            'description' => 'Description de test.',
            'ville_id' => $ville->id,
        ])->assertCreated();
        $this->assertDatabaseHas('hotels', [
            'id' => $missingDistance->json('id'),
            'distance_monument_km' => null,
        ]);
    }

    public function test_city_results_filter_rooms_and_exclude_unknown_distances_only_when_filtering_distance(): void
    {
        $rabat = Ville::where('slug', 'rabat')->firstOrFail();
        $hotel = Hotel::create([
            'nom' => 'Hôtel proche',
            'address' => 'Centre',
            'description' => 'Distance connue.',
            'ville' => $rabat->nom,
            'ville_id' => $rabat->id,
            'distance_monument_km' => 3.25,
        ]);
        $room = Room::create([
            'hotel_id' => $hotel->id,
            'type' => 'Suite',
            'numero' => 1,
            'capacite' => 2,
            'tarif_nuit' => 140,
            'estDisponible' => true,
        ]);
        $unknownDistanceHotel = Hotel::create([
            'nom' => 'Hôtel sans distance',
            'address' => 'Quartier',
            'description' => 'Distance inconnue.',
            'ville' => $rabat->nom,
            'ville_id' => $rabat->id,
            'distance_monument_km' => null,
        ]);
        Room::create([
            'hotel_id' => $unknownDistanceHotel->id,
            'type' => 'Standard',
            'numero' => 2,
            'capacite' => 2,
            'tarif_nuit' => 100,
            'estDisponible' => true,
        ]);

        $this->getJson('/api/villes/rabat?'.http_build_query([
            'type' => 'Suite',
            'prix_max' => 150,
            'distance_max' => 5,
            'nombre_personnes' => 2,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'hotels')
            ->assertJsonPath('hotels.0.id', $hotel->id)
            ->assertJsonPath('hotels.0.chambres.0.id', $room->id);

        $this->getJson('/api/villes/rabat?distance_max=5')
            ->assertOk()
            ->assertJsonCount(1, 'hotels')
            ->assertJsonPath('hotels.0.id', $hotel->id);

        $this->getJson('/api/villes/rabat')
            ->assertOk()
            ->assertJsonFragment(['nom' => $unknownDistanceHotel->nom]);
    }

    public function test_city_date_availability_uses_overlap_rules_and_allows_adjacent_stays(): void
    {
        $rabat = Ville::where('slug', 'rabat')->firstOrFail();
        $hotel = Hotel::create([
            'nom' => 'Hôtel dates',
            'address' => 'Centre',
            'description' => 'Hôtel de test.',
            'ville' => $rabat->nom,
            'ville_id' => $rabat->id,
        ]);
        $room = Room::create([
            'hotel_id' => $hotel->id,
            'type' => 'Standard',
            'numero' => 3,
            'capacite' => 2,
            'tarif_nuit' => 120,
            'estDisponible' => true,
        ]);
        $client = User::factory()->create(['role' => 'client']);
        $arrival = now()->addDays(5)->toDateString();
        $departure = now()->addDays(7)->toDateString();
        Reservation::create([
            'user_id' => $client->id,
            'room_id' => $room->id,
            'date_arrivee' => $arrival,
            'date_depart' => $departure,
            'nombre_personnes' => 1,
            'prix_nuit' => 120,
            'prix_total' => 240,
        ]);

        $overlap = $this->getJson('/api/villes/rabat?'.http_build_query([
            'disponible' => 1,
            'date_arrivee' => now()->addDays(6)->toDateString(),
            'date_depart' => now()->addDays(8)->toDateString(),
            'nombre_personnes' => 1,
        ]));
        $overlap->assertOk()->assertJsonCount(0, 'hotels');

        $adjacent = $this->getJson('/api/villes/rabat?'.http_build_query([
            'disponible' => 1,
            'date_arrivee' => $departure,
            'date_depart' => now()->addDays(9)->toDateString(),
            'nombre_personnes' => 1,
        ]));
        $adjacent->assertOk()
            ->assertJsonCount(1, 'hotels')
            ->assertJsonPath('hotels.0.chambres.0.id', $room->id);
    }

    public function test_city_seeder_maps_only_known_names_and_preserves_legacy_values_and_rooms(): void
    {
        $knownAlias = $this->createHotel('Casa');
        $knownCaseVariant = $this->createHotel('agadir');
        $unknown = $this->createHotel('Ville inconnue');
        $room = Room::create([
            'hotel_id' => $knownAlias->id,
            'type' => 'Standard',
            'numero' => 1,
            'capacite' => '2',
            'tarif_nuit' => 100,
            'estDisponible' => true,
        ]);

        Log::shouldReceive('warning')
            ->once()
            ->with('Unmapped hotel city left unchanged during city seeding.', [
                'hotel_id' => $unknown->id,
                'ville' => 'Ville inconnue',
            ]);

        (new VilleSeeder())->run();

        $this->assertSame(
            Ville::where('slug', 'casablanca')->value('id'),
            $knownAlias->fresh()->ville_id
        );
        $this->assertSame('Casa', $knownAlias->fresh()->ville);
        $this->assertSame(
            Ville::where('slug', 'agadir')->value('id'),
            $knownCaseVariant->fresh()->ville_id
        );
        $this->assertNull($unknown->fresh()->ville_id);
        $this->assertSame($room->id, $knownAlias->fresh()->chambres()->firstOrFail()->id);

        $this->getJson('/api/hotels')->assertOk()->assertJsonMissing([
            'nom' => 'Hôtel Ville inconnue',
        ]);

        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));
        $this->getJson('/api/gerant/hotels')->assertOk()->assertJsonFragment([
            'nom' => 'Hôtel Ville inconnue',
            'ville' => 'Ville inconnue',
            'ville_id' => null,
        ]);
    }

    public function test_city_seeder_is_idempotent(): void
    {
        $agadirId = Ville::where('slug', 'agadir')->value('id');

        $this->seed(VilleSeeder::class);

        $this->assertSame(15, Ville::count());
        $this->assertSame($agadirId, Ville::where('slug', 'agadir')->value('id'));
    }

    private function createHotel(string $ville): Hotel
    {
        return Hotel::create([
            'nom' => 'Hôtel '.$ville,
            'address' => 'Adresse de test',
            'description' => 'Description de test.',
            'ville' => $ville,
        ]);
    }
}
