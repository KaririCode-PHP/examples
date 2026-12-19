# Blind adoption rehearsal

This guide is for the reviewer facilitating the exercise. Give the participant
only the JSON from `kcode adoption:review plan` and the referenced entry guide.
Keep the scenario and expected answer with the reviewer. Use a fresh checkout of
the full revision printed by the plan. Record cold image downloads separately
from time spent understanding the example.

From this directory with DevKit **1.9.2** installed:

```sh
review="$(mktemp -d)"
revision="$(git rev-parse HEAD)"
php adoption.php scenario "$revision" > "$review/scenario.json"
kcode adoption:review plan "$review/scenario.json" junior
```

Use `mid` or `senior` for the other two profiles. Prepare a disposable local
PostgreSQL instance via Docker Compose as described in the README. Do not use a
shared or production database. The reviewer records the **actual** command
result, without substituting a prewritten success line:

```sh
status=0
docker compose build app
docker compose run --rm -T app > "$review/stdout.txt" || status=$?
php adoption.php evidence "$revision" junior "$status" "$review/stdout.txt" > "$review/evidence.json"
kcode adoption:review check "$review/scenario.json" junior "$review/evidence.json"
```

Change the profile argument to match the plan. The checker compares the command,
exit status and captured text; it does not execute the command, launch agents,
verify human authorship or score the written review. CI uses one verified database
run to exercise the three evidence formats, not to represent three independent
users. It also confirms that changing the outbox count breaks the check.

### Record separately

- First successful reservation and what blocked it, if anything.
- Whether the participant could explain the replay, conflict and forced rollback.
- Whether the participant found the quantity rule and proposed a test, without
  changing the original verification fixture.
- Which boundaries remain unproven: data isolation across tenants, real
  contention, broker delivery, and production recovery.

An agent rehearsal helps find friction; it is not evidence of adoption by
external developers. Do not advertise a five-minute setup before measuring it
with people who did not write the example.
