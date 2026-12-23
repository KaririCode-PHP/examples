<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SubscribeInput
{
    #[Assert\NotBlank]
    #[Assert\Email]
    public string $email;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public string $name;

    public function __construct(string $email, string $name)
    {
        $this->email = mb_strtolower(trim($email));
        $this->name = mb_convert_case(trim($name), MB_CASE_TITLE);
    }
}
