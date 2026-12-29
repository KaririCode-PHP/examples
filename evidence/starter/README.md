# Orders starter candidate

Use PHP CLI 8.4 or 8.5 with tokenizer and Composer 2. From the generated directory run

```sh
composer install
composer serve
```

Open http://127.0.0.1:8000/health for HTTP 200 and `{"status":"ok"}`. Try http://127.0.0.1:8000/orders/1 for the sample order. Stop with Ctrl+C. Run `composer test` to verify boot and four in-memory requests. Edit the catalog in bootstrap.php and the expectations in tests.php together.

This read-only demo has no persistent storage. Use only the supplied loopback launcher and numeric address. Leave APP_ENV unset or set it to local. The launcher reads process variables and does not load .env files. Never deploy this directory to a web server. If port 8000 is busy, stop the conflicting service or use `php -S 127.0.0.1:8080 router.php` and adjust the URL. For extension errors check `php --ini` and `php -m` for the CLI binary, then run `composer check-platform-reqs --lock`.

## First change without a global CLI

From the root of the Examples checkout, generate the quote profile in a
new directory. Omitting the profile creates the minimal read-only demo.

```sh
php starter/create.php my-quote --profile=quote
cd my-quote
composer install
composer kariri -- doctor --declared
composer kariri -- doctor
composer kariri -- inspect:router
composer kariri -- inspect:container
composer kariri -- run CotarPedido '{"quantity":2}'
composer test
```

The declared check reports prerequisites without loading the app. The
effective check boots the trusted local project and reports the providers
that the Framework registered and booted. An incomplete Orders assembly
fails in registration before any provider boots, with a phase and code.
The inspect commands show
that project's routes and bindings. The quote starts at 2500 cents for two
items. Change 1250 to 1500 in `operation-CotarPedido/action.php`: the CLI
and HTTP route both return 3000, and the old test fails until its expected
result is updated. No external CLI checkout, `KCLI_ROOT` or global DevKit
is needed for this path. Use `composer serve` and only the loopback URL
if you want to call the HTTP route from a second terminal.

The command alias runs the existing local application script. It is not
a new global distribution of `kcli`. Its inspection reflects the Orders
starter and observes declarations through the existing Framework boot.
The telemetry field study in the Examples repository (`field-guide/README.md`)
uses the same observer with real SQLite-backed ingestion, without an HTTP
router. This does not establish a public boot API or inspect worker state.

## Generate a different operation with the CLI checkout

Use the [CLI snapshot for the starter](https://github.com/KaririCode-PHP/cli/tree/3c0a3bd068192ec9129a94cffbcd655e89277a00) with its own Composer dependencies installed. Set KCLI_ROOT to its absolute directory. Run these commands from the generated application root.

```sh
php "$KCLI_ROOT/bin/kcli" make:operation CotarPedido --http --console --test --dry-run
php "$KCLI_ROOT/bin/kcli" make:operation CotarPedido --http --console --test
php operation-CotarPedido/test.php
php app.php doctor
php app.php run CotarPedido '{"quantity":2}'
php app.php trace CotarPedido '{"quantity":2}'
php Inspect.php inspect:router --format=json
php Inspect.php inspect:container --format=json
php app.php openapi > openapi.json
composer serve
```

In a second terminal run

```sh
curl -i -H 'Content-Type: application/json' -d '{"quantity":2}' http://127.0.0.1:8000/v1/CotarPedido
```

Expect 2500 cents. Change 1250 to 1500 in operation-CotarPedido/action.php. Both channels should return 3000. Update the test expectation and the example in Contract.php when intentionally changing the price. Repeating generation refuses an existing directory. Use version control to review and undo only unmodified generated files. Omit any combination of --http, --console and --test for a smaller operation. Only registrations in operation-*/http.php and console.php are read. Do not put untrusted PHP files in the project.

Quantity declares its range with KaririCode Validate. The runtime uses AttributeValidator and derives the OpenAPI bounds from the same property. The decoder checks the wire type before validation.

The v1 template accepts only quantity as an integer token from 1 through 100. The output is a Price projection. The repository checks the original v1 contract against starter/quotation-v1.json. Keep that baseline immutable. Breaking changes require a separate versioned endpoint, a migration guide and parallel consumer tests before retiring v1. The current generator targets v1 only.

Doctor reports JSON and exits nonzero for invalid configuration. The local profile accepts APP_ENV and KCODE_ENV unset or local. APP_LOCALE can be pt_BR or en_US. The demo selects a language per request without changing process locale. Inspect.php loads the optional CLI adapters from KCLI_ROOT. Trace prints one event on stderr per invocation, with nanosecond durations. Pipeline time is part of run time. No payloads, identifiers or exception details are exported.

## Check the quote contract and a candidate build

In a project created with the quote profile, run:

```sh
composer kariri -- contract:check
BUILD_ID="$(php app.php build)"
composer kariri -- build:verify "$BUILD_ID"
```

The contract check compares the existing v1 routes with the shipped JSON
baseline and reports the affected paths. It is an exact check of those
documented routes and shared security declarations, not a general OpenAPI
compatibility analyzer or proof of business behavior. Keep the baseline
unchanged when evolving an existing app. Test behavior separately.

Build verification checks integrity and boots the candidate in the CLI
process. It does not set APP_BUILD, switch a server, log secrets or deploy.
Two local builds of identical inputs converge on the same verified ID;
incomplete staged files do not become the active build.

## What the CLI lock profile verifies

The CLI's exact-lock profile "orders-v1" describes the older Framework 4.4
graph. It should accept that historical lock and must not label the current
Framework 6.6 lock verified. The M1 CI test checks both responses and separately
exercises the current graph through the installed Composer packages, HTTP and
console. Running M1 from a shallow clone requires fetching the pinned historical
commit recorded in the test.

## Optional compiled mode

```sh
unset APP_BUILD
APP_BUILD="$(php "$KCLI_ROOT/bin/kcli" cache:build)" || exit 1
export APP_BUILD
php app.php doctor
composer serve
```

Use a CLI checkout with cache:build installed. Without the CLI, use
`APP_BUILD="$(php app.php build)" || exit 1` before exporting the variable.
Only build trusted applications. The CLI invokes the project build in a
separate process and never activates a release automatically.

The boot-v1 identity binds HTTP and console registrations, compiled service
definitions and the public environment, locale, provider list and required
adapters. Keep secrets in runtime bindings. Access control reads live
credentials. Each new process rejects changed inputs until rebuilt. Restart
workers on release changes. Compiled actions load on first dispatch.
The Framework of the Orders lock provides the boot-v1 digest through its native BootArtifacts class.

Use the digest printed by a trusted local build. Compiled mode verifies the route map, settings and DI source against this digest before loading definitions. It checks the PHP version, source, Composer files and locale on each boot. It restores OrdersProvider factories at runtime. Keep build/ private and read-only while serving. Stop the server and unset APP_BUILD to return to dynamic mode. To roll back, restore the matching code, dependencies and build directory together and select the previous digest. Rebuild in a clean tree if files are damaged. No performance improvement is assumed for this small demo.

## KC-13 · Protected local exercise

Generate CotarPedido as above. Stop the demo server first. From the generated directory, use a dedicated shell for this exercise.

```sh
export ORDERS_ACCESS_DIR="$(mktemp -d)"
export ORDERS_TOKEN="$(php -r 'echo bin2hex(random_bytes(32));')"
export ORDERS_TENANT=acme
php -r 'file_put_contents(getenv("ORDERS_ACCESS_DIR")."/identities.json", json_encode([hash("sha256", getenv("ORDERS_TOKEN")) => ["subject"=>"local-user","memberships"=>["acme"=>"buyer","other"=>"viewer"]]]));'
printf "%s\n" "<?php return 'protected';" > access-profile.php
unset APP_BUILD
php app.php doctor
php app.php run CotarPedido '{"quantity":2}'
ORDERS_TENANT=other php app.php run CotarPedido '{"quantity":2}'
php app.php openapi
```

Expect 2500 cents then 403. Keep the private directory outside the project. Start the loopback server with ORDERS_ACCESS_DIR set and ORDERS_TOKEN unset. HTTP clients send Authorization with Bearer followed by the token and X-Tenant with the tenant name. Never commit tokens or pass them as command arguments.

| Protected entry | Decision |
| --- | --- |
| GET /health | Public |
| Missing or invalid bearer | 401 with challenge |
| CotarPedido for buyer or manager in the requested tenant | Allowed |
| Viewer, missing membership, unlisted operation or legacy order lookup | 403 |
| Reserved identity or auth_result request attribute | 400 |
| Over 60 attempts per origin or 10 authenticated requests per subject per fixed minute | 429 with Retry-After in seconds over HTTP |

HTTP loopback and console have separate origin budgets. Credentials sharing a subject share its budget across both channels. The local file ledger needs a single host and working file locks. Protect the directory from other users. This exercise has no token issuer, distributed quota service or tenant data store. Use only synthetic data. To revoke access stop the server and remove the identity from the private file. Return to demo mode only in a fresh isolated copy. Rebuild compiled files after changing profiles.

## Optional recipes (KC-18)

Run these commands in a newly generated local project after composer install. Stop the local server and unset APP_BUILD before changing recipes. Review the JSON plan first. Only --apply publishes changes.

```sh
php app.php add http
php app.php add http --apply
php app.php add console --apply
php app.php run Quote '{"quantity":2}'
php app.php add http@2 --apply
php app.php doctor
composer test
php app.php rollback http
php app.php rollback http --apply
```

| Recipe | Version 1 | Version 2 |
| --- | --- | --- |
| http | POST /v1/Quote | Also POST /v1/Price |
| console | Quote | Also Price |
| auth | Require manager or buyer membership for quotes | Restrict quotes to managers |

HTTP and console use the same quantity contract and price of 1250 cents per unit. These recipes register the sample quote in the existing transports. They reuse the starter's Composer dependencies and OrdersProvider. They do not install global CLI commands or change composer.lock.

For auth, prepare ORDERS_ACCESS_DIR and identities.json as described above. Leave access-profile.php unchanged and run `php app.php add auth` then `php app.php add auth --apply`. Auth can narrow existing permissions. Removing its last version restores the base profile, which defaults to the public loopback demo. Check that profile before restarting. The installer never writes identity or quota data.

Commit recipes.lock and the versioned recipe-*.json files together. The lock records version history and SHA-256 digests. An omitted version keeps the current version or selects v1 on first install. Rollback pops one version. Generated files remain on disk for review and reuse. An edited active file stops boot and blocks changes. Preserve the edit elsewhere and restore the original bytes from version control before retrying. A conflicting operation name must be resolved explicitly.

On a local filesystem supporting locks, hard links and atomic rename, the installer stages a version before replacing recipes.lock. An interrupted run can leave an inactive file. Repeat the command to reuse it after hash verification. Rebuild compiled mode after every activation or rollback. Run starter/smoke.py from the examples checkout to exercise T-18 in a disposable project.

## KC-28B regression check

From the examples repository root, set KCLI_ROOT and FRAMEWORK_ROOT to
the checkouts pinned in the framework-orders workflow. Install the CLI
dependencies and run `python3 -B starter/cache-test.py`. It verifies the
same digest with both the published lock and the native framework class,
then changes the locale, checks stale release rejection and rolls back.

On PHP 8.4 and 8.5 CI creates 100 HTTP operations and alternates the boot
order across ten measured pairs after one warmup pair. Each PHP process
boots one app and handles the same request. The two measurements cover boot
and cumulative time through the first in-process response. Both exclude
process startup and network time. The guard flags a compiled median over
1.5 times the paired dynamic baseline. This tolerance is a regression
screen for shared runners. Production latency targets are separate.

## KC-28C validation costs

Compiled boot creates one container and two channel resolvers. Each resolver
keeps its own verified map and only allocates a handler for a requested key.
The HTTP access check precedes lookup. Both channels import the action only
after authorization and input validation. The handler cache is local to the
application instance. Continue to use dynamic boot by default.

The regression check also reports PHP heap usage immediately after boot.
After the first response it times a separate verification and fingerprint
with PHP stat and realpath caches cleared. The fingerprint is part of
verification. These two diagnostic samples overlap and cannot be added
to boot time. They exclude operating system cache eviction. No timestamp
shortcut is used. The test changes an unused action without changing its
length or mtime and adds a new registration. Both invalidate the release.

On 14 December 2026, on Linux x86_64 with PHP 8.4.27, the orders lock of
that day (Framework 4.4.0, Dependency Injection 4.0.0) and 100 HTTP
operations, three local runs of ten compiled samples each compared
894e611 with 865b277 using the same instrumented probe.

| Median | KC-28B | KC-28C |
| --- | ---: | ---: |
| PHP heap after boot, bytes | 1,139,472 | 1,049,944 |
| Boot, ms | 3.862 | 3.762 |
| Through first response, ms | 5.888 | 5.765 |
| Verification probe, ms | 1.875 | 1.860 |
| Fingerprint probe, ms | 1.635 | 1.649 |

The heap reduction was repeatable. The time differences were small relative
to run variation. Reading the source tree and hashing its contents still
dominate verification. Keep the release directory immutable while serving.

On 29 December 2026 the same check ran three times with Framework 6.6.1,
Dependency Injection 5.4.1 and PHP 8.4.29. The heap after a compiled boot
was 1,119,040 bytes in each run, and 1,276,392 after a dynamic one. The
times came from another machine that other work shared, from 5.9 to 8.6 ms
for a compiled boot, so they do not compare with the table.

## KC-28D · Experimental sequential HTTP worker

Use a fresh CLI process per trusted immutable local release. Install the
locked dependencies, build with APP_BUILD unset and export the verified
release ID as above. Keep code, vendor and build files on a read-only mount
for the entire process lifetime. Keep the private identity and quota directory
outside the release. The worker assumes this deployment boundary. It does
not mount or authenticate the filesystem. Do not use a writable checkout
for serving or switch a symlink under a running process.

To exercise the API from the generated project with APP_BUILD set, run

```sh
php -r '
require "ReleaseWorker.php";
$worker = ReleaseWorker::activate();
try {
    for ($i = 0; $i < 3; ++$i) {
        $request = new KaririCode\Http\Core\Message\ServerRequest("GET", "/health");
        echo $worker->handle($request)->getBody(), PHP_EOL;
    }
} finally {
    $worker->retire();
}'
```

Activation runs the regular compiled boot and verifies the release digest.
The worker keeps the HTTP map, policy, locale and verified action hashes.
It discards the initial container and credentials. Each request uses a new
orders handler, transport and kernel. Protected requests reload identities
and use the shared quota ledger. An admitted action is checked against its
activation hash before use. Other release inputs are checked at activation
only. Dynamic and ordinary compiled boot retain their existing checks.

Only use the starter's stateless orders profile and trusted, side-effect-free
action files returning static closures without captures. A template is loaded
once per used operation and cloned per call. Avoid global state, shared
objects and mutable process settings. Cloning cannot isolate arbitrary PHP.
This local experiment excludes concurrent requests, custom providers,
database sessions and streaming responses.

Overlap is rejected. Changed release environment, uncaught exceptions and
5xx responses retire the worker. Stop admission, drain the current request
and discard the process on retirement. To upgrade, activate and check a new
process in a separate release directory before draining the old one. To
roll back, start another fresh process with the previous directory, lock
and ID. Never reuse an activated process for another build.

### Reproduction and limits

From the examples checkout run `python3 -B starter/release-test.py`.
The test intentionally mutates disposable files to check rejection. It covers
version changes, rollback, credential revocation, tenant denials, overlapping
Fibers, action tampering and state isolation. After 100 warmups it alternates
locales for 10,000 requests, checks that each request object is released and
limits retained PHP heap growth to 1 MiB. This guard does not measure RSS.

The diagnostic uses 100 HTTP registrations and seven alternating pairs of
fresh PHP processes. Each process handles one warmup and 100 timed demo
requests. The baseline repeats compiled boot per request. The worker records
activation separately. Output includes nanosecond samples for each round's
median and p95. Request construction, network, production traffic and
protected-profile identity reads are outside the timed interval. Keep
dynamic mode as the default.
