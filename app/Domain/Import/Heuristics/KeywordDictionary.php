<?php

namespace App\Domain\Import\Heuristics;

final class KeywordDictionary
{
    /** @var array<string, list<string>> */
    private array $keywords;

    /**
     * @param  array<string, mixed>|null  $keywords
     */
    public function __construct(?array $keywords = null)
    {
        /** @var mixed $configured */
        $configured = $keywords ?? config('import.keywords', []);

        $this->keywords = $this->normalize($configured);
    }

    /**
     * Determine whether the text mentions any keyword of the group.
     */
    public function matches(string $text, string $group): bool
    {
        foreach ($this->keywords[$group] ?? [] as $keyword) {
            if ($keyword !== '' && mb_stripos($text, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function all(string $group): array
    {
        return $this->keywords[$group] ?? [];
    }

    /**
     * @return array<string, list<string>>
     */
    private function normalize(mixed $keywords): array
    {
        if (! is_array($keywords)) {
            return [];
        }

        $normalized = [];

        foreach ($keywords as $group => $values) {
            if (! is_string($group) || ! is_array($values)) {
                continue;
            }

            $normalized[$group] = array_values(array_filter(
                array_map(
                    fn (mixed $value): string => is_string($value) ? $value : '',
                    $values,
                ),
                fn (string $value): bool => $value !== '',
            ));
        }

        return $normalized;
    }
}
