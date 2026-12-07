<?php

declare(strict_types=1);

namespace Bayfront\HttpResponse\Emitter;

/**
 * Sends responses using PHP's native header functions and output.
 */
final class NativeEmitter implements EmitterInterface
{

    public function headersSentAt(): ?string
    {

        if (headers_sent($file, $line)) {
            return $file . ':' . $line;
        }

        return null;

    }

    public function status(int $code): void
    {
        http_response_code($code);
    }

    public function removeHeader(string $name): void
    {
        header_remove($name);
    }

    public function header(string $line, bool $replace): void
    {
        header($line, $replace);
    }

    public function body(string $body): void
    {
        echo $body;
    }

    public function file(string $path): void
    {
        readfile($path);
    }

}
