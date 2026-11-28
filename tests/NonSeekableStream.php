<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

/**
 * A stream wrapper whose stream_seek() always fails, standing in for pipes,
 * sockets, and other resources that cannot seek. It serves the text after
 * the `nonseekable://` scheme.
 */
class NonSeekableStream
{
    public const SCHEME = 'nonseekable';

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

    protected string $data = '';

    protected int $position = 0;

    public function stream_open(
        string $path,
        string $mode,
        int $options,
        ?string &$openedPath,
    ) : bool
    {
        $this->data = substr($path, strlen(self::SCHEME . '://'));
        return true;
    }

    public function stream_read(int $count) : string
    {
        $chunk = substr($this->data, $this->position, $count);
        $this->position += strlen($chunk);
        return $chunk;
    }

    public function stream_eof() : bool
    {
        return $this->position >= strlen($this->data);
    }

    public function stream_seek(int $offset, int $whence) : bool
    {
        return false;
    }

    public function stream_tell() : int
    {
        return $this->position;
    }

    /**
     * @return false
     */
    public function stream_stat() : bool
    {
        return false;
    }
}
