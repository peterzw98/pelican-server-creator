<?php

namespace ServerCreator;

use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use ServerCreator\Models\Creation;
use Throwable;

/** Hands the finished server over to the Minecraft Manager, which installs the modpack and shows the progress. */
final class InstallPack implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 90;

    public function __construct(public int $creation) {}

    public function handle(): void
    {
        $creation = Creation::with('server.user')->find($this->creation);
        if (!$creation?->server || !$creation->pack || $creation->state !== 'waiting') {
            return;
        }
        $user = $creation->server->user;
        app()->setLocale($user->language ?? config('app.locale'));
        try {
            Minecraft::install($creation->server, $user, $creation->pack);
            $creation->update(['state' => null, 'problem' => null]);
        } catch (Throwable $e) {
            // Right after the installation the node may still be busy with the server.
            if ($this->attempts() < $this->tries) {
                $this->release(20);

                return;
            }
            $this->failed($e);
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($e && !$e instanceof DomainException) {
            report($e);
        }
        Creation::whereKey($this->creation)->where('state', 'waiting')->update(['state' => 'failed',
            'problem' => $e instanceof DomainException ? $e->getMessage() : trans('server-creator::strings.refusal.catalog')]);
    }
}
