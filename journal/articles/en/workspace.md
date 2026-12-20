The first edit changes only project 7 in `north`. The second tab submits an outdated version and writes nothing. A request containing `tenant: south` is rejected because the tenant is not a writable input.

Two conditions must hold when the database writes: Ana still has permission and the version she submitted is current. The other organization's project 7 stays unchanged.

## Run the three attempts

<!-- verified-sample -->

## Check the result of each attempt

| Output | Meaning |
| --- | --- |
| `renamed version=2` | Project 7 in `north` advances from version 1 to 2 and stores the slug `solar-lab`. |
| `unchanged version=-` | The second attempt still asks for version 1. No row changes. |
| `invalid` | The extra `tenant` field is rejected before the flow runs. |

## What can the client decide?

[Rename](../src/Workspace/Rename.php) declares three fields. The identifier selects a project within the organization. The version sets the write condition. The name goes through whitespace cleanup, character validation and conversion to kebab case. The first call stores `solar-lab`.

The input excludes actor and tenant. The third request adds an extra field and fails before ARFA state exists. A connected application must derive identity and membership from verified context.

## Authorize in the write itself

[ProjectDirectory](../src/Sqlite/ProjectDirectory.php) checks organization, project, version and editor permission in one UPDATE. The statement increments the version. The second tab still presents version 1 and changes zero rows.

The public result `unchanged` covers a missing permission, stale version or absent project. This avoids disclosing projects outside the caller’s scope. Offer a fresh authorized read before showing differences.

## Check revocation in the suite

The [tests](../tests/run.php) revoke Ana’s permission after the first write and reuse the same flow instance. Even the correct version cannot authorize the next attempt. Check that Leo’s project in the other organization keeps its name.

The database is disposable. Production authentication, durable auditing and shared-database access policy require separate validation.

## Decide when the second edit may write

The simplest policy would let the last write win. We did not measure it here; it would not protect the earlier edit. The tested design checks the version and authorization as part of the write. If two editors can submit the same version, make the version and the permission conditions of the write itself. The [suite](../tests/run.php) verifies that an old version does not overwrite the new one and revocation blocks an edit. The diagram illustrates the contention; it does not establish distributed behavior.

Suppose the product needs collaborative editing of independent fields. A full-version conflict can get in the way. Which changes would your business allow you to merge automatically? Do not remove authorization checks for convenience.

[Next · A purchase retry](checkout.md)
