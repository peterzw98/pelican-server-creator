<?php

namespace ServerCreator;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class FinishArchive implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    public int $backoff = 60;

    public int $timeout = 90;

    public function __construct(public int $archive) {}

    public function handle(): void
    {
        Archiver::finish($this->archive);
    }
}
