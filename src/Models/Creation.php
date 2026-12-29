<?php

namespace ServerCreator\Models;

use App\Models\{Server, User};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A server a user created here.
 *
 * @property ?string $pack Modpack that is installed after the server
 * @property ?string $state waiting, failed or null
 */
final class Creation extends Model
{
    protected $table = 'sc_creations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['server_id' => 'integer', 'package_id' => 'integer'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /** Only the owner decides about size and existence, other people with access do not. */
    public static function owned(?Server $server, ?User $user): ?self
    {
        return $server && $user && $server->owner_id === $user->id ? self::firstWhere('server_id', $server->id) : null;
    }
}
