## The price is not the only thing you are saving

Ana and Bruno open the same book when it costs BRL 39.90. At 10:05 Ana changes it to BRL 45.00. Bruno did not see her change and submits BRL 49.00 from his original screen. The business question is not “what number should we save?” It is **“which price did the editor see before deciding?”**

## Last write wins, or check what the editor saw?

Before you step through the diagram, predict the response to Bruno and the price a separate GET will read. Saving without a condition looks harmless, because the last editor always succeeds. Then compare the two cases:

| Policy | Ana saves BRL 45.00 | Bruno submits BRL 49.00 from the old screen | Next GET |
| --- | --- | --- | --- |
| Unconditional edit | 200 | 200 | BRL 49.00; Ana’s price is silently overwritten |
| Conditional edit with the original ETag | 200 | 412 | BRL 45.00; Ana’s price and ETag remain intact |

In the second case Bruno can reread, decide again and submit BRL 49.00 with the new ETag. It then returns 200. The final price in both paths is the same, but **only the second path gives Bruno a chance to reconsider**.

## Run it without cloning

Use a POSIX shell, PHP 8.4+, Composer 2, curl and tar. Leave local port 8000 free. The block downloads the exact revision, starts its HTTP server and executes the probe. Each path uses its own fixture; the probe removes both at the end.

```sh
(
  set -eu
  revision=d46b012aa5f1ce645d9fb0a4da1f9baf431ec66f
  work=$(mktemp -d)
  curl -fsSL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/03-rest-api"
  composer install --no-interaction --no-plugins --no-scripts --no-dev
  php -S 127.0.0.1:8000 -t public >"$work/server.log" 2>&1 &
  server=$!
  trap 'kill "$server" 2>/dev/null || true' EXIT
  for attempt in 1 2 3 4 5; do
    curl -fsS http://127.0.0.1:8000/health >/dev/null 2>&1 && break
    sleep 1
  done
  kill -0 "$server" 2>/dev/null || { cat "$work/server.log"; exit 1; }
  php ../tools/catalog-edit-probe.php
)
```

Read `stale_status` and `price_after_stale`, not just `final_price`. The probe also checks that the OpenAPI export documents the optional `If-Match` header and observed responses. See the [PHP probe](https://github.com/KaririCode-PHP/examples/blob/d46b012aa5f1ce645d9fb0a4da1f9baf431ec66f/tools/catalog-edit-probe.php), the [exported OpenAPI](https://github.com/KaririCode-PHP/examples/blob/d46b012aa5f1ce645d9fb0a4da1f9baf431ec66f/03-rest-api/public/openapi.json) and the [CI observation](https://github.com/KaririCode-PHP/examples/actions/runs/50544480643/job/155959458979).

## Where KaririCode acts

RestApi evaluates the precondition against the current representation. Only then do `PatchBody` and the Framework flow interpret and validate the new values. The application store writes accepted values. These are the two lines of the [real PATCH handler](https://github.com/KaririCode-PHP/examples/blob/d46b012aa5f1ce645d9fb0a4da1f9baf431ec66f/03-rest-api/src/Resource/Book/BookResource.php):

```php
$this->preconditions->assert($request, $this->tag($request, $id, $current));
$result = $this->flow->run($this->patch->apply($request, $current));
```

The OpenAPI attributes on this method advertise the option and the `412`; they do not enforce it. Keep the same `Accept` representation on GET and PATCH: the ETag is based on the response representation.

## Decide when an edit may overwrite

The probe observed both paths: the unconditional edit overwrote Ana’s price, and the stale ETag returned 412 and kept BRL 45.00. If editors can act on a screen that may be out of date, send the ETag they read and reject a mismatch with 412. This is a sequential example, with no throughput or simultaneous-write claim. Checking the ETag and writing a file in separate steps is not an atomic guarantee: if two writes actually overlap, make the version comparison part of the database write (for example, an update with the expected version in its predicate) and handle the case where no row changed. That alternative is **not measured here**.

**Change the rule:** if all catalog edits must be reviewed against the current price, where would you reject a write with no `If-Match`? The example permits it; requiring it is a different business policy.
