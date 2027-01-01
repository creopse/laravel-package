<?php

namespace Creopse\Creopse\Http\Resources\News;

use Creopse\Creopse\Http\Resources\PublicUserResource;
use Creopse\Creopse\Models\NewsComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin NewsComment
 */
class CommentResource extends JsonResource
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
            'name' => $this->name,
            'email' => $this->when($this->resource->isEmailVisibleTo($request->user('sanctum')), $this->email),
            'content' => $this->content,
            'isActive' => $this->is_active,
            'isAwaitingApproval' => $this->resource->isAwaitingApproval(),
            'createdAt' => $this->created_at,
            'updatedAt' => $this->updated_at,
            'article' => $this->whenLoaded('article', function () {
                return new ArticleResource($this->article->load(['categories:id,name,slug', 'tags:id,name,slug']));
            }),
            'author' => $this->whenLoaded('author', function () {
                return new PublicUserResource($this->author);
            }),
        ];
    }
}
