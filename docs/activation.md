# Activation and access control

Lemonade Profiler is optional. Add `Lemonade\Profiler\ProfilerServiceProvider` as
the last entry in `app/Config/Providers.yaml` to register it. When the application
uses an explicit `app/Config/Config.yaml` manifest, keep `Providers` in its
`shared` list. There is no Composer discovery or conditional `Providers.php`
registration. The provider must be installed in any deployment whose configuration
references it.

`ProfilerConfig::enabled()` is the activation switch. It defaults to `true` once
the provider is registered. To turn the profiler off, bind a disabled config in
the root container before kernel bootstrap:

```php
use Lemonade\Profiler\ProfilerConfig;

$container->singleton(ProfilerConfig::class, new ProfilerConfig(enabled: false));
```

When disabled, the profiler does not capture requests, add headers or toolbar
markup, or serve its endpoints. When enabled, it works with both development and
production `APP_ENV` values and either `APP_DEBUG` value. Its private storage
and bounded capture rules still apply. Stored profiles include raw SQL and bind
values, so the storage and endpoints contain sensitive debugging data.
The private storage root contains a bounded `history.ldjson` summary manifest,
up to ten 10 MiB request-detail LDJSON segments under `profiles/` and shared
content-addressed Server/PHP and Composer snapshots under `environments/`.

For public production deployments, restrict `/_lemonade/profiler` and all of its
subpaths to authorized users before requests reach the application, such as at
the reverse proxy or a private network boundary. The profiler middleware serves
these URLs before application routing, so route-specific access rules may not
protect them. Configure access protection using your existing infrastructure;
the package does not add an authentication system.
