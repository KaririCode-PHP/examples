# Project CLI on two application shapes

This experiment compares a generated Orders app with the existing
field-guide telemetry flow. It is not a public API or a benchmark.

| Observation | Orders | Telemetry |
| --- | --- | --- |
| Actual Framework provider boot | Reported | Reported |
| Registration inventory without service resolution | Reported | Reported |
| Available entry points | HTTP and console | Console only |
| Behavior proof | One price edit affects both channels | SQLite checkpoint and alert survive independent processes; replay is not a second write |
| Domain or release proof | HTTP contract snapshot and separate local build verification | Neither HTTP contract nor compiled build |
| What an effective doctor does not prove | Health of external services | SQLite writability or durability under infrastructure failure |

The observer can be shared without knowing the transport, storage,
operation name or business result. It describes accepted registrations,
not runtime dependencies discovered through opaque factories. The
Framework's BootReport describes the boot; it does not need to expose
a mutable container or know which CLI commands are available.

Keep capability checks at the project boundary. In particular, declaring
that telemetry has no router is different from listing an available router
with zero routes. Keep HTTP contract and build verification optional and
model them separately from boot. Keep operation projections with the
application until another consumer demonstrates which fields genuinely
belong in a shared contract.

The next CLI/Framework change should first exercise the same project-local
boundary through the actual `kcli` binary, using a version-pinned adapter.
It should discover the trusted project from its root, distinguish declared
from effective inspection, and return nonzero when a requested capability
is unavailable. It should not scan or execute arbitrary PHP files to find
operations. Only after that comparison should a new cross-package API be
considered. No new Framework runtime dependency or default stack is
justified by this experiment.

## Binary integration

The candidate exercises those boundaries through the real `bin/kcli`,
using the released Framework in both applications and the CLI's existing
`BindingSource` and `RouteSource` ports. With the CLI candidate installed
and a generated quote project:

```sh
php "$KCLI_ROOT/bin/kcli" --project=/path/to/quote inspect:router --declared
php "$KCLI_ROOT/bin/kcli" --project=/path/to/quote inspect:router --format=json
php "$KCLI_ROOT/bin/kcli" --project="$PWD/field-guide" inspect:container --format=json
```

Declared mode only checks that the adapter exists, even before project
dependencies are installed. Effective mode executes the explicitly
selected project's PHP adapter. Trust the checkout before running it.
Orders exposes its real quote route. Telemetry exposes registered
bindings but no router; that inspection exits 2. Filtering the Orders
router to no matches still exits 0. Standalone inspection does not boot
either app. This candidate does not make `--project` part of a stable
release and does not change the Framework.

The remaining architecture decision is whether the Framework should
provide a neutral boot/binding projection beyond the existing BootReport.
No new public route type, project discovery or build API is required by
these two examples. Validate another container or a real consumer of a
shared report before promoting the observer from example code.

### Resolution boundary

The binary resolves only the requested inspection source, once. The
cross-project check also supplies a non-shared binding source that refuses
a second lookup and a route source that must never be resolved by container
inspection. A whole CLI built from the application's container fails that
check, even when the report does not need the router.

Keep the Framework's existing provider boot report and the application's
route and binding projections separate. Do not pass the application's
runtime container into the CLI dispatcher or make the Framework depend on
CLI types. A shared projection should be reconsidered only when an
additional consumer needs stable, transport-neutral boot facts that
cannot be expressed with the current report.
