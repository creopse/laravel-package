<?php

namespace Creopse\Creopse\Http\Resources;

use Creopse\Creopse\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The author of a public content. Anyone can read it: never add contact
 * details, roles or account data here, UserResource is made for that.
 *
 * @mixin User
 */
class PublicUserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'avatar' => $this->avatar,
            'avatarUrl' => $this->avatar_url,
            'username' => $this->username,
            'fullname' => $this->fullname,
            'lastname' => $this->lastname,
            'firstname' => $this->firstname,
        ];
    }
}
