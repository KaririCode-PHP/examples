<?php

declare(strict_types=1);

namespace BooksLab\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

/** The failures of the lab, in the block that kariricode/exception keeps for examples. */
enum BooksCode: int implements ErrorCode
{
    case InvalidArguments = 7200;
    case OperationRefused = 7210;
    case OperationBroken = 7220;
    case Setup = 7230;

    #[\Override]
    public static function prefix(): string
    {
        return 'BOOK';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(7200, 7299);
    }
}
