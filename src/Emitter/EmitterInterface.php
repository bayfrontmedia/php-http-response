<?php

declare(strict_types=1);

namespace Bayfront\HttpResponse\Emitter;

/**
 * Writes a response to the client.
 *
 * Implement this to send responses in runtimes which do not use PHP's
 * native header functions and output, or to record responses in tests.
 */
interface EmitterInterface
{

    /**
     * Returns where output started ("file:line") if headers have already been sent, or null.
     *
     * @return string|null
     */
    public function headersSentAt(): ?string;

    /**
     * Sets the response status code.
     *
     * @param int $code
     * @return void
     */
    public function status(int $code): void;

    /**
     * Removes a previously set header.
     *
     * @param string $name
     * @return void
     */
    public function removeHeader(string $name): void;

    /**
     * Sets a header line ("Name: value").
     *
     * @param string $line
     * @param bool $replace (Replace an existing header with the same name)
     * @return void
     */
    public function header(string $line, bool $replace): void;

    /**
     * Writes the response body.
     *
     * @param string $body
     * @return void
     */
    public function body(string $body): void;

    /**
     * Writes the contents of a file as the response body, without loading it into memory.
     *
     * @param string $path
     * @return void
     */
    public function file(string $path): void;

}
