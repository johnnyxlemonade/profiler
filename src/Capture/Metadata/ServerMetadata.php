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

/**
 * Captures allowlisted PHP and server metadata without retaining deployment text
 */
final readonly class ServerMetadata implements CapturedMetadataSectionInterface
{
    use SanitizesMetadata;

    /**
     * Creates captured server and PHP runtime metadata
     *
     * @param list<CapturedMetadataEntry> $extensions
     */
    public function __construct(
        private ?string $webServer,
        private string $phpVersion,
        private string $phpSapi,
        private string $os,
        private ?string $environment,
        private ?string $timezone,
        private ?string $frameworkVersion,
        private ?string $memoryLimit,
        private ?string $maxExecutionTime,
        private ?string $uploadMaxFilesize,
        private ?string $postMaxSize,
        private array $extensions,
    ) {}

    /**
     * Records a bounded allowlist of server and PHP runtime values without exposing deployment text
     */
    public static function capture(string $environment, mixed $software = null): self
    {
        $webServer = self::recognizedWebServer($software);
        $frameworkVersion = class_exists(InstalledVersions::class) && InstalledVersions::isInstalled('johnnyxlemonade/framework')
            ? self::safe(InstalledVersions::getPrettyVersion('johnnyxlemonade/framework')) : null;

        // Retain only recognized server product/version, never the remaining deployment text
        $extensions = get_loaded_extensions();
        sort($extensions);
        $capturedExtensions = [];

        foreach (array_slice($extensions, 0, 256) as $name) {
            $safe = self::safe($name);
            if ($safe !== null) {
                $capturedExtensions[] = new CapturedMetadataEntry(
                    name: $safe,
                    version: self::safe(phpversion($name)),
                    dependency: null,
                );
            }
        }

        return new self(
            webServer: $webServer,
            phpVersion: PHP_VERSION,
            phpSapi: PHP_SAPI,
            os: PHP_OS_FAMILY,
            environment: preg_match('/^[a-zA-Z0-9_.-]{1,160}$/D', $environment) === 1 ? $environment : null,
            timezone: self::safe(date_default_timezone_get()),
            frameworkVersion: $frameworkVersion,
            memoryLimit: self::iniValue('memory_limit'),
            maxExecutionTime: self::iniValue('max_execution_time'),
            uploadMaxFilesize: self::iniValue('upload_max_filesize'),
            postMaxSize: self::iniValue('post_max_size'),
            extensions: $capturedExtensions,
        );
    }

    /**
     * Returns only a recognized server product and its optional numeric version
     */
    private static function recognizedWebServer(mixed $software): ?string
    {
        if (!is_string($software)
            || preg_match('~^(Apache|nginx|Caddy|LiteSpeed|Microsoft-IIS)(?:/([0-9.]{1,24}))?(?: |$)~D', $software, $server) !== 1) {
            return null;
        }

        return $server[1] . (isset($server[2]) ? '/' . $server[2] : '');
    }

    /**
     * Returns a bounded numeric PHP INI value when available
     */
    private static function iniValue(string $name): ?string
    {
        $value = ini_get($name);

        return is_string($value) && preg_match('/^-?\d+[KMG]?$/iD', $value) === 1 ? $value : null;
    }

    /**
     * Returns the recognized web server product and version
     */
    public function getWebServer(): ?string
    {
        return $this->webServer;
    }

    /**
     * Returns the PHP runtime version
     */
    public function getPhpVersion(): string
    {
        return $this->phpVersion;
    }

    /**
     * Returns the PHP server API name
     */
    public function getPhpSapi(): string
    {
        return $this->phpSapi;
    }

    /**
     * Returns the operating-system family
     */
    public function getOs(): string
    {
        return $this->os;
    }

    /**
     * Returns the validated application environment
     */
    public function getEnvironment(): ?string
    {
        return $this->environment;
    }

    /**
     * Returns the default runtime timezone
     */
    public function getTimezone(): ?string
    {
        return $this->timezone;
    }

    /**
     * Returns the installed Lemonade Framework version
     */
    public function getFrameworkVersion(): ?string
    {
        return $this->frameworkVersion;
    }

    /**
     * Returns the configured PHP memory limit
     */
    public function getMemoryLimit(): ?string
    {
        return $this->memoryLimit;
    }

    /**
     * Returns the configured PHP execution time limit
     */
    public function getMaxExecutionTime(): ?string
    {
        return $this->maxExecutionTime;
    }

    /**
     * Returns the configured maximum upload size
     */
    public function getUploadMaxFilesize(): ?string
    {
        return $this->uploadMaxFilesize;
    }

    /**
     * Returns the configured maximum POST size
     */
    public function getPostMaxSize(): ?string
    {
        return $this->postMaxSize;
    }

    /**
     * Returns loaded PHP extensions in name order
     *
     * @return list<CapturedMetadataEntry>
     */
    public function getExtensions(): array
    {
        return $this->extensions;
    }

    /**
     * Returns server values in presentation order
     *
     * @return list<CapturedMetadataValue>
     */
    public function getValues(): array
    {
        return [
            new CapturedMetadataValue('web_server', $this->webServer),
            new CapturedMetadataValue('php_version', $this->phpVersion),
            new CapturedMetadataValue('php_sapi', $this->phpSapi),
            new CapturedMetadataValue('os', $this->os),
            new CapturedMetadataValue('environment', $this->environment),
            new CapturedMetadataValue('timezone', $this->timezone),
            new CapturedMetadataValue('framework_version', $this->frameworkVersion),
            new CapturedMetadataValue('memory_limit', $this->memoryLimit),
            new CapturedMetadataValue('max_execution_time', $this->maxExecutionTime),
            new CapturedMetadataValue('upload_max_filesize', $this->uploadMaxFilesize),
            new CapturedMetadataValue('post_max_size', $this->postMaxSize),
        ];
    }

    /**
     * Returns loaded PHP extensions for shared presentation
     *
     * @return list<CapturedMetadataEntry>
     */
    public function getEntries(): array
    {
        return $this->extensions;
    }
}
