<?php

namespace App\Domain\Import\Parsers;

use App\Domain\Import\Contracts\RoadmapParser;
use App\Domain\Import\Dto\ParsedNode;
use App\Domain\Import\Dto\ParsedRoadmap;
use App\Domain\Import\Heuristics\DurationExtractor;
use App\Domain\Import\Heuristics\KeywordDictionary;
use App\Domain\Import\Heuristics\NodeTypeClassifier;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Extension\Table\TableCell;
use League\CommonMark\Extension\Table\TableRow;
use League\CommonMark\Extension\Table\TableSection;
use League\CommonMark\Extension\TaskList\TaskListItemMarker;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser as CommonMarkParser;

final class MarkdownParser implements RoadmapParser
{
    private CommonMarkParser $parser;

    private KeywordDictionary $dictionary;

    private DurationExtractor $extractor;

    private NodeTypeClassifier $classifier;

    /** @var list<ParsedNode> */
    private array $roots = [];

    /** @var list<array{level: int, node: ParsedNode}> */
    private array $stack = [];

    /** @var list<string> */
    private array $description = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var array<string, mixed> */
    private array $meta = [];

    private ?string $title = null;

    private ?string $pendingLabel = null;

    private bool $seenHeading = false;

    public function __construct(?KeywordDictionary $dictionary = null, ?DurationExtractor $extractor = null)
    {
        $this->dictionary = $dictionary ?? new KeywordDictionary;
        $this->extractor = $extractor ?? new DurationExtractor(
            (int) config('import.default_daily_goal_minutes', 120),
            (int) config('import.default_active_days', 6),
        );
        $this->classifier = new NodeTypeClassifier($this->dictionary);

        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);

        $this->parser = new CommonMarkParser($environment);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function parse(string $contents, array $context = []): ParsedRoadmap
    {
        $this->reset();

        $document = $this->parser->parse($this->extractor->normalizeDigits($contents));

        foreach ($document->children() as $block) {
            $this->handleBlock($block);
        }

        $description = trim(implode("\n\n", $this->description));

        return new ParsedRoadmap(
            title: $this->title ?? 'Imported roadmap',
            description: $description === '' ? null : $description,
            meta: $this->meta,
            nodes: $this->roots,
            warnings: $this->warnings,
        );
    }

    private function reset(): void
    {
        $this->roots = [];
        $this->stack = [];
        $this->description = [];
        $this->warnings = [];
        $this->meta = [];
        $this->title = null;
        $this->pendingLabel = null;
        $this->seenHeading = false;
    }

    private function handleBlock(Node $block): void
    {
        if ($block instanceof Heading) {
            $this->handleHeading($block);

            return;
        }

        if ($block instanceof BlockQuote) {
            $this->handleBlockQuote($block);

            return;
        }

        if ($block instanceof ListBlock) {
            $this->handleListBlock($block, $this->currentNode());

            return;
        }

        if ($block instanceof Table) {
            $this->handleTable($block);

            return;
        }

        if ($block instanceof Paragraph) {
            $this->handleParagraph($block);

            return;
        }

        if ($block instanceof FencedCode || $block instanceof IndentedCode) {
            $this->handleCode($block->getLiteral());
        }
    }

    private function handleHeading(Heading $heading): void
    {
        $title = trim($this->inlineText($heading));
        $level = $heading->getLevel();

        if ($title === '') {
            return;
        }

        if ($level === 1) {
            if (! $this->seenHeading && $this->title === null) {
                $this->title = $title;
                $this->seenHeading = true;

                return;
            }

            $level = 2;
        }

        $level = min(6, max(2, $level));
        $this->seenHeading = true;

        $classification = $this->classifier->classify($title, $level);
        $duration = $this->extractor->extract($title);

        $node = new ParsedNode(
            title: $title,
            type: $classification['type'],
            confidence: $classification['confidence'],
            estimateMinutes: $duration['minutes'] ?? null,
            meta: $this->weekMeta($title),
        );

        while ($this->stack !== [] && $this->stack[count($this->stack) - 1]['level'] >= $level) {
            array_pop($this->stack);
        }

        $parent = $this->currentNode();

        if ($parent === null) {
            $this->roots[] = $node;
        } else {
            $parent->children[] = $node;
        }

        $this->stack[] = ['level' => $level, 'node' => $node];
        $this->pendingLabel = null;
    }

    private function handleBlockQuote(BlockQuote $block): void
    {
        $text = trim($this->blockText($block));

        if ($text === '') {
            return;
        }

        $target = $this->currentNode();

        if ($target === null && $this->roots === []) {
            $this->description[] = $text;

            $weeks = $this->extractor->weeks($text);

            if ($weeks !== null) {
                $this->meta['total_weeks'] = $weeks;
            }

            $minutes = $this->extractor->dailyMinutes($text);

            if ($minutes !== null) {
                $this->meta['daily_minutes'] = $minutes;
            }

            return;
        }

        if ($target === null) {
            $this->description[] = $text;

            return;
        }

        $target->description = trim(($target->description ?? '')."\n\n".$text);
    }

    private function handleParagraph(Paragraph $paragraph): void
    {
        $text = trim($this->inlineText($paragraph));

        if ($text === '') {
            return;
        }

        $first = $paragraph->firstChild();

        if ($first instanceof Strong) {
            $label = trim($this->inlineText($first));

            if ($label !== '' && mb_strlen($label) <= 80) {
                $this->pendingLabel = rtrim($label, ':');

                return;
            }
        }

        if (mb_strlen($text) <= 60 && str_ends_with($text, ':')) {
            $this->pendingLabel = rtrim($text, ':');

            return;
        }

        $target = $this->currentNode();

        if ($target === null) {
            $this->description[] = $text;

            return;
        }

        $target->description = trim(($target->description ?? '')."\n\n".$text);
    }

    private function handleListBlock(ListBlock $block, ?ParsedNode $parent): void
    {
        $label = $this->pendingLabel;
        $isResources = $label !== null && $this->dictionary->matches($label, 'resource');
        $isNotes = $label !== null && $this->dictionary->matches($label, 'note');

        if ($label !== null) {
            $this->pendingLabel = null;
        }

        foreach ($block->children() as $item) {
            if (! $item instanceof ListItem) {
                continue;
            }

            $this->handleListItem($item, $parent, $isResources, $isNotes);
        }
    }

    private function handleListItem(ListItem $item, ?ParsedNode $parent, bool $isResources, bool $isNotes): void
    {
        $paragraph = $item->firstChild();
        $text = $paragraph instanceof Paragraph
            ? trim($this->inlineText($paragraph))
            : trim($this->inlineText($item));

        if ($isResources) {
            if ($parent === null || $text === '') {
                $this->warnings[] = 'A resource list appeared before any section and was skipped.';

                return;
            }

            $parent->resources[] = [
                'title' => $text,
                'url' => $paragraph instanceof Paragraph ? $this->linkUrl($paragraph) : null,
                'kind' => 'other',
            ];

            return;
        }

        if ($text === '') {
            return;
        }

        $classification = $this->classifier->classify($text, 0, true);
        $duration = $this->extractor->extract($text);

        $node = new ParsedNode(
            title: $text,
            type: $isNotes ? 'note' : $classification['type'],
            confidence: $isNotes ? 80 : $classification['confidence'],
            estimateMinutes: $duration['minutes'] ?? null,
            status: $paragraph instanceof Paragraph && $this->isChecked($paragraph) ? 'done' : null,
        );

        if ($parent === null) {
            $this->roots[] = $node;
        } else {
            $parent->children[] = $node;
        }

        foreach ($item->children() as $child) {
            if ($child instanceof ListBlock) {
                $this->handleListBlock($child, $node);
            }
        }
    }

    private function handleTable(Table $table): void
    {
        /** @var list<list<string>> $rows */
        $rows = [];

        foreach ($table->children() as $section) {
            $tableRows = $section instanceof TableSection
                ? $section->children()
                : [$section];

            foreach ($tableRows as $row) {
                if (! $row instanceof TableRow) {
                    continue;
                }

                $cells = [];

                foreach ($row->children() as $cell) {
                    if ($cell instanceof TableCell) {
                        $cells[] = trim($this->inlineText($cell));
                    }
                }

                $rows[] = $cells;
            }
        }

        if ($rows === []) {
            return;
        }

        $header = array_map(fn (string $cell): string => mb_strtolower($cell), $rows[0]);

        if ($this->headerHas($header, ['resource', 'link', 'url', 'course', 'book', 'video', 'রিসোর্স', 'লিংক', 'কোর্স', 'বই'])) {
            $target = $this->currentNode();

            if ($target === null) {
                $this->warnings[] = 'A resource table appeared before any section and was skipped.';

                return;
            }

            foreach (array_slice($rows, 1) as $cells) {
                $title = trim($cells[0] ?? '');

                if ($title === '') {
                    continue;
                }

                $url = null;

                foreach ($cells as $cell) {
                    if (str_starts_with(mb_strtolower($cell), 'http')) {
                        $url = $cell;
                        break;
                    }
                }

                $target->resources[] = ['title' => $title, 'url' => $url, 'kind' => 'other'];
            }

            $this->warnings[] = 'Resource table imported as resources.';

            return;
        }

        if ($this->headerHas($header, ['week', 'topic', 'সপ্তাহ', 'বিষয়'])) {
            $parent = $this->currentNode();

            foreach (array_slice($rows, 1) as $cells) {
                $title = trim(implode(': ', array_filter(
                    array_map(fn (string $cell): string => trim($cell), $cells),
                    fn (string $cell): bool => $cell !== '',
                )));

                if ($title === '') {
                    continue;
                }

                $duration = $this->extractor->extract($title);

                $node = new ParsedNode(
                    title: $title,
                    type: 'section',
                    confidence: 80,
                    estimateMinutes: $duration['minutes'] ?? null,
                    meta: $this->weekMeta($title),
                );

                if ($parent === null) {
                    $this->roots[] = $node;
                } else {
                    $parent->children[] = $node;
                }
            }

            return;
        }

        $this->warnings[] = 'A table was kept in the section description.';
    }

    private function handleCode(string $code): void
    {
        $code = trim($code);

        if ($code === '') {
            return;
        }

        $snippet = "```\n".$code."\n```";
        $target = $this->currentNode();

        if ($target === null) {
            $this->description[] = $snippet;

            return;
        }

        $target->description = trim(($target->description ?? '')."\n\n".$snippet);
    }

    private function currentNode(): ?ParsedNode
    {
        if ($this->stack === []) {
            return null;
        }

        return $this->stack[count($this->stack) - 1]['node'];
    }

    private function inlineText(Node $node): string
    {
        $text = '';

        foreach ($node->children() as $child) {
            if ($child instanceof Text) {
                $text .= $child->getLiteral();
            } elseif ($child instanceof TaskListItemMarker) {
                continue;
            } else {
                $text .= $this->inlineText($child);
            }
        }

        return trim($text);
    }

    private function blockText(Node $node): string
    {
        $parts = [];

        foreach ($node->children() as $child) {
            if ($child instanceof Paragraph) {
                $parts[] = $this->inlineText($child);
            } elseif ($child instanceof ListBlock) {
                foreach ($child->children() as $item) {
                    if ($item instanceof ListItem) {
                        $parts[] = $this->inlineText($item);
                    }
                }
            } else {
                $parts[] = $this->blockText($child);
            }
        }

        return trim(implode("\n\n", array_filter($parts, fn (string $part): bool => $part !== '')));
    }

    private function linkUrl(Node $node): ?string
    {
        if ($node instanceof Link) {
            return $node->getUrl();
        }

        foreach ($node->children() as $child) {
            $url = $this->linkUrl($child);

            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    private function isChecked(Paragraph $paragraph): bool
    {
        foreach ($paragraph->children() as $child) {
            if ($child instanceof TaskListItemMarker) {
                return $child->isChecked();
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $header
     * @param  list<string>  $words
     */
    private function headerHas(array $header, array $words): bool
    {
        foreach ($header as $cell) {
            foreach ($words as $word) {
                if ($word !== '' && str_contains($cell, $word)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function weekMeta(string $title): array
    {
        if (! $this->dictionary->matches($title, 'week')) {
            return [];
        }

        $normalized = $this->extractor->normalizeDigits($title);

        if (preg_match('/(\d+)/', $normalized, $matches) === 1) {
            return ['week_index' => (int) $matches[1]];
        }

        return [];
    }
}
