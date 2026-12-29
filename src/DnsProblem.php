<?php

namespace ServerCreator;

use RuntimeException;

/** Something an administrator has to set right. Kept as a key, because the queue does not know the language of the reader. */
final class DnsProblem extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly array $replace = [])
    {
        parent::__construct("DNS: $key ".json_encode($replace));
    }
}
