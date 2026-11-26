<?php

namespace App\Services;

enum PaymentActionResult
{
    case NOT_OWNER;
    case RESERVATION_NOT_CONFIRMED;
    case RESERVATION_NOT_CANCELLED;
    case INVALID_PAYMENT;
}
