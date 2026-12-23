# 01-first-app

A KaririCode application. Its first flow, `Subscribe`, takes an email and
a name, trims them, validates them and returns them; the HTTP route and the
console command both run it.

## Run

```bash
composer install
kcli serve
```

In another terminal:

```bash
curl -i http://127.0.0.1:8000/health
# 200 {"status":"ok"}

curl -i -X POST http://127.0.0.1:8000/subscriptions \
  -H 'Content-Type: application/json' \
  -d '{"email": "  maria@example.com ", "name": "Maria"}'
# 200 {"email":"maria@example.com","name":"Maria"}

curl -i -X POST http://127.0.0.1:8000/subscriptions \
  -H 'Content-Type: application/json' \
  -d '{"email": "not an email", "name": "Maria"}'
# 422 application/problem+json, one entry per invalid field

php bin/console subscribe maria@example.com Maria
```

## Services

A class of `src/` with `#[Singleton]`, `#[Scoped]` or `#[Transient]`
(`KaririCode\DependencyInjection\Attribute`) is a service, and its
constructor receives the others. On deployment, compile them:

```bash
php bin/console container:compile
```

It writes `var/cache/container.php` and fails when a service needs
something that nothing provides. Delete the file to go back to
scanning `src/` on every boot, which development needs. The same boot
leaves `var/packages.json`, the providers of the installed packages,
which is written again when Composer installs.

## Test

```bash
composer test
```

For the same four quality checks as the generator matrix, install
[KaririCode DevKit](https://github.com/KaririCode-PHP/devkit) and run:

```bash
kcode --no-docker init
kcode --no-docker quality
```

PHPStan runs at its maximum level and Psalm at level 1, on both
application source and tests. The HTTP smoke test exercises the boot
files separately. DevKit keeps its toolchain in the ignored `.kcode/`
directory. Commit `devkit.lock` with the root tool configurations so the
same check uses the same versions on another machine. The scaffold does
not attest to ARFA or ASVS compliance.

## Where things are

| Path | What it holds |
|---|---|
| `src/Flow/Subscribe/SubscribeFlow.php` | The business stage; the rule goes in `handle()` |
| `src/Flow/Subscribe/SubscribeInput.php` | The input and its sanitizer and validator attributes |
| `src/Flow/Subscribe/SubscribeFlowProvider.php` | Composition of the preparation, business stage and edges |
| `src/Flow/Subscribe/SubscribeHttp.php` | The HTTP edge: JSON in, JSON or Problem Details out |
| `src/Flow/Subscribe/SubscribeConsole.php` | The console edge |
| `config/routes.php`, `config/commands.php` | Which edges the application serves |
| `config/http.php` | The HTTP pipeline: Problem Details, the middleware of the packages, then the router |
| `public/index.php`, `bin/console` | The HTTP and console entries |
| `config/settings/` | The settings, with their variables, defaults and types |
| `config/container.php`, `config/packages/` | The services: the environment and the settings, then one file per package that kcli add installed |
| `tests/Flow/SubscribeFlowTest.php` | The flow and both edges, on the real packages |
| `tests/ApplicationTest.php` | The whole HTTP pipeline: health check and 404 |

## Add a package

```bash
kcli add orm
kcli make:migration "Create the users table"
kcli migrate --dry-run
kcli migrate
```

`kcli add` installs the package with Composer and applies its recipe: here
`config/packages/orm.php`, the `database/migrations` and `var` directories,
and the database variables in `.env.example`. `kariricode.lock` records
what it wrote; `kcli remove orm` takes it back out.

## Add a resource

```bash
kcli add rest-api
kcli make:resource Book --fields=title:string,price:int
```

Then add the five lines that `kcli make:resource` prints to
`config/routes.php`: `/books` lists and adds, `/books/{id}` shows,
updates and removes, in HAL, JSON:API or JSON, with ETags and pages.

## Add a flow

```bash
kcli make:flow PlaceOrder --fields=sku:string,quantity:int --http=POST:/orders --console=orders:place
```

Then add `->post('/orders', PlaceOrderHttp::class)` to `config/routes.php`
and `PlaceOrderConsole::class` to `config/commands.php`. Add `new PlaceOrderFlowProvider()` to `$providers` in `config/container.php`, and import each class in its config file.

## Settings

`config/settings/app.php` holds the settings of the application, each with
the variable that changes it, its default and its type:

```php
return [
    'app' => ['name' => '${APP_NAME:01-first-app}'],
    'shop' => [
        'page_size' => 'int:${SHOP_PAGE_SIZE:20}',
        'api_key' => '${SHOP_API_KEY}', // no default: it must be set
    ],
];
```

They are read once, when the application boots, and nothing changes them
afterwards. A value that is missing, or is not of its type, stops the boot.
`withSchema()` in `config/container.php` lists the ones that must be there.
A service takes them in its constructor, and so does a file of
`config/packages/`, after the environment:

```php
public function __construct(Configuration $settings)
{
    $this->pageSize = $settings->getInt('shop.page_size');
}
```

## Environment

A variable comes from the process, then from `.env`, then from the default
that a setting or a file of `config/packages/` gives. On a server, set it in
the process; `.env` is for development, and Git ignores it.

```bash
cp .env.example .env
php bin/console list                     # APP_ENV of .env
APP_ENV=production php bin/console list  # of the process, whatever .env says
```

Without `APP_ENV` the application runs in production. A value that is not
`local`, `testing`, `staging` or `production` stops the boot. The values of
`.env` do not reach `$_ENV` or `getenv()`: read them through a setting.

## Mutation testing

With PCOV or Xdebug enabled for CLI PHP, use the locked DevKit
toolchain to mutate the application code in `src/`:

```bash
kcode --no-docker init
kcode --no-docker run infection --with-uncovered --threads=1 --no-progress
```

The generated `infection.json.dist` requires 80% for both MSI and
covered-code MSI. If either score falls short, strengthen the tests
for the behavior that escaped. Generating this configuration does
not mean the generated project's mutation gate has passed.

## Security

ASVS evidence is required before release. Run `composer security` with
the trusted inputs described in [SECURITY.md](SECURITY.md). The
generated scaffold does not declare a verified ASVS level.
