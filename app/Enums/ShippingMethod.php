<?php

namespace App\Enums;

enum ShippingMethod: string
{
    case Pac = 'pac';
    case Sedex = 'sedex';
    case Pickup = 'pickup';
}
