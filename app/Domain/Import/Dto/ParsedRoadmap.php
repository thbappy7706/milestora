<?php

namespace App\Domain\Import\Dto;

final class ParsedRoadmap
{
    /**
     * @param  list<ParsedNode>  $nodes
     * @param  list<string>  $warnings
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $title,
        public ?string $description = null,
        public array $meta = [],
        public array $nodes = [],
        public array $warnings = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $nodes = [];

        if (is_array($data['nodes'] ?? null)) {
            foreach ($data['nodes'] as $node) {
                if (is_array($node)) {
                    $nodes[] = ParsedNode::fromArray($node);
                }
            }
        }

        $warnings = [];

        if (is_array($data['warnings'] ?? null)) {
            foreach ($data['warnings'] as $warning) {
                if (is_string($warning)) {
                    $warnings[] = $warning;
                }
            }
        }

        /** @var array<string, mixed> $meta */
        $meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];

        return new self(
            title: (string) ($data['title'] ?? 'Imported roadmap'),
            description: is_string($data['description'] ?? null) ? $data['description'] : null,
            meta: $meta,
            nodes: $nodes,
            warnings: $warnings,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'meta' => $this->meta,
            'nodes' => array_map(
                fn (ParsedNode $node): array => $node->toArray(),
                $this->nodes,
            ),
            'warnings' => $this->warnings,
        ];
    }

    /**
     * Count every node in the parsed tree.
     */
    public function nodeCount(): int
    {
        return $this->countNodes($this->nodes);
    }

    /**
     * @param  list<ParsedNode>  $nodes
     */
    private function countNodes(array $nodes): int
    {
        $count = 0;

        foreach ($nodes as $node) {
            $count += 1 + $this->countNodes($node->children);
        }

        return $count;
    }
}
