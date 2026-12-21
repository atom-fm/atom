<?php

declare(strict_types=1);

namespace Atom\Modules;

/** @internal */
final class DiagnosticSanitizer
{
    private const SENSITIVE_KEY = '/password|passwd|passphrase|secret|token|authorization|cookie|session|csrf|'
        . 'signature|credential|apikey|privatekey|accesskey|cardnumber|cvv|otp|passcode|'
        . '^(auth|pin|pwd|pass|key|code|bearer|creditcard|cvc)$/';

    private int $remaining = 100;

    /**
     * @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    public function sanitize(array $values, int $depth = 0): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            if ($this->remaining-- <= 0) {
                $result["…"] = "[truncated]";
                break;
            }
            if (is_string($key) && (strlen($key) > 128 || !preg_match('//u', $key))) {
                $result["[invalid key]"] = "[redacted]";
                continue;
            }
            $normalized = strtolower((string) preg_replace('/[^a-z0-9]/i', '', (string) $key));
            $result[$key] = match (true) {
                preg_match(self::SENSITIVE_KEY, $normalized) === 1 => "[redacted]",
                is_string($value) && preg_match('/^\s*(Bearer|Basic)\s+/i', $value) === 1 => "[redacted]",
                is_array($value) => $depth >= 5 ? "[truncated]" : $this->sanitize($value, $depth + 1),
                is_string($value) && strlen($value) > 512 => "[too long]",
                is_string($value) && !preg_match('//u', $value) => "[binary]",
                is_float($value) && !is_finite($value) => "[invalid number]",
                is_scalar($value), $value === null => $value,
                default => "[omitted]",
            };
        }
        return $result;
    }
}
