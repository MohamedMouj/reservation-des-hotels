<?php

namespace App\Services;

enum ReservationActionResult
{
    case ROOM_UNAVAILABLE;
    case NOT_CANCELLABLE;
    case CANNOT_REACTIVATE;
}
