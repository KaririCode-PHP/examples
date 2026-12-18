<?php

declare(strict_types=1);

/*
 * SE-12 workload: `size` e-mail addresses validated once at entry, then carried through five
 * method hops as a validated string or as an EmailAddress value object whose constructor
 * validates. Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE12;

require __DIR__ . '/../harness/workload.php';

final readonly class EmailAddress
{
    public function __construct(
        public string $value,
    ) {
        if (\filter_var($value, \FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Invalid e-mail address.');
        }
    }
}

final class PrimitivePath
{
    public function enter(string $raw): int
    {
        return \filter_var($raw, \FILTER_VALIDATE_EMAIL) === false ? 0 : $this->hop1($raw);
    }

    private function hop1(string $email): int
    {
        return $this->hop2($email);
    }

    private function hop2(string $email): int
    {
        return $this->hop3($email);
    }

    private function hop3(string $email): int
    {
        return $this->hop4($email);
    }

    private function hop4(string $email): int
    {
        return $this->hop5($email);
    }

    private function hop5(string $email): int
    {
        return \strlen($email);
    }
}

final class ValueObjectPath
{
    public function enter(string $raw): int
    {
        try {
            return $this->hop1(new EmailAddress(value: $raw));
        } catch (\InvalidArgumentException) {
            return 0;
        }
    }

    private function hop1(EmailAddress $email): int
    {
        return $this->hop2($email);
    }

    private function hop2(EmailAddress $email): int
    {
        return $this->hop3($email);
    }

    private function hop3(EmailAddress $email): int
    {
        return $this->hop4($email);
    }

    private function hop4(EmailAddress $email): int
    {
        return $this->hop5($email);
    }

    private function hop5(EmailAddress $email): int
    {
        return \strlen($email->value);
    }
}

$addresses = [];
$prepared = static function (int $count) use (&$addresses): array {
    if (! isset($addresses[$count])) {
        for ($i = 0; $i < $count; ++$i) {
            $addresses[$count][] = 'customer.' . $i . '@example.com';
        }
    }

    return $addresses[$count];
};

$primitive = new PrimitivePath();
$valueObject = new ValueObjectPath();

\se_run([
    'primitive' => static function (int $size) use ($prepared, $primitive): int {
        $sum = 0;
        foreach ($prepared($size) as $raw) {
            $sum += $primitive->enter($raw);
        }

        return $sum;
    },
    'value-object' => static function (int $size) use ($prepared, $valueObject): int {
        $sum = 0;
        foreach ($prepared($size) as $raw) {
            $sum += $valueObject->enter($raw);
        }

        return $sum;
    },
]);
