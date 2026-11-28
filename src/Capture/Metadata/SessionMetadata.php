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

use Lemonade\Framework\Session\Config\SessionConfig;
use Lemonade\Framework\Session\Contract\SessionInterface;

/**
 * Observes session configuration and state without starting or changing the session
 */
final readonly class SessionMetadata implements CapturedMetadataSectionInterface
{
    use SanitizesMetadata;

    /**
     * Creates captured session metadata
     */
    public function __construct(
        private string $status,
        private ?string $handler,
        private ?string $items,
        private ?string $lifetime,
        private ?string $cookieLifetime,
        private ?string $secure,
        private ?string $httpOnly,
        private ?string $sameSite,
    ) {}

    /**
     * Observes the application session or PHP's native session when no facade was resolved
     */
    public static function capture(?SessionInterface $session = null, ?SessionConfig $config = null): self
    {
        $native = function_exists('session_status') ? session_status() : PHP_SESSION_DISABLED;
        if ($session === null && $native === PHP_SESSION_ACTIVE) {
            $config = null;
        }
        $custom = $config !== null && $config->driver() !== 'native';
        $active = $session !== null ? $session->started() : $native === PHP_SESSION_ACTIVE;
        $status = $custom && $session === null ? 'unavailable' : ($active ? 'active' : ($native === PHP_SESSION_DISABLED && !$custom ? 'disabled' : 'inactive'));
        $cookie = function_exists('session_get_cookie_params') ? session_get_cookie_params() : [];

        return new self(
            status: $status,
            handler: self::safe($config !== null && $config->driver() !== 'native' ? $config->driver() : ini_get('session.save_handler')),
            items: $active && $native === PHP_SESSION_ACTIVE && !$custom && isset($_SESSION) ? (string) count($_SESSION) : null,
            lifetime: $config !== null ? (string) $config->lifetime() : self::safe(ini_get('session.gc_maxlifetime')),
            cookieLifetime: $config !== null ? (string) $config->lifetime() : (isset($cookie['lifetime']) ? (string) $cookie['lifetime'] : null),
            secure: $config !== null ? $config->cookie()->secure()->value : (isset($cookie['secure']) ? ($cookie['secure'] ? 'yes' : 'no') : null),
            httpOnly: $config !== null ? 'yes' : (isset($cookie['httponly']) ? ($cookie['httponly'] ? 'yes' : 'no') : null),
            sameSite: self::safe($config?->cookie()->sameSite()->value ?? ($cookie['samesite'] ?? null)),
        );
    }

    /**
     * Returns the observed session status
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Returns the configured session handler when available
     */
    public function getHandler(): ?string
    {
        return $this->handler;
    }

    /**
     * Returns the native session item count when available
     */
    public function getItems(): ?string
    {
        return $this->items;
    }

    /**
     * Returns the configured session lifetime when available
     */
    public function getLifetime(): ?string
    {
        return $this->lifetime;
    }

    /**
     * Returns the configured session cookie lifetime when available
     */
    public function getCookieLifetime(): ?string
    {
        return $this->cookieLifetime;
    }

    /**
     * Returns the captured secure-cookie policy when available
     */
    public function getSecure(): ?string
    {
        return $this->secure;
    }

    /**
     * Returns the captured HTTP-only cookie policy when available
     */
    public function getHttpOnly(): ?string
    {
        return $this->httpOnly;
    }

    /**
     * Returns the captured SameSite cookie policy when available
     */
    public function getSameSite(): ?string
    {
        return $this->sameSite;
    }

    /**
     * Returns session values in presentation order
     *
     * @return list<CapturedMetadataValue>
     */
    public function getValues(): array
    {
        return [
            new CapturedMetadataValue('status', $this->status),
            new CapturedMetadataValue('handler', $this->handler),
            new CapturedMetadataValue('items', $this->items),
            new CapturedMetadataValue('lifetime', $this->lifetime),
            new CapturedMetadataValue('cookie_lifetime', $this->cookieLifetime),
            new CapturedMetadataValue('secure', $this->secure),
            new CapturedMetadataValue('httponly', $this->httpOnly),
            new CapturedMetadataValue('samesite', $this->sameSite),
        ];
    }

    /**
     * Returns an empty entry collection because session metadata has no rows
     *
     * @return list<CapturedMetadataEntry>
     */
    public function getEntries(): array
    {
        return [];
    }
}
