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
