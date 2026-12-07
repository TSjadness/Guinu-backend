<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class AuthUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $customer = $this->customer;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'permissions' => $this->permissions ?? [],
            'customerId' => $customer?->id,
            'wholesaleStatus' => $customer?->wholesaleAccount?->status?->value,
            'phone' => $customer?->phone,
            'avatar' => $this->avatar,
            'adminPrefs' => $this->admin_prefs,
        ];
    }
}
