<?php

namespace ServerCreator\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * @property int $memory
 * @property int $disk
 * @property int $cpu Percent of one thread
 */
final class Package extends Model
{
    protected $table = 'sc_packages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return array_fill_keys(['memory', 'disk', 'cpu', 'backup_limit', 'database_limit', 'allocation_limit'], 'integer') + ['enabled' => 'boolean'];
    }

    /** @return Collection<int, self> Smallest first */
    public static function offered(): Collection
    {
        return self::where('enabled', true)->orderBy('memory')->orderBy('cpu')->orderBy('disk')->get()->keyBy('id');
    }

    /** @return array<string, int> */
    public function size(): array
    {
        return $this->only(['memory', 'disk', 'cpu']);
    }

    /** @return array<string, int> */
    public function limits(): array
    {
        return $this->only(['backup_limit', 'database_limit', 'allocation_limit']);
    }

    /** Smallest package with enough memory, or the largest one. */
    public static function recommended(Collection $packages, float $memory): ?self
    {
        return $packages->first(fn (self $package) => $package->memory >= $memory) ?? $packages->last();
    }
}
