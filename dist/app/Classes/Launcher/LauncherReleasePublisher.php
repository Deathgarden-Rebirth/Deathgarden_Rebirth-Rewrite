<?php

namespace App\Classes\Launcher;

use App\Models\Admin\LauncherRelease;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Publishes a launcher release zip built by CI (the exes, launcher-manifest.json and launcher-manifest.json.sig).
 *
 * Only the files the manifest lists are read from the zip and each one is checked against the manifest's size and
 * SHA-256. The release becomes current only after every file is on disk, so a launcher never sees a manifest whose
 * exes are missing. Every problem is thrown as a validation error on the "release" field.
 *
 * The launcher CI treats a rejection containing "already been published" as a re-run and passes, so both duplicate
 * messages (manifest and version) must keep that wording.
 */
class LauncherReleasePublisher
{
    const MAX_MANIFEST_BYTES = 64 * 1024;

    const MAX_SIGNATURE_BYTES = 1024;

    /** @var string[] Non-blocking problems found by the last publish. */
    public protected(set) array $warnings = [];

    /** @var string[] Versions removed by the last publish to stay within LauncherRelease::MAX_RELEASES. */
    public protected(set) array $prunedVersions = [];

    /**
     * @param  string[]  $trustedPublicKeys  ECDSA P-256 public keys (base64 SubjectPublicKeyInfo DER). Empty skips the signature check.
     */
    public function __construct(
        #[Config('services.launcher.update_public_keys', [])]
        protected array $trustedPublicKeys = [],
    ) {}

    /**
     * @throws ValidationException
     */
    public function publish(string $zipPath): LauncherRelease
    {
        $this->warnings = [];
        $this->prunedVersions = [];

        $zip = $this->openZip($zipPath);

        try {
            $folder = $this->findReleaseFolder($zip);
            $manifestJson = $this->readSmallFile($zip, $folder.LauncherRelease::MANIFEST_FILE_NAME, static::MAX_MANIFEST_BYTES);
            $signature = $this->readSmallFile($zip, $folder.LauncherRelease::SIGNATURE_FILE_NAME, static::MAX_SIGNATURE_BYTES);

            $manifest = $this->validateManifest($manifestJson);
            $this->validateSignature($manifestJson, $signature);
            $this->collectWarnings($manifest);

            $this->store($zip, $folder, $manifest, $manifestJson, $signature);
        } finally {
            $zip->close();
        }

        $release = LauncherRelease::find($manifest['version']);
        $release->makeCurrent();

        $this->prunedVersions = LauncherRelease::pruneOldReleases()->pluck('version')->all();

        return $release;
    }

    protected function openZip(string $zipPath): ZipArchive
    {
        throw_unless(class_exists(ZipArchive::class), static::invalid('The PHP zip extension is not enabled on this server (extension=zip in php.ini).'));

        $zip = new ZipArchive;
        throw_unless($zip->open($zipPath, ZipArchive::RDONLY) === true, static::invalid('The uploaded file is not a valid zip archive.'));

        return $zip;
    }

    /**
     * The manifest may sit at the zip root or inside a single top-level folder. Returns that folder with a trailing slash, or ''.
     */
    protected function findReleaseFolder(ZipArchive $zip): string
    {
        $folders = $this->entryNames($zip)
            ->filter(fn (string $name) => basename($name) === LauncherRelease::MANIFEST_FILE_NAME)
            ->map(fn (string $name) => dirname($name) === '.' ? '' : dirname($name).'/')
            ->filter(fn (string $folder) => substr_count($folder, '/') <= 1);

        throw_if($folders->isEmpty(), static::invalid('The zip does not contain '.LauncherRelease::MANIFEST_FILE_NAME.'.'));
        throw_if($folders->count() > 1, static::invalid('The zip contains more than one '.LauncherRelease::MANIFEST_FILE_NAME.'.'));

        return $folders->first();
    }

    protected function readSmallFile(ZipArchive $zip, string $name, int $maxBytes): string
    {
        $stat = $zip->statName($name);

        throw_if($stat === false, static::invalid('The zip does not contain '.basename($name).'.'));
        throw_if($stat['size'] > $maxBytes, static::invalid(basename($name).' is larger than allowed.'));

        return $zip->getFromName($name);
    }

    /**
     * @return array{product: string, channel: string, version: string, builds: array<string, array{file: string, size: int, sha256: string}>}
     */
    protected function validateManifest(string $manifestJson): array
    {
        $manifest = json_decode($manifestJson, true);
        throw_unless(is_array($manifest), static::invalid('The manifest is not valid JSON.'));

        $alreadyPublished = LauncherRelease::all()->firstWhere('manifestHash', hash('sha256', $manifestJson));
        throw_if($alreadyPublished !== null, static::invalid("This manifest has already been published as version {$alreadyPublished?->version}."));

        $builds = $manifest['builds'] ?? null;
        throw_if(is_array($builds) && $builds !== [] && array_is_list($builds), static::invalid('The manifest builds must be keyed by framework.'));

        // Framework keys contain dots (net11.0-windows), which the validator would read as nesting, so builds are validated as a list.
        $validator = Validator::make([...$manifest, 'builds' => is_array($builds) ? array_values($builds) : $builds], [
            'product' => ['required', 'string', 'in:'.LauncherRelease::PRODUCT],
            'channel' => ['required', 'string'],
            'version' => [
                'required', 'string', 'regex:'.LauncherRelease::VERSION_PATTERN,
                Rule::notIn(LauncherRelease::all()->pluck('version')),
            ],
            'builds' => ['required', 'array', 'min:1'],
            'builds.*.file' => [
                'required', 'string', 'regex:/^[A-Za-z0-9_+-][A-Za-z0-9._+-]*$/', 'not_regex:/\.\./', 'distinct',
                'not_in:'.LauncherRelease::MANIFEST_FILE_NAME.','.LauncherRelease::SIGNATURE_FILE_NAME,
            ],
            'builds.*.size' => ['required', 'integer', 'min:1'],
            'builds.*.sha256' => ['required', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
        ], [
            'product.in' => 'The manifest product must be "'.LauncherRelease::PRODUCT.'".',
            'version.regex' => 'The manifest version must look like 1.2.3.',
            'version.not_in' => 'Version :input has already been published.',
            'builds.required' => 'The manifest lists no builds.',
            ...collect(['regex', 'not_regex', 'not_in', 'distinct'])
                ->mapWithKeys(fn (string $rule) => ["builds.*.file.{$rule}" => 'Build file ":input" has an invalid file name.'])
                ->all(),
        ]);

        throw_if($validator->fails(), static::invalid($validator->errors()->first()));

        return $manifest;
    }

    protected function validateSignature(string $manifestJson, string $signature): void
    {
        throw_unless(ManifestSignature::isWellFormed($signature), static::invalid('The manifest signature file is malformed.'));

        if ($this->trustedPublicKeys === []) {
            $this->warnings[] = 'The manifest signature was not verified because LAUNCHER_UPDATE_PUBLIC_KEYS is not set. The launcher still verifies it.';

            return;
        }

        throw_unless(
            ManifestSignature::verify($manifestJson, $signature, $this->trustedPublicKeys),
            static::invalid('The manifest signature does not match any trusted key.'),
        );
    }

    /**
     * @param  array{channel: string, version: string}  $manifest
     */
    protected function collectWarnings(array $manifest): void
    {
        if ($manifest['channel'] !== LauncherRelease::STABLE_CHANNEL) {
            $this->warnings[] = "The manifest channel is \"{$manifest['channel']}\". Production launchers only accept \"".LauncherRelease::STABLE_CHANNEL.'".';
        }

        $newestVersion = LauncherRelease::all()->first()?->version;
        if ($newestVersion !== null && version_compare($manifest['version'], $newestVersion, '<')) {
            $this->warnings[] = "Version {$manifest['version']} is older than {$newestVersion}, so launchers already on {$newestVersion} will not update to it.";
        }
    }

    /**
     * @param  array{version: string, builds: array<string, array{file: string, size: int, sha256: string}>}  $manifest
     */
    protected function store(ZipArchive $zip, string $folder, array $manifest, string $manifestJson, string $signature): void
    {
        $disk = LauncherRelease::disk();
        $version = $manifest['version'];

        try {
            foreach ($manifest['builds'] as $build) {
                $entryName = $this->findBuildEntry($zip, $folder, $build);
                $path = LauncherRelease::path($version, $build['file']);

                $disk->writeStream($path, $zip->getStream($entryName));

                throw_unless(
                    $disk->size($path) === $build['size'] && $disk->checksum($path, ['checksum_algo' => 'sha256']) === Str::lower($build['sha256']),
                    static::invalid("{$build['file']} does not match the size or SHA-256 in the manifest."),
                );
            }

            // Stored byte-for-byte: the signature covers the exact manifest bytes. The manifest goes last.
            $disk->put(LauncherRelease::path($version, LauncherRelease::SIGNATURE_FILE_NAME), $signature);
            $disk->put(LauncherRelease::path($version, LauncherRelease::MANIFEST_FILE_NAME), $manifestJson);
        } catch (Throwable $exception) {
            $disk->deleteDirectory(LauncherRelease::path($version));

            throw $exception;
        }
    }

    /**
     * The entry with the manifest's file name, or else the single entry next to the manifest with the build's size and
     * SHA-256 (CI may ship the exes under their versioned release names). The file is stored under the manifest's name.
     *
     * @param  array{file: string, size: int, sha256: string}  $build
     */
    protected function findBuildEntry(ZipArchive $zip, string $folder, array $build): string
    {
        if ($zip->statName($folder.$build['file']) !== false) {
            return $folder.$build['file'];
        }

        $matches = $this->entryNames($zip)
            ->filter(fn (string $name) => str_starts_with($name, $folder) && ! Str::contains(Str::after($name, $folder), '/'))
            ->filter(fn (string $name) => $zip->statName($name)['size'] === $build['size'])
            ->filter(fn (string $name) => hash_equals(Str::lower($build['sha256']), hash('sha256', $zip->getFromName($name))));

        throw_unless($matches->count() === 1, static::invalid("The zip does not contain {$build['file']}."));

        return $matches->first();
    }

    /**
     * @return Collection<int, string>
     */
    protected function entryNames(ZipArchive $zip): Collection
    {
        return Collection::times($zip->numFiles, fn (int $number) => str_replace('\\', '/', (string) $zip->getNameIndex($number - 1)));
    }

    protected static function invalid(string $message): ValidationException
    {
        return ValidationException::withMessages(['release' => $message]);
    }
}
