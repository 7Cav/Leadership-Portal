<?php

namespace App\Commands\DataTransfer;

use RuntimeException;

/** A data transfer refused before anything changed. The message is shown to the Admin as is. */
final class DataTransferException extends RuntimeException
{
    public static function off(): self
    {
        return new self('Data transfer options are off. Turn them on first.');
    }

    public static function shortPassphrase(): self
    {
        return new self('Use a passphrase of at least '.TransferFile::MIN_PASSPHRASE.' characters.');
    }

    public static function unreadable(): self
    {
        return new self('The uploaded file could not be read. Upload it again.');
    }

    public static function notATransferFile(): self
    {
        return new self('That is not a portal data transfer file.');
    }

    public static function wrongPassphrase(): self
    {
        return new self('The passphrase does not open this file.');
    }

    public static function cutShort(): self
    {
        return new self('The file is incomplete. Download the export again and upload the whole file.');
    }

    public static function altered(): self
    {
        return new self('The file was changed or damaged after it was exported. Download the export again.');
    }

    public static function malformed(string $what): self
    {
        return new self("The file is not a complete export ({$what}).");
    }

    /** @param list<string> $missingHere */
    public static function newerSource(array $missingHere): self
    {
        return new self('The exporting portal runs a newer release than this one ('.count($missingHere).' database changes this portal does not have yet). Update this portal to the same release first.');
    }

    /** @param list<string> $missingThere */
    public static function olderSource(array $missingThere): self
    {
        return new self('The exporting portal runs an older release than this one ('.count($missingThere).' database changes it does not have yet). Update it to the same release and export again.');
    }

    public static function busy(): self
    {
        return new self('An import is already running. Wait for it to finish.');
    }

    public static function confirmation(string $host): self
    {
        return new self("Type {$host} to confirm.");
    }

    public static function noUpload(): self
    {
        return new self('Upload an export file first.');
    }
}
