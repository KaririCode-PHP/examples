Reading 4 arrives before reading 3, so the consumer leaves the checkpoint at 2. It accepts reading 4 when the source resends it after reading 3 is stored. The checkpoint is the last consecutive stored reading, not the largest number seen.

Sequence numbers belong to one device. This demo supplies the identity `oven-3` outside the payload. It does not authenticate sensors or send network acknowledgements.

## Follow the checkpoint

The protocol counts tenths of a degree Celsius. A reading of 795 means 79.5 °C. The hot range starts at exactly 800.

<!-- verified-sample -->

## Check the checkpoint after each attempt

| Input | Decision | Reason |
| --- | --- | --- |
| 1, 795 | recorded | Below the threshold. |
| 2, 801 | alert | The temperature crossed the threshold. |
| 2, 801 | duplicate | The sample is already durable. |
| 4, 812 | gap | Reading 3 is missing. The checkpoint stays at 2. |
| 3, 810 | recorded | The consumer stores the missing reading. The oven stays hot, so there is no new alert. |
| 4, 812 | recorded | The replay arrives while the oven is still hot. |

[Checkpoint](../src/Telemetry/Checkpoint.php) decides without opening a connection. [SensorLog](../src/Sqlite/SensorLog.php) commits the cursor and alert together. If the alert insert fails, the retry finds the previous cursor.

Change reading 3 to 790. The last line now emits a second alert. Without recovering the gap the consumer would never have seen the cooldown.

## Incremental consumption and limits

[Stream](../src/Telemetry/Stream.php) pulls from an iterable only as the consumer advances. The ARFA flow carries `FlowResult::next` with payload history disabled. The [tests](../tests/run.php) stop an infinite source after 10,000 items and check the count. This does not measure system memory bounds or broker throughput.

The store remembers the latest sample per device. A different temperature at the current sequence conflicts. Older samples return `stale` without historical comparison. Recovery requires replay support. A counter reset requires a new device epoch. The application owns transport, alert dispatch and retention.

[Next · Two companies, one project ID](workspace.md)

## Decide what the cursor promises

Using the highest number received is simpler but can hide a missing reading; we did not measure that design. If the cursor must represent contiguous stored readings, use the behavior verified here: leave it before the gap, accept the missing reading, then accept the next one on redelivery. The [suite](../tests/run.php) also verifies that replay does not raise another alert. Actual broker delivery is not part of the test.

If the device never sends the missing reading again, keeping the gap open may prevent progress. Would your business wait, record the explicit gap, or discard it after a deadline? Do not silently advance while promising completeness.
