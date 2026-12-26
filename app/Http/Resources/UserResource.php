<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
final class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'balance' => (float) ($this->balance ?? 0),
            'preferred_language' => $this->preferred_language->value,
            // Tells the app which layout direction to use (RTL for Arabic, LTR for English).
            'direction' => $this->preferred_language->direction(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
