<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin Customer */
class CustomerAuthResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'type' => $this->type->value,
            'customerId' => $this->id,
            'wholesaleStatus' => $this->whenLoaded('wholesaleAccount', fn () => $this->wholesaleAccount?->status?->value),
            'phone' => $this->phone,
            'avatar' => $this->avatar,
            'marketingOptIn' => $this->marketing_opt_in,
            'cpf' => $this->cpf,
            'birthDate' => $this->birth_date,
            'dataDeletionRequestedAt' => $this->data_deletion_requested_at
                ? Carbon::parse($this->data_deletion_requested_at)->toISOString()
                : null,
        ];
    }
}
