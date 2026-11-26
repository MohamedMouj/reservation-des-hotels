<?php

namespace Tests\Feature;

use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Models\Ville;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_booking_owner_can_process_a_pending_payment(): void
    {
        [$room] = $this->createHotelAndRoom();
        $owner = User::factory()->create(['role' => User::ROLE_CLIENT]);
        $otherClient = User::factory()->create(['role' => User::ROLE_CLIENT]);
        $gerant = User::factory()->create(['role' => User::ROLE_GERANT]);
        $payment = $this->createPayment($room, $owner, Payment::STATUS_PENDING);

        Sanctum::actingAs($otherClient);
        $this->postJson("/api/payments/{$payment->id}/process")->assertNotFound();

        Sanctum::actingAs($gerant);
        $this->postJson("/api/payments/{$payment->id}/process")->assertForbidden();

        Sanctum::actingAs($owner);
        $this->postJson("/api/payments/{$payment->id}/process")
            ->assertOk()
            ->assertJsonPath('payment.payment_status', Payment::STATUS_DEMO_PAID);
    }

    public function test_an_owner_or_gerant_can_refund_only_after_cancellation(): void
    {
        [$room] = $this->createHotelAndRoom();
        $owner = User::factory()->create(['role' => User::ROLE_CLIENT]);
        $gerant = User::factory()->create(['role' => User::ROLE_GERANT]);
        $clientPayment = $this->createPayment(
            $room,
            $owner,
            Payment::STATUS_DEMO_PAID,
            Reservation::STATUS_CONFIRMED
        );

        Sanctum::actingAs($owner);
        $this->postJson("/api/payments/{$clientPayment->id}/refund")->assertConflict();

        $clientPayment->reservation->update(['statut' => Reservation::STATUS_CANCELLED]);
        $this->postJson("/api/payments/{$clientPayment->id}/refund")
            ->assertOk()
            ->assertJsonPath('payment.payment_status', Payment::STATUS_REFUNDED);

        $gerantPayment = $this->createPayment(
            $room,
            $owner,
            Payment::STATUS_DEMO_PAID,
            Reservation::STATUS_CANCELLED
        );

        Sanctum::actingAs($gerant);
        $this->postJson("/api/payments/{$gerantPayment->id}/refund")
            ->assertOk()
            ->assertJsonPath('payment.payment_status', Payment::STATUS_REFUNDED);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);
        $this->postJson("/api/payments/{$gerantPayment->id}/refund")->assertForbidden();
    }

    private function createHotelAndRoom(): array
    {
        $city = Ville::create([
            'nom' => 'Rabat',
            'slug' => 'rabat',
            'monument_celebre' => 'Kasbah des Oudayas',
            'image_path' => 'images/cities/rabat.jpg',
        ]);
        $hotel = Hotel::create([
            'nom' => 'Hôtel de paiement',
            'address' => 'Rabat',
            'description' => 'Hôtel de test.',
            'ville' => $city->nom,
            'ville_id' => $city->id,
        ]);
        $room = Room::create([
            'hotel_id' => $hotel->id,
            'type' => 'Standard',
            'numero' => 101,
            'capacite' => 2,
            'tarif_nuit' => 100,
            'estDisponible' => true,
        ]);

        return [$room];
    }

    private function createPayment(
        Room $room,
        User $owner,
        string $paymentStatus,
        string $reservationStatus = Reservation::STATUS_CONFIRMED
    ): Payment {
        $reservation = Reservation::create([
            'user_id' => $owner->id,
            'room_id' => $room->id,
            'date_arrivee' => now()->addDays(3)->toDateString(),
            'date_depart' => now()->addDays(5)->toDateString(),
            'nombre_personnes' => 1,
            'prix_nuit' => 100,
            'prix_total' => 200,
            'statut' => $reservationStatus,
        ]);

        return Payment::create([
            'reservation_id' => $reservation->id,
            'amount' => 200,
            'payment_method' => Payment::METHOD_DEMO,
            'payment_status' => $paymentStatus,
            'payment_date' => now()->toDateString(),
        ]);
    }
}
