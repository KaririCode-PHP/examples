<?php

declare(strict_types=1);

final class QuoteRules
{
    public static function valid(array $v): bool
    {
        return count($v) === 2 && is_string($v['sku'] ?? null)
            && preg_match('/^[A-Z0-9-]{1,32}$/D', $v['sku'])
            && is_int($v['quantity'] ?? null) && $v['quantity'] >= 1 && $v['quantity'] <= 100;
    }

    /** Call only after validation. */
    public static function price(array $v): ?array
    {
        $price = ['LIVRO-1'=>1250][$v['sku']] ?? null;
        return $price === null ? null : ['totalCentavos'=>$price * $v['quantity']];
    }
}
