# A price changed while the second editor was still reading it

Two editors open the same book at 3,990 minor units. A saves 4,500; B still has the original view and tries 4,900. Should the service overwrite A's decision without telling B?

This probe uses the existing `03-rest-api` example, a local PHP server, two independently read snapshots, and fresh fixture records. It changes no pricing rule or package.

## Run

After installing the dependencies of the example from its lock, start it in one terminal:

```sh
cd 03-rest-api
composer install --no-interaction --no-plugins --no-scripts
php -S 127.0.0.1:8000 -t public
```

Run from the Examples root in another terminal:

```sh
php tools/catalog-edit-probe.php
```

The probe compares the same HTTP sequence with and without a precondition:

| Policy | A edits | B edits from the old view | Price after B | If B refreshes and confirms |
| --- | --- | --- | --- | --- |
| No precondition | 200 | 200 | 4,900 | Not needed; A's change was overwritten |
| `If-Match` from the observed ETag | 200 | 412 | 4,500 | 200 with the new ETag and explicit resubmission |

The probe checks the next GET rather than trusting the status alone. In the conditional case it also verifies that the rejected edit does not change the ETag. It also fails if the exported OpenAPI operation does not describe the optional string header and the observed 200, 404, 412 and 422 responses; byte-for-byte regeneration of a document does not establish that it describes every observed behavior.

Do not treat the example's local file store or this sequential stale-client scenario as an atomic compare-and-swap under truly overlapping writes. No load, database locking, or benchmark claim. Next condition: both editors send their PATCH at the same instant; what would have to be enforced in the persistence layer?
