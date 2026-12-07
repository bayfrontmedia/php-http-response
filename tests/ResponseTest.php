<?php

declare(strict_types=1);

namespace Bayfront\HttpResponse\Tests;

use Bayfront\HttpResponse\Exceptions\HeadersSentException;
use Bayfront\HttpResponse\Exceptions\InvalidFileException;
use Bayfront\HttpResponse\Exceptions\InvalidHeaderException;
use Bayfront\HttpResponse\Exceptions\InvalidStatusCodeException;
use Bayfront\HttpResponse\Exceptions\InvalidUrlException;
use Bayfront\HttpResponse\Exceptions\ResponseSentException;
use Bayfront\HttpResponse\Response;
use JsonException;
use JsonSerializable;
use Nyholm\Psr7\Response as PsrResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{

    private RecordingEmitter $emitter;

    private Response $response;

    protected function setUp(): void
    {
        unset($_SERVER['REQUEST_METHOD']);
        $this->emitter = new RecordingEmitter();
        $this->response = new Response($this->emitter);
    }

    /** @var list<string> */
    private array $temp_files = [];

    protected function tearDown(): void
    {

        unset($_SERVER['REQUEST_METHOD']);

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
        $this->assertSame(200, $this->response->getStatusCode());
        $this->assertSame('OK', $this->response->getReasonPhrase());
    }

    public function testResetContentAndPartialContentPhrases(): void
    {
        $this->assertSame('Reset Content', $this->response->setStatusCode(205)->getReasonPhrase());
        $this->assertSame('Partial Content', $this->response->setStatusCode(206)->getReasonPhrase());
    }

    public function testUnregisteredStatusCodeHasEmptyPhrase(): void
    {
        $this->assertSame('', $this->response->setStatusCode(599)->getReasonPhrase());
        $this->assertSame(599, $this->response->getStatusCode());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidStatusCodes(): array
    {
        return ['zero' => [0], 'too low' => [99], 'too high' => [600]];
    }

    #[DataProvider('invalidStatusCodes')]
    public function testInvalidStatusCodeThrows(int $code): void
    {
        $this->expectException(InvalidStatusCodeException::class);
        $this->response->setStatusCode($code);
    }

    // -------------------- Headers --------------------

    public function testHeaderNamesAreCaseInsensitive(): void
    {
        $this->response->setHeaders(['content-type' => 'text/plain'])
            ->setHeaders(['Content-Type' => 'text/html']);

        $this->assertSame(['Content-Type' => ['text/html']], $this->response->getHeaders());
    }

    public function testMultipleHeaderValues(): void
    {
        $this->response->setHeaders(['Set-Cookie' => ['a=1', 'b=2']])->send();

        $this->assertSame([['Set-Cookie: a=1', true], ['Set-Cookie: b=2', false]], $this->emitter->headers);
    }

    /**
     * @return array<string, array{array<mixed>}>
     */
    public static function invalidHeaders(): array
    {
        return [
            'CRLF in value' => [['X-Test' => "a\r\nSet-Cookie: x=1"]],
            'LF in value' => [['X-Test' => "a\nb"]],
            'NUL in value' => [['X-Test' => "a\0b"]],
            'CRLF in array value' => [['X-Test' => ['ok', "a\r\nb"]]],
            'empty array value' => [['X-Test' => []]],
            'non-string value' => [['X-Test' => 1]],
            'colon in name' => [['X-Test: y' => 'a']],
            'space in name' => [['X Test' => 'a']],
            'empty name' => [['' => 'a']],
            'integer name' => [['a']],
        ];
    }

    /**
     * @param array<mixed> $headers
     */
    #[DataProvider('invalidHeaders')]
    public function testInvalidHeadersThrow(array $headers): void
    {
        $this->expectException(InvalidHeaderException::class);
        /** @phpstan-ignore argument.type */
        $this->response->setHeaders($headers);
    }

    public function testInvalidHeaderSetsNoHeaders(): void
    {

        $this->response->setHeaders(['X-Existing' => 'a']);

        try {
            $this->response->setHeaders(['X-Existing' => 'b', 'X-New' => 'c', 'X-Bad' => "x\n"]);
            $this->fail('Expected InvalidHeaderException');
        } catch (InvalidHeaderException) {
            $this->assertSame(['X-Existing' => ['a']], $this->response->getHeaders());
        }

    }

    public function testRemoveHeadersAccumulatesAcrossCalls(): void
    {
        $this->response->removeHeaders(['X-Powered-By'])
            ->removeHeaders(['Server'])
            ->removeHeaders(['x-powered-by'])
            ->send();

        $this->assertSame(['x-powered-by', 'Server'], $this->emitter->removed);
    }

    public function testRemoveHeadersRejectsInvalidNames(): void
    {
        $this->expectException(InvalidHeaderException::class);
        $this->response->removeHeaders(["X-Test\r\n"]);
    }

    public function testResetClearsEverything(): void
    {
        $this->response->setStatusCode(404)
            ->setHeaders(['X-Test' => 'a'])
            ->removeHeaders(['X-Powered-By'])
            ->setBody('body')
            ->reset()
            ->send();

        $this->assertSame(200, $this->emitter->status);
        $this->assertSame([], $this->emitter->headers);
        $this->assertSame([], $this->emitter->removed);
        $this->assertNull($this->emitter->body);
    }

    // -------------------- Send --------------------

    public function testSend(): void
    {
        $this->response->setStatusCode(201)
            ->setHeaders(['X-Test' => 'a'])
            ->setBody('hello')
            ->send();

        $this->assertSame(201, $this->emitter->status);
        $this->assertSame([['X-Test: a', true]], $this->emitter->headers);
        $this->assertSame('hello', $this->emitter->body);
    }

    public function testSendThrowsWhenHeadersAlreadySent(): void
    {
        $this->emitter->sent_at = 'index.php:10';

        $this->expectException(HeadersSentException::class);
        $this->expectExceptionMessage('index.php:10');

        $this->response->send();
    }

    /**
     * @return array<string, array{int}>
     */
    public static function bodylessStatusCodes(): array
    {
        return ['status 100' => [100], 'status 103' => [103], 'status 204' => [204], 'status 304' => [304]];
    }

    #[DataProvider('bodylessStatusCodes')]
    public function testBodyIsNotSentForBodylessStatusCodes(int $code): void
    {
        $this->response->setStatusCode($code)->setBody('body')->send();
        $this->assertNull($this->emitter->body);
    }

    public function testBodyIsNotSentForHeadRequests(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'HEAD';

        $this->response->setBody('body')->send();

        $this->assertNull($this->emitter->body);
    }

    public function testNativeEmitterEchoesBody(): void
    {
        $this->expectOutputString('hello');
        (new Response())->setBody('hello')->send();
    }

    // -------------------- JSON --------------------

    public function testSendJson(): void
    {
        $this->response->sendJson(['tag' => '<b>&</b>']);

        $this->assertSame([['Content-Type: application/json; charset=utf-8', true]], $this->emitter->headers);
        $this->assertSame('{"tag":"' . '\\u003Cb\\u003E\\u0026\\u003C\\/b\\u003E' . '"}', $this->emitter->body);
    }

    public function testSendJsonCustomFlags(): void
    {
        $this->response->sendJson(['url' => 'a/b'], JSON_UNESCAPED_SLASHES);
        $this->assertSame('{"url":"a/b"}', $this->emitter->body);
    }

    public function testSendJsonAcceptsJsonSerializable(): void
    {
        $this->response->sendJson(new class implements JsonSerializable {
            public function jsonSerialize(): mixed
            {
                return ['a' => 1];
            }
        });

        $this->assertSame('{"a":1}', $this->emitter->body);
    }

    public function testSendJsonThrowsOnEncodingError(): void
    {
        $this->expectException(JsonException::class);
        $this->response->sendJson(['bad' => "\xB1\x31"]);
    }

    public function testSendJsonEncodingErrorLeavesResponseUnchanged(): void
    {

        $this->response->setHeaders(['Content-Type' => 'text/html'])->setBody('body');

        try {
            $this->response->sendJson(['bad' => "\xB1\x31"]);
            $this->fail('Expected JsonException');
        } catch (JsonException) {
            $this->assertSame(['Content-Type' => ['text/html']], $this->response->getHeaders());
            $this->assertSame('body', $this->response->getBody());
            $this->assertFalse($this->response->isSent());
        }

    }

    // -------------------- Redirect --------------------

    public function testRedirectKeepsHeadersAndClearsBody(): void
    {
        $this->response->setHeaders(['Set-Cookie' => 'session=1'])
            ->setBody('body')
            ->redirect('/login', 303);

        $this->assertSame(303, $this->emitter->status);
        $this->assertSame([['Set-Cookie: session=1', true], ['Location: /login', true]], $this->emitter->headers);
        $this->assertNull($this->emitter->body);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function redirectStatusCodes(): array
    {
        return ['status 301' => [301], 'status 302' => [302], 'status 303' => [303], 'status 307' => [307], 'status 308' => [308]];
    }

    #[DataProvider('redirectStatusCodes')]
    public function testRedirectAcceptsRedirectStatus(int $status): void
    {
        $this->response->redirect('/login', $status);
        $this->assertSame($status, $this->emitter->status);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function nonRedirectStatusCodes(): array
    {
        return [
            'status 200' => [200],
            'status 300' => [300],
            'status 304' => [304],
            'status 305' => [305],
            'status 306' => [306],
            'status 399' => [399],
        ];
    }

    #[DataProvider('nonRedirectStatusCodes')]
    public function testRedirectRejectsNonRedirectStatus(int $status): void
    {

        try {
            $this->response->redirect('/login', $status);
            $this->fail('Expected InvalidStatusCodeException');
        } catch (InvalidStatusCodeException) {
            $this->assertFalse($this->response->isSent());
            $this->assertSame([], $this->response->getHeaders());
        }

    }

    public function testRedirectRejectsHeaderInjection(): void
    {
        $this->expectException(InvalidHeaderException::class);
        $this->response->redirect("/login\r\nSet-Cookie: x=1");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function safeUrls(): array
    {
        return [
            'root' => ['/'],
            'path' => ['/account?tab=1#top'],
            'allowed host' => ['https://example.com/account'],
            'allowed host uppercase' => ['HTTP://EXAMPLE.COM'],
        ];
    }

    #[DataProvider('safeUrls')]
    public function testSafeRedirectAllowsSafeUrls(string $url): void
    {
        $this->response->safeRedirect($url, ['example.com']);
        $this->assertSame([['Location: ' . $url, true]], $this->emitter->headers);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'empty' => [''],
            'protocol relative' => ['//evil.com'],
            'backslash' => ['/\\evil.com'],
            'tab' => ["/\t/evil.com"],
            'other host' => ['https://evil.com'],
            'userinfo trick' => ['https://example.com@evil.com'],
            'subdomain' => ['https://example.com.evil.com'],
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html,x'],
            'relative without slash' => ['account'],
        ];
    }

    #[DataProvider('unsafeUrls')]
    public function testSafeRedirectRejectsUnsafeUrls(string $url): void
    {
        $this->expectException(InvalidUrlException::class);
        $this->response->safeRedirect($url, ['example.com']);
    }

    // -------------------- Single headers --------------------

    public function testHasHeaderAndGetHeaderAreCaseInsensitive(): void
    {

        $this->response->setHeaders(['Set-Cookie' => ['a=1', 'b=2']]);

        $this->assertTrue($this->response->hasHeader('set-cookie'));
        $this->assertSame(['a=1', 'b=2'], $this->response->getHeader('SET-COOKIE'));

    }

    public function testMissingHeader(): void
    {
        $this->assertFalse($this->response->hasHeader('X-Missing'));
        $this->assertSame([], $this->response->getHeader('X-Missing'));
    }

    public function testRemoveHeaderRemovesHeaderSetOnResponse(): void
    {

        $this->response->setHeaders(['X-Test' => 'a', 'X-Keep' => 'b'])
            ->removeHeader('x-test')
            ->send();

        $this->assertFalse($this->response->hasHeader('X-Test'));
        $this->assertSame(['x-test'], $this->emitter->removed);
        $this->assertSame([['X-Keep: b', true]], $this->emitter->headers);

    }

    public function testHeaderSetAfterRemoveHeaderIsSent(): void
    {

        $this->response->removeHeader('X-Test')
            ->setHeaders(['X-Test' => 'a'])
            ->send();

        $this->assertSame(['X-Test'], $this->emitter->removed);
        $this->assertSame([['X-Test: a', true]], $this->emitter->headers);

    }

    public function testRemoveHeadersRemovesHeadersSetOnResponse(): void
    {
        $this->response->setHeaders(['X-A' => 'a', 'X-B' => 'b'])->removeHeaders(['X-A', 'X-B']);
        $this->assertSame([], $this->response->getHeaders());
    }

    public function testRemoveHeaderRejectsInvalidName(): void
    {
        $this->expectException(InvalidHeaderException::class);
        $this->response->removeHeader('X Test');
    }

    // -------------------- Send once --------------------

    public function testIsSent(): void
    {
        $this->assertFalse($this->response->isSent());
        $this->response->send();
        $this->assertTrue($this->response->isSent());
    }

    /**
     * @return array<string, array{callable(Response): void}>
     */
    public static function secondSends(): array
    {
        return [
            'send' => [fn(Response $r) => $r->send()],
            'sendJson' => [fn(Response $r) => $r->sendJson(['a' => 1])],
            'redirect' => [fn(Response $r) => $r->redirect('/login')],
            'safeRedirect' => [fn(Response $r) => $r->safeRedirect('/login')],
            'sendFile' => [fn(Response $r) => $r->sendFile(__FILE__)],
        ];
    }

    #[DataProvider('secondSends')]
    public function testResponseCanOnlyBeSentOnce(callable $second_send): void
    {

        $this->response->setHeaders(['X-Test' => 'a'])->send();

        try {
            $second_send($this->response);
            $this->fail('Expected ResponseSentException');
        } catch (ResponseSentException) {
            // The first response is unchanged
            $this->assertSame(['X-Test' => ['a']], $this->response->getHeaders());
            $this->assertSame(200, $this->response->getStatusCode());
        }

    }

    public function testResetDoesNotAllowResending(): void
    {

        $this->response->send();

        $this->expectException(ResponseSentException::class);
        $this->response->reset()->send();

    }

    public function testFailedSendCanBeRetried(): void
    {

        $this->emitter->sent_at = 'index.php:10';

        try {
            $this->response->send();
            $this->fail('Expected HeadersSentException');
        } catch (HeadersSentException) {
            $this->assertFalse($this->response->isSent());
        }

    }

    // -------------------- Send file --------------------

    public function testSendFile(): void
    {

        $path = $this->tempFile('file contents');

        $this->response->setBody('ignored')->sendFile($path, 'report.csv', 'text/csv');

        $this->assertSame([
            ['Content-Type: text/csv', true],
            ['Content-Length: 13', true],
            ['Content-Disposition: attachment; filename="report.csv"', true],
            ['X-Content-Type-Options: nosniff', true],
        ], $this->emitter->headers);
        $this->assertSame($path, $this->emitter->file);
        $this->assertNull($this->emitter->body);

    }

    public function testSendFileDefaults(): void
    {

        $path = $this->tempFile('x');

        $this->response->sendFile($path);

        $this->assertSame(['application/octet-stream'], $this->response->getHeader('Content-Type'));
        $this->assertSame(['attachment; filename="' . basename($path) . '"'], $this->response->getHeader('Content-Disposition'));

    }

    public function testSendFileInline(): void
    {
        $this->response->sendFile($this->tempFile('x'), 'image.png', 'image/png', true);
        $this->assertSame(['inline; filename="image.png"'], $this->response->getHeader('Content-Disposition'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function filenames(): array
    {
        return [
            'non-ASCII' => ['résumé.pdf', 'attachment; filename="r__sum__.pdf"; filename*=UTF-8\'\'r%C3%A9sum%C3%A9.pdf'],
            'quote' => ['a"b.txt', 'attachment; filename="a_b.txt"; filename*=UTF-8\'\'a%22b.txt'],
            'backslash' => ['a\\b.txt', 'attachment; filename="a_b.txt"; filename*=UTF-8\'\'a%5Cb.txt'],
            'percent' => ['100%.txt', 'attachment; filename="100_.txt"; filename*=UTF-8\'\'100%25.txt'],
            'line break' => ["a\r\nb.txt", 'attachment; filename="a__b.txt"; filename*=UTF-8\'\'a%0D%0Ab.txt'],
        ];
    }

    #[DataProvider('filenames')]
    public function testSendFileEncodesFilename(string $filename, string $expected): void
    {
        $this->response->sendFile($this->tempFile('x'), $filename);
        $this->assertSame([$expected], $this->response->getHeader('Content-Disposition'));
    }

    public function testSendFileDoesNotSendBodyForHeadRequests(): void
    {

        $_SERVER['REQUEST_METHOD'] = 'HEAD';

        $this->response->sendFile($this->tempFile('file contents'));

        $this->assertSame(['13'], $this->response->getHeader('Content-Length'));
        $this->assertNull($this->emitter->file);

    }

    public function testSendFileThrowsForMissingFile(): void
    {

        $this->expectException(InvalidFileException::class);
        $this->response->sendFile(sys_get_temp_dir() . '/does-not-exist-' . uniqid());

    }

    public function testSendFileThrowsForDirectory(): void
    {
        $this->expectException(InvalidFileException::class);
        $this->response->sendFile(sys_get_temp_dir());
    }

    public function testNativeEmitterStreamsFile(): void
    {
        $this->expectOutputString('file contents');
        (new Response())->sendFile($this->tempFile('file contents'));
    }

    // -------------------- PSR-7 --------------------

    public function testFromPsr7(): void
    {
        $psr = new PsrResponse(404, ['X-Test' => ['a', 'b']], 'missing');

        Response::fromPsr7($psr, $this->emitter)->send();

        $this->assertSame(404, $this->emitter->status);
        $this->assertSame([['X-Test: a', true], ['X-Test: b', false]], $this->emitter->headers);
        $this->assertSame('missing', $this->emitter->body);
    }

}
