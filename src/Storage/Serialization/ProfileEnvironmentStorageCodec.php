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
use Lemonade\Profiler\Capture\Metadata\CapturedEnvironment;
use Lemonade\Profiler\Capture\Metadata\CapturedMetadataEntry;
use Lemonade\Profiler\Capture\Metadata\ComposerMetadata;
use Lemonade\Profiler\Capture\Metadata\ServerMetadata;

/**
 * Translates shared server and Composer metadata to content-addressed JSON
 *
 * @phpstan-import-type Environment from ProfileStorageSchema
 * @phpstan-import-type MetadataEntry from ProfileStorageSchema
 */
final readonly class ProfileEnvironmentStorageCodec
{
    /**
     * JSON flags used by the canonical environment representation
     */
    private const int STORAGE_JSON_FLAGS = JSON_THROW_ON_ERROR
        | JSON_PRESERVE_ZERO_FRACTION
        | JSON_UNESCAPED_SLASHES;

    /**
     * Prevents instantiation of the stateless environment codec
     */
    private function __construct() {}

    /**
     * Encodes one canonical environment snapshot
     */
    public static function encode(CapturedEnvironment $environment): string
    {
        return json_encode(self::toArray($environment), self::STORAGE_JSON_FLAGS);
    }

    /**
     * Returns the content identifier of one canonical environment snapshot
     */
    public static function id(CapturedEnvironment $environment): string
    {
        return hash('sha256', self::encode($environment));
    }

    /**
     * Decodes one current environment snapshot
     */
    public static function decode(string $json): ?CapturedEnvironment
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
            return self::fromArray($data);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Serializes one environment into its canonical current shape
     *
     * @return Environment
     */
    public static function toArray(CapturedEnvironment $environment): array
    {
        $sections = [];
        $server = $environment->getServer();

        if ($server !== null) {
            $sections['server'] = [
                'values' => [
                    'web_server' => $server->getWebServer(),
                    'php_version' => $server->getPhpVersion(),
                    'php_sapi' => $server->getPhpSapi(),
                    'os' => $server->getOs(),
                    'environment' => $server->getEnvironment(),
                    'timezone' => $server->getTimezone(),
                    'framework_version' => $server->getFrameworkVersion(),
                    'memory_limit' => $server->getMemoryLimit(),
                    'max_execution_time' => $server->getMaxExecutionTime(),
                    'upload_max_filesize' => $server->getUploadMaxFilesize(),
                    'post_max_size' => $server->getPostMaxSize(),
                ],
                'entries' => self::serializeMetadataEntries($server->getExtensions()),
            ];
        }

        $composer = $environment->getComposer();
        if ($composer !== null) {
            $sections['composer'] = [
                'values' => [
                    'status' => $composer->getStatus(),
                    'application' => $composer->getApplication(),
                    'dependency_classification' => $composer->getDependencyClassification(),
                ],
                'entries' => self::serializeMetadataEntries($composer->getPackages()),
            ];
        }

        return $sections;
    }

    /**
     * Hydrates one validated current environment snapshot
     *
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): CapturedEnvironment
    {
        if (!ProfileStorageValidator::isValidEnvironment($data)) {
            throw new InvalidArgumentException('Invalid profiler environment snapshot.');
        }

        $server = null;
        if (isset($data['server'])) {
            $values = $data['server']['values'];
            $server = new ServerMetadata(
                webServer: $values['web_server'],
                phpVersion: $values['php_version'],
                phpSapi: $values['php_sapi'],
                os: $values['os'],
                environment: $values['environment'],
                timezone: $values['timezone'],
                frameworkVersion: $values['framework_version'],
                memoryLimit: $values['memory_limit'],
                maxExecutionTime: $values['max_execution_time'],
                uploadMaxFilesize: $values['upload_max_filesize'],
                postMaxSize: $values['post_max_size'],
                extensions: self::hydrateMetadataEntries($data['server']['entries']),
            );
        }

        $composer = null;
        if (isset($data['composer'])) {
            $values = $data['composer']['values'];
            $composer = new ComposerMetadata(
                status: $values['status'],
                application: $values['application'],
                dependencyClassification: $values['dependency_classification'],
                packages: self::hydrateMetadataEntries($data['composer']['entries']),
            );
        }

        return new CapturedEnvironment($server, $composer);
    }

    /**
     * Converts metadata entry objects to the current storage representation
     *
     * @param list<CapturedMetadataEntry> $entries
     * @return list<MetadataEntry>
     */
    private static function serializeMetadataEntries(array $entries): array
    {
        return array_map(
            static fn(CapturedMetadataEntry $entry): array => [
                'name' => $entry->getName(),
                'version' => $entry->getVersion(),
                'dependency' => $entry->getDependency(),
            ],
            $entries,
        );
    }

    /**
     * Hydrates current storage metadata entries
     *
     * @param list<MetadataEntry> $entries
     * @return list<CapturedMetadataEntry>
     */
    private static function hydrateMetadataEntries(array $entries): array
    {
        return array_map(
            static fn(array $entry): CapturedMetadataEntry => new CapturedMetadataEntry(
                name: $entry['name'],
                version: $entry['version'],
                dependency: $entry['dependency'],
            ),
            $entries,
        );
    }
}
