<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Room extends Model
{
    //

    use HasFactory;

    protected $fillable = [
        'hotel_id', 
        'type', 
        'numero', 
        'capacite', 
        'tarif_nuit', 
        'estDisponible'
    ];

    protected $casts = [
        'capacite' => 'integer',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function photos(): MorphMany
    {
        return $this->morphMany(GalleryPhoto::class, 'imageable')->orderBy('position');
    }

    public function estDisponible(): bool
    {
        return (bool) $this->getAttribute('estDisponible');
    }

    public function changeStatus(bool $disponible): bool
    {
        $this->setAttribute('estDisponible', $disponible);

        return $this->save();
    }
}
