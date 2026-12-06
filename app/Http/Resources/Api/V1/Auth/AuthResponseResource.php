<?php

namespace App\Http\Resources\Api\V1\Auth;

use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthResponseResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'message' => $this['message'],
            'data' => [
                'user' => UserResource::make($this['user']),
                'token' => $this['token'],
            ],
        ];
    }
}
