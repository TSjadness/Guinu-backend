<?php

namespace App\Exceptions;

use App\Enums\DomainErrorCode;
use RuntimeException;

class DomainException extends RuntimeException
{
    /** @param array<string,string> $fieldErrors campo → mensagem (primeira) */
    public function __construct(
        public readonly DomainErrorCode $errorCode,
        string $message,
        public readonly array $fieldErrors = [],
        public readonly array $domainDetails = [],
    ) {
        parent::__construct($message);
    }

    public static function validation(string $message, array $fieldErrors = []): static
    {
        return new static(DomainErrorCode::Validation, $message, $fieldErrors);
    }

    public static function notFound(string $message = 'Recurso não encontrado.'): static
    {
        return new static(DomainErrorCode::NotFound, $message);
    }

    public static function conflict(string $message): static
    {
        return new static(DomainErrorCode::Conflict, $message);
    }

    public static function forbidden(string $message): static
    {
        return new static(DomainErrorCode::Forbidden, $message);
    }

    public static function unauthenticated(string $message = 'Não autenticado.'): static
    {
        return new static(DomainErrorCode::Unauthenticated, $message);
    }

    public static function invalidTransition(string $from, string $to): static
    {
        return new static(
            DomainErrorCode::InvalidTransition,
            "Não é possível mudar o pedido de \"{$from}\" para \"{$to}\".",
        );
    }

    public static function outOfStock(string $message, array $details = []): static
    {
        return new static(DomainErrorCode::OutOfStock, $message, domainDetails: $details);
    }

    public static function businessRule(string $message, array $details = []): static
    {
        return new static(DomainErrorCode::BusinessRule, $message, domainDetails: $details);
    }

    public static function readOnly(string $message = 'Operação não permitida no modo somente leitura.'): static
    {
        return new static(DomainErrorCode::ReadOnly, $message);
    }

    public static function notImplemented(string $message = 'Funcionalidade não implementada.'): static
    {
        return new static(DomainErrorCode::NotImplemented, $message);
    }

    public function httpStatus(): int
    {
        return $this->errorCode->httpStatus();
    }

    public function toArray(): array
    {
        $response = [
            'code' => $this->errorCode->value,
            'message' => $this->getMessage(),
        ];

        if (! empty($this->fieldErrors)) {
            $response['errors'] = array_map(fn ($msg) => [$msg], $this->fieldErrors);
            $response['details'] = array_merge(
                $this->domainDetails,
                ['fieldErrors' => $this->fieldErrors],
            );
        } elseif (! empty($this->domainDetails)) {
            $response['details'] = $this->domainDetails;
        }

        return $response;
    }
}
