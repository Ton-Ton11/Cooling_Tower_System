<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WarrantyTierService
{
    public const ALLOWED_UNITS = ['days', 'months', 'years'];

    public const PRESETS = [
        [
            'type' => 'outright_replacement',
            'label' => 'Outright Replacement',
            'duration_value' => 7,
            'duration_unit' => 'days',
        ],
        [
            'type' => 'parts_and_labor',
            'label' => 'Parts & Labor',
            'duration_value' => 1,
            'duration_unit' => 'years',
        ],
        [
            'type' => 'parts_only',
            'label' => 'Parts Only',
            'duration_value' => 2,
            'duration_unit' => 'years',
        ],
        [
            'type' => 'compressor_condenser',
            'label' => 'Compressor / Condenser',
            'duration_value' => 5,
            'duration_unit' => 'years',
        ],
    ];

    /**
     * Parse raw input from JSON payload or multipart FormData string.
     * Returns null if not supplied.
     */
    public function parseInput(mixed $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return [];
            }

            $decoded = json_decode($trimmed, true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                throw ValidationException::withMessages([
                    'warranty_tiers' => ['Invalid warranty tiers format.'],
                ]);
            }

            return $decoded;
        }

        if (! is_array($raw)) {
            throw ValidationException::withMessages([
                'warranty_tiers' => ['Warranty tiers must be a list.'],
            ]);
        }

        return $raw;
    }

    /**
     * Validate and normalize an array of warranty tiers.
     */
    public function validateAndNormalize(array $tiers): array
    {
        $normalized = [];
        $errors = [];

        foreach (array_values($tiers) as $idx => $tier) {
            if (! is_array($tier)) {
                $errors["warranty_tiers.{$idx}"] = ['Invalid warranty tier entry.'];
                continue;
            }

            $label = trim((string) ($tier['label'] ?? ''));
            $rawType = trim((string) ($tier['type'] ?? ''));

            if ($label === '' && $rawType !== '') {
                $label = Str::title(str_replace(['_', '-'], ' ', $rawType));
            }

            if ($label === '') {
                $errors["warranty_tiers.{$idx}.label"] = ['Tier name is required.'];
                continue;
            }

            if (mb_strlen($label) > 100) {
                $errors["warranty_tiers.{$idx}.label"] = ['Tier name must not exceed 100 characters.'];
                continue;
            }

            $valueRaw = $tier['duration_value'] ?? null;
            if (! is_numeric($valueRaw) || (int) $valueRaw < 1 || (int) $valueRaw > 1000) {
                $errors["warranty_tiers.{$idx}.duration_value"] = ['Duration must be between 1 and 1000.'];
                continue;
            }
            $durationValue = (int) $valueRaw;

            $durationUnit = strtolower(trim((string) ($tier['duration_unit'] ?? '')));
            if (! in_array($durationUnit, self::ALLOWED_UNITS, true)) {
                $errors["warranty_tiers.{$idx}.duration_unit"] = ['Duration unit must be days, months, or years.'];
                continue;
            }

            $type = $rawType !== ''
                ? Str::slug($rawType, '_')
                : Str::slug($label, '_');
            $type = mb_substr($type ?: 'custom_warranty', 0, 60);

            $notes = isset($tier['notes']) ? trim((string) $tier['notes']) : '';
            if (mb_strlen($notes) > 250) {
                $errors["warranty_tiers.{$idx}.notes"] = ['Notes must not exceed 250 characters.'];
                continue;
            }

            $entry = [
                'type' => $type,
                'label' => $label,
                'duration_value' => $durationValue,
                'duration_unit' => $durationUnit,
            ];

            if ($notes !== '') {
                $entry['notes'] = $notes;
            }

            $normalized[] = $entry;
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }

    /**
     * Resolve stored warranty_tiers (JSON string or array) with graceful backward-compatible
     * fallback to legacy warranty_period (months) ONLY when warranty_tiers is null.
     * An explicit empty array [] represents "No Warranty".
     */
    public function resolveStoredTiers(mixed $rawTiers, ?int $legacyMonths = null): array
    {
        if ($rawTiers !== null) {
            $decoded = is_string($rawTiers) ? json_decode($rawTiers, true) : $rawTiers;
            if (is_array($decoded)) {
                return $this->sanitizeStoredTiers($decoded);
            }
        }

        if ($legacyMonths !== null && $legacyMonths > 0) {
            $isWholeYears = ($legacyMonths >= 12 && $legacyMonths % 12 === 0);
            return [[
                'type' => 'standard_warranty',
                'label' => 'Standard Warranty',
                'duration_value' => $isWholeYears ? (int) ($legacyMonths / 12) : $legacyMonths,
                'duration_unit' => $isWholeYears ? 'years' : 'months',
            ]];
        }

        return [];
    }

    /**
     * Leniently sanitize already-persisted tiers without throwing exceptions during reads.
     */
    public function sanitizeStoredTiers(array $tiers): array
    {
        $clean = [];
        foreach ($tiers as $tier) {
            if (! is_array($tier)) {
                continue;
            }

            $label = trim((string) ($tier['label'] ?? ''));
            $rawType = trim((string) ($tier['type'] ?? ''));
            if ($label === '' && $rawType !== '') {
                $label = Str::title(str_replace(['_', '-'], ' ', $rawType));
            }
            $value = (int) ($tier['duration_value'] ?? 0);
            $unit = strtolower(trim((string) ($tier['duration_unit'] ?? '')));

            if ($label === '' || $value <= 0 || ! in_array($unit, self::ALLOWED_UNITS, true)) {
                continue;
            }

            $entry = [
                'type' => $rawType !== '' ? Str::slug($rawType, '_') : Str::slug($label, '_'),
                'label' => $label,
                'duration_value' => $value,
                'duration_unit' => $unit,
            ];

            $notes = isset($tier['notes']) ? trim((string) $tier['notes']) : '';
            if ($notes !== '') {
                $entry['notes'] = $notes;
            }

            $clean[] = $entry;
        }

        return $clean;
    }

    /**
     * Compute longest tier duration in months to keep legacy warranty_period column synced.
     */
    public function computeMaxDurationMonths(array $tiers): int
    {
        if (empty($tiers)) {
            return 0;
        }

        $maxMonths = 0;
        foreach ($tiers as $tier) {
            $value = (int) ($tier['duration_value'] ?? 0);
            $unit = strtolower((string) ($tier['duration_unit'] ?? 'months'));
            if ($value <= 0) {
                continue;
            }

            $months = match ($unit) {
                'days' => max(1, (int) ceil($value / 30)),
                'years' => $value * 12,
                default => $value,
            };

            if ($months > $maxMonths) {
                $maxMonths = $months;
            }
        }

        return $maxMonths;
    }

    /**
     * Calculate exact expiry date from anchor date + tier duration.
     */
    public function computeExpiryDate(Carbon $anchorDate, int $value, string $unit): Carbon
    {
        return match ($unit) {
            'days' => $anchorDate->copy()->addDays($value),
            'years' => $anchorDate->copy()->addYearsNoOverflow($value),
            default => $anchorDate->copy()->addMonthsNoOverflow($value),
        };
    }

    /**
     * Format duration succinctly (e.g. "7 Days", "1 Year", "5 Years").
     */
    public function formatDurationLabel(int $value, string $unit): string
    {
        $singular = match ($unit) {
            'days' => 'Day',
            'years' => 'Year',
            default => 'Month',
        };

        return $value . ' ' . ($value === 1 ? $singular : $singular . 's');
    }

    /**
     * Evaluate all applicable warranty tiers against an anchor (installation/purchase) date.
     */
    public function evaluateTiers(array $tiers, ?string $anchorDateStr = null, ?Carbon $today = null): array
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $refToday = $today ? $today->copy()->startOfDay() : Carbon::now($tz)->startOfDay();

        $anchorDate = null;
        if ($anchorDateStr !== null && trim($anchorDateStr) !== '') {
            try {
                $anchorDate = Carbon::parse($anchorDateStr, $tz)->startOfDay();
            } catch (\Throwable $e) {
                $anchorDate = null;
            }
        }

        $cleanTiers = $this->sanitizeStoredTiers($tiers);
        if (empty($cleanTiers)) {
            return [
                'tiers' => [],
                'has_warranty' => false,
                'overall_status' => 'None',
                'overall_expiry_date' => null,
                'overall_days_left' => null,
                'overall_remaining_ymd_label' => null,
            ];
        }

        // Sort tiers shortest duration to longest so short replacement windows appear first
        usort($cleanTiers, function (array $a, array $b) {
            return $this->durationSortDays($a) <=> $this->durationSortDays($b);
        });

        $evaluated = [];
        $hasActive = false;
        $hasExpiringSoon = false;
        $hasPending = false;
        $allExpired = true;
        $furthestExpiry = null;
        $furthestDaysLeft = null;

        foreach ($cleanTiers as $tier) {
            $value = (int) $tier['duration_value'];
            $unit = (string) $tier['duration_unit'];
            $durationLabel = $this->formatDurationLabel($value, $unit);

            if ($anchorDate === null) {
                $hasPending = true;
                $allExpired = false;
                $evaluated[] = [
                    'type' => $tier['type'],
                    'label' => $tier['label'],
                    'duration_value' => $value,
                    'duration_unit' => $unit,
                    'duration_label' => $durationLabel,
                    'notes' => $tier['notes'] ?? null,
                    'start_date' => null,
                    'expiry_date' => null,
                    'expiry_short' => $durationLabel,
                    'expiry_full' => null,
                    'days_left' => null,
                    'remaining_years' => null,
                    'remaining_months' => null,
                    'remaining_days' => null,
                    'remaining_ymd_label' => 'Upon install',
                    'remaining_label' => 'Upon install',
                    'status' => 'Pending',
                ];
                continue;
            }

            $expiry = $this->computeExpiryDate($anchorDate, $value, $unit)->startOfDay();
            $daysLeft = (int) $refToday->diffInDays($expiry, false);
            $ymdParts = $this->computeRemainingYmdParts($refToday, $expiry, $daysLeft);

            $expiringThreshold = ($unit === 'days' && $value <= 30)
                ? min(2, max(1, (int) floor($value / 3)))
                : 30;

            if ($daysLeft < 0) {
                $status = 'Expired';
                $remainingLabel = 'Expired';
            } elseif ($daysLeft <= $expiringThreshold) {
                $status = 'Expiring Soon';
                $hasExpiringSoon = true;
                $allExpired = false;
                $remainingLabel = $ymdParts['label'];
            } else {
                $status = 'Active';
                $hasActive = true;
                $allExpired = false;
                $remainingLabel = $ymdParts['label'];
            }

            $expiryShort = ($unit === 'days' && $value <= 45)
                ? 'Until ' . $expiry->format('M j, Y')
                : 'Until ' . $expiry->format('M Y');

            if ($furthestExpiry === null || $expiry->greaterThan($furthestExpiry)) {
                $furthestExpiry = $expiry->copy();
                $furthestDaysLeft = $daysLeft;
            }

            $evaluated[] = [
                'type' => $tier['type'],
                'label' => $tier['label'],
                'duration_value' => $value,
                'duration_unit' => $unit,
                'duration_label' => $durationLabel,
                'notes' => $tier['notes'] ?? null,
                'start_date' => $anchorDate->toDateString(),
                'expiry_date' => $expiry->toDateString(),
                'expiry_short' => $expiryShort,
                'expiry_full' => $expiry->format('M j, Y'),
                'days_left' => $daysLeft,
                'remaining_years' => $ymdParts['years'],
                'remaining_months' => $ymdParts['months'],
                'remaining_days' => $ymdParts['days'],
                'remaining_ymd_label' => $ymdParts['label'],
                'remaining_label' => $remainingLabel,
                'status' => $status,
            ];
        }

        if ($allExpired) {
            $overallStatus = 'Expired';
        } elseif ($hasExpiringSoon) {
            $overallStatus = 'Expiring Soon';
        } elseif ($hasActive) {
            $overallStatus = 'Active';
        } elseif ($hasPending) {
            $overallStatus = 'Pending';
        } else {
            $overallStatus = 'None';
        }

        $overallRemainingYmd = ($furthestExpiry !== null && $furthestDaysLeft !== null)
            ? $this->formatRemainingLabel($refToday, $furthestExpiry, $furthestDaysLeft)
            : ($hasPending ? 'Upon install' : null);

        return [
            'tiers' => $evaluated,
            'has_warranty' => true,
            'overall_status' => $overallStatus,
            'overall_expiry_date' => $furthestExpiry?->toDateString(),
            'overall_days_left' => $furthestDaysLeft,
            'overall_remaining_ymd_label' => $overallRemainingYmd,
        ];
    }

    /**
     * Aggregate overall warranty status across multiple evaluated units.
     */
    public function aggregateOverallStatus(array $unitStatuses): string
    {
        $relevant = array_values(array_filter(
            $unitStatuses,
            fn ($s) => $s && ! in_array($s, ['None', 'Not Applicable'], true)
        ));
        if (empty($relevant)) {
            return 'None';
        }

        if (in_array('Expiring Soon', $relevant, true)) {
            return 'Expiring Soon';
        }

        if (in_array('Active', $relevant, true)) {
            return 'Active';
        }

        if (in_array('Pending', $relevant, true)) {
            return 'Active';
        }

        return 'Expired';
    }

    protected function durationSortDays(array $tier): int
    {
        $value = (int) ($tier['duration_value'] ?? 0);
        return match ($tier['duration_unit'] ?? 'months') {
            'days' => $value,
            'years' => $value * 365,
            default => $value * 30,
        };
    }

    /**
     * Compute exact calendar diff in Years, Months, and Days and a clean scannable label.
     */
    public function computeRemainingYmdParts(Carbon $today, Carbon $expiry, ?int $daysLeft = null): array
    {
        $refToday = $today->copy()->startOfDay();
        $refExpiry = $expiry->copy()->startOfDay();
        $resolvedDaysLeft = $daysLeft ?? (int) $refToday->diffInDays($refExpiry, false);

        if ($resolvedDaysLeft < 0) {
            return [
                'years' => 0,
                'months' => 0,
                'days' => 0,
                'label' => 'Expired',
            ];
        }

        if ($resolvedDaysLeft === 0) {
            return [
                'years' => 0,
                'months' => 0,
                'days' => 0,
                'label' => 'Expires today',
            ];
        }

        $diff = $refToday->diff($refExpiry);
        $years = (int) $diff->y;
        $months = (int) $diff->m;
        $days = (int) $diff->d;

        $parts = [];
        if ($years > 0) {
            $parts[] = $years === 1 ? '1 yr' : "{$years} yrs";
        }
        if ($months > 0) {
            $parts[] = $months === 1 ? '1 mo' : "{$months} mos";
        }
        if ($days > 0) {
            $parts[] = $days === 1 ? '1 day' : "{$days} days";
        }

        if (empty($parts)) {
            $parts[] = $resolvedDaysLeft === 1 ? '1 day' : "{$resolvedDaysLeft} days";
        }

        return [
            'years' => $years,
            'months' => $months,
            'days' => $days,
            'label' => implode(', ', $parts) . ' left',
        ];
    }

    public function formatRemainingLabel(Carbon $today, Carbon $expiry, ?int $daysLeft = null): string
    {
        return $this->computeRemainingYmdParts($today, $expiry, $daysLeft)['label'];
    }
}
