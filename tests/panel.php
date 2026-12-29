<?php

// Execute only inside the disposable Panel container from tests/panel.sh. The Minecraft Manager is not installed there.
use App\Models\{Allocation, Backup, Database, Egg, Node, Role, Server, ServerRestore, User};
use App\Services\Servers\ServerDeletionService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\{Cache, DB, Http, RateLimiter};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use ServerCreator\{Addresses, Archiver, Capacity, Creator, FinishArchive, InstallPack, Minecraft, Refusal};
use ServerCreator\Filament\Admin\{CapacityPage, GameResource, LimitResource, ManageGames, ManageLimits, ManagePackages, PackageResource};
use ServerCreator\Filament\App\{ArchivePage, CreateServer, Overview};
use ServerCreator\Filament\Server\PackagePage;
use ServerCreator\Models\{Address, Archive, Creation, Game, Limit, Package};

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function check(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException($test);
    }
    echo "OK $test\n";
}

function refuses(callable $do, string $key, string $test): void
{
    try {
        $do();
    } catch (Refusal $e) {
        // Only the part before the first placeholder is the same in every message.
        check(str_starts_with($e->getMessage(), strtok(trans("server-creator::strings.refusal.$key"), ':')), "$test ({$e->getMessage()})");

        return;
    }
    throw new RuntimeException($test);
}

// The production image has no PHPUnit, which Filament's own helpers for actions need.
function act(string $page, string $action, array $data): \Livewire\Features\SupportTesting\Testable
{
    $page = Livewire::test($page)->call('mountAction', $action);
    foreach ($data as $key => $value) {
        $page->set("mountedActions.0.data.$key", $value);
    }

    return $page->call('callMountedAction');
}

try {
    app()->setLocale('de');
    view()->share('errors', new Illuminate\Support\ViewErrorBag());

    // Texts
    $texts = fn (string $locale) => Illuminate\Support\Arr::dot(require base_path("plugins/server-creator/lang/$locale/strings.php"));
    check(array_keys($texts('de')) === array_keys($texts('en')), 'same texts in both languages');
    foreach (glob(base_path('plugins/server-creator/{src,resources}/{*,*/*,*/*/*}.php'), GLOB_BRACE) as $file) {
        preg_match_all("~(?:refusal|resize)\\('?|new Refusal\\('(\\w+)'~", file_get_contents($file), $used);
        foreach (array_filter($used[1] ?? []) as $key) {
            check(isset($texts('en')["refusal.$key"]), "text for refusal $key");
        }
    }

    // Capacity
    check(Capacity::room(['memory'=>10, 'disk'=>9, 'cpu'=>null], ['memory'=>3, 'disk'=>4, 'cpu'=>100]) === 2, 'the scarcest resource decides');
    check(Capacity::room(['memory'=>-5, 'disk'=>9], ['memory'=>3, 'disk'=>4]) === 0, 'an overfull node has no room');
    check(Capacity::total(1000, 50) === 1500 && Capacity::total(1000, -1) === 1000 && Capacity::total(0, 0) === null, 'overallocation');

    $user = fn (string $name) => User::forceCreate(['uuid'=>(string) Str::uuid(), 'username'=>$name, 'email'=>"$name@example.test", 'password'=>'x', 'language'=>'de']);
    [$owner, $other, $admin] = [$user('owner'), $user('other'), $user('root')];
    $admin->syncRoles([Role::getRootAdmin()]);
    $node = (new Node)->forceFill(['uuid'=>(string) Str::uuid(), 'name'=>'Node 1', 'fqdn'=>'wings.test', 'scheme'=>'http', 'public'=>true, 'memory'=>8192, 'memory_overallocate'=>0, 'disk'=>50000, 'disk_overallocate'=>0,
        'cpu'=>0, 'cpu_overallocate'=>0, 'daemon_token_id'=>Str::random(16), 'daemon_token'=>Str::random(64), 'daemon_connect'=>8080, 'daemon_listen'=>8080, 'daemon_sftp'=>2022, 'daemon_base'=>'/srv', 'upload_size'=>100, 'tags'=>[], 'maintenance_mode'=>false]);
    $node->save();
    $port = 20000;
    $ports = function (int $count) use ($node, &$port) {
        for ($i = 0; $i < $count; $i++) {
            Allocation::create(['node_id'=>$node->id, 'ip'=>'10.0.0.1', 'port'=>++$port]);
        }
    };
    $ports(3);
    $egg = (new Egg)->forceFill(['uuid'=>(string) Str::uuid(), 'author'=>'a@example.test', 'name'=>'Terraria', 'tags'=>[], 'features'=>[], 'docker_images'=>['a'=>'example/a'], 'startup_commands'=>['a'=>'run'],
        'config_files'=>'{}', 'config_startup'=>'{}', 'config_stop'=>'stop']);
    $egg->save();
    foreach ([['WORLD', '', ['required', 'string', 'max:20'], true], ['MODE', 'easy', ['required', 'in:easy,hard'], true], ['TOKEN', 'secret', ['string'], false]] as [$name, $default, $rules, $open]) {
        $egg->variables()->create(['name'=>$name, 'description'=>'', 'env_variable'=>$name, 'default_value'=>$default, 'rules'=>$rules, 'user_viewable'=>$open, 'user_editable'=>$open]);
    }
    $egg->load('variables');
    check(Game::missing($egg, [], []) === ['WORLD'] && Game::missing($egg, ['WORLD'], []) === [] && Game::missing($egg, [], ['WORLD'=>'x']) === [], 'required variables need a value');
    check(Game::options(['required', 'in:easy,hard']) === ['easy', 'hard'] && Game::options(['string']) === null, 'choices of a variable');
    check(!Minecraft::available() && Minecraft::kinds() === [] && Minecraft::kind($egg) === null, 'works without the Minecraft Manager');

    // A node that answers like Wings
    $wings = (object) ['state'=>'offline', 'disk'=>100 * 1024 ** 2, 'refuse'=>false, 'version'=>'1.0.0', 'log'=>[]];
    Http::preventStrayRequests();
    Http::fake(['http://wings.test:8080/*' => function ($request) use ($wings) {
        $path = parse_url($request->url(), PHP_URL_PATH).(parse_url($request->url(), PHP_URL_QUERY) ? '?'.parse_url($request->url(), PHP_URL_QUERY) : '');
        $wings->log[] = $request->method().' '.preg_replace('~[0-9a-f-]{36}~', '*', $path);

        return match (true) {
            $wings->refuse && $request->method() !== 'GET' => Http::response(['error'=>'no'], 500),
            str_starts_with($path, '/api/system') => Http::response(['version'=>$wings->version, 'architecture'=>'amd64', 'cpu_count'=>2, 'kernel_version'=>'6', 'os'=>'linux'], 200, ['User-Agent'=>'Wings']),
            $request->method() === 'GET' => Http::response(['state'=>$wings->state, 'is_suspended'=>false, 'utilization'=>['disk_bytes'=>$wings->disk]]),
            default => Http::response('', 202),
        };
    }]);
    $game = Game::create(['group'=>'Terraria', 'name'=>'Vanilla', 'egg_id'=>$egg->id, 'memory'=>1024, 'asks'=>['WORLD', 'MODE', 'TOKEN'], 'preset'=>[]]);
    $packs = Game::create(['group'=>'Minecraft', 'name'=>'Modpack', 'memory'=>4096]);
    $small = Package::create(['name'=>'Klein', 'memory'=>1024, 'disk'=>5000, 'cpu'=>100, 'backup_limit'=>1]);
    $large = Package::create(['name'=>'Groß', 'memory'=>4096, 'disk'=>20000, 'cpu'=>200]);
    check(Game::offered()->keys()->all() === [$game->id], 'modpacks need the Minecraft Manager');
    check($game->questions()->pluck('env_variable')->sort()->values()->all() === ['MODE', 'WORLD'], 'hidden variables are never asked for');
    check(Package::recommended(Package::offered(), 2000)->id === $large->id && Package::recommended(Package::offered(), 1024)->id === $small->id
        && Package::recommended(Package::offered(), 99999)->id === $large->id, 'recommended package');

    // Who may create what
    $make = fn (User $user, array $answers = ['WORLD'=>'w'], ?Package $package = null, string $name = 'Welt') => Creator::create($user, $game->id, ($package ?? $small)->id, $name, $answers);
    refuses(fn () => $make($owner), 'nobody', 'nobody may create servers by default');
    Limit::create(['user_id'=>$owner->id, 'servers'=>2, 'memory'=>5120]);
    refuses(fn () => $make($owner, name: " \n"), 'name', 'name required');
    refuses(fn () => Creator::create($owner, $packs->id, $small->id, 'x', pack: 'abc'), 'game', 'game that is not offered');
    refuses(fn () => Creator::create($owner, $game->id, 999, 'x'), 'package', 'unknown package');
    foreach ([[], ['WORLD'=>'w', 'MODE'=>'other'], ['WORLD'=>['a']]] as $index => $answers) {
        try {
            $make($owner, $answers);
            throw new LogicException('invalid answers accepted');
        } catch (ValidationException $e) {
            check(array_keys($e->errors()) === [$index === 1 ? 'answers.MODE' : 'answers.WORLD'], "wrong answer $index is shown at its field");
        }
    }
    check(Server::count() === 0 && $wings->log === [], 'nothing was created');
    $server = $make($owner, ['WORLD'=>'w1', 'MODE'=>'hard', 'TOKEN'=>'mine', 'EXTRA'=>'x']);
    $values = fn (Server $server) => $server->variables()->get()->mapWithKeys(fn ($variable) => [$variable->env_variable=>$variable->server_value])->sortKeys()->all();
    check($values($server) === ['MODE'=>'hard', 'TOKEN'=>'secret', 'WORLD'=>'w1'], 'hidden values cannot be set');
    check($server->owner_id === $owner->id && $server->only(['memory', 'disk', 'cpu', 'swap', 'backup_limit']) === ['memory'=>1024, 'disk'=>5000, 'cpu'=>100, 'swap'=>0, 'backup_limit'=>1], 'size of the package');
    check($server->allocation->server_id === $server->id && Limit::used($owner) === ['servers'=>1, 'memory'=>1024], 'port and limit in use');
    refuses(fn () => $make($owner, package: $large, name: 'x') && $make($owner, package: $large), 'servers', 'number of servers');
    Creation::latest('id')->first()->server->update(['status'=>null]);
    Creator::delete(Creation::latest('id')->first()->server, $owner);
    Limit::where('user_id', $owner->id)->update(['servers'=>9]);
    $second = $make($owner, package: $large);
    refuses(fn () => $make($owner), 'memory', 'memory of all servers');
    $second->update(['status'=>null]);
    Creator::delete($second, $owner);

    // Nodes
    Limit::where('user_id', $owner->id)->update(['memory'=>0]);
    $entry = fn () => Capacity::nodes()->first();
    check($entry()['free'] === ['memory'=>7168, 'disk'=>45000, 'cpu'=>null] && $entry()['ports'] === 2 && Capacity::slots($small, Capacity::nodes()) === 2, 'free ports limit the places');
    foreach (['maintenance'=>['maintenance_mode'=>true], 'size'=>['memory'=>0]] as $problem => $change) {
        $before = $node->only(array_keys($change));
        $node->update($change);
        check($entry()['problem'] === $problem && Capacity::slots($small, Capacity::nodes()) === 0, "node without places: $problem");
        $node->update($before);
    }
    $server->update(['memory'=>0]);
    check($entry()['problem'] === 'unlimited', 'node with an unlimited server');
    $server->update(['memory'=>1024]);
    $node->update(['public'=>false]);
    check(Capacity::nodes()->isEmpty(), 'hidden nodes are left out');
    $node->update(['tags'=>['spiele']]);
    config(['server-creator.tag'=>'spiele']);
    check(Capacity::nodes()->count() === 1, 'a tag selects the nodes');
    config(['server-creator.tag'=>'']);
    $node->update(['public'=>true]);
    $node->update(['memory'=>2000]);
    refuses(fn () => $make($owner), 'full', 'full node');
    $node->update(['memory'=>8192]);
    $wings->refuse = true;
    refuses(fn () => $make($owner), 'node', 'node that does not answer');
    $wings->refuse = false;
    check(Server::count() === 1 && Creation::count() === 1 && $entry()['ports'] === 2, 'a refused server leaves nothing behind');

    // Changing the size
    refuses(fn () => Creator::resize($server, $owner, $large->id), 'conflict', 'no change during the installation');
    refuses(fn () => Creator::delete($server, $owner), 'conflict', 'no deletion during the installation');
    $server->update(['status'=>null]);
    refuses(fn () => Creator::resize($server, $other, $large->id), 'owner', 'only the owner changes the size');
    refuses(fn () => Creator::resize($server, $admin, $large->id), 'owner', 'administrators use the panel');
    refuses(fn () => Creator::resize($server, $owner, $small->id), 'same', 'same package');
    Creator::resize($server, $owner, $large->id);
    check($server->refresh()->only(['memory', 'disk', 'cpu', 'backup_limit']) === ['memory'=>4096, 'disk'=>20000, 'cpu'=>200, 'backup_limit'=>0], 'larger package');
    $fill = function (int $bytes) use ($wings, $server) {
        $wings->disk = $bytes;
        Cache::forget("servers.$server->uuid.resources");
    };
    $fill(6000 * 1024 ** 2);
    refuses(fn () => Creator::resize($server, $owner, $small->id), 'resize_disk', 'files have to fit');
    $fill(100 * 1024 ** 2);
    Creator::resize($server, $owner, $small->id);
    $node->update(['memory'=>4000]);
    refuses(fn () => Creator::resize($server, $owner, $large->id), 'resize_full', 'no room on the node');
    $node->update(['memory'=>8192]);
    $foreign = $make($owner);
    $foreign->update(['status'=>null]);
    Creation::where('server_id', $foreign->id)->delete();
    refuses(fn () => Creator::delete($foreign, $owner), 'owner', 'servers from elsewhere cannot be deleted here');
    app(ServerDeletionService::class)->handle($foreign);

    // Putting away
    $finish = fn (Archive $archive) => Archiver::finish($archive->id);
    $report = fn (Backup $backup, bool $ok) => $backup->forceFill(['is_successful'=>$ok, 'completed_at'=>now(), 'bytes'=>$ok ? 2048 * 1024 ** 2 : 0, 'checksum'=>$ok ? 'sha1:x' : null])->save();
    $wings->state = 'running';
    refuses(fn () => Archiver::store($server, $owner), 'archive_running', 'running server');
    check($server->refresh()->status === null, 'a refusal does not lock the server');
    $wings->state = 'offline';
    refuses(fn () => Archiver::store($server, $other), 'owner', 'only the owner puts a server away');
    $wings->version = '0.9.0';
    Cache::forget("nodes.$node->id.system_information");
    Cache::flush();
    refuses(fn () => Archiver::store($server, $owner), 'archive_wings', 'old node would delete the backup');
    $wings->version = '1.0.0';
    Cache::flush();
    config(['server-creator.archives'=>0]);
    refuses(fn () => Archiver::store($server, $owner), 'archive_off', 'switched off');
    config(['server-creator.archives'=>1]);
    $wings->refuse = true;
    refuses(fn () => Archiver::store($server, $owner), 'node', 'node refuses the backup');
    $wings->refuse = false;
    // The lock could not be lifted on the node, so the entry stays for another try.
    foreach (Archive::all() as $left) {
        Archiver::cancel($owner, $left->id);
    }
    check($server->refresh()->status === null && Archive::count() === 0, 'server can be used again');
    Backup::query()->delete();

    Archiver::store($server, $owner);
    $archive = Archive::first();
    check($server->refresh()->isSuspended() && $archive->backup->is_locked && !$archive->stored(), 'files are protected while they are saved');
    $finish($archive);
    check(Server::whereKey($server->id)->exists(), 'nothing is deleted before the backup is complete');
    refuses(fn () => Archiver::delete($owner, $archive->id), 'archive_state', 'unfinished entry cannot be deleted');
    refuses(fn () => Archiver::cancel($other, $archive->id), 'archive_state', 'foreign entry cannot be cancelled');
    $report($archive->backup, false);
    $finish($archive);
    check(Backup::count() === 0, 'a useless backup is removed');
    check($server->refresh()->status === null && Archive::count() === 0 && DB::table('jobs')->where('payload', 'like', '%konnte nicht stillgelegt werden%')->orWhere('payload', 'like', '%DatabaseNotification%')->exists(), 'failed backup gives the server back');
    Backup::query()->delete();

    Archiver::store($server, $owner);
    $archive = Archive::first();
    $report($archive->backup, true);
    $server->update(['status'=>null]);
    $finish($archive);
    check(Server::whereKey($server->id)->exists() && Archive::count() === 0, 'a server that was unlocked meanwhile is kept');
    Backup::query()->delete();

    $old = Backup::create(['server_id'=>$server->id, 'server_uuid'=>$server->uuid, 'node_id'=>$node->id, 'uuid'=>(string) Str::uuid(), 'name'=>'alt', 'ignored_files'=>[], 'backup_host_id'=>App\Models\BackupHost::first()->id]);
    refuses(fn () => Archiver::store($server, $owner), 'archive_backup', 'running backup');
    $report($old, true);
    Archiver::store($server, $owner);
    $archive = Archive::first();
    $kept = $archive->backup;
    $report($kept, true);
    $jobs = DB::table('jobs')->count();
    event(new App\Events\Server\BackupCompleted($old));
    check(DB::table('jobs')->where('payload', 'like', '%FinishArchive%')->count() === 0, 'other backups finish nothing');
    event(new App\Events\Server\BackupCompleted($kept));
    check(DB::table('jobs')->where('payload', 'like', '%FinishArchive%')->count() === 1, 'the backup of the entry finishes it');
    $wings->log = [];
    (new FinishArchive($archive->id))->handle();
    $archive->refresh();
    check(!Server::whereKey($server->id)->exists() && $archive->stored() && in_array('DELETE /api/servers/*?keep_backups=1', $wings->log, true), 'server is gone, its files are kept');
    check(Backup::pluck('id')->all() === [$kept->id], 'other backups of the server are removed');
    check(Limit::used($owner) === ['servers'=>0, 'memory'=>0] && $entry()['free'] === ['memory'=>8192, 'disk'=>50000 - 2048, 'cpu'=>null] && $entry()['ports'] === 3, 'memory, port and limit are free, the saved files still count');
    check(!str_contains(DB::table('sc_archives')->value('settings'), 'secret'), 'variables are stored encrypted');
    $finish($archive);
    check($archive->refresh()->stored(), 'finishing twice changes nothing');

    // Bringing back
    refuses(fn () => Archiver::restore($other, $archive->id, $small->id), 'nobody', 'foreign user without a limit');
    Limit::create(['user_id'=>$other->id, 'servers'=>5, 'memory'=>0]);
    refuses(fn () => Archiver::restore($other, $archive->id, $small->id), 'archive_state', 'foreign entry');
    refuses(fn () => Archiver::delete($other, $archive->id), 'archive_state', 'foreign entry cannot be deleted');
    $archive->update(['disk'=>6000]);
    refuses(fn () => Archiver::restore($owner, $archive->id, $small->id), 'resize_disk', 'files have to fit again');
    $archive->update(['disk'=>100]);
    $wings->refuse = true;
    refuses(fn () => Archiver::restore($owner, $archive->id, $small->id), 'node', 'node refuses');
    $wings->refuse = false;
    check($archive->refresh()->stored() && Server::count() === 0 && Backup::whereKey($kept->id)->exists(), 'entry is still there');
    $restored = Archiver::restore($owner, $archive->id, $small->id);
    check($values($restored) === ['MODE'=>'hard', 'TOKEN'=>'secret', 'WORLD'=>'w1'] && $restored->skip_scripts && !$archive->refresh()->stored(), 'same settings');
    refuses(fn () => Archiver::restore($owner, $archive->id, $small->id), 'archive_state', 'only one server from an entry');
    refuses(fn () => Archiver::delete($owner, $archive->id), 'archive_state', 'no deletion while it is restored');
    $finish($archive);
    check(Archive::count() === 1 && Backup::whereKey($kept->id)->exists(), 'saved files stay until the end');
    ServerRestore::first()->update(['status'=>ServerRestore::STATUS_FAILED, 'error'=>'x']);
    check(DB::table('jobs')->where('payload', 'like', '%FinishArchive%')->count() === 2, 'end of the restore is noticed');
    $finish($archive);
    check($archive->refresh()->stored() && $archive->problem && Server::count() === 0, 'failed restore keeps the saved files');
    $restored = Archiver::restore($owner, $archive->id, $small->id);
    ServerRestore::latest('id')->first()->update(['status'=>ServerRestore::STATUS_COMPLETED]);
    $finish($archive);
    check(Archive::count() === 0 && Backup::count() === 0 && Server::whereKey($restored->id)->exists(), 'after the restore the saved files are removed');
    $restored->update(['status'=>null]);

    // Pages
    Filament::setCurrentPanel(Filament::getPanel('app'));
    auth()->setUser($owner);
    check(CreateServer::canAccess() && ArchivePage::canAccess() && Overview::canView(), 'pages for users with a limit');
    $nobody = $user('nobody');
    auth()->setUser($nobody);
    check(!CreateServer::canAccess() && !ArchivePage::canAccess() && !Overview::canView(), 'nothing for users without a limit');
    auth()->setUser($owner);
    RateLimiter::clear("sc:create:$owner->id");
    $page = Livewire::test(CreateServer::class);
    check(str_contains($page->html(), 'Terraria') && str_contains($page->html(), 'Empfohlen') && !str_contains($page->html(), 'Modpack'), 'choices are shown');
    $page->set('name', 'Aus der Seite')->call('create');
    check($page->errors()->has('answers.WORLD') && Creation::count() === 1, 'missing answer is shown');
    $page->set('answers.WORLD', '<b>x</b>')->call('create');
    check(Creation::count() === 2 && Server::latest('id')->first()->memory === 1024, 'server created from the page');
    $created = Server::latest('id')->first();
    $created->update(['status'=>null]);
    config(['server-creator.donations'=>['PayPal'=>'https://paypal.me/x', 'Buy Me a Coffee'=>'javascript:alert(1)']]);
    $html = Livewire::test(Overview::class)->html();
    check(str_contains($html, 'https://paypal.me/x') && !str_contains($html, 'javascript:'), 'only https donation links');

    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($created, isQuiet: true);
    check(PackagePage::canAccess() && str_contains(Livewire::test(PackagePage::class)->html(), 'Server stilllegen'), 'page of the owner');
    foreach ([$other, $admin] as $visitor) {
        auth()->setUser($visitor);
        check(!PackagePage::canAccess(), 'page is hidden from '.$visitor->username);
    }
    auth()->setUser($owner);
    act(PackagePage::class, 'delete', ['confirm'=>'falsch']);
    check(Server::whereKey($created->id)->exists(), 'wrong name does not delete');
    $created->update(['status'=>App\Enums\ServerState::InstallFailed]);
    check(PackagePage::canAccess() && !str_contains(Livewire::test(PackagePage::class)->html(), 'Server stilllegen'), 'failed installation can only be deleted');
    act(PackagePage::class, 'delete', ['confirm'=>$created->name]);
    check(!Server::whereKey($created->id)->exists(), 'deleted from the page');

    // Modpack without the Minecraft Manager
    $creation = Creation::first();
    $creation->update(['pack'=>'abc12345', 'state'=>'waiting']);
    (new InstallPack($creation->id))->failed(new RuntimeException('x'));
    check($creation->refresh()->state === 'failed' && $creation->problem !== '', 'failed modpack is shown');

    // Addresses: switched off, nothing of them may be noticed, for example next to another plugin for DNS
    $wings->state = 'offline';
    config(['server-creator.archives'=>5]);
    RateLimiter::clear("sc:create:$owner->id");
    Allocation::whereNull('server_id')->update(['ip_alias'=>'by-hand.test']);
    $jobs = fn () => DB::table('jobs')->where('payload', 'like', '%SyncAddress%')->count();
    foreach (['', 'ionos'] as $provider) {
        // Half filled in is off as well.
        config(['server-creator.dns'=>['provider'=>$provider, 'domain'=>$provider ? '' : 'example.com', 'target'=>'', 'ionos_key'=>'k']]);
        $plain = $make($owner);
        $plain->update(['status'=>null]);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        check(!Addresses::enabled() && !str_contains(Livewire::test(CreateServer::class)->html(), 'sc-address'), 'no field without a provider');
        Filament::setCurrentPanel(Filament::getPanel('server'));
        Filament::setTenant($plain, isQuiet: true);
        check(!str_contains(Livewire::test(PackagePage::class)->html(), 'Adresse'), 'no section without a provider');
        refuses(fn () => Addresses::change($plain, $owner, 'x'), 'address', 'no address without a provider');
        Addresses::sweep();
        check($plain->allocation->refresh()->ip_alias === 'by-hand.test' && Address::count() === 0 && $jobs() === 0, 'alias of somebody else is left alone');
        Creator::delete($plain, $owner);
        check(Allocation::where('ip_alias', 'by-hand.test')->whereNull('server_id')->count() === 2, 'also after the server is gone');
    }

    // A provider that answers like IONOS
    $dns = (object) ['mode'=>'ok', 'log'=>[], 'records'=>['r1'=>['id'=>'r1', 'name'=>'hand.example.com', 'type'=>'A', 'content'=>'1.2.3.4'], 'r2'=>['id'=>'r2', 'name'=>'_minecraft._tcp.old.example.com', 'type'=>'SRV', 'content'=>'0 1 x.example.com']], 'next'=>10, 'rewrite'=>false];
    $own = $dns->records;
    Http::fake(['https://api.hosting.ionos.com/*' => function ($request) use ($dns) {
        $path = Str::after(parse_url($request->url(), PHP_URL_PATH), '/dns/v1');
        $dns->log[] = $request->method().' '.$path;
        if ($request->header('X-API-Key') !== ['pre.secret']) {
            return Http::response([['code'=>'UNAUTHORIZED']], 401);
        }
        if ($dns->mode === 'down') {
            return Http::response('oops', 500);
        }
        if ($request->method() === 'POST') {
            $added = [];
            foreach ($request->data() as $record) {
                $id = 'n'.$dns->next++;
                $added[] = $dns->records[$id] = ['id'=>$id, 'rootName'=>'example.com'] + ($dns->rewrite ? ['content'=>strtoupper($record['content']).'.'] : []) + $record;
            }

            return $dns->mode === 'lost' ? Http::response('', 502) : Http::response($added, 201);
        }
        if ($request->method() === 'DELETE') {
            $id = basename($path);
            $known = isset($dns->records[$id]);
            unset($dns->records[$id]);

            return Http::response('', $known ? 200 : 404);
        }
        if ($path === '/zones') {
            return Http::response([['id'=>'z0', 'name'=>'ample.com', 'type'=>'NATIVE'], ['id'=>'z1', 'name'=>'example.com', 'type'=>'NATIVE']]);
        }
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return Http::response(['id'=>'z1', 'name'=>'example.com', 'records'=>array_values(array_filter($dns->records, fn ($record) => str_ends_with($record['name'], $query['suffix'])))]);
    }]);
    config(['server-creator.dns'=>['provider'=>'ionos', 'domain'=>'example.com', 'target'=>'node.example.com', 'ionos_key'=>'pre.secret']]);
    $made = function () use ($dns, &$own) {
        return collect($dns->records)->diffKeys($own)->map(fn ($record) => "{$record['name']} {$record['type']} {$record['content']}")->sort()->values()->all();
    };
    $named = fn (string $name) => tap(Creator::create($owner, $game->id, $small->id, $name, ['WORLD'=>'w']), fn (Server $server) => $server->update(['status'=>null]));
    $sync = function () {
        Addresses::sweep();
        Address::pluck('id')->each(fn ($id) => Addresses::sync($id));
    };
    foreach (['Ü', 'a.b', '-a', 'a b', 'xn--a', str_repeat('a', 41), "a\n.b", '*'] as $bad) {
        refuses(fn () => Addresses::host($bad), 'address', 'invalid name');
    }
    foreach (['www', 'node', 'MAIL '] as $bad) {
        refuses(fn () => Addresses::host($bad), 'address_taken', "reserved name $bad");
    }
    check(Addresses::suggest('Mein Überlebens-Server!') === 'mein-ueberlebens-server' && Addresses::suggest('💥') === 'server' && Addresses::suggest('www') === 'www-2', 'suggested names');
    $count = Server::count();
    refuses(fn () => $named('hand'), 'address_taken', 'record made by hand');
    refuses(fn () => $named('old'), 'address_taken', 'SRV record made by hand');
    check(Server::count() === $count && Address::count() === 0 && $dns->records === $own, 'nothing was created for a taken name');

    RateLimiter::clear("sc:create:$owner->id");
    $wings->refuse = true;
    refuses(fn () => $named('welt'), 'node', 'node that does not answer');
    $wings->refuse = false;
    check(Address::count() === 0, 'the name is free again');
    $world = $named('Welt');
    $address = Address::first();
    check($address->host === 'welt.example.com' && $jobs() === 1 && $world->allocation->refresh()->ip_alias === 'by-hand.test' && $made() === [], 'name from the server, the alias waits for the records');
    Addresses::sync($address->id);
    check($made() === ['welt.example.com CNAME node.example.com'] && $address->refresh()->state === 'ready', 'other games get a CNAME');
    check($world->allocation->refresh()->display_address === 'welt.example.com:'.$world->allocation->port, 'other games show the port');
    $dns->log = [];
    Addresses::sync($address->id);
    check($dns->log === [], 'a second run changes nothing');
    refuses(fn () => Addresses::host('welt'), 'address_taken', 'name of another server');
    check(Addresses::suggest('Welt') === 'welt-2', 'next free name');

    // Minecraft
    $egg->update(['features'=>['eula']]);
    $address->update(['state'=>'pending']);
    $world->update(['allocation_id'=>$world->allocation_id]);
    Addresses::change($world, $owner, 'block');
    $dns->mode = 'lost';
    Addresses::sync($address->id);
    check($address->refresh()->state === 'pending' && str_contains(Addresses::explain($address->problem), '502') && $address->alias === null && $world->allocation->refresh()->ip_alias === 'by-hand.test', 'no answer: tried again later');
    $dns->mode = 'ok';
    $sync();
    $port = $world->allocation->port;
    check($made() === ['_minecraft._tcp.block.example.com SRV 0 '.$port.' node.example.com', 'block.example.com CNAME node.example.com'] && $address->refresh()->state === 'ready' && !$address->problem, 'records of the lost answer are not created twice, the old name is gone');
    check($world->allocation->refresh()->display_address === 'block.example.com', 'Minecraft shows no port');
    $spare = Allocation::whereNull('server_id')->first();
    $spare->update(['server_id'=>$world->id]);
    $world->update(['allocation_id'=>$spare->id]);
    $sync();
    check($made()[0] === "_minecraft._tcp.block.example.com SRV 0 $spare->port node.example.com" && count($made()) === 2 && $spare->refresh()->ip_alias === 'block.example.com' && Allocation::firstWhere('port', $port)->ip_alias === 'by-hand.test', 'records and alias follow the port');
    refuses(fn () => Addresses::change($world, $other, 'mine'), 'owner', 'only the owner changes the address');
    $dns->records['r3'] = $own['r3'] = ['id'=>'r3', 'name'=>'late.example.com', 'type'=>'A', 'content'=>'1.1.1.1'];

    // A provider that writes the content in its own way
    $dns->rewrite = true;
    foreach (['ok'=>'anders', 'lost'=>'verloren'] as $mode => $label) {
        Addresses::change($world, $owner, $label);
        $dns->mode = $mode;
        Addresses::sync($address->id);
        $dns->mode = 'ok';
        $sync();
        check(count($made()) === 2 && str_ends_with($made()[1], 'NODE.EXAMPLE.COM.') && $address->refresh()->state === 'ready' && array_diff(array_keys($dns->records), array_keys($own), array_column($address->records, 'id')) === [], "own records are recognised: $label");
        $dns->log = [];
        Addresses::sync($address->id);
        check($dns->log === [], 'and not written again');
    }
    $dns->rewrite = false;
    Addresses::change($world, $owner, 'block');
    $sync();
    check($made() === ["_minecraft._tcp.block.example.com SRV 0 $spare->port node.example.com", 'block.example.com CNAME node.example.com'], 'and removed with the name');

    // Pages
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($world, isQuiet: true);
    act(PackagePage::class, 'address', ['label'=>'late']);
    check($address->refresh()->host === 'block.example.com', 'taken name is refused on the page');
    act(PackagePage::class, 'address', ['label'=>'Neu']);
    $sync();
    check($address->refresh()->host === 'neu.example.com' && count($made()) === 2 && str_contains(Livewire::test(PackagePage::class)->html(), 'neu.example.com'), 'changed on the page');
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $page = Livewire::test(CreateServer::class)->set('name', 'Größe Neu');
    check(preg_match('/<input[^>]*value="groesse-neu\.example\.com"[^>]*readonly/', $page->html()) === 1, 'address follows the name and cannot be edited');
    $name = $page->call('randomName')->get('name');
    check($name !== '' && $name !== 'Größe Neu' && str_contains($page->html(), 'value="'.Addresses::suggest($name).'.example.com"'), 'random name with its address');

    // Putting away keeps the name
    Archiver::store($world, $owner);
    $archive = Archive::latest('id')->first();
    check($address->refresh()->archive_id === $archive->id && count($made()) === 2, 'records stay while the files are saved');
    $report($archive->backup, true);
    $finish($archive);
    check($spare->refresh()->ip_alias === 'by-hand.test' && $spare->show_port, 'a free port has its old alias again');
    $sync();
    check($made() === [] && $address->refresh()->host === 'neu.example.com' && $address->state === 'ready', 'records are gone, the name is kept');
    refuses(fn () => Addresses::host('neu'), 'address_taken', 'name of a server that was put away');
    $dns->mode = 'down';
    $world = Archiver::restore($owner, $archive->id, $small->id);
    $sync();
    check($address->refresh()->server_id === $world->id && $address->state === 'pending', 'restored without the provider');
    ServerRestore::latest('id')->first()->update(['status'=>ServerRestore::STATUS_COMPLETED]);
    $finish($archive);
    $dns->mode = 'ok';
    $sync();
    check(count($made()) === 2 && str_contains($made()[0], ' '.$world->allocation->port.' ') && $address->refresh()->archive_id === null, 'same name with the new port');
    $world->update(['status'=>null]);

    // Deleting, also past this plugin and during an outage
    $dns->mode = 'down';
    $late = $named('Welt');
    check(Address::where('server_id', $late->id)->value('host') === 'welt.example.com', 'servers are created without the provider');
    app(ServerDeletionService::class)->handle($world);
    $sync();
    check(count($made()) === 2 && $address->refresh()->server_id === null, 'records wait for the provider');
    $dns->mode = 'ok';
    unset($dns->records[$address->records[0]['id']]);
    $sync();
    check($made() === ['_minecraft._tcp.welt.example.com SRV 0 '.$late->allocation->port.' node.example.com', 'welt.example.com CNAME node.example.com'] && Address::count() === 1, 'only the records of the deleted server are removed');
    Archiver::store($late, $owner);
    $archive = Archive::latest('id')->first();
    $report($archive->backup, true);
    $finish($archive);
    $sync();
    Archiver::delete($owner, $archive->id);
    $sync();
    check(Address::count() === 0 && $made() === [], 'the name is free after the saved server is deleted');
    config(['server-creator.dns.ionos_key'=>'wrong']);
    $locked = $named('schluessel');
    $sync();
    check(str_contains(Addresses::explain(Address::first()->problem), 'API-Schlüssel'), 'wrong key is explained to administrators');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    auth()->setUser($admin);
    check(str_contains(Livewire::test(CapacityPage::class)->html(), 'schluessel.example.com'), 'problems are listed for administrators');
    auth()->setUser($owner);
    config(['server-creator.dns.ionos_key'=>'pre.secret', 'server-creator.dns.target'=>'']);
    $node->update(['fqdn'=>'10.0.0.1']);
    $sync();
    check(str_contains(Addresses::explain(Address::first()->problem), '10.0.0.1'), 'an IP cannot be a target');
    $node->update(['fqdn'=>'wings.test']);
    $sync();
    check($made()[1] === 'schluessel.example.com CNAME wings.test', 'without a target the node is used');
    // A server from before names were switched on
    Address::whereKey(Address::first()->id)->update(['server_id'=>null]);
    $sync();
    check(Address::count() === 0 && $made() === [], 'server without a name');
    RateLimiter::clear("sc:address:$owner->id");
    Addresses::change($locked, $owner, 'spaeter');
    $sync();
    check(count($made()) === 2 && $locked->allocation->refresh()->ip_alias === 'spaeter.example.com', 'an existing server gets its first name');
    // Switched off later: the server can be deleted, its records wait.
    config(['server-creator.dns.provider'=>'']);
    Creator::delete($locked, $owner);
    $dns->log = [];
    $sync();
    check($dns->log === [] && Address::count() === 1 && Allocation::where('ip_alias', 'like', '%example.com')->doesntExist(), 'switched off: no requests, no alias left');
    config(['server-creator.dns.provider'=>'ionos']);
    $sync();
    check(Address::count() === 0 && array_intersect_key($dns->records, $own) === $own && $made() === [], 'records made by hand were never touched');
    check(!array_filter($dns->log, fn ($line) => preg_match('/^(PUT|PATCH)/', $line)), 'zones are never replaced');
    check(collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())->contains(fn ($event) => $event->description === 'server-creator:addresses'), 'open entries are tried again by the schedule');
    file_put_contents(app()->environmentFilePath(), "SC_DNS=ionos\nSC_DNS_DOMAIN=example.com\nSC_DNS_TARGET=node.example.com\nSC_IONOS_KEY=pre.secret\n");
    $dns->log = [];
    (new ServerCreator\ServerCreatorPlugin)->saveSettings(['dns'=>null, 'servers'=>1, 'memory'=>0, 'archives'=>1]);
    $env = Dotenv\Dotenv::parse(file_get_contents(app()->environmentFilePath()));
    check($env['SC_DNS'] === '' && $env['SC_DNS_DOMAIN'] === 'example.com' && $env['SC_DNS_TARGET'] === 'node.example.com' && $env['SC_IONOS_KEY'] === 'pre.secret' && $dns->log === [], 'switching off keeps the other values and asks nobody');
    config(['server-creator.dns.provider'=>'']);
    $egg->update(['features'=>[]]);

    // Administration
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    foreach ([$owner, $admin] as $index => $visitor) {
        auth()->setUser($visitor);
        check(GameResource::canViewAny() === (bool) $index && PackageResource::canViewAny() === (bool) $index && LimitResource::canViewAny() === (bool) $index && CapacityPage::canAccess() === (bool) $index, 'administration for '.$visitor->username);
    }
    foreach ([ManageGames::class, ManagePackages::class, ManageLimits::class, CapacityPage::class] as $class) {
        check(strlen(Livewire::test($class)->html()) > 500, "page $class");
    }
    $new = ['egg_id'=>$egg->id, 'group'=>'Terraria', 'name'=>'Neu', 'memory'=>2, 'enabled'=>true, 'asks'=>[], 'preset'=>[]];
    act(ManageGames::class, 'create', $new);
    check(Game::where('name', 'Neu')->doesntExist(), 'a game without required values is refused');
    act(ManageGames::class, 'create', ['asks'=>['WORLD']] + $new);
    $added = Game::firstWhere('name', 'Neu');
    check($added?->memory === 2048 && $added->asks === ['WORLD'] && $added->preset === [], 'game added in the panel');
} catch (Throwable $e) {
    echo 'FAILED ', $e->getMessage(), ' at ', basename($e->getFile()), ':', $e->getLine(), "\n", implode("\n", array_slice(explode("\n", $e->getTraceAsString()), 0, 8)), "\n";
    exit(1);
}
