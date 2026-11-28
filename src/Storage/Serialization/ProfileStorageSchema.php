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
 * Defines the single current JSON storage shape used by profile serialization
 *
 * @phpstan-type SqlFrame array{class:string|null, method:string, file:string, line:int}
 * @phpstan-type SqlBinding array{position:int, name:string|null, type:string, value:string|int|float|bool|null, unavailable_reason:string|null}
 * @phpstan-type Query array{order:int, sql:string|null, elapsed_ms:float, slow:bool, fingerprint:string|null, bindings:list<SqlBinding>, source:SqlFrame|null}
 * @phpstan-type Rendering array{order:int, template:string, start_ms:float, elapsed_ms:float, completed:bool}
 * @phpstan-type Mark array{name:string, elapsed_ms:float}
 * @phpstan-type MetadataEntry array{name:string, version:string|null, dependency:string|null}
 * @phpstan-type SessionSection array{values:array{status:string, handler:string|null, items:string|null, lifetime:string|null, cookie_lifetime:string|null, secure:string|null, httponly:string|null, samesite:string|null}, entries:list<MetadataEntry>}
 * @phpstan-type ServerSection array{values:array{web_server:string|null, php_version:string, php_sapi:string, os:string, environment:string|null, timezone:string|null, framework_version:string|null, memory_limit:string|null, max_execution_time:string|null, upload_max_filesize:string|null, post_max_size:string|null}, entries:list<MetadataEntry>}
 * @phpstan-type ComposerSection array{values:array{status:string, application:string|null, dependency_classification:string|null}, entries:list<MetadataEntry>}
 * @phpstan-type Diagnostics array{session?:SessionSection}
 * @phpstan-type Environment array{server?:ServerSection, composer?:ComposerSection}
 * @phpstan-type Section SessionSection|ServerSection|ComposerSection
 * @phpstan-type ProfileRecord array{segment:string, offset:int, length:int}
 * @phpstan-type Summary array{environment_id:string,profile_record:ProfileRecord,id:string, created_at:int, method:string, status:int|null, route:string|null, path:string|null, controller:string|null, action:string|null, duration_ms:float, peak_bytes:int, sql_count:int, sql_ms:float, connection_ms:float|null}
 * @phpstan-type Data array{environment_id:string,diagnostics:Diagnostics,id:string, created_at:int, method:string, status:int|null, route:string|null, path:string|null, controller:string|null, action:string|null, duration_ms:float, peak_bytes:int, sql_count:int, sql_ms:float, connection_ms:float|null, queries:list<Query>, renderings:list<Rendering>, marks:list<Mark>}
 */
final readonly class ProfileStorageSchema
{
    /**
     * Prevents instantiation of the type-only storage schema
     */
    private function __construct() {}
}
