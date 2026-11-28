<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

/**
 * A stream wrapper that accepts only as many bytes as the number after the
 * `shortwrite://` scheme, and then writes nothing, standing in for a full
 * disk, a closed pipe, and other sinks that stop accepting data partway.
 */
class ShortWriteStream
{
    public const SCHEME = 'shortwrite';

    public static function register() : void
    {
        if (! in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, self::class);
        }
    }

    /**
     * @var null|resource
     */
    public mixed $context = null;

    protected int $room = 0;

    public function stream_open(
        string $path,
        string $mode,
        int $options,
        ?string &$openedPath,
    ) : bool
    {
        $this->room = (int) substr($path, strlen(self::SCHEME . '://'));
        return true;
    }

    public function stream_write(string $data) : int
    {
        $bytes = min($this->room, strlen($data));
        $this->room -= $bytes;
        return $bytes;
    }
}
