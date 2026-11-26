<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Database\Eloquent\Builder;

class RoomAvailabilityService
{
    public function chambresEligiblesPourVoyageurs(int $nombrePersonnes): Builder
    {
        return Room::query()
            ->where('estDisponible', true)
            ->where('capacite', '>=', $nombrePersonnes)
            ->whereHas('hotel', function (Builder $query) {
                $query->whereNotNull('ville_id')
                    ->whereHas('villeCatalogue');
            });
    }

    public function chambresDisponiblesPourDates(
        string $arrivee,
        string $depart,
        int $nombrePersonnes
    ): Builder {
        return $this->chambresEligiblesPourVoyageurs($nombrePersonnes)
            ->whereDoesntHave('reservations', function (Builder $query) use ($arrivee, $depart) {
                $query->where('statut', '!=', Reservation::STATUS_CANCELLED)
                    ->whereDate('date_arrivee', '<', $depart)
                    ->whereDate('date_depart', '>', $arrivee);
            });
    }

    public function estDisponiblePourDates(
        int $roomId,
        string $arrivee,
        string $depart,
        int $nombrePersonnes
    ): bool {
        return $this->chambresDisponiblesPourDates($arrivee, $depart, $nombrePersonnes)
            ->whereKey($roomId)
            ->exists();
    }
}
