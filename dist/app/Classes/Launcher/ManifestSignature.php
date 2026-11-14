<?php

namespace App\Classes\Launcher;

/**
 * launcher-manifest.json.sig: base64 text of an IEEE P1363 (r||s, 64 bytes) ECDSA P-256 / SHA-256 signature over the
 * exact manifest bytes. Same format the launcher's ManifestVerifier checks.
 */
class ManifestSignature
{
    const SIGNATURE_BYTES = 64;

    public static function isWellFormed(string $signatureFile): bool
    {
        $signature = base64_decode(trim($signatureFile), true);

        return $signature !== false && strlen($signature) === static::SIGNATURE_BYTES;
    }

    /**
     * @param  string[]  $publicKeys  Base64 SubjectPublicKeyInfo DER, as in the launcher's SigningKeys.
     */
    public static function verify(string $manifest, string $signatureFile, array $publicKeys): bool
    {
        if (! static::isWellFormed($signatureFile)) {
            return false;
        }

        $derSignature = static::toDer(base64_decode(trim($signatureFile)));

        return collect($publicKeys)->contains(function (string $publicKey) use ($manifest, $derSignature) {
            $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(trim($publicKey), 64, "\n")."-----END PUBLIC KEY-----\n";

            return @openssl_verify($manifest, $derSignature, $pem, OPENSSL_ALGO_SHA256) === 1;
        });
    }

    /**
     * openssl_verify() expects the DER encoding: SEQUENCE { INTEGER r, INTEGER s }.
     */
    protected static function toDer(string $signature): string
    {
        $encodeInteger = function (string $bytes): string {
            $bytes = ltrim($bytes, "\x00");

            if ($bytes === '' || ord($bytes[0]) & 0x80) {
                $bytes = "\x00".$bytes;
            }

            return "\x02".chr(strlen($bytes)).$bytes;
        };

        $half = intdiv(strlen($signature), 2);
        $sequence = $encodeInteger(substr($signature, 0, $half)).$encodeInteger(substr($signature, $half));

        return "\x30".chr(strlen($sequence)).$sequence;
    }
}
