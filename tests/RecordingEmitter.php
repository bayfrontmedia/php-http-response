<?php

declare(strict_types=1);

namespace Bayfront\HttpResponse\Tests;

use Bayfront\HttpResponse\Emitter\EmitterInterface;

/**
 * Records what a response sends, for assertions.
 */
final class RecordingEmitter implements EmitterInterface
{

    public ?string $sent_at = null;

    public ?int $status = null;

    /** @var list<string> */
    public array $removed = [];

    /** @var list<array{string, bool}> */
    public array $headers = [];

    public ?string $body = null;

    public ?string $file = null;

    public function headersSentAt(): ?string
    {
        return $this->sent_at;
    }

    public function status(int $code): void
    {
        $this->status = $code;
    }

    public function removeHeader(string $name): void
    {
        $this->removed[] = $name;
    }

    public function header(string $line, bool $replace): void
    {
        $this->headers[] = [$line, $replace];
    }

    public function body(string $body): void
    {
        $this->body = $body;
    }

    public function file(string $path): void
    {
        $this->file = $path;
    }

}
