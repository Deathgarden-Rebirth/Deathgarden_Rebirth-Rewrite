<?php

namespace App\Models\Admin;

use App\Models\Game\Moderation\ChatModerationAction;
use App\Models\User\User;
use App\Services\Moderation\ProfanityCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * All blocked chat messages of one player in one match. Opened when the match is over, so moderators
 * handle a match at once instead of single lines.
 */
class ChatFilterCase extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_HANDLED = 'handled';

    protected $fillable = [
        'match_id',
        'user_id',
        'host_user_id',
    ];

    protected $casts = [
        'handled' => 'bool',
        'categories' => 'array',
        'terms' => 'array',
        'first_hit_at' => 'datetime',
        'last_hit_at' => 'datetime',
        'opened_at' => 'datetime',
        'handled_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hostUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_user_id');
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(BadChatMessage::class, 'case_id')->orderBy('created_at')->orderBy('id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ChatModerationAction::class, 'chat_filter_case_id')->orderBy('created_at')->orderBy('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('handled', false);
    }

    /**
     * False positives don't count as offenses.
     */
    public function scopeCountable(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereNull('consequence')
            ->orWhere('consequence', '!=', BadChatMessage::CONSEQUENCE_FALSE_POSITIVE));
    }

    public function markHandled(string $consequence, string $consequences, ?User $admin): void
    {
        $this->handled = true;
        $this->status = self::STATUS_HANDLED;
        $this->consequence = $consequence;
        $this->consequences = $consequences;
        $this->handled_by_id = $admin?->id;
        $this->handled_at = Carbon::now();
        $this->save();

        // Keep the single lines in step (offense counts, old views)
        BadChatMessage::where('case_id', $this->id)->update([
            'handled' => true,
            'consequence' => $consequence,
            'consequences' => $consequences,
            'handled_by_id' => $admin?->id,
        ]);
    }

    public function reopen(): void
    {
        $this->handled = false;
        $this->status = self::STATUS_OPEN;
        $this->save();

        BadChatMessage::where('case_id', $this->id)->update(['handled' => false]);
    }

    public function categoryEnums(): array
    {
        $categories = array_values(array_filter(array_map(fn ($value) => ProfanityCategory::tryFrom((string) $value), $this->categories ?? [])));
        usort($categories, fn (ProfanityCategory $a, ProfanityCategory $b) => $b->severity() <=> $a->severity());

        return $categories;
    }

    public function refreshFromMessages(): void
    {
        foreach (self::aggregate(BadChatMessage::where('case_id', $this->id)->get()) as $column => $value) {
            $this->{$column} = $value;
        }
    }

    /**
     * Counts, categories and distinct matched terms of blocked messages. Works on models and raw rows
     * (the migration uses it), so matches may be an array or a JSON string.
     *
     * @param  iterable<object>  $rows
     * @return array{hit_count: int, categories: list<string>, terms: list<array{term: string, language: string, category: string, text: string, count: int}>, category: ?string, severity: int, first_hit_at: ?Carbon, last_hit_at: ?Carbon}
     */
    public static function aggregate(iterable $rows): array
    {
        $count = 0;
        $categories = [];
        $terms = [];
        $first = $last = null;

        foreach ($rows as $row) {
            $count++;
            $time = $row->created_at === null ? null : Carbon::parse($row->created_at);
            if ($time !== null) {
                $first = $first === null || $time->lt($first) ? $time : $first;
                $last = $last === null || $time->gt($last) ? $time : $last;
            }

            $matches = is_string($row->matches) ? (json_decode($row->matches, true) ?: []) : ($row->matches ?? []);
            if ($matches === [] && ! empty($row->category)) {
                $categories[$row->category] = true;
            }

            foreach ($matches as $match) {
                $category = ProfanityCategory::tryFrom($match['category'] ?? '');
                if ($category === null || ! $category->blocks()) {
                    continue;
                }

                $categories[$category->value] = true;
                $key = ($match['language'] ?? '').'|'.($match['term'] ?? '');
                $terms[$key] ??= [
                    'term' => (string) ($match['term'] ?? ''),
                    'language' => (string) ($match['language'] ?? ''),
                    'category' => $category->value,
                    'text' => mb_strtolower(trim((string) ($match['text'] ?? $match['term'] ?? '')), 'UTF-8'),
                    'count' => 0,
                ];
                $terms[$key]['count']++;
            }
        }

        $terms = array_values($terms);
        usort($terms, fn (array $a, array $b) => [ProfanityCategory::from($b['category'])->severity(), $b['count']] <=> [ProfanityCategory::from($a['category'])->severity(), $a['count']]);

        $categoryList = array_keys($categories);
        $worst = null;
        foreach ($categoryList as $value) {
            $category = ProfanityCategory::tryFrom($value);
            if ($category !== null && ($worst === null || $category->severity() > $worst->severity())) {
                $worst = $category;
            }
        }

        return [
            'hit_count' => $count,
            'categories' => $categoryList,
            'terms' => $terms,
            'category' => $worst?->value,
            'severity' => $worst?->severity() ?? 0,
            'first_hit_at' => $first,
            'last_hit_at' => $last,
        ];
    }
}
