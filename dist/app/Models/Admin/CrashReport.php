<?php

namespace App\Models\Admin;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A crash summary from the game's crash reporter. The minidump lives in BugSplat (bugsplat_url).
 */
class CrashReport extends Model
{
    use Prunable;

    // Windows' own modules: a crash "in" them is decided by the caller further up the stack
    const SYSTEM_MODULES = ['ntdll', 'kernel32', 'kernelbase', 'ucrtbase', 'vcruntime140', 'msvcp140', 'user32', 'win32u', 'gdi32'];

    protected $guarded = ['id'];

    protected $casts = [
        'unattended' => 'boolean',
        'seconds_since_start' => 'integer',
        'ram_gb' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(180));
    }

    /**
     * Frames of UE4's PCallStack: "TheExit_BE 0x00000000d72b0000 + a847a6 KERNEL32 0x... + 2dda7 ..."
     *
     * @return array<int, array{module: string, offset: string}>
     */
    public static function parseCallstack(?string $callstack): array
    {
        if (!$callstack)
            return [];

        preg_match_all('/([^\s]+)\s+0x[0-9a-fA-F]+\s*\+\s*([0-9a-fA-F]+)/', $callstack, $m, PREG_SET_ORDER);

        return array_map(fn ($f) => ['module' => $f[1], 'offset' => strtolower($f[2])], $m);
    }

    /**
     * The module the crash happened in and a signature (its first three frames) to group equal crashes.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function classify(?string $callstack): array
    {
        $frames = self::parseCallstack($callstack);
        foreach ($frames as $i => $frame) {
            if (in_array(strtolower($frame['module']), self::SYSTEM_MODULES, true))
                continue;

            $signature = implode(' ', array_map(fn ($f) => $f['module'].'+'.$f['offset'], array_slice($frames, $i, 3)));

            return [substr($frame['module'], 0, 64), substr($signature, 0, 191)];
        }

        return [null, null];
    }

    public function isWine(): bool
    {
        return !empty($this->wine_version);
    }
}
