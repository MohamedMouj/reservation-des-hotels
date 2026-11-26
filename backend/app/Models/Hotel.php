<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Hotel extends Model
{
    //
    use HasFactory;
    protected $fillable = [
        'nom',
        'address',
        'description',
        'ville',
        'ville_id',
        'distance_monument_km',
    ];

    protected $casts = [
        'distance_monument_km' => 'decimal:2',
    ];

    public function villeCatalogue(): BelongsTo
    {
        return $this->belongsTo(Ville::class, 'ville_id');
    }

    public function chambres(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function avis(): HasMany
    {
        return $this->hasMany(Avis::class);
    }

    public function photos(): MorphMany
    {
        return $this->morphMany(GalleryPhoto::class, 'imageable')->orderBy('position');
    }

    public function getChambreDisponible(): Collection
    {
        return $this->chambres()
            ->where('estDisponible', true)
            ->get();
    }

    public function getRateMoyenne(): int
    {
        return (int) round((float) ($this->chambres()->avg('tarif_nuit') ?? 0));
    }
}
