<?php

namespace ServerCreator\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A name for a server at the DNS provider.
 *
 * @property string $host Full name, for example survival.example.com
 * @property array<int, array{id: ?string, name: string, type: string, content: string, prio: int, ttl: int}> $records
 * @property string $state pending, ready or taken
 * @property ?array $problem Only for administrators
 */
final class Address extends Model
{
    protected $table = 'sc_addresses';

    protected $guarded = ['id'];

    protected $attributes = ['records' => '[]', 'state' => 'pending'];

    protected function casts(): array
    {
        return ['records' => 'array', 'problem' => 'array', 'server_id' => 'integer', 'archive_id' => 'integer', 'allocation_id' => 'integer'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function archive(): BelongsTo
    {
        return $this->belongsTo(Archive::class);
    }
}
