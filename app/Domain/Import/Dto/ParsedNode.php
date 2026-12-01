<?php

namespace App\Domain\Import\Dto;

final class ParsedNode
{
    /**
     * @param  list<ParsedNode>  $children
     * @param  list<array{title: string, url: string|null, kind: string}>  $resources
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $title,
        public string $type = 'task',
        public int $confidence = 100,
        public ?int $estimateMinutes = null,
        public ?string $description = null,
        public ?string $status = null,
        public array $meta = [],
        public array $resources = [],
        public array $children = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $children = [];

        if (is_array($data['children'] ?? null)) {
            foreach ($data['children'] as $child) {
                if (is_array($child)) {
                    $children[] = self::fromArray($child);
                }
            }
        }

        $resources = [];

        if (is_array($data['resources'] ?? null)) {
            foreach ($data['resources'] as $resource) {
                if (! is_array($resource)) {
                    continue;
                }

                $title = trim((string) ($resource['title'] ?? ''));

                if ($title === '') {
                    continue;
                }

                $url = $resource['url'] ?? null;

                $resources[] = [
                    'title' => $title,
                    'url' => is_string($url) && $url !== '' ? $url : null,
                    'kind' => is_string($resource['kind'] ?? null) ? $resource['kind'] : 'other',
                ];
            }
        }

        /** @var array<string, mixed> $meta */
        $meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];

        $estimate = $data['estimate_minutes'] ?? null;

        return new self(
            title: (string) ($data['title'] ?? 'Untitled'),
            type: is_string($data['type'] ?? null) ? $data['type'] : 'task',
            confidence: is_int($data['confidence'] ?? null) ? $data['confidence'] : 100,
            estimateMinutes: is_int($estimate) ? $estimate : null,
            description: is_string($data['description'] ?? null) ? $data['description'] : null,
            status: is_string($data['status'] ?? null) ? $data['status'] : null,
            meta: $meta,
            resources: $resources,
            children: $children,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'type' => $this->type,
            'confidence' => $this->confidence,
            'estimate_minutes' => $this->estimateMinutes,
            'description' => $this->description,
            'status' => $this->status,
            'meta' => $this->meta,
            'resources' => $this->resources,
            'children' => array_map(
                fn (ParsedNode $child): array => $child->toArray(),
                $this->children,
            ),
        ];
    }
}
