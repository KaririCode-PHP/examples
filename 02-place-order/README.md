# 02-place-order

A second flow on top of [01-first-app](../01-first-app): `PlaceOrder` takes
a SKU and a quantity, checks the SKU against a small catalog and returns the
order priced in cents. The same flow answers `POST /orders` and the
`orders:place` command.

## Run

```bash
composer install
kcli serve
```

In another terminal:

```bash
curl -s -X POST http://127.0.0.1:8000/orders \
  -H 'Content-Type: application/json' \
  -d '{"sku": " kc-mug ", "quantity": 3}'
# 200 {"sku":"KC-MUG","quantity":3,"unitPriceCents":2500,"totalCents":7500}

curl -s -X POST http://127.0.0.1:8000/orders \
  -H 'Content-Type: application/json' \
  -d '{"sku": "KC-HAT", "quantity": 1}'
# 422 application/problem+json
# {"errors":[{"detail":"No product in the catalog has this SKU.","pointer":"#/sku","code":"unknown"}], ...}

php bin/console orders:place KC-SHIRT 2
# {"sku":"KC-SHIRT","quantity":2,"unitPriceCents":4990,"totalCents":9980}
```

## How it was built

```bash
kcli new 02-place-order
cd 02-place-order
kcli make:flow PlaceOrder --fields=sku:string,quantity:int --http=POST:/orders --console=orders:place
```

Then these changes by hand, listed in [EDITED](EDITED):

| File | Change |
|---|---|
| `src/Flow/PlaceOrder/PlaceOrderInput.php` | `sku` is required, trimmed and upper-cased |
| `src/Flow/PlaceOrder/PlaceOrderFlow.php` | the catalog and the price calculation; no HTTP, console or container code |
| `src/Flow/PlaceOrder/PlaceOrderFlowProvider.php` | prepares the input, rejects an unknown SKU and gives both edges the same flow |
| `src/Flow/PlaceOrder/PlacedOrder.php` | new: what the flow returns |
| `tests/Flow/PlaceOrderFlowTest.php` | the price and the two rejections |
| `config/container.php` | registers `new PlaceOrderFlowProvider()` alongside the existing provider |
| `config/routes.php`, `config/commands.php` | point to `PlaceOrderHttp::class` and `PlaceOrderConsole::class` |

Try changing the price of `KC-MUG` and run the same order over HTTP and the
console. Both return the new total. Then send an unknown SKU: the provider
rejects it before `handle()` runs; the HTTP adapter returns 422.

CI runs [regenerate.sh](regenerate.sh) in an empty directory and checks
that every file kcli writes, except those in `EDITED`, matches this one.

## Test

```bash
composer test
```

## Security

ASVS evidence is required before release. Run `composer security` with
the trusted inputs described in [SECURITY.md](SECURITY.md). The
generated scaffold does not declare a verified ASVS level.
