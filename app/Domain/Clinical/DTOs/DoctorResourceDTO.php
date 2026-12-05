<?php

namespace App\Domain\Clinical\DTOs;

use Illuminate\Foundation\Http\FormRequest;

final readonly class DoctorResourceDTO
{
    public function __construct(
        public int $userId,
        public int $organizationId,
        public string $name,
        public ?string $description,
        public string $category,
        public ?string $content,
        public array $tags,
        public bool $isActive,
        public bool $removeFile = false,
    ) {}

    public static function fromRequest(FormRequest $request): self
    {
        $v = $request->validated();
        $user = $request->user();

        return new self(
            userId: $user->id,
            organizationId: (int) ($user->currentOrganization?->id ?? $user->current_organization_id),
            name: $v['name'],
            description: $v['description'] ?? null,
            category: $v['category'],
            content: $v['content'] ?? null,
            tags: $v['tags'] ?? [],
            isActive: $v['is_active'] ?? true,
            removeFile: (bool) ($v['remove_file'] ?? false),
        );
    }

    public function toResourceAttributes(): array
    {
        return [
            'user_id' => $this->userId,
            'organization_id' => $this->organizationId,
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category,
            'content' => $this->content,
            'tags' => $this->tags,
            'is_active' => $this->isActive,
        ];
    }
}
