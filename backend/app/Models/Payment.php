<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const METHOD_DEMO = 'en_ligne_demo';
    public const STATUS_PENDING = 'en_attente';
    public const STATUS_DEMO_PAID = 'payee_demo';
    public const STATUS_REFUNDED = 'remboursee_demo';

    protected $fillable = [
        'reservation_id',
        'amount',
        'payment_date',
        'payment_method',
        'payment_status',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
    ];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function processPayment(): bool
    {
        if ($this->payment_method !== self::METHOD_DEMO || $this->payment_status !== self::STATUS_PENDING) {
            return false;
        }

        $this->amount = $this->reservation->prix_total;
        $this->payment_status = self::STATUS_DEMO_PAID;
        $this->payment_date = now()->toDateString();

        return $this->save();
    }

    public function refund(): bool
    {
        if ($this->payment_method !== self::METHOD_DEMO || $this->payment_status !== self::STATUS_DEMO_PAID) {
            return false;
        }

        $this->payment_status = self::STATUS_REFUNDED;

        return $this->save();
    }
}
