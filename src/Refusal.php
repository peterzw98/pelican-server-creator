<?php

namespace ServerCreator;

use DomainException;

/** A refusal with a reason for the user. */
final class Refusal extends DomainException
{
    public function __construct(string $key, array $replace = [])
    {
        parent::__construct(trans("server-creator::strings.refusal.$key", $replace));
    }
}
