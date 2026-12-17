# Laravel Excimer Profiling

- Install Excimer in the PHP web runtime; it is optional at Composer install time. Do not treat a CLI extension check as proof of FPM configuration.
- Keep capture activation in Artisan. Never add a public query parameter, header, cookie or route that arms profiling.
- `APP_PROFILING` defaults to false. Setting it to true registers the command and middleware, not a capture. The profiler runs just after global `TrustProxies`, or first if absent. Do not register a second middleware or change trusted proxies.
- Use `profiling:excimer` with an IP, `--path`, or both. Use short windows and the same selectors with `--off`.
- Share a persistent Laravel cache and prefix between Artisan and HTTP in each application. Store profiles on a private disk; `excimer-profiling.disk` defaults to `local` and `excimer-profiling.path` defaults to `excimer` relative to the disk root. Never expose the destination over HTTP.
