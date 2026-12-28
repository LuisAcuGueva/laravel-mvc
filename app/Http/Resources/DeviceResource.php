<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeviceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_agent' => $this->user_agent,
            'ip_address' => $this->ip_address,
            'current' => $this->id === $request->attributes->get('auth_session')->id,
            'created_at' => $this->created_at->toIso8601String(),
            'last_used_at' => $this->last_used_at->toIso8601String(),
        ];
    }
}
