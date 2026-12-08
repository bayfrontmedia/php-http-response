<?php

namespace Bayfront\HttpResponse\Tests;

use Bayfront\HttpResponse\Exceptions\HttpResponseException;
use Bayfront\HttpResponse\Exceptions\InvalidFileException;
use Bayfront\HttpResponse\Exceptions\InvalidUrlException;
use Bayfront\HttpResponse\InvalidStatusCodeException;
use Bayfront\HttpResponse\Response;
use Exception;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Tests which send a response call header(), which fails once PHPUnit has started output,
 * so they run in a separate process.
 */
class ResponseTest extends TestCase
{

    private Response $response;

    /** @var list<string> */
    private array $temp_files = [];

    protected function setUp(): void
    {
        $this->response = new Response();
    }

    protected function tearDown(): void
    {

        foreach ($this->temp_files as $file) {
            @unlink($file);
        }

    }

    private function tempFile(string $contents): string
    {

        $path = tempnam(sys_get_temp_dir(), 'http-response-test');
        $this->assertIsString($path);
        file_put_contents($path, $contents);
        $this->temp_files[] = $path;

        return $path;

    }

    // -------------------- Status code --------------------

    public function testDefaultStatusCode(): void
    {

        $this->assertSame([
            'code' => 200,
            'phrase' => 'OK'
        ], $this->response->getStatusCode());

        $this->assertSame('OK', $this->response->getReasonPhrase());

    }

    public function testSetStatusCode(): void
    {

        $this->assertSame([
            'code' => 429,
            'phrase' => 'Too Many Requests'
        ], $this->response->setStatusCode(429)->getStatusCode());

        $this->assertSame('Too Many Requests', $this->response->getReasonPhrase());

    }

    public function testResetContentAndPartialContentPhrases(): void
    {
        $this->assertSame('Reset Content', $this->response->setStatusCode(205)->getReasonPhrase());
        $this->assertSame('Partial Content', $this->response->setStatusCode(206)->getReasonPhrase());
    }

    /**
     * @dataProvider invalidStatusCodeProvider
     */
    public function testInvalidStatusCodeThrows(int $code): void
    {

        try {
            $this->response->setStatusCode($code);
            $this->fail('Expected exception was not thrown');
        } catch (InvalidStatusCodeException $e) {
            $this->assertSame(InvalidStatusCodeException::class, get_class($e));
            $this->assertSame('Unable to set status code: invalid status code', $e->getMessage());
        }

        $this->assertSame(200, $this->response->getStatusCode()['code']);

    }

    /**
     * @return array<string, array{int}>
     */
    public function invalidStatusCodeProvider(): array
    {
        return [
            'zero' => [0],
            'too low' => [99],
            'unlisted' => [209],
            'too high' => [600]
        ];
    }

    public function testExceptionsExtendBaseException(): void
    {
        $this->assertInstanceOf(Exception::class, new InvalidStatusCodeException());
        $this->assertInstanceOf(HttpResponseException::class, new InvalidStatusCodeException());
        $this->assertInstanceOf(HttpResponseException::class, new InvalidUrlException());
        $this->assertInstanceOf(HttpResponseException::class, new InvalidFileException());
    }

    // -------------------- Headers --------------------

    public function testSetHeaders(): void
    {

        $this->response->setHeaders([
            'X-Rate-Limit-Limit' => 100,
            'X-Rate-Limit-Remaining' => 99
        ])->setHeaders([
            'X-Rate-Limit-Remaining' => 98
        ]);

        $this->assertSame([
            'X-Rate-Limit-Limit' => 100,
            'X-Rate-Limit-Remaining' => 98
        ], $this->response->getHeaders());

    }

    public function testHeaderNamesKeepTheirCase(): void
    {

        $this->response->setHeaders([
            'content-type' => 'text/plain',
            'Content-Type' => 'text/html'
        ]);

        $this->assertSame([
            'content-type' => 'text/plain',
            'Content-Type' => 'text/html'
        ], $this->response->getHeaders());

    }

    public function testHasHeader(): void
    {

        $this->response->setHeaders([
            'Content-Type' => 'text/html'
        ]);

        $this->assertTrue($this->response->hasHeader('Content-Type'));
        $this->assertTrue($this->response->hasHeader('content-type'));
        $this->assertFalse($this->response->hasHeader('X-Missing'));

    }

    public function testGetHeader(): void
    {

        $this->response->setHeaders([
            'X-Rate-Limit-Remaining' => 99
        ]);

        $this->assertSame(99, $this->response->getHeader('x-rate-limit-remaining'));
        $this->assertNull($this->response->getHeader('X-Missing'));

    }

    public function testGetHeaderReturnsLastValueSet(): void
    {

        $this->response->setHeaders([
            'content-type' => 'text/plain',
            'Content-Type' => 'text/html'
        ]);

        $this->assertSame('text/html', $this->response->getHeader('CONTENT-TYPE'));

    }

    // -------------------- Body --------------------

    public function testBody(): void
    {
        $this->assertSame('', $this->response->getBody());
        $this->assertSame('Body', $this->response->setBody('Body')->getBody());
    }

    public function testReset(): void
    {

        $this->response->setStatusCode(404)
            ->setHeaders(['X-Test' => 'value'])
            ->setBody('Not found')
            ->reset();

        $this->assertSame(200, $this->response->getStatusCode()['code']);
        $this->assertSame([], $this->response->getHeaders());
        $this->assertSame('', $this->response->getBody());

    }

    // -------------------- Response --------------------

    public function testIsNotSentByDefault(): void
    {
        $this->assertFalse($this->response->isSent());
    }

    /**
     * @runInSeparateProcess
     */
    public function testSend(): void
    {

        $this->expectOutputString('Body');

        $this->response->setHeaders(['X-Test' => 'value'])->setBody('Body')->send();

        $this->assertTrue($this->response->isSent());

    }

    /**
     * @runInSeparateProcess
     */
    public function testSendWithoutBody(): void
    {

        $this->expectOutputString('');

        $this->response->setStatusCode(204)->send();

        $this->assertTrue($this->response->isSent());

    }

    /**
     * @runInSeparateProcess
     */
    public function testSendJson(): void
    {

        $this->expectOutputString('{"status":"OK","html":"<b>"}');

        $this->response->sendJson([
            'status' => 'OK',
            'html' => '<b>'
        ]);

        $this->assertSame('application/json', $this->response->getHeader('Content-Type'));
        $this->assertTrue($this->response->isSent());

    }

    /**
     * Previously, a value which could not be encoded sent an empty body without throwing.
     *
     * @runInSeparateProcess
     */
    public function testSendJsonWithUnencodableValueSendsEmptyBody(): void
    {

        $this->expectOutputString('');

        $this->response->sendJson(['invalid' => "\xB1\x31"]);

        $this->assertSame('', $this->response->getBody());

    }

    /**
     * @runInSeparateProcess
     */
    public function testSendFile(): void
    {

        $path = $this->tempFile('a,b,c');

        $this->expectOutputString('a,b,c');

        $this->response->setBody('Ignored')->sendFile($path, 'report.csv', 'text/csv');

        $this->assertSame('text/csv', $this->response->getHeader('Content-Type'));
        $this->assertSame('5', $this->response->getHeader('Content-Length'));
        $this->assertSame('attachment; filename="report.csv"', $this->response->getHeader('Content-Disposition'));
        $this->assertSame('nosniff', $this->response->getHeader('X-Content-Type-Options'));
        $this->assertSame('', $this->response->getBody());
        $this->assertTrue($this->response->isSent());

    }

    /**
     * @runInSeparateProcess
     */
    public function testSendFileDefaults(): void
    {

        $path = $this->tempFile('data');

        $this->expectOutputString('data');

        $this->response->sendFile($path);

        $this->assertSame('application/octet-stream', $this->response->getHeader('Content-Type'));
        $this->assertSame('attachment; filename="' . basename($path) . '"', $this->response->getHeader('Content-Disposition'));

    }

    /**
     * @runInSeparateProcess
     */
    public function testSendFileInlineWithNonAsciiFilename(): void
    {

        $path = $this->tempFile('data');

        $this->expectOutputString('data');

        $this->response->sendFile($path, 'résumé "1".pdf', 'application/pdf', true);

        $this->assertSame(
            'inline; filename="r__sum__ _1_.pdf"; filename*=UTF-8\'\'r%C3%A9sum%C3%A9%20%221%22.pdf',
            $this->response->getHeader('Content-Disposition')
        );

    }

    public function testSendFileThrowsIfFileDoesNotExist(): void
    {

        try {
            $this->response->sendFile(sys_get_temp_dir() . '/does-not-exist-' . uniqid());
            $this->fail('Expected exception was not thrown');
        } catch (InvalidFileException) {
            $this->assertFalse($this->response->isSent());
            $this->assertSame([], $this->response->getHeaders());
        }

    }

    public function testSendFileThrowsIfPathIsDirectory(): void
    {
        $this->expectException(InvalidFileException::class);
        $this->response->sendFile(sys_get_temp_dir());
    }

    // -------------------- Redirect --------------------

    /**
     * @dataProvider invalidRedirectStatusCodeProvider
     */
    public function testRedirectInvalidStatusCodeThrows(int $code): void
    {

        try {
            $this->response->redirect('/', $code);
            $this->fail('Expected exception was not thrown');
        } catch (InvalidStatusCodeException $e) {
            $this->assertSame(InvalidStatusCodeException::class, get_class($e));
            $this->assertFalse($this->response->isSent());
        }

    }

    /**
     * @return array<string, array{int}>
     */
    public function invalidRedirectStatusCodeProvider(): array
    {
        return [
            'success' => [200],
            'top of 2xx' => [299],
            'client error' => [400]
        ];
    }

    /**
     * @dataProvider unsafeRedirectUrlProvider
     */
    public function testSafeRedirectRejectsUnsafeUrls(string $url): void
    {

        try {
            $this->response->safeRedirect($url, ['www.example.com']);
            $this->fail('Expected exception was not thrown');
        } catch (InvalidUrlException) {
            $this->assertFalse($this->response->isSent());
        }

    }

    /**
     * @return array<string, array{string}>
     */
    public function unsafeRedirectUrlProvider(): array
    {
        return [
            'empty' => [''],
            'protocol-relative' => ['//evil.com'],
            'backslash' => ['/\\evil.com'],
            'leading backslashes' => ['\\\\evil.com'],
            'tab' => ["/\t/evil.com"],
            'leading space' => [' https://www.example.com'],
            'other host' => ['https://evil.com'],
            'subdomain of allowed host' => ['https://evil.www.example.com'],
            'allowed host as subdomain' => ['https://www.example.com.evil.com'],
            'userinfo' => ['https://www.example.com@evil.com'],
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html,hi'],
            'ftp' => ['ftp://www.example.com/'],
            'relative without slash' => ['evil.com'],
            'no host' => ['https:///path']
        ];
    }

    public function testSafeRedirectChecksUrlBeforeStatusCode(): void
    {
        $this->expectException(InvalidUrlException::class);
        $this->response->safeRedirect('//evil.com', [], 200);
    }

    public function testSafeRedirectWithInvalidStatusCodeThrows(): void
    {
        $this->expectException(InvalidStatusCodeException::class);
        $this->response->safeRedirect('/path', [], 200);
    }

    /**
     * Safe URLs redirect, which exits, so the check itself is tested.
     *
     * @dataProvider safeRedirectUrlProvider
     */
    public function testSafeRedirectAllowsSafeUrls(string $url): void
    {

        $method = new ReflectionMethod(Response::class, '_isSafeRedirectUrl');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true); // Required before PHP 8.1, deprecated since PHP 8.5
        }

        $this->assertTrue($method->invoke($this->response, $url, ['www.example.com']));

    }

    /**
     * @return array<string, array{string}>
     */
    public function safeRedirectUrlProvider(): array
    {
        return [
            'root' => ['/'],
            'path' => ['/path?query=1#fragment'],
            'allowed host' => ['https://www.example.com/path'],
            'allowed host, http' => ['http://www.example.com'],
            'allowed host, different case' => ['HTTPS://WWW.EXAMPLE.COM/']
        ];
    }

}
