<?php

namespace ServerCreator;

use App\Models\{Allocation, Node, Server};
use Illuminate\Support\Collection;
use ServerCreator\Models\{Archive, Package};

/**
 * Where new servers fit. Every server counts with its full size, whether it runs or not.
 * The check of the panel takes a missing size, an overallocation of -1 and servers without limit as endless room, which would fill a node without end.
 */
final class Capacity
{
    /**
     * @param  array<string, ?int>  $free  null for no limit
     * @param  array<string, int>  $size
     */
    public static function room(array $free, array $size): int
    {
        $room = PHP_INT_MAX;
        foreach ($size as $resource => $amount) {
            if (($free[$resource] ?? null) !== null && $amount > 0) {
                $room = min($room, max(0, intdiv($free[$resource], $amount)));
            }
        }

        return $room;
    }

    /** What a node may give away, or null for no limit. */
    public static function total(int $size, int $overallocate): ?int
    {
        return $size > 0 ? (int) floor($size * (1 + max(0, $overallocate) / 100)) : null;
    }

    /** @return Collection<int, array{node: Node, total: array, free: array, ports: int, problem: ?string}> */
    public static function nodes(?int $only = null): Collection
    {
        $tag = trim((string) config('server-creator.tag'));
        $servers = Server::toBase()->groupBy('node_id')->selectRaw('node_id, sum(memory) as memory, sum(disk) as disk, sum(cpu) as cpu, min(memory) as least_memory, min(disk) as least_disk')->get()->keyBy('node_id');
        // Files of servers that were put away are still on the node.
        $archives = Archive::toBase()->join('backups', 'backups.id', '=', 'sc_archives.backup_id')->join('backup_hosts', 'backup_hosts.id', '=', 'backups.backup_host_id')
            ->where('backup_hosts.schema', 'wings')->groupBy('backups.node_id')->selectRaw('backups.node_id, sum(backups.bytes) as bytes')->pluck('bytes', 'node_id');
        $ports = Allocation::toBase()->whereNull('server_id')->groupBy('node_id')->selectRaw('node_id, count(*) as free')->pluck('free', 'node_id');

        return Node::orderBy('name')->get()
            ->filter(fn (Node $node) => $only !== null ? $node->id === $only : ($tag === '' ? $node->public : in_array($tag, $node->tags ?? [], true)))
            ->map(function (Node $node) use ($servers, $ports, $archives) {
                $used = $servers[$node->id] ?? null;
                $total = ['memory' => self::total($node->memory, $node->memory_overallocate), 'disk' => self::total($node->disk, $node->disk_overallocate),
                    // Too little computing time only makes servers slower, so here no limit is a valid choice.
                    'cpu' => $node->cpu_overallocate < 0 ? null : self::total($node->cpu, $node->cpu_overallocate)];
                $free = [];
                foreach ($total as $resource => $amount) {
                    $free[$resource] = $amount === null ? null : $amount - (int) ($used->$resource ?? 0);
                }

                if ($free['disk'] !== null) {
                    $free['disk'] -= (int) ceil(($archives[$node->id] ?? 0) / Units::step() ** 2);
                }

                return ['node' => $node, 'total' => $total, 'free' => $free, 'ports' => (int) ($ports[$node->id] ?? 0), 'problem' => match (true) {
                    $node->maintenance_mode => 'maintenance',
                    $total['memory'] === null || $total['disk'] === null => 'size',
                    $used && (!$used->least_memory || !$used->least_disk) => 'unlimited',
                    default => null,
                }];
            })->values();
    }

    /** How many more servers of a package fit. */
    public static function slots(Package $package, Collection $nodes): int
    {
        return $nodes->sum(fn (array $entry) => $entry['problem'] ? 0 : min($entry['ports'], self::room($entry['free'], $package->size())));
    }

    /** @return Collection<int, array> Nodes with room for the package, the one with the most free memory first */
    public static function fitting(Package $package): Collection
    {
        return self::nodes()->filter(fn (array $entry) => self::slots($package, collect([$entry])) > 0)->sortByDesc(fn (array $entry) => $entry['free']['memory'])->values();
    }

    /** Whether a server can take the size of a package on the node it is on. */
    public static function resizable(Server $server, Package $package): bool
    {
        $entry = self::nodes($server->node_id)->first();
        if (!$entry || $entry['problem']) {
            return false;
        }
        foreach ($package->size() as $resource => $amount) {
            // Getting smaller is always possible, even on a node that is too full.
            if ($entry['free'][$resource] !== null && $amount > $server->$resource && $amount - $server->$resource > $entry['free'][$resource]) {
                return false;
            }
        }

        return true;
    }
}
