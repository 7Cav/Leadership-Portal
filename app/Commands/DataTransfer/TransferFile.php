<?php

namespace App\Commands\DataTransfer;

use Closure;
use Generator;
use RuntimeException;

/**
 * The data transfer file: a stream of JSON lines (one record per line), gzip-compressed and then encrypted with a key
 * derived from a passphrase (Argon2id, then XChaCha20-Poly1305 in libsodium's secret stream, so a cut or altered file
 * is refused, never half read). Written and read one piece at a time: neither side holds the whole file in memory.
 *
 * Layout: the magic `LPDT1`, the salt, the stream header, then frames of a 4-byte big-endian length and a sealed
 * message. The last frame carries the stream's final tag.
 */
final class TransferFile
{
    public const MAGIC = 'LPDT1';

    public const MIN_PASSPHRASE = 12;

    /** Plain bytes gathered before a frame is sealed. */
    private const FRAME = 1048576;

    /** @var resource */
    private $out;

    private string $state;

    private \DeflateContext $deflate;

    private string $pending = '';

    private bool $closed = false;

    /** @param resource $out */
    private function __construct($out, string $key)
    {
        $this->out = $out;
        [$this->state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        $this->deflate = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        $this->raw($header);
        sodium_memzero($key);
    }

    /**
     * Start a file on `$out` (a writable stream, e.g. php://output or a file).
     *
     * @param  resource  $out
     */
    public static function writer($out, #[\SensitiveParameter] string $passphrase): self
    {
        self::assertPassphrase($passphrase);
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        fwrite($out, self::MAGIC.$salt);

        return new self($out, self::key($passphrase, $salt));
    }

    /** One record, as one JSON line. */
    public function write(array $record): void
    {
        $this->pending .= deflate_add($this->deflate, json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n", ZLIB_NO_FLUSH);

        while (strlen($this->pending) >= self::FRAME) {
            $this->seal(substr($this->pending, 0, self::FRAME), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            $this->pending = substr($this->pending, self::FRAME);
        }
    }

    /** Seal the last frame. The file is incomplete, and refused on read, until this runs. */
    public function close(): void
    {
        if ($this->closed) {
            return;
        }
        $this->pending .= deflate_add($this->deflate, '', ZLIB_FINISH);
        $this->seal($this->pending, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        $this->pending = '';
        $this->closed = true;
        fflush($this->out);
    }

    /**
     * Every record of the file at `$path`, in order. Throws {@see DataTransferException} on a wrong passphrase, a file
     * that is not a transfer file, or one that was cut short or altered.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public static function read(string $path, #[\SensitiveParameter] string $passphrase, ?Closure $progress = null): Generator
    {
        $in = @fopen($path, 'rb');
        if ($in === false) {
            throw DataTransferException::unreadable();
        }

        try {
            $magic = fread($in, strlen(self::MAGIC));
            if ($magic !== self::MAGIC) {
                throw DataTransferException::notATransferFile();
            }
            $salt = self::exactly($in, SODIUM_CRYPTO_PWHASH_SALTBYTES);
            $header = self::exactly($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            $key = self::key($passphrase, $salt);
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
            sodium_memzero($key);
            $inflate = inflate_init(ZLIB_ENCODING_GZIP);
            $buffer = '';
            $final = false;
            $first = true;

            while (! $final) {
                $length = fread($in, 4);
                if ($length === '' || $length === false) {
                    throw DataTransferException::cutShort();
                }
                if (strlen($length) !== 4) {
                    throw DataTransferException::cutShort();
                }
                $sealed = self::exactly($in, unpack('N', $length)[1]);
                $opened = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $sealed);
                if ($opened === false) {
                    throw $first ? DataTransferException::wrongPassphrase() : DataTransferException::altered();
                }
                $first = false;
                [$plain, $tag] = $opened;
                $final = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
                $inflated = inflate_add($inflate, $plain, $final ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
                if ($inflated === false) {
                    throw DataTransferException::altered();
                }
                $buffer .= $inflated;

                while (($newline = strpos($buffer, "\n")) !== false) {
                    $line = substr($buffer, 0, $newline);
                    $buffer = substr($buffer, $newline + 1);
                    yield json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                }
                if ($progress !== null) {
                    $progress(ftell($in));
                }
            }

            if (fread($in, 1) !== '' || $buffer !== '') {
                throw DataTransferException::altered();
            }
        } finally {
            fclose($in);
        }
    }

    public static function assertPassphrase(#[\SensitiveParameter] string $passphrase): void
    {
        if (mb_strlen($passphrase) < self::MIN_PASSPHRASE) {
            throw DataTransferException::shortPassphrase();
        }
    }

    private function seal(string $plain, int $tag): void
    {
        $sealed = sodium_crypto_secretstream_xchacha20poly1305_push($this->state, $plain, '', $tag);
        $this->raw(pack('N', strlen($sealed)).$sealed);
    }

    private function raw(string $bytes): void
    {
        if (fwrite($this->out, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Could not write the data transfer file.');
        }
    }

    private static function key(#[\SensitiveParameter] string $passphrase, string $salt): string
    {
        return sodium_crypto_pwhash(
            SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES,
            $passphrase,
            $salt,
            SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE,
            SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE,
            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13,
        );
    }

    /** @param resource $in */
    private static function exactly($in, int $length): string
    {
        $bytes = '';
        while (strlen($bytes) < $length && ! feof($in)) {
            $chunk = fread($in, $length - strlen($bytes));
            if ($chunk === false) {
                break;
            }
            $bytes .= $chunk;
        }
        if (strlen($bytes) !== $length) {
            throw DataTransferException::cutShort();
        }

        return $bytes;
    }
}
