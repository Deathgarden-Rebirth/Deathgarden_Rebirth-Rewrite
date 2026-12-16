<?php

namespace App\Models;

use App\Enums\Launcher\Patchline;
use ErrorException;
use HashContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A pak upload from the file manager whose chunks are still arriving. The data is assembled in the
 * "patch-uploads" disk and only moved into the "patches" disk (which the launcher downloads from) once complete.
 *
 * @property string $id
 * @property string $user_id
 * @property string $fingerprint
 * @property Patchline $patchline
 * @property string $filename
 * @property int $size
 * @property int $received
 * @property ?string $hash_state
 */
class GameFileUpload extends Model
{
    use HasUuids, Prunable;

    /** Bytes per chunk, with headroom below PHP's default post_max_size of 8 MB and common proxy body limits. */
    public const CHUNK_SIZE = 5 * 1024 * 1024;

    /** Unfinished uploads are dropped after this many days without a new chunk. */
    public const KEEP_DAYS = 3;

    protected $fillable = ['user_id', 'fingerprint', 'patchline', 'filename', 'size'];

    /** Mirrors the column default, which a freshly created model doesn't read back from the database. */
    protected $attributes = ['received' => 0];

    protected $casts = [
        'patchline' => Patchline::class,
        'size' => 'integer',
        'received' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(function (GameFileUpload $upload) {
            static::getDisk()->delete($upload->getPartPath());
        });
    }

    public static function getDisk(): FilesystemAdapter
    {
        return Storage::disk('patch-uploads');
    }

    public function prunable(): Builder
    {
        return static::where('updated_at', '<', now()->subDays(static::KEEP_DAYS));
    }

    public function getPartPath(): string
    {
        return $this->id.'.part';
    }

    public function isComplete(): bool
    {
        return $this->received === $this->size;
    }

    /**
     * Appends a chunk at the current end of the upload and advances the running hash.
     * The caller must hold a row lock, and must have checked that the chunk fits.
     */
    public function appendChunk(string $data): void
    {
        $disk = static::getDisk();
        $disk->makeDirectory('');

        $handle = fopen($disk->path($this->getPartPath()), 'c+b');
        if ($handle === false) {
            throw new RuntimeException("Could not open the partial upload {$this->id}");
        }

        try {
            // Cut off anything written by a request that died before it could save its progress,
            // so the file always matches `received` and the stored hash state.
            ftruncate($handle, $this->received);
            fseek($handle, $this->received);

            if (fwrite($handle, $data) !== strlen($data) || ! fflush($handle)) {
                throw new RuntimeException("Could not write to the partial upload {$this->id}");
            }
        } finally {
            fclose($handle);
        }

        $context = $this->hashContext();
        hash_update($context, $data);

        $this->hash_state = base64_encode(serialize($context));
        $this->received += strlen($data);
        $this->save();
    }

    /**
     * @return string Uppercase SHA-256 of the complete file, the format GameFile stores.
     */
    public function finalHash(): string
    {
        return strtoupper(hash_final($this->hashContext()));
    }

    /**
     * The running hash of the first `received` bytes.
     *
     * @throws RuntimeException When the stored state can't be read, e.g. after a PHP upgrade during the upload.
     */
    protected function hashContext(): HashContext
    {
        if ($this->hash_state === null) {
            return hash_init('sha256');
        }

        try {
            $context = unserialize(base64_decode($this->hash_state), ['allowed_classes' => [HashContext::class]]);
        } catch (ErrorException) {
            // Laravel turns unserialize's warning about malformed data into this exception
            $context = false;
        }

        if (! $context instanceof HashContext) {
            throw new RuntimeException("The hash state of upload {$this->id} can't be read");
        }

        return $context;
    }

    /**
     * Whether the stored hash state can still be used to continue this upload.
     */
    public function hasUsableHashState(): bool
    {
        try {
            $this->hashContext();

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * Absolute path of the assembled file on the local disk.
     */
    public function getLocalPath(): string
    {
        return static::getDisk()->path($this->getPartPath());
    }
}
