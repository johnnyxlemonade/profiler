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

namespace Lemonade\Profiler\Capture\Metadata;

use Composer\InstalledVersions;
use JsonException;

/**
 * Reads bounded installed-package metadata from the Composer runtime without executing commands
 */
final readonly class ComposerMetadata implements CapturedMetadataSectionInterface
{
    use SanitizesMetadata;

    /**
     * Creates captured Composer runtime metadata
     *
     * @param list<CapturedMetadataEntry> $packages
     */
    public function __construct(
        private string $status,
        private ?string $application,
        private ?string $dependencyClassification,
        private array $packages,
    ) {}

    /**
     * Lists installed package versions and classifies them only for a verified application root
     */
    public static function capture(?string $applicationRoot = null): self
    {
        if (!class_exists(InstalledVersions::class)) {
            return new self(
                status: 'unavailable',
                application: null,
                dependencyClassification: null,
                packages: [],
            );
        }

        $root = InstalledVersions::getRootPackage();
        $requirements = $applicationRoot === null ? null : self::requirements($applicationRoot, $root);
        $names = InstalledVersions::getInstalledPackages();
        sort($names);
        $entries = [];

        foreach (array_slice($names, 0, 500) as $name) {
            if (preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $name) !== 1 || strlen($name) > 160) {
                continue;
            }
            $dependency = null;
            if ($requirements !== null) {
                $dependency = array_key_exists($name, $requirements['require']) ? 'direct'
                    : (array_key_exists($name, $requirements['require-dev']) ? 'development' : 'transitive');
            }

            $entries[] = new CapturedMetadataEntry(
                name: $name,
                version: self::safe(InstalledVersions::getPrettyVersion($name)),
                dependency: $dependency,
            );
        }

        return new self(
            status: count($names) > 500 ? 'available_limited' : 'available',
            application: self::safe($root['name']),
            dependencyClassification: $requirements === null ? null : 'available',
            packages: $entries,
        );
    }

    /**
     * Returns Composer runtime availability
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Returns the root package name when available
     */
    public function getApplication(): ?string
    {
        return $this->application;
    }

    /**
     * Returns whether dependency types were classified
     */
    public function getDependencyClassification(): ?string
    {
        return $this->dependencyClassification;
    }

    /**
     * Returns captured installed packages in name order
     *
     * @return list<CapturedMetadataEntry>
     */
    public function getPackages(): array
    {
        return $this->packages;
    }

    /**
     * Returns Composer values in presentation order
     *
     * @return list<CapturedMetadataValue>
     */
    public function getValues(): array
    {
        return [
            new CapturedMetadataValue('status', $this->status),
            new CapturedMetadataValue('application', $this->application),
            new CapturedMetadataValue('dependency_classification', $this->dependencyClassification),
        ];
    }

    /**
     * Returns installed packages for shared presentation
     *
     * @return list<CapturedMetadataEntry>
     */
    public function getEntries(): array
    {
        return $this->packages;
    }

    /**
     * Reads requirement names from the manifest at the verified application root
     * @param array<string, mixed> $installedRoot
     * @return array{require:array<string, string>, require-dev:array<string, string>}|null
     */
    private static function requirements(string $applicationRoot, array $installedRoot): ?array
    {
        $root = realpath($applicationRoot);
        $installedPath = $installedRoot['install_path'] ?? null;
        if ($root === false || !is_string($installedPath) || realpath($installedPath) !== $root) {
            return null;
        }
        $manifestPath = $root . DIRECTORY_SEPARATOR . 'composer.json';
        if (realpath($manifestPath) !== $manifestPath || !is_file($manifestPath)) {
            return null;
        }
        $contents = @file_get_contents($manifestPath, false, null, 0, 1048577);
        if ($contents === false || strlen($contents) > 1048576) {
            return null;
        }
        try {
            $manifest = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($manifest) || (isset($manifest['name']) && $manifest['name'] !== ($installedRoot['name'] ?? null))) {
            return null;
        }
        $require = array_key_exists('require', $manifest) ? $manifest['require'] : [];
        $requireDev = array_key_exists('require-dev', $manifest) ? $manifest['require-dev'] : [];
        if (!is_array($require) || !is_array($requireDev)) {
            return null;
        }
        foreach ([$require, $requireDev] as $section) {
            foreach ($section as $name => $constraint) {
                if (!is_string($name) || !is_string($constraint)) {
                    return null;
                }
            }
        }
        return ['require' => $require, 'require-dev' => $requireDev];
    }
}
