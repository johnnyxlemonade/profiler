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

use InvalidArgumentException;
use JsonException;
use Lemonade\Profiler\History\ProfileSummary;
use Lemonade\Profiler\Profile\ProfileMetrics;
use Lemonade\Profiler\Profile\ProfileRequest;
use Lemonade\Profiler\Profile\ProfileRoute;
use Lemonade\Profiler\Storage\Segment\ProfileRecordLocation;

/**
 * Translates immutable history summaries to and from LDJSON records
 *
 * @phpstan-import-type Summary from ProfileStorageSchema
 */
final readonly class ProfileSummaryStorageCodec
{
    /**
     * JSON flags used by each current LDJSON history record
     */
    private const int STORAGE_JSON_FLAGS = JSON_THROW_ON_ERROR
        | JSON_PRESERVE_ZERO_FRACTION
        | JSON_UNESCAPED_SLASHES;

    /**
     * Prevents instantiation of the stateless history codec
     */
    private function __construct() {}

    /**
     * Encodes one immutable summary as one LDJSON record without a newline
     */
    public static function encode(ProfileSummary $summary): string
    {
        return json_encode(self::toArray($summary), self::STORAGE_JSON_FLAGS);
    }

    /**
     * Decodes one current LDJSON summary record
     */
    public static function decode(string $json): ?ProfileSummary
    {
        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($data)) {
            return null;
        }

        try {
            return self::fromArray($data);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Serializes one summary into the exact current history shape
     *
     * @return Summary
     */
    public static function toArray(ProfileSummary $summary): array
    {
        return [
            'environment_id' => $summary->getEnvironmentId(),
            'profile_record' => [
                'segment' => $summary->getRecordLocation()->getSegment(),
                'offset' => $summary->getRecordLocation()->getOffset(),
                'length' => $summary->getRecordLocation()->getLength(),
            ],
            'id' => $summary->getId(),
            'created_at' => $summary->getCreatedAt(),
            'method' => $summary->getMethod(),
            'status' => $summary->getStatus(),
            'route' => $summary->getRoute(),
            'path' => $summary->getPath(),
            'controller' => $summary->getController(),
            'action' => $summary->getAction(),
            'duration_ms' => $summary->getDurationMs(),
            'peak_bytes' => $summary->getPeakBytes(),
            'sql_count' => $summary->getSqlCount(),
            'sql_ms' => $summary->getSqlMs(),
            'connection_ms' => $summary->getConnectionMs(),
        ];
    }

    /**
     * Hydrates one validated current history record
     *
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): ProfileSummary
    {
        if (!ProfileStorageValidator::isValidSummary($data)) {
            throw new InvalidArgumentException('Invalid profiler history summary.');
        }

        return new ProfileSummary(
            request: new ProfileRequest(
                id: $data['id'],
                createdAt: $data['created_at'],
                method: $data['method'],
                status: $data['status'],
                route: new ProfileRoute(
                    name: $data['route'],
                    path: $data['path'],
                    controller: $data['controller'],
                    action: $data['action'],
                ),
            ),
            metrics: new ProfileMetrics(
                durationMs: $data['duration_ms'],
                peakBytes: $data['peak_bytes'],
                sqlCount: $data['sql_count'],
                sqlMs: $data['sql_ms'],
                connectionMs: $data['connection_ms'],
            ),
            environmentId: $data['environment_id'],
            recordLocation: new ProfileRecordLocation(
                segment: $data['profile_record']['segment'],
                offset: $data['profile_record']['offset'],
                length: $data['profile_record']['length'],
            ),
        );
    }
}
