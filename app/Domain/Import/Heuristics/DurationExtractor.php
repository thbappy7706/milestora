<?php

namespace App\Domain\Import\Heuristics;

final class DurationExtractor
{
    private const BANGLA_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    private const ASCII_DIGITS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    public function __construct(
        private readonly int $dailyGoalMinutes = 120,
        private readonly int $activeDays = 6,
    ) {}

    /**
     * Convert Bangla numerals (০–৯) into ASCII digits.
     */
    public function normalizeDigits(string $text): string
    {
        return str_replace(self::BANGLA_DIGITS, self::ASCII_DIGITS, $text);
    }

    /**
     * Extract the first duration in a title or paragraph.
     *
     * @return array{minutes: int, amount: float, unit: string}|null
     */
    public function extract(string $text): ?array
    {
        $normalized = $this->normalizeDigits($text);

        $pattern = '/(\d+(?:\.\d+)?)\s*(weeks?|months?|days?|hours?|hrs?|minutes?|mins?|সপ্তাহ|মাস|দিন|ঘণ্টা|মিনিট)/iu';

        if (preg_match($pattern, $normalized, $matches) !== 1) {
            return null;
        }

        $amount = (float) $matches[1];
        $unit = mb_strtolower($matches[2]);

        $minutes = match (true) {
            str_starts_with($unit, 'week'), $unit === 'সপ্তাহ' => $amount * $this->activeDays * $this->dailyGoalMinutes,
            str_starts_with($unit, 'month'), $unit === 'মাস' => $amount * 4 * $this->activeDays * $this->dailyGoalMinutes,
            str_starts_with($unit, 'day'), $unit === 'দিন' => $amount * $this->dailyGoalMinutes,
            str_starts_with($unit, 'hour'), str_starts_with($unit, 'hr'), $unit === 'ঘণ্টা' => $amount * 60,
            default => $amount,
        };

        if ($minutes <= 0) {
            return null;
        }

        return [
            'minutes' => (int) max(1, round($minutes)),
            'amount' => $amount,
            'unit' => $unit,
        ];
    }

    /**
     * Extract the number of weeks from a description blockquote.
     */
    public function weeks(string $text): ?int
    {
        $normalized = $this->normalizeDigits($text);

        if (preg_match('/(\d+)\s*(?:weeks?|সপ্তাহ)/iu', $normalized, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * Extract a stated daily minute goal from a description blockquote.
     */
    public function dailyMinutes(string $text): ?int
    {
        $normalized = $this->normalizeDigits($text);

        if (preg_match('/(\d+)\s*(?:minutes?|mins?|মিনিট)\s*(?:\/|per|a|প্রতিদিন|daily)/iu', $normalized, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }
}
