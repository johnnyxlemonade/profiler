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
use Lemonade\Profiler\Capture\CapturedMark;
use Lemonade\Profiler\Capture\CapturedRendering;
use Lemonade\Profiler\Capture\Metadata\CapturedDiagnostics;
use Lemonade\Profiler\Capture\Metadata\CapturedEnvironment;
use Lemonade\Profiler\Capture\Metadata\SessionMetadata;
use Lemonade\Profiler\Capture\Query\CapturedBinding;
use Lemonade\Profiler\Capture\Query\CapturedQuery;
use Lemonade\Profiler\Capture\Query\CapturedQueryFrame;
use Lemonade\Profiler\Profile;
use Lemonade\Profiler\Profile\ProfileDetails;
use Lemonade\Profiler\Profile\ProfileMetrics;
use Lemonade\Profiler\Profile\ProfileRequest;
use Lemonade\Profiler\Profile\ProfileRoute;

/**
 * Translates between immutable profile objects and the single current storage format
 *
 * @phpstan-import-type Data from ProfileStorageSchema
 * @phpstan-import-type Diagnostics from ProfileStorageSchema
 * @phpstan-import-type Mark from ProfileStorageSchema
 * @phpstan-import-type Query from ProfileStorageSchema
 * @phpstan-import-type Rendering from ProfileStorageSchema
 * @phpstan-import-type SqlFrame from ProfileStorageSchema
 */
final readonly class ProfileStorageCodec
{
    /**
     * JSON flags used by the single current profile storage format
     */
    private const int STORAGE_JSON_FLAGS = JSON_THROW_ON_ERROR
        | JSON_PRESERVE_ZERO_FRACTION
        | JSON_UNESCAPED_SLASHES;

    /**
     * Prevents instantiation of the stateless storage codec
     */
    private function __construct() {}

    /**
     * Encodes one immutable profile in the single current JSON format
     */
    public static function encode(Profile $profile): string
    {
        return json_encode(self::toArray($profile), self::STORAGE_JSON_FLAGS);
    }

    /**
     * Hydrates one validated current-format storage snapshot
     *
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data, CapturedEnvironment $environment): Profile
    {
        if (!ProfileStorageValidator::isValid($data)
            || $data['environment_id'] !== ProfileEnvironmentStorageCodec::id($environment)) {
            throw new InvalidArgumentException('Invalid profiler snapshot.');
        }

        return new Profile(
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
            details: new ProfileDetails(
                queries: self::hydrateQueries($data['queries']),
                renderings: self::hydrateRenderings($data['renderings']),
                marks: self::hydrateMarks($data['marks']),
                diagnostics: self::hydrateDiagnostics($data['diagnostics'], $environment),
            ),
        );
    }

    /**
     * Decodes one current-format JSON snapshot while rejecting corrupt data
     */
    public static function decode(string $json, CapturedEnvironment $environment): ?Profile
    {
        try {
            $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($data)) {
            return null;
        }

        try {
            return self::fromArray($data, $environment);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Serializes one immutable profile into the current storage representation
     *
     * @return Data
     */
    public static function toArray(Profile $profile): array
    {
        $environmentId = ProfileEnvironmentStorageCodec::id(
            $profile->getDiagnostics()->getEnvironment(),
        );

        return [
            'environment_id' => $environmentId,
            'id' => $profile->getId(),
            'created_at' => $profile->getCreatedAt(),
            'method' => $profile->getMethod(),
            'status' => $profile->getStatus(),
            'route' => $profile->getRoute(),
            'path' => $profile->getPath(),
            'controller' => $profile->getController(),
            'action' => $profile->getAction(),
            'duration_ms' => $profile->getDurationMs(),
            'peak_bytes' => $profile->getPeakBytes(),
            'sql_count' => $profile->getSqlCount(),
            'sql_ms' => $profile->getSqlMs(),
            'connection_ms' => $profile->getConnectionMs(),
            'queries' => array_map(
                self::serializeQuery(...),
                $profile->getQueries(),
            ),
            'renderings' => array_map(
                static fn(CapturedRendering $rendering): array => [
                    'order' => $rendering->getOrder(),
                    'template' => $rendering->getTemplate(),
                    'start_ms' => $rendering->getStartMs(),
                    'elapsed_ms' => $rendering->getElapsedMs(),
                    'completed' => $rendering->isCompleted(),
                ],
                $profile->getRenderings(),
            ),
            'marks' => array_map(
                static fn(CapturedMark $mark): array => [
                    'name' => $mark->getName(),
                    'elapsed_ms' => $mark->getElapsedMs(),
                ],
                $profile->getMarks(),
            ),
            'diagnostics' => self::serializeDiagnostics($profile->getDiagnostics()),
        ];
    }

    /**
     * Converts one captured query object to its storage representation
     *
     * @return Query
     */
    private static function serializeQuery(CapturedQuery $query): array
    {
        $source = $query->getSource();

        return [
            'order' => $query->getOrder(),
            'sql' => $query->getSql(),
            'elapsed_ms' => $query->getElapsedMs(),
            'slow' => $query->isSlow(),
            'fingerprint' => $query->getFingerprint(),
            'bindings' => array_map(
                static fn(CapturedBinding $binding): array => [
                    'position' => $binding->getPosition(),
                    'name' => $binding->getName(),
                    'type' => $binding->getType(),
                    'value' => $binding->getValue(),
                    'unavailable_reason' => $binding->getUnavailableReason(),
                ],
                $query->getBindings(),
            ),
            'source' => $source === null ? null : self::serializeQueryFrame($source),
        ];
    }

    /**
     * Converts one captured call frame to its storage representation
     *
     * @return SqlFrame
     */
    private static function serializeQueryFrame(CapturedQueryFrame $frame): array
    {
        return [
            'class' => $frame->getClass(),
            'method' => $frame->getMethod(),
            'file' => $frame->getFile(),
            'line' => $frame->getLine(),
        ];
    }

    /**
     * Hydrates validated storage data into captured query objects
     *
     * @param list<Query> $queries
     * @return list<CapturedQuery>
     */
    private static function hydrateQueries(array $queries): array
    {
        $captured = [];

        foreach ($queries as $query) {
            $bindings = array_map(
                static fn(array $binding): CapturedBinding => new CapturedBinding(
                    position: $binding['position'],
                    name: $binding['name'],
                    type: $binding['type'],
                    value: $binding['value'],
                    unavailableReason: $binding['unavailable_reason'],
                ),
                $query['bindings'],
            );
            $captured[] = new CapturedQuery(
                order: $query['order'],
                sql: $query['sql'],
                elapsedMs: $query['elapsed_ms'],
                slow: $query['slow'],
                fingerprint: $query['fingerprint'],
                bindings: $bindings,
                source: $query['source'] === null ? null : self::hydrateQueryFrame($query['source']),
            );
        }

        return $captured;
    }

    /**
     * Hydrates one validated query frame
     *
     * @param SqlFrame $frame
     */
    private static function hydrateQueryFrame(array $frame): CapturedQueryFrame
    {
        return new CapturedQueryFrame(
            class: $frame['class'],
            method: $frame['method'],
            file: $frame['file'],
            line: $frame['line'],
        );
    }

    /**
     * Hydrates current storage rendering intervals
     *
     * @param list<Rendering> $renderings
     * @return list<CapturedRendering>
     */
    private static function hydrateRenderings(array $renderings): array
    {
        return array_map(
            static fn(array $rendering): CapturedRendering => new CapturedRendering(
                order: $rendering['order'],
                template: $rendering['template'],
                startMs: $rendering['start_ms'],
                elapsedMs: $rendering['elapsed_ms'],
                completed: $rendering['completed'],
            ),
            $renderings,
        );
    }

    /**
     * Hydrates current storage framework checkpoints
     *
     * @param list<Mark> $marks
     * @return list<CapturedMark>
     */
    private static function hydrateMarks(array $marks): array
    {
        return array_map(
            static fn(array $mark): CapturedMark => new CapturedMark(
                name: $mark['name'],
                elapsedMs: $mark['elapsed_ms'],
            ),
            $marks,
        );
    }

    /**
     * Converts request-specific metadata to the current storage representation
     *
     * @return Diagnostics
     */
    private static function serializeDiagnostics(CapturedDiagnostics $diagnostics): array
    {
        $sections = [];
        $session = $diagnostics->getSession();

        if ($session !== null) {
            $sections['session'] = [
                'values' => [
                    'status' => $session->getStatus(),
                    'handler' => $session->getHandler(),
                    'items' => $session->getItems(),
                    'lifetime' => $session->getLifetime(),
                    'cookie_lifetime' => $session->getCookieLifetime(),
                    'secure' => $session->getSecure(),
                    'httponly' => $session->getHttpOnly(),
                    'samesite' => $session->getSameSite(),
                ],
                'entries' => [],
            ];
        }

        return $sections;
    }

    /**
     * Hydrates current storage metadata into runtime objects
     *
     * @param Diagnostics $diagnostics
     */
    private static function hydrateDiagnostics(
        array $diagnostics,
        CapturedEnvironment $environment,
    ): CapturedDiagnostics {
        $session = null;
        if (isset($diagnostics['session'])) {
            $values = $diagnostics['session']['values'];
            $session = new SessionMetadata(
                status: $values['status'],
                handler: $values['handler'],
                items: $values['items'],
                lifetime: $values['lifetime'],
                cookieLifetime: $values['cookie_lifetime'],
                secure: $values['secure'],
                httpOnly: $values['httponly'],
                sameSite: $values['samesite'],
            );
        }

        return new CapturedDiagnostics($session, $environment);
    }
}
