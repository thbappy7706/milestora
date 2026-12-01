<?php

namespace App\Actions\Node;

use App\Models\Node;
use App\Models\Roadmap;
use App\Support\ProgressCalculator;
use Illuminate\Support\Facades\DB;

class CreateNodesFromOutline
{
    public function __construct(private readonly ProgressCalculator $calculator) {}

    /**
     * Turn an indented outline into a branch of the roadmap tree.
     *
     * Bullets, ordered list markers, task boxes, and Markdown headings are
     * stripped so pasted outlines and Markdown snippets both work.
     */
    public function handle(Roadmap $roadmap, string $outline, int $rootTypeId, int $childTypeId): int
    {
        return DB::transaction(function () use ($roadmap, $outline, $rootTypeId, $childTypeId): int {
            /** @var list<array{indent: int, node: Node}> $stack */
            $stack = [];
            $position = [];
            $created = 0;

            foreach (preg_split('/\R/u', $outline) ?: [] as $line) {
                $parsed = $this->parseLine($line);

                if ($parsed === null) {
                    continue;
                }

                [$indent, $title] = $parsed;

                while ($stack !== [] && $stack[count($stack) - 1]['indent'] >= $indent) {
                    array_pop($stack);
                }

                $parent = $stack === [] ? null : $stack[count($stack) - 1]['node'];
                $parentKey = $parent instanceof Node ? $parent->id : 0;

                $position[$parentKey] = ($position[$parentKey] ?? 0) + 1024;

                $node = new Node;
                $node->roadmap_id = $roadmap->id;
                $node->parent_id = $parent?->id;
                $node->node_type_id = max(0, $parent instanceof Node ? $childTypeId : $rootTypeId);
                $node->title = $title;
                $node->depth = max(0, ($parent instanceof Node ? $parent->depth : -1) + 1);
                $node->position = $position[$parentKey];
                $node->weight = 1;
                $node->path = '';
                $node->save();

                $node->forceFill([
                    'path' => ($parent instanceof Node ? $parent->path : '/').$node->id.'/',
                ])->saveQuietly();

                $stack[] = ['indent' => $indent, 'node' => $node];
                $created++;
            }

            if ($created > 0) {
                $this->calculator->recalculateRoadmap($roadmap);
            }

            return $created;
        });
    }

    /**
     * @return array{0: int, 1: string}|null
     */
    private function parseLine(string $line): ?array
    {
        $line = rtrim(str_replace("\t", '    ', $line));

        if (trim($line) === '') {
            return null;
        }

        $indent = strlen($line) - strlen(ltrim($line));
        $text = trim($line);

        if (preg_match('/^(#{1,6})\s+(.*)$/u', $text, $matches) === 1) {
            $indent = (strlen($matches[1]) - 1) * 2;
            $text = trim($matches[2]);
        } else {
            $text = trim((string) preg_replace('/^(?:[-*+]|\d+[.)])\s+/u', '', $text));
            $text = trim((string) preg_replace('/^\[[ xX]\]\s*/u', '', $text));
        }

        if ($text === '') {
            return null;
        }

        return [$indent, mb_substr($text, 0, 255)];
    }
}
