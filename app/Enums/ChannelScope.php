<?php

namespace App\Enums;

enum ChannelScope: string
{
    case Retail = 'retail';
    case Wholesale = 'wholesale';
    case Both = 'both';
}
