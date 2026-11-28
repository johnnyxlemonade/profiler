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

namespace Lemonade\Profiler\Tests;

use Lemonade\Framework\Database\Connection\DatabaseDialect;
use Lemonade\Profiler\Capture\Query\SqlFingerprintNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SqlFingerprintNormalizerTest extends TestCase
{
    #[DataProvider('sqlCases')]
    public function testLiteralRemoval(string $sql, ?string $expected): void
    {
        self::assertSame($expected, (new SqlFingerprintNormalizer())->normalize($sql, 4096));
    }

    /**
     * Provides representative SQL fingerprint inputs
     *
     * @return iterable<string, array{string, string|null}>
     */
    public static function sqlCases(): iterable
    {
        yield 'bindings' => ['SELECT * FROM users WHERE token = :secret', "SELECT *\nFROM users\nWHERE token = ?"];
        yield 'literal and comment' => ["SELECT 'secret', 12.5, 0xAB, 1e-5 /* secret */ FROM users -- secret", "SELECT ? , ? , ? , ?\nFROM users"];
        yield 'doubled quotes' => ["SELECT 'it''s secret'", 'SELECT ?'];
        yield 'quoted tokens' => ['SELECT "secret", `private`, [private]]name]', 'SELECT ? , ? , ?'];
        yield 'booleans' => ['SELECT TRUE, FALSE, NULL', 'SELECT ? , ? , ?'];
        yield 'hash comment' => ["SELECT ? # secret\n FROM users", "SELECT ?\nFROM users"];
        yield 'unclosed string' => ["SELECT 'secret", null];
        yield 'ambiguous escape' => ["SELECT 'a\\'secret'", null];
        yield 'dollar quoting' => ['SELECT $tag$secret$tag$', null];
        yield 'oracle literal' => ["SELECT q'[secret]'", null];
        yield 'oracle national literal' => ["SELECT nq'[a' private_value ']'", null];
        yield 'unclosed comment' => ['SELECT 1 /* secret', null];
        yield 'nested comment' => ['SELECT 1 /* outer /* secret */ trailing */', null];
        yield 'unicode escape' => ["SELECT U&'secret'", null];
        yield 'non-ascii' => ["SELECT 'tajné'", null];
        yield 'invalid numeric suffix' => ['SELECT 123secret', null];
        yield 'positional postgres' => ['SELECT $1', null];
    }

    public function testDialectSpecificIdentifiersStayReadableWithoutExposingQuotedValues(): void
    {
        $sql = 'SELECT `rental_id`, "secret-value" FROM `cms_rental` WHERE `id` = :id';
        self::assertSame(
            "SELECT `rental_id` , ?\nFROM `cms_rental`\nWHERE `id` = ?",
            (new SqlFingerprintNormalizer())->normalize($sql, 4096, DatabaseDialect::Mysql),
        );
    }

    public function testLimitsNeverReturnRawOrTruncatedSql(): void
    {
        $normalizer = new SqlFingerprintNormalizer();
        self::assertNull($normalizer->normalize('SELECT * FROM users', 4));
        self::assertNull($normalizer->normalize(str_repeat('a', 65537), 4096));
    }
}
