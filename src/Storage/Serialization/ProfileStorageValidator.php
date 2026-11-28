<?php

declare(strict_types=1);

/*
 * This file is part of the Lemonade Framework.
 *
 * (c) Jan Mudrak <honzamudrak@gmail.com>
 *
 * This source file is licensed under the Apache License, Version 2.0.
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Lemonade\Profiler\Storage\Serialization;

/**
 * Validates the single current profile storage format at its trust boundary
 *
 * @phpstan-import-type Data from ProfileStorageSchema
 * @phpstan-import-type Environment from ProfileStorageSchema
 * @phpstan-import-type Summary from ProfileStorageSchema
 */
final readonly class ProfileStorageValidator
{
    /**
     * @var list<string> Exact fields accepted at the profile storage boundary
     */
    private const array STORAGE_FIELDS = [
        'environment_id', 'id', 'created_at', 'method', 'status', 'route', 'path', 'controller', 'action',
        'duration_ms', 'peak_bytes', 'sql_count', 'sql_ms', 'connection_ms',
        'queries', 'renderings', 'marks', 'diagnostics',
    ];

    /**
     * @var list<string> Exact fields accepted on one LDJSON history line
     */
    private const array STORAGE_SUMMARY_FIELDS = [
        'environment_id', 'profile_record', 'id', 'created_at', 'method', 'status', 'route', 'path', 'controller', 'action',
        'duration_ms', 'peak_bytes', 'sql_count', 'sql_ms', 'connection_ms',
    ];

    /**
     * @var array<string, list<string>> Exact value names for each current metadata section
     */
    private const array STORAGE_DIAGNOSTIC_VALUE_NAMES = [
        'session' => [
            'status', 'handler', 'items', 'lifetime', 'cookie_lifetime', 'secure', 'httponly', 'samesite',
        ],
        'server' => [
            'web_server', 'php_version', 'php_sapi', 'os', 'environment', 'timezone', 'framework_version',
            'memory_limit', 'max_execution_time', 'upload_max_filesize', 'post_max_size',
        ],
        'composer' => [
            'status', 'application', 'dependency_classification',
        ],
    ];

    /**
     * @var array<string, list<string>> Required non-null values for each metadata section
     */
    private const array STORAGE_DIAGNOSTIC_REQUIRED_VALUE_NAMES = [
        'session' => ['status'],
        'server' => ['php_version', 'php_sapi', 'os'],
        'composer' => ['status'],
    ];

    /**
     * Prevents instantiation of the stateless storage validator
     */
    private function __construct() {}

    /**
     * Validates the exact current snapshot shape and its bounded values
     *
     * @phpstan-assert-if-true Data $data
     */
    public static function isValid(mixed $data): bool
    {
        if (!is_array($data) || !self::hasExactKeys($data, self::STORAGE_FIELDS)
            || !self::hasValidSummaryValues($data, false)) {
            return false;
        }

        return self::hasValidQueries($data['queries'])
            && self::hasValidRenderings($data['renderings'])
            && self::hasValidMarks($data['marks'])
            && self::hasValidMetadataSections($data['diagnostics'], ['session']);
    }

    /**
     * Validates one exact current LDJSON summary record
     *
     * @phpstan-assert-if-true Summary $data
     */
    public static function isValidSummary(mixed $data): bool
    {
        return is_array($data)
            && self::hasExactKeys($data, self::STORAGE_SUMMARY_FIELDS)
            && self::hasValidSummaryValues($data, true);
    }

    /**
     * Validates one exact current shared environment snapshot
     *
     * @phpstan-assert-if-true Environment $data
     */
    public static function isValidEnvironment(mixed $data): bool
    {
        return self::hasValidMetadataSections($data, ['server', 'composer']);
    }

    /**
     * Validates fields shared by stored profiles and history summaries
     *
     * @param array<array-key, mixed> $data
     */
    private static function hasValidSummaryValues(array $data, bool $includesProfileRecord): bool
    {
        if (!is_string($data['environment_id']) || preg_match('/^[a-f0-9]{64}$/D', $data['environment_id']) !== 1
            || ($includesProfileRecord && !self::isValidProfileRecord($data['profile_record'] ?? null))
            || !is_string($data['id']) || preg_match('/^[a-f0-9]{32}$/D', $data['id']) !== 1
            || !is_string($data['method']) || preg_match('/^[A-Z]{1,16}$/D', $data['method']) !== 1) {
            return false;
        }

        foreach (['route', 'path', 'controller', 'action'] as $key) {
            $value = $data[$key];
            if ($value !== null && (!is_string($value) || strlen($value) > 512 || !mb_check_encoding($value, 'UTF-8'))) {
                return false;
            }
        }

        return ($data['status'] === null || is_int($data['status']))
            && self::isNonNegativeInt($data['created_at'])
            && self::isNonNegativeInt($data['peak_bytes'])
            && self::isNonNegativeInt($data['sql_count'])
            && self::isNonNegativeFloat($data['duration_ms'])
            && self::isNonNegativeFloat($data['sql_ms'])
            && ($data['connection_ms'] === null || self::isNonNegativeFloat($data['connection_ms']));
    }

    /**
     * Validates one exact profile LDJSON record reference
     */
    private static function isValidProfileRecord(mixed $record): bool
    {
        return is_array($record)
            && self::hasExactKeys($record, ['segment', 'offset', 'length'])
            && is_string($record['segment'])
            && preg_match('/^[0-9]{10}$/D', $record['segment']) === 1
            && self::isNonNegativeInt($record['offset'])
            && is_int($record['length'])
            && $record['length'] > 0;
    }

    /**
     * Rejects unknown and missing fields without depending on object key order
     *
     * @param array<array-key, mixed> $data
     * @param list<string> $fields
     */
    private static function hasExactKeys(array $data, array $fields): bool
    {
        $keys = array_keys($data);

        return array_diff($keys, $fields) === [] && array_diff($fields, $keys) === [];
    }

    /**
     * Accepts only non-negative integer counters and timestamps
     */
    private static function isNonNegativeInt(mixed $value): bool
    {
        return is_int($value) && $value >= 0;
    }

    /**
     * Accepts only finite non-negative measured durations
     */
    private static function isNonNegativeFloat(mixed $value): bool
    {
        return is_float($value) && is_finite($value) && $value >= 0;
    }

    /**
     * Validates each retained SQL detail without accepting additional fields
     */
    private static function hasValidQueries(mixed $queries): bool
    {
        if (!is_array($queries) || !array_is_list($queries)) {
            return false;
        }

        foreach ($queries as $query) {
            if (!is_array($query) || !self::hasExactKeys($query, ['order', 'sql', 'elapsed_ms', 'slow', 'fingerprint', 'bindings', 'source'])
                || !is_int($query['order']) || $query['order'] < 1
                || ($query['sql'] !== null && (!is_string($query['sql']) || strlen($query['sql']) > 65536 || !mb_check_encoding($query['sql'], 'UTF-8')))
                || !self::isNonNegativeFloat($query['elapsed_ms']) || !is_bool($query['slow'])) {
                return false;
            }

            if (($query['fingerprint'] !== null && (!is_string($query['fingerprint']) || preg_match('/^[a-f0-9]{64}$/D', $query['fingerprint']) !== 1))
                || !is_array($query['bindings']) || !array_is_list($query['bindings'])) {
                return false;
            }

            foreach ($query['bindings'] as $index => $binding) {
                if (!self::isValidSqlBinding($binding, $index + 1)) {
                    return false;
                }
            }

            if ($query['source'] !== null && !self::isValidSqlFrame($query['source'])) {
                return false;
            }

        }

        return true;
    }

    /**
     * Validates one retained bind value and its availability metadata
     */
    private static function isValidSqlBinding(mixed $binding, int $expectedPosition): bool
    {
        if (!is_array($binding)
            || !self::hasExactKeys($binding, ['position', 'name', 'type', 'value', 'unavailable_reason'])
            || !is_int($binding['position']) || $binding['position'] !== $expectedPosition
            || ($binding['name'] !== null && (!is_string($binding['name']) || !mb_check_encoding($binding['name'], 'UTF-8')))
            || !is_string($binding['type']) || !in_array($binding['type'], ['string', 'int', 'float', 'bool', 'null', 'array', 'object', 'resource'], true)
            || ($binding['unavailable_reason'] !== null && (!is_string($binding['unavailable_reason']) || strlen($binding['unavailable_reason']) > 256))) {
            return false;
        }

        if ($binding['unavailable_reason'] !== null) {
            return $binding['value'] === null;
        }

        return match ($binding['type']) {
            'string' => is_string($binding['value']) && mb_check_encoding($binding['value'], 'UTF-8'),
            'int' => is_int($binding['value']),
            'float' => is_float($binding['value']) && is_finite($binding['value']),
            'bool' => is_bool($binding['value']),
            'null' => $binding['value'] === null,
            default => false,
        };
    }

    /**
     * Validates one retained query call frame
     */
    private static function isValidSqlFrame(mixed $frame): bool
    {
        return is_array($frame) && self::hasExactKeys($frame, ['class', 'method', 'file', 'line'])
            && ($frame['class'] === null || (is_string($frame['class']) && strlen($frame['class']) <= 256))
            && is_string($frame['method']) && strlen($frame['method']) <= 128
            && is_string($frame['file']) && strlen($frame['file']) <= 512
            && is_int($frame['line']) && $frame['line'] >= 0;
    }

    /**
     * Validates each measured rendering interval and completion flag
     */
    private static function hasValidRenderings(mixed $renderings): bool
    {
        if (!is_array($renderings) || !array_is_list($renderings)) {
            return false;
        }

        foreach ($renderings as $rendering) {
            if (!is_array($rendering) || !self::hasExactKeys($rendering, ['order', 'template', 'start_ms', 'elapsed_ms', 'completed'])
                || !is_int($rendering['order']) || $rendering['order'] < 1
                || !is_string($rendering['template']) || strlen($rendering['template']) > 256
                || !self::isNonNegativeFloat($rendering['start_ms'])
                || !self::isNonNegativeFloat($rendering['elapsed_ms']) || !is_bool($rendering['completed'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Validates recorded framework checkpoints without inventing missing marks
     */
    private static function hasValidMarks(mixed $marks): bool
    {
        if (!is_array($marks) || !array_is_list($marks)) {
            return false;
        }

        foreach ($marks as $mark) {
            if (!is_array($mark) || !self::hasExactKeys($mark, ['name', 'elapsed_ms'])
                || !is_string($mark['name']) || !self::isNonNegativeFloat($mark['elapsed_ms'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Accepts only the exact current metadata storage schema
     *
     * @param list<string> $allowedSections
     */
    private static function hasValidMetadataSections(mixed $sections, array $allowedSections): bool
    {
        if (!is_array($sections)
            || array_diff(array_keys($sections), $allowedSections) !== []) {
            return false;
        }

        foreach ($sections as $name => $section) {
            if (!is_array($section) || !self::hasExactKeys($section, ['values', 'entries'])
                || !is_array($section['values']) || !self::hasExactKeys($section['values'], self::STORAGE_DIAGNOSTIC_VALUE_NAMES[$name])
                || !is_array($section['entries']) || !array_is_list($section['entries']) || count($section['entries']) > 500) {
                return false;
            }

            foreach ($section['values'] as $value) {
                if (!self::isValidDiagnosticValue($value)) {
                    return false;
                }
            }

            foreach (self::STORAGE_DIAGNOSTIC_REQUIRED_VALUE_NAMES[$name] as $requiredValue) {
                if (!is_string($section['values'][$requiredValue])) {
                    return false;
                }
            }

            if ($name === 'session' && $section['entries'] !== []) {
                return false;
            }

            if ($name === 'server' && count($section['entries']) > 256) {
                return false;
            }

            foreach ($section['entries'] as $entry) {
                if (!is_array($entry) || !self::hasExactKeys($entry, ['name', 'version', 'dependency']) || !is_string($entry['name'])) {
                    return false;
                }

                foreach ($entry as $value) {
                    if (!self::isValidDiagnosticValue($value)) {
                        return false;
                    }
                }

                if ($name === 'server' && $entry['dependency'] !== null) {
                    return false;
                }

                if ($name === 'composer' && !in_array($entry['dependency'], [null, 'direct', 'development', 'transitive'], true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Rejects diagnostic text that exceeds the display limit or is invalid UTF-8
     */
    private static function isValidDiagnosticValue(mixed $value): bool
    {
        return $value === null
            || (is_string($value) && strlen($value) <= 160 && mb_check_encoding($value, 'UTF-8'));
    }
}
