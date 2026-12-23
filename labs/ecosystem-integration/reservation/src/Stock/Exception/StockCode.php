<?php

declare(strict_types=1);

namespace App\Stock\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

/** The failures of the stock, for the logs and for the callers that read a code. */
enum StockCode: int implements ErrorCode
{
    case UnknownItem = 7300;
    case SoldOut = 7301;
    case KeyRefused = 7302;
    case ResultUnreadable = 7303;

    #[\Override]
    public static function prefix(): string
    {
        return 'STOCK';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(7300, 7399);
    }
}
