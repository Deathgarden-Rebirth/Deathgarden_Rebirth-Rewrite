<?php

namespace App\Models\Game\Messages;

use App\Enums\Game\Faction;
use App\Enums\Game\Message\GameNewsRedirectMode;
use App\Enums\Game\Message\MessageType;
use DateTime;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @mixin IdeHelperNews
 */
class News extends Model
{
    use HasFactory, HasUuids;

    protected $primaryKey = 'uuid';

    protected $casts = [
        'message_type' => MessageType::class,
        'redirect_mode' => GameNewsRedirectMode::class,
        'faction' => Faction::class,
        'from_date' => 'datetime:Y-m-d H:i:s',
        'to_date' => 'datetime:Y-m-d H:i:s',
    ];

    protected $attributes = [
        'enabled' => false,
        'one_time_news' => false,
        'should_quit_game' => false,
        'one_match' => false,
        'redirect_mode' => GameNewsRedirectMode::None,
        'title' => 'News Title',
        'body' => 'News Description',
    ];

    public const STATUS_LIVE = 'live';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_ENDED = 'ended';

    public const STATUS_DISABLED = 'disabled';

    /**
     * Whether the game shows the news today. The game API compares whole days (NewsController), so this does too.
     */
    public function adminStatus(?Carbon $now = null): string
    {
        $today = ($now ?? Carbon::now())->toDateString();

        if (! $this->enabled) {
            return self::STATUS_DISABLED;
        }

        if ($this->from_date === null || $this->to_date === null) {
            return self::STATUS_DISABLED;
        }

        if ($this->from_date->toDateString() > $today) {
            return self::STATUS_SCHEDULED;
        }

        if ($this->to_date->toDateString() < $today) {
            return self::STATUS_ENDED;
        }

        return self::STATUS_LIVE;
    }
}
