# Larafire runtimes

Chosen during `php artisan larafire:install`:

1. **Auto detect (default)** — Rust binary → Go binary → Laravel PHP
2. **Laravel** — pure PHP WAF middleware
3. **Laravel with GO** — Laravel UI + `bin/larafire-go`
4. **Laravel with RUST** — Laravel UI + `bin/larafire-rust`

Until a native binary is present, Larafire falls back to the Laravel PHP engine (`FIREWALL_RUNTIME_FALLBACK=true`).
