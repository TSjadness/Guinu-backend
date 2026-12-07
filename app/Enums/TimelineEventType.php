<?php

namespace App\Enums;

enum TimelineEventType: string
{
    case Created = 'created';
    case StatusChanged = 'status_changed';
    case Payment = 'payment';
    case Note = 'note';
    case Edited = 'edited';
    case Tracking = 'tracking';
    case Invoice = 'invoice';
    case Return = 'return';
    case Email = 'email';
}
