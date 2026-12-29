<?php

namespace ServerCreator\Models;

use App\Models\{Backup, Egg, Server, User};
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A server that was put away: its files in a backup of the panel, and what is needed to set it up again.
 * If its server disappears for any reason, the entry is available again as long as the backup exists.
 *
 * @property int $disk Space the unpacked files need
 * @property array{image: string, startup: string, environment: array<string, string>} $settings
 * @property bool $restoring Whether the server of this entry is new, and not the one being packed
 */
final class Archive extends Model
{
    protected $table = 'sc_archives';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        // Variables of a server can contain passwords.
        return ['settings' => 'encrypted:array', 'restoring' => 'boolean', 'disk' => 'integer', 'server_id' => 'integer', 'user_id' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function backup(): BelongsTo
    {
        return $this->belongsTo(Backup::class);
    }

    public function egg(): BelongsTo
    {
        return $this->belongsTo(Egg::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /** Entries of a user that still mean something. Without a backup and a server there is nothing left. */
    public static function of(User $user): Builder
    {
        return self::with('backup', 'egg', 'server')->where('user_id', $user->id)->where(fn ($query) => $query->whereNotNull('backup_id')->orWhereNotNull('server_id'));
    }

    public function stored(): bool
    {
        return $this->server_id === null && (bool) $this->backup?->is_successful;
    }
}
