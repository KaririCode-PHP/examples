# First-run trial • KC-07

Recruit ten first-time KaririCode users with Git, PHP 8.4 or 8.5 and Composer 2 ready. Use a clean directory and the same examples revision for everyone. Leave port 8000 free and APP_ENV unset. Give each participant only the repository README. Do not coach during the timed attempt.

Start the timer when the participant begins the clone command. Stop on the first HTTP 200 with the expected health JSON. Count any help, failure or time over 300 seconds as a miss. Record all ten attempts, including failures. Pass at eight or more independent successes. Do not substitute automated CI times.

Record one row per attempt using anonymous sequence numbers only. Omit paths, hostnames, environment values, IPs, names and raw logs.

```csv
attempt,revision,php,composer,cache_cold_warm_unknown,profile,lock_sha256,seconds,health_ok,assisted,blocker_category
```

After timing, run composer test and verify the generated composer.lock SHA-256 against framework-orders/composer.lock. Use orders-v1 locked as the reference profile. Report the number meeting the target and group blockers by step. Discard the temporary projects after the trial.
