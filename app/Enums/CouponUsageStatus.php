<?php

namespace App\Enums;

enum CouponUsageStatus: string
{
    case Reserved = 'reserved';
    case Confirmed = 'confirmed';
    case Voided = 'voided';
}
