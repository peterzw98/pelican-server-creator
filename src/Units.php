<?php

namespace ServerCreator;

/** The panel stores MiB or MB, depending on its settings. People think in gigabytes. */
final class Units
{
    public static function step(): int
    {
        return config('panel.use_binary_prefix') ? 1024 : 1000;
    }

    public static function toGiga(?int $value): float
    {
        return round((int) $value / self::step(), 2);
    }

    public static function fromGiga(mixed $value): int
    {
        return (int) round((float) $value * self::step());
    }

    public static function memory(int $value): string
    {
        return str_replace('.', trans('server-creator::strings.point'), (string) self::toGiga($value)).' GB';
    }
}
