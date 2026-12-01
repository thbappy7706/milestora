<?php

use App\Domain\Import\Heuristics\DurationExtractor;
use App\Domain\Import\Heuristics\KeywordDictionary;
use App\Domain\Import\Heuristics\NodeTypeClassifier;
use Tests\TestCase;

uses(TestCase::class);

it('normalizes Bangla digits before extracting durations', function () {
    $extractor = new DurationExtractor(120, 6);

    expect($extractor->normalizeDigits('৩৬ সপ্তাহ, ১২০ মিনিট'))
        ->toBe('36 সপ্তাহ, 120 মিনিট');

    $duration = $extractor->extract('৩ সপ্তাহের প্রস্তুতি');

    expect($duration)->not->toBeNull()
        ->and($duration['amount'])->toBe(3.0)
        ->and($duration['minutes'])->toBe(2160);
});

it('converts days, hours, and minutes into estimate minutes', function () {
    $extractor = new DurationExtractor(120, 6);

    expect($extractor->extract('2 days')['minutes'])->toBe(240)
        ->and($extractor->extract('1.5 hours')['minutes'])->toBe(90)
        ->and($extractor->extract('৪৫ মিনিট')['minutes'])->toBe(45)
        ->and($extractor->extract('no duration here'))->toBeNull();
});

it('extracts roadmap totals from a description blockquote', function () {
    $extractor = new DurationExtractor(120, 6);

    expect($extractor->weeks('৩৬ সপ্তাহের রোডম্যাপ'))->toBe(36)
        ->and($extractor->dailyMinutes('120 minutes/day'))->toBe(120)
        ->and($extractor->weeks('no timeline'))->toBeNull();
});

it('classifies bilingual headings and list items', function () {
    $classifier = new NodeTypeClassifier(new KeywordDictionary);

    expect($classifier->classify('Phase 2: Deep Learning', 2)['type'])->toBe('phase')
        ->and($classifier->classify('ফেজ ২: ডিপ লার্নিং', 2)['type'])->toBe('phase')
        ->and($classifier->classify('Capstone project', 3)['type'])->toBe('project')
        ->and($classifier->classify('Checkpoint: explain attention', 0, true)['type'])->toBe('checkpoint')
        ->and($classifier->classify('Week 4: scikit-learn', 3)['type'])->toBe('section')
        ->and($classifier->classify('Read the docs', 0, true)['type'])->toBe('task')
        ->and($classifier->classify('Tracker rules', 2)['type'])->toBe('note')
        ->and($classifier->classify('Read the docs', 0, true)['confidence'])->toBeGreaterThanOrEqual(90);
});
