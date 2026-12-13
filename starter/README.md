# Orders starter candidate

Use PHP CLI 8.4 or 8.5 with tokenizer and Composer 2. From the generated directory run

```sh
composer install
composer serve
```

Open http://127.0.0.1:8000/health for HTTP 200 and `{"status":"ok"}`. Try http://127.0.0.1:8000/orders/1 for the sample order. Stop with Ctrl+C. Run `composer test` to verify boot and four in-memory requests. Edit the catalog in bootstrap.php and the expectations in tests.php together.

This read-only demo has no persistent storage. Use only the supplied loopback launcher and numeric address. Leave APP_ENV unset or set it to local. The launcher reads process variables and does not load .env files. Never deploy this directory to a web server. If port 8000 is busy, stop the conflicting service or use `php -S 127.0.0.1:8080 router.php` and adjust the URL. For extension errors check `php --ini` and `php -m` for the CLI binary, then run `composer check-platform-reqs --lock`.
