<?php

namespace App\Services;

class BusinessVerificationService
{
    public const MAX_DAILY_ATTEMPTS = 5;

    /**
     * All editable/verifiable fields present in the Business Customer registration form.
     */
    public const REGISTRATION_FIELDS = [
        'company_name'        => 'Company Name',
        'tin'                 => 'TIN',
        'given_name'          => 'First Name',
        'last_name'           => 'Last Name',
        'representative_role' => 'Job Title / Role',
        'contact_number'      => 'Contact Number',
        'email'               => 'Corporate Email',
        'street_house'        => 'Street / Building',
        'barangay'            => 'Barangay',
        'city'                => 'City',
        'province'            => 'Province',
        'landmark'            => 'Landmark',
        'business_permit'     => 'Business Proof',
    ];

    /**
     * Return all valid registration field keys.
     *
     * @return list<string>
     */
    public static function validFieldKeys(): array
    {
        return array_keys(self::REGISTRATION_FIELDS);
    }

    /**
     * Decode and filter invalid field keys against known registration fields.
     *
     * @return list<string>
     */
    public static function normalizeInvalidFields(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($raw)) {
            return [];
        }

        $allowed = self::validFieldKeys();
        $normalized = [];

        foreach ($raw as $field) {
            $key = trim((string) $field);
            if ($key !== '' && in_array($key, $allowed, true) && ! in_array($key, $normalized, true)) {
                $normalized[] = $key;
            }
        }

        return $normalized;
    }

    /**
     * Normalize TIN into XXX-XXX-XXX or XXX-XXX-XXX-XXX when numeric.
     */
    public static function normalizeTin(string $raw): string
    {
        $digits = preg_replace('/[^0-9]/', '', $raw);
        if (strlen($digits) === 9) {
            return sprintf('%s-%s-%s', substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6, 3));
        }
        if (strlen($digits) === 12) {
            return sprintf('%s-%s-%s-%s', substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6, 3), substr($digits, 9, 3));
        }

        return strtoupper(trim($raw));
    }

    /**
     * Parse stored composed operating address into structured registration subfields.
     *
     * @return array{street_house: string, barangay: string, city: string, province: string, landmark: string}
     */
    public static function parseStructuredAddress(?string $address): array
    {
        $raw = trim((string) $address);
        $result = [
            'street_house' => '',
            'barangay'     => '',
            'city'         => '',
            'province'     => '',
            'landmark'     => '',
        ];

        if ($raw === '') {
            return $result;
        }

        if (preg_match('/\(Landmark:\s*([^)]*)\)\s*$/i', $raw, $m)) {
            $result['landmark'] = trim($m[1]);
            $raw = trim(preg_replace('/\(Landmark:\s*[^)]*\)\s*$/i', '', $raw));
        }

        $parts = array_values(array_filter(array_map('trim', explode(',', $raw)), fn ($p) => $p !== ''));
        $brgyIdx = null;
        foreach ($parts as $idx => $part) {
            if (preg_match('/^(brgy\.?|barangay)\s+/i', $part)) {
                $brgyIdx = $idx;
                break;
            }
        }

        if ($brgyIdx !== null) {
            $result['street_house'] = implode(', ', array_slice($parts, 0, $brgyIdx));
            $result['barangay'] = trim((string) preg_replace('/^(brgy\.?|barangay)\s+/i', '', $parts[$brgyIdx]));
            $result['city'] = $parts[$brgyIdx + 1] ?? '';
            $result['province'] = implode(', ', array_slice($parts, $brgyIdx + 2));

            return $result;
        }

        if (count($parts) >= 4) {
            $count = count($parts);
            $result['province'] = $parts[$count - 1];
            $result['city'] = $parts[$count - 2];
            $result['barangay'] = $parts[$count - 3];
            $result['street_house'] = implode(', ', array_slice($parts, 0, $count - 3));
        } elseif (count($parts) === 3) {
            [$result['street_house'], $result['city'], $result['province']] = $parts;
        } elseif (count($parts) === 2) {
            [$result['street_house'], $result['city']] = $parts;
        } else {
            $result['street_house'] = $raw;
        }

        return $result;
    }

    /**
     * Compose standardized full operating address from structured parts.
     */
    public static function composeStructuredAddress(array $parts): string
    {
        $street = trim((string) ($parts['street_house'] ?? ''));
        $brgyRaw = trim((string) ($parts['barangay'] ?? ''));
        $brgyFormatted = $brgyRaw !== ''
            ? (preg_match('/^(brgy\.?|barangay)\b/i', $brgyRaw) ? $brgyRaw : 'Brgy. ' . $brgyRaw)
            : '';
        $city = trim((string) ($parts['city'] ?? ''));
        $province = trim((string) ($parts['province'] ?? ''));
        $landmark = trim((string) ($parts['landmark'] ?? ''));

        $base = implode(', ', array_filter([$street, $brgyFormatted, $city, $province], fn ($v) => $v !== ''));
        if ($landmark !== '') {
            $base .= ' (Landmark: ' . $landmark . ')';
        }

        return $base;
    }
}
