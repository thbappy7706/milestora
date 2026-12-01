<?php

namespace App\Domain\Import\Heuristics;

final class NodeTypeClassifier
{
    public function __construct(private readonly KeywordDictionary $dictionary) {}

    /**
     * Classify a heading or list item into a node type with confidence 0–100.
     *
     * @return array{type: string, confidence: int}
     */
    public function classify(string $title, int $headingLevel = 0, bool $isListItem = false): array
    {
        if ($this->dictionary->matches($title, 'phase') && $headingLevel <= 2) {
            return ['type' => 'phase', 'confidence' => 93];
        }

        if ($this->dictionary->matches($title, 'project')) {
            return ['type' => 'project', 'confidence' => 95];
        }

        if ($this->dictionary->matches($title, 'checkpoint')) {
            return ['type' => 'checkpoint', 'confidence' => 94];
        }

        if ($this->dictionary->matches($title, 'note')) {
            return ['type' => 'note', 'confidence' => 86];
        }

        if ($isListItem) {
            return ['type' => 'task', 'confidence' => 92];
        }

        if ($this->dictionary->matches($title, 'week')) {
            return ['type' => 'section', 'confidence' => 88];
        }

        return match (true) {
            $headingLevel === 2 => ['type' => 'section', 'confidence' => 78],
            $headingLevel === 3 => ['type' => 'section', 'confidence' => 84],
            $headingLevel >= 4 => ['type' => 'topic', 'confidence' => 82],
            default => ['type' => 'topic', 'confidence' => 72],
        };
    }
}
