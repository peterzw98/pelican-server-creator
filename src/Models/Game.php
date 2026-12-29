<?php

namespace ServerCreator\Models;

use App\Models\Egg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use ServerCreator\Minecraft;

/**
 * Something users can choose. It points to an egg, so a new game needs no code.
 *
 * @property ?int $egg_id Empty for modpacks
 * @property int $memory Memory a small round needs
 * @property string[] $asks Variables of the egg the user fills in
 * @property array<string, string> $preset Variables with another value than in the egg
 */
final class Game extends Model
{
    protected $table = 'sc_games';

    protected $guarded = ['id'];

    protected $attributes = ['asks' => '[]', 'preset' => '[]', 'description' => ''];

    protected function casts(): array
    {
        return ['asks' => 'array', 'preset' => 'array', 'enabled' => 'boolean', 'memory' => 'integer', 'egg_id' => 'integer', 'sort' => 'integer'];
    }

    public function egg(): BelongsTo
    {
        return $this->belongsTo(Egg::class);
    }

    /** @return Collection<int, self> Entries that can be installed right now */
    public static function offered(): Collection
    {
        return self::with('egg.variables')->where('enabled', true)->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (self $game) => $game->egg || Minecraft::available())->keyBy('id');
    }

    /** Software whose Minecraft versions are known, so the user chooses from a list. */
    public function software(): ?string
    {
        return $this->egg ? Minecraft::kind($this->egg) : null;
    }

    /** @return Collection Variables of the egg the user may and should fill in */
    public function questions(): Collection
    {
        return $this->egg && !$this->software() ? self::editable($this->egg)->whereIn('env_variable', $this->asks)->values() : collect();
    }

    public static function editable(Egg $egg): Collection
    {
        return $egg->variables->filter(fn ($variable) => $variable->user_editable && $variable->user_viewable);
    }

    /** @return string[] Required variables without any value, which would make every installation fail */
    public static function missing(Egg $egg, array $asks, array $preset): array
    {
        return $egg->variables->filter(fn ($variable) => in_array('required', $variable->rules, true) && (string) $variable->default_value === ''
            && !in_array($variable->env_variable, $asks, true) && trim((string) ($preset[$variable->env_variable] ?? '')) === '')->pluck('env_variable')->values()->all();
    }

    /** @return string[]|null Values a rule like in:a,b allows */
    public static function options(array $rules): ?array
    {
        foreach ($rules as $rule) {
            if (is_string($rule) && str_starts_with($rule, 'in:')) {
                return array_map(fn ($value) => trim($value, '"'), explode(',', substr($rule, 3)));
            }
        }

        return null;
    }
}
