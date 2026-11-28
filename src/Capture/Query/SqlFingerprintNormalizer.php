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

namespace Lemonade\Profiler\Capture\Query;

use Lemonade\Framework\Database\Connection\DatabaseDialect;

/**
 * Normalizes a conservative SQL subset exclusively for stable query fingerprints
 */
final readonly class SqlFingerprintNormalizer
{
    /**
     * Replaces literals and placeholders without modifying captured raw SQL
     */
    public function normalize(string $sql, int $maxLength, ?DatabaseDialect $dialect = null): ?string
    {
        if (strlen($sql) > 65536 || preg_match('/[^\x09\x0A\x0D\x20-\x7E]/', $sql) !== 0) {
            return null;
        }

        $tokens = [];
        $length = strlen($sql);
        for ($i = 0; $i < $length;) {
            $char = $sql[$i];
            if (ctype_space($char)) {
                ++$i;
                continue;
            }
            if (substr($sql, $i, 2) === '--' || $char === '#') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $length : $end + 1;
                continue;
            }
            if (substr($sql, $i, 2) === '/*') {
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false || str_contains(substr($sql, $i + 2, $end - $i - 2), '/*')) {
                    return null;
                }
                $i = $end + 2;
                continue;
            }
            if (str_contains("'\"`[", $char)) {
                $quote = $char === '[' ? ']' : $char;
                $start = ++$i;
                $closed = false;
                while ($i < $length) {
                    if ($sql[$i] === '\\') {
                        return null;
                    }
                    if ($sql[$i++] !== $quote) {
                        continue;
                    }
                    if ($i < $length && $sql[$i] === $quote) {
                        ++$i;
                        continue;
                    }
                    $closed = true;
                    break;
                }
                if (!$closed) {
                    return null;
                }
                $content = substr($sql, $start, $i - $start - 1);
                $identifier = ($char === '`' && in_array($dialect, [DatabaseDialect::Mysql, DatabaseDialect::Sqlite], true))
                    || ($char === '[' && in_array($dialect, [DatabaseDialect::Sqlite, DatabaseDialect::Odbc], true));
                $tokens[] = $identifier && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $content) === 1
                    ? $char . $content . $quote
                    : '?';
                continue;
            }
            if ($char === '$' || $char === '\\' || $char === '@') {
                return null;
            }
            if ($char === ':' && ($sql[$i + 1] ?? '') !== ':') {
                if (preg_match('/\G:[A-Za-z_][A-Za-z0-9_]*/', $sql, $match, 0, $i) !== 1) {
                    return null;
                }
                $tokens[] = '?';
                $i += strlen($match[0]);
                continue;
            }
            if (ctype_digit($char) || ($char === '.' && ctype_digit($sql[$i + 1] ?? ''))) {
                if (preg_match('/\G(?:0[xX][0-9a-fA-F]+|0[bB][01]+|(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?)/', $sql, $match, 0, $i) !== 1) {
                    return null;
                }
                $i += strlen($match[0]);
                if (ctype_alnum($sql[$i] ?? '') || ($sql[$i] ?? '') === '_') {
                    return null;
                }
                $tokens[] = '?';
                continue;
            }
            if (ctype_alpha($char) || $char === '_') {
                if (preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $sql, $match, 0, $i) !== 1) {
                    return null;
                }
                $word = $match[0];
                $i += strlen($word);
                if (in_array(strtoupper($word), ['E', 'Q', 'NQ', 'U'], true)
                    && in_array($sql[$i] ?? '', ["'", '&'], true)) {
                    return null;
                }
                $tokens[] = in_array(strtoupper($word), ['TRUE', 'FALSE', 'NULL'], true) ? '?' : $word;
                continue;
            }
            if (substr($sql, $i, 2) === '::') {
                $tokens[] = '::';
                $i += 2;
                continue;
            }
            if (!str_contains('(),.;?=<>!+-*/%|&^~', $char)) {
                return null;
            }
            $tokens[] = $char;
            ++$i;
        }

        $result = implode(' ', $tokens);
        $result = preg_replace('/\s+(FROM|WHERE|(?:INNER|LEFT|RIGHT|FULL|CROSS) JOIN|JOIN|GROUP BY|ORDER BY|HAVING|LIMIT|OFFSET|VALUES|SET|RETURNING)\b/i', "\n$1", $result) ?? $result;

        return $result !== '' && strlen($result) <= $maxLength ? $result : null;
    }
}
