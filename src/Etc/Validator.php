<?php

declare(strict_types=1);

namespace App\Etc;

/**
 * Dumb declarative validator for request/JSON arrays (2.8).
 *
 * Frozen API:
 *   Validator::validate(array $data, array $rules): array{ok: bool, errors: array<string, string>}
 *
 * Rules (pipe-separated string or list of strings): required, string, int, float,
 * bool, numeric, email, array, min:N, max:N, in:a,b,c.
 *
 * NOT in contract: DB lookups, tenant/plan domain rules, i18n message catalogs,
 * nested object graphs beyond one level of scalar/array checks.
 */
final class Validator
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, string|list<string>> $rules
     * @return array{ok: bool, errors: array<string, string>}
     */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $ruleSpec) {
            $ruleList = self::normalizeRules($ruleSpec);
            $present = array_key_exists($field, $data);
            $value = $present ? $data[$field] : null;
            $required = in_array('required', $ruleList, true);

            if (!$present || self::isEmpty($value)) {
                if ($required) {
                    $errors[$field] = 'required';
                }
                continue;
            }

            $isNumericRule = array_intersect($ruleList, ['int', 'float', 'numeric']) !== [];

            foreach ($ruleList as $rule) {
                if ($rule === 'required') {
                    continue;
                }

                $error = self::checkRule($value, $rule, $isNumericRule);
                if ($error !== null) {
                    $errors[$field] = $error;
                    break;
                }
            }
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
        ];
    }

    /**
     * @param string|list<string> $ruleSpec
     * @return list<string>
     */
    private static function normalizeRules(string|array $ruleSpec): array
    {
        if (is_array($ruleSpec)) {
            $out = [];
            foreach ($ruleSpec as $r) {
                $r = trim((string) $r);
                if ($r !== '') {
                    $out[] = $r;
                }
            }
            return $out;
        }

        $parts = explode('|', $ruleSpec);
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '') {
                $out[] = $p;
            }
        }
        return $out;
    }

    private static function isEmpty(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_string($value) && trim($value) === '') {
            return true;
        }
        if (is_array($value) && $value === []) {
            return true;
        }
        return false;
    }

    private static function checkRule(mixed $value, string $rule, bool $isNumericRule): ?string
    {
        if (str_starts_with($rule, 'min:')) {
            $n = (float) substr($rule, 4);
            if ($isNumericRule && is_numeric($value)) {
                return (float) $value < $n ? 'min' : null;
            }
            if (is_int($value) || is_float($value)) {
                return (float) $value < $n ? 'min' : null;
            }
            if (is_string($value)) {
                return mb_strlen($value) < $n ? 'min' : null;
            }
            if (is_array($value)) {
                return count($value) < $n ? 'min' : null;
            }
            return null;
        }

        if (str_starts_with($rule, 'max:')) {
            $n = (float) substr($rule, 4);
            if ($isNumericRule && is_numeric($value)) {
                return (float) $value > $n ? 'max' : null;
            }
            if (is_int($value) || is_float($value)) {
                return (float) $value > $n ? 'max' : null;
            }
            if (is_string($value)) {
                return mb_strlen($value) > $n ? 'max' : null;
            }
            if (is_array($value)) {
                return count($value) > $n ? 'max' : null;
            }
            return null;
        }

        if (str_starts_with($rule, 'in:')) {
            $allowed = explode(',', substr($rule, 3));
            $allowed = array_map('trim', $allowed);
            $compare = is_scalar($value) ? (string) $value : null;
            if ($compare === null || !in_array($compare, $allowed, true)) {
                return 'in';
            }
            return null;
        }

        return match ($rule) {
            'string' => is_string($value) ? null : 'string',
            'int' => (is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1))
                ? null : 'int',
            'float' => (is_float($value) || is_int($value) || (is_string($value) && is_numeric($value)))
                ? null : 'float',
            'numeric' => is_numeric($value) ? null : 'numeric',
            'bool' => (is_bool($value) || $value === 0 || $value === 1 || $value === '0' || $value === '1')
                ? null : 'bool',
            'email' => (is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false)
                ? null : 'email',
            'array' => is_array($value) ? null : 'array',
            default => throw new \InvalidArgumentException("Unknown validation rule: {$rule}"),
        };
    }
}
