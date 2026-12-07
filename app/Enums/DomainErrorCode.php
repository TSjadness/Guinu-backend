<?php

namespace App\Enums;

enum DomainErrorCode: string
{
    case NotFound = 'NOT_FOUND';
    case Conflict = 'CONFLICT';
    case Validation = 'VALIDATION';
    case Forbidden = 'FORBIDDEN';
    case Unauthenticated = 'UNAUTHENTICATED';
    case InvalidTransition = 'INVALID_TRANSITION';
    case OutOfStock = 'OUT_OF_STOCK';
    case BusinessRule = 'BUSINESS_RULE';
    case ReadOnly = 'READ_ONLY';
    case NotImplemented = 'NOT_IMPLEMENTED';

    public function httpStatus(): int
    {
        return match ($this) {
            self::Validation, self::BusinessRule => 422,
            self::Unauthenticated => 401,
            self::Forbidden, self::ReadOnly => 403,
            self::NotFound => 404,
            self::Conflict, self::InvalidTransition, self::OutOfStock => 409,
            self::NotImplemented => 501,
        };
    }
}
