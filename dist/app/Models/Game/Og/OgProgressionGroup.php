<?php

namespace App\Models\Game\Og;

use App\Enums\Game\Og\OgGroupType;
use App\Models\Game\CharacterData;
use App\Models\User\PlayerData;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $user_id
 * @property OgGroupType $object_id
 * @property int $version
 * @property int $level
 * @property int $experience
 * @property array|null $metadata
 */
class OgProgressionGroup extends Model
{
    protected $fillable = ['user_id', 'object_id', 'version', 'level', 'experience', 'metadata'];

    protected $attributes = [
        'version' => 1,
        'level' => 1,
        'experience' => 0,
    ];

    protected $casts = [
        'object_id' => OgGroupType::class,
        'metadata' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * All OG groups of a user, created on first access.
     *
     * @return array<string, OgProgressionGroup> keyed by group id
     */
    public static function allForUser(User $user): array
    {
        $existing = static::where('user_id', $user->id)->get()->keyBy(fn (self $g) => $g->object_id->value);

        $groups = [];
        foreach (OgGroupType::cases() as $type) {
            $groups[$type->value] = $existing[$type->value]
                ?? static::firstOrCreate(['user_id' => $user->id, 'object_id' => $type]);
        }

        return $groups;
    }

    public static function forUser(User $user, OgGroupType $type): static
    {
        return static::firstOrCreate(['user_id' => $user->id, 'object_id' => $type]);
    }

    /** Experience needed for the next level, same curves as the Bloodharvest backend. */
    public function experienceToReach(): int
    {
        if ($this->object_id->isCharacterGroup())
            return (int) CharacterData::getExperienceForLevel($this->level);

        return PlayerData::getRemainingFactionExperience($this->level);
    }

    public function toProgressionGroup(): array
    {
        return [
            'version' => $this->version,
            'objectId' => $this->object_id->value,
            'schemaVersion' => 1,
            'data' => [
                'experience' => [
                    'level' => $this->level,
                    'experienceToReach' => $this->experienceToReach(),
                    'currentExperience' => $this->experience,
                ],
                'metadata' => new \stdClass(),
            ],
        ];
    }

    public function toMetadataGroup(): array
    {
        return [
            'version' => $this->version,
            'objectId' => $this->object_id->value,
            'schemaVersion' => 1,
            // Empty JSON object until the client stored something, the client owns the content.
            'data' => empty($this->metadata) ? new \stdClass() : $this->metadata,
        ];
    }
}
