# Class discovery and service lifetimes

Run `composer install` and `composer test` here with PHP 8.4 or 8.5.
The [catalog](../README.md#classdiscovery-example) lists all thirteen scripts.

1. [Scan tokens](examples/01-basic-file-scanner.php) to list declarations
   without loading application classes.
2. [Read service attributes](examples/03-service-auto-registration.php)
   with ReflectionScanner when the values affect registration. Only reflect
   trusted code. The example checks that cache and mailer are singletons
   and payment is transient using the KaririCode DI container.
3. [Register the discovery provider](examples/13-psr11-integration.php)
   and verify that both scanner contracts resolve to the same object.

Change the lifetime in [PaymentService](src/Service/PaymentService.php)
and run the second example again. Its lifetime assertion should detect
the change. Restore the original lifetime before rerunning the full suite.
