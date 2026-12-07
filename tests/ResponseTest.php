<?php

declare(strict_types=1);

namespace Bayfront\HttpResponse\Tests;

use Bayfront\HttpResponse\Exceptions\HeadersSentException;
use Bayfront\HttpResponse\Exceptions\InvalidHeaderException;
use Bayfront\HttpResponse\Exceptions\InvalidStatusCodeException;
use Bayfront\HttpResponse\Exceptions\InvalidUrlException;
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

    protected function tearDown(): void
    {
        unset($_SERVER['REQUEST_METHOD']);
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

    public function testRedirectRejectsNonRedirectStatus(): void
    {
        $this->expectException(InvalidStatusCodeException::class);
        $this->response->redirect('/login', 200);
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
