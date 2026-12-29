<?php

namespace ServerCreator\Models;

use App\Models\{Server, User};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a user may create. A memory of 0 means that only the number of servers counts. */
final class Limit extends Model
{
    protected $table = 'sc_limits';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'servers' => 'integer', 'memory' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function for(User $user): self
    {
        return self::firstWhere('user_id', $user->id) ?? new self(['servers' => config('server-creator.servers'), 'memory' => config('server-creator.memory')]);
    }

    /** @return array{servers: int, memory: int} */
    public static function used(User $user): array
    {
        $servers = Server::where('owner_id', $user->id)->whereIn('id', Creation::select('server_id'));

        return ['servers' => $servers->count(), 'memory' => (int) $servers->sum('memory')];
    }
}
