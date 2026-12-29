<?php

namespace ServerCreator;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Not repeated by the queue: whatever is left over is picked up by the schedule. */
final class SyncAddress implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public int $address) {}

    public function handle(): void
    {
        Addresses::sync($this->address);
    }
}
