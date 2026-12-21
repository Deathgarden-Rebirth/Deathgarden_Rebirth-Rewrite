<?php

namespace App\Models\Admin;

use App\Models\User\User;
use App\Services\Moderation\ProfanityCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;

/**
 * A chat message the filter blocked, or a player name it masked.
 *
 * @mixin IdeHelperBadChatMessage
 */
class BadChatMessage extends Model
{
    public const TYPE_CHAT = 'chat';

    public const TYPE_USERNAME = 'username';

    public const CONSEQUENCE_FALSE_POSITIVE = 'false-positive';

    public const CONSEQUENCES = [
        'warning' => 'Warning',
        'chat-mute' => 'Chat mute',
        'temporary-ban' => 'Temporary ban',
        'permanent-ban' => 'Permanent ban',
        self::CONSEQUENCE_FALSE_POSITIVE => 'False positive',
        'none' => 'No action',
    ];

    protected $casts = [
        'handled' => 'bool',
        'matches' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by_id');
    }

    public function hostUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_user_id');
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ChatFilterCase::class, 'case_id');
    }

    public function categoryEnum(): ?ProfanityCategory
    {
        return $this->category === null ? null : ProfanityCategory::tryFrom($this->category);
    }

    /**
     * @return list<ProfanityCategory>
     */
    public function matchedCategories(): array
    {
        $categories = [];
        foreach ($this->matches ?? [] as $match) {
            $category = ProfanityCategory::tryFrom($match['category'] ?? '');
            if ($category !== null) {
                $categories[$category->value] = $category;
            }
        }

        usort($categories, fn (ProfanityCategory $a, ProfanityCategory $b) => $b->severity() <=> $a->severity());

        return $categories;
    }

    public function consequenceLabel(): ?string
    {
        return $this->consequence === null ? null : (self::CONSEQUENCES[$this->consequence] ?? $this->consequence);
    }

    /**
     * The message, HTML escaped, with the matched parts wrapped in <mark>.
     */
    public function highlightedMessage(): HtmlString
    {
        $chars = mb_str_split((string) $this->message, 1, 'UTF-8');
        $marked = [];

        foreach ($this->matches ?? [] as $match) {
            $start = (int) ($match['start'] ?? -1);
            $length = (int) ($match['length'] ?? 0);
            $category = ProfanityCategory::tryFrom($match['category'] ?? '');

            for ($i = max(0, $start); $i < $start + $length && $i < count($chars); $i++) {
                if (! isset($marked[$i]) || ($category !== null && $category->severity() > $marked[$i]->severity())) {
                    $marked[$i] = $category ?? ProfanityCategory::Profanity;
                }
            }
        }

        $html = '';
        $open = null;
        foreach ($chars as $i => $char) {
            $category = $marked[$i] ?? null;
            if ($category !== $open) {
                if ($open !== null) {
                    $html .= '</mark>';
                }
                if ($category !== null) {
                    $html .= '<mark class="'.self::markClass($category).'" title="'.e($category->label()).'">';
                }
                $open = $category;
            }
            $html .= e($char);
        }
        if ($open !== null) {
            $html .= '</mark>';
        }

        return new HtmlString($html);
    }

    public static function markClass(ProfanityCategory $category): string
    {
        return match ($category) {
            ProfanityCategory::Slur => 'rounded-sm px-0.5 bg-red-600 text-white',
            ProfanityCategory::Insult => 'rounded-sm px-0.5 bg-orange-500 text-black',
            default => 'rounded-sm px-0.5 bg-yellow-300 text-black',
        };
    }

    public static function badgeClass(ProfanityCategory $category): string
    {
        return match ($category) {
            ProfanityCategory::Slur => 'bg-red-600 text-white',
            ProfanityCategory::Insult => 'bg-orange-500 text-black',
            default => 'bg-yellow-300 text-black',
        };
    }
}
