<?php

namespace App\Enums;

enum NotificationKind: string
{
    case LowStock = 'low_stock';
    case NewOrder = 'new_order';
    case WholesalePending = 'wholesale_pending';
    case ReturnRequested = 'return_requested';
    case ReviewPending = 'review_pending';
    case DataRequest = 'data_request';
    case System = 'system';
}
