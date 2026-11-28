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

namespace Lemonade\Profiler\History;

use InvalidArgumentException;

/**
 * Identifies one stable position in newest-first profile history
 */
final readonly class ProfileHistoryCursor
{
    /**
     * Creates one validated timestamp and profile identifier cursor
     */
    public function __construct(
        private int $createdAt,
        private string $profileId,
    ) {
        if ($createdAt < 0 || preg_match('/^[a-f0-9]{32}$/D', $profileId) !== 1) {
            throw new InvalidArgumentException('Invalid profile history cursor.');
        }
    }

    /**
     * Creates a cursor at one retained profile summary
     */
    public static function fromProfile(ProfileSummary $profile): self
    {
        return new self($profile->getCreatedAt(), $profile->getId());
    }

    /**
     * Parses one current URL cursor representation
     */
    public static function parse(mixed $value): ?self
    {
        if (!is_string($value)
            || preg_match('/^(0|[1-9][0-9]*):([a-f0-9]{32})$/D', $value, $parts) !== 1
            || strlen($parts[1]) > 19) {
            return null;
        }

        $createdAt = filter_var($parts[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return is_int($createdAt) ? new self($createdAt, $parts[2]) : null;
    }

    /**
     * Serializes this cursor for one profiler URL query parameter
     */
    public function toString(): string
    {
        return $this->createdAt . ':' . $this->profileId;
    }

    /**
     * Reports whether a summary is newer than this cursor
     */
    public function isProfileNewer(ProfileSummary $profile): bool
    {
        return $profile->getCreatedAt() > $this->createdAt
            || ($profile->getCreatedAt() === $this->createdAt && strcmp($profile->getId(), $this->profileId) > 0);
    }

    /**
     * Reports whether a summary is older than this cursor
     */
    public function isProfileOlder(ProfileSummary $profile): bool
    {
        return $profile->getCreatedAt() < $this->createdAt
            || ($profile->getCreatedAt() === $this->createdAt && strcmp($profile->getId(), $this->profileId) < 0);
    }
}
