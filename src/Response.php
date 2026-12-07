<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

declare(strict_types=1);

namespace Bayfront\HttpResponse;

use Bayfront\HttpResponse\Emitter\EmitterInterface;
use Bayfront\HttpResponse\Emitter\NativeEmitter;
use Bayfront\HttpResponse\Exceptions\HeadersSentException;
use Bayfront\HttpResponse\Exceptions\InvalidHeaderException;
use Bayfront\HttpResponse\Exceptions\InvalidStatusCodeException;
use Bayfront\HttpResponse\Exceptions\InvalidUrlException;
use JsonException;
use JsonSerializable;
use Psr\Http\Message\ResponseInterface;

final class Response
{

    /**
     * IANA registered status codes and reason phrases.
     *
     * See: https://www.iana.org/assignments/http-status-codes/http-status-codes.xhtml
     */
    private const REASON_PHRASES = [
        100 => 'Continue',
        101 => 'Switching Protocols',
        102 => 'Processing',
        103 => 'Early Hints',
        200 => 'OK',
        201 => 'Created',
        202 => 'Accepted',
        203 => 'Non-Authoritative Information',
        204 => 'No Content',
        205 => 'Reset Content',
        206 => 'Partial Content',
        207 => 'Multi-Status',
        208 => 'Already Reported',
        226 => 'IM Used',
        300 => 'Multiple Choices',
        301 => 'Moved Permanently',
        302 => 'Found',
        303 => 'See Other',
        304 => 'Not Modified',
        305 => 'Use Proxy',
        307 => 'Temporary Redirect',
        308 => 'Permanent Redirect',
        400 => 'Bad Request',
        401 => 'Unauthorized',
        402 => 'Payment Required',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        407 => 'Proxy Authentication Required',
        408 => 'Request Timeout',
        409 => 'Conflict',
        410 => 'Gone',
        411 => 'Length Required',
        412 => 'Precondition Failed',
        413 => 'Content Too Large',
        414 => 'URI Too Long',
        415 => 'Unsupported Media Type',
        416 => 'Range Not Satisfiable',
        417 => 'Expectation Failed',
        421 => 'Misdirected Request',
        422 => 'Unprocessable Content',
        423 => 'Locked',
        424 => 'Failed Dependency',
        425 => 'Too Early',
        426 => 'Upgrade Required',
        428 => 'Precondition Required',
        429 => 'Too Many Requests',
        431 => 'Request Header Fields Too Large',
        451 => 'Unavailable For Legal Reasons',
        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
        504 => 'Gateway Timeout',
        505 => 'HTTP Version Not Supported',
        506 => 'Variant Also Negotiates',
        507 => 'Insufficient Storage',
        508 => 'Loop Detected',
        510 => 'Not Extended',
        511 => 'Network Authentication Required',
    ];

    /**
     * Valid header field name (RFC 9110 token).
     */
    private const HEADER_NAME_PATTERN = '/^[!#$%&\'*+\-.^_`|~0-9A-Za-z]+$/';

    /**
     * Default json_encode() flags for sendJson(). Escapes characters which
     * are significant in HTML, so the output is safe to embed in a page.
     */
    public const DEFAULT_JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

    private EmitterInterface $emitter;

    private int $status_code = 200;

    /**
     * Keyed by lowercase header name.
     *
     * @var array<string, array{name: string, values: list<string>}>
     */
    private array $headers = [];

    /**
     * Keyed by lowercase header name, valued by the name as given.
     *
     * @var array<string, string>
     */
    private array $remove_headers = [];

    private string $body = '';

    /**
     * @param EmitterInterface|null $emitter (Defaults to PHP's native header functions and output)
     */
    public function __construct(?EmitterInterface $emitter = null)
    {
        $this->emitter = $emitter ?? new NativeEmitter();
    }

    /**
     * Creates a response from a PSR-7 response.
     *
     * Requires the psr/http-message package.
     *
     * @param ResponseInterface $psr_response
     * @param EmitterInterface|null $emitter
     * @return self
     * @throws InvalidStatusCodeException
     * @throws InvalidHeaderException
     */
    public static function fromPsr7(ResponseInterface $psr_response, ?EmitterInterface $emitter = null): self
    {

        $response = new self($emitter);

        $response->setStatusCode($psr_response->getStatusCode());

        foreach ($psr_response->getHeaders() as $name => $values) {

            // PHP converts numeric string keys to integers, which are not valid header names here

            if (!is_string($name)) {
                throw new InvalidHeaderException('Invalid header name');
            }

            $response->setHeaders([$name => $values]);

        }

        $response->setBody((string)$psr_response->getBody());

        return $response;

    }

    /**
     * Resets status code, headers, headers to be removed and body.
     *
     * @return self
     */
    public function reset(): self
    {

        $this->status_code = 200;
        $this->headers = [];
        $this->remove_headers = [];
        $this->body = '';

        return $this;

    }

    /*
     * |--------------------------------------------------------------------------
     * | Status code
     * |--------------------------------------------------------------------------
     */

    /**
     * Sets status code to be sent with response.
     *
     * Any code from 100 to 599 is accepted.
     *
     * @param int $code
     * @return self
     * @throws InvalidStatusCodeException
     */
    public function setStatusCode(int $code): self
    {

        if ($code < 100 || $code > 599) {
            throw new InvalidStatusCodeException('Unable to set status code: invalid status code (' . $code . ')');
        }

        $this->status_code = $code;

        return $this;

    }

    /**
     * Returns the status code to be sent with response.
     *
     * @return int
     */
    public function getStatusCode(): int
    {
        return $this->status_code;
    }

    /**
     * Returns the IANA reason phrase for the status code to be sent with response,
     * or an empty string if the status code is not registered.
     *
     * @return string
     */
    public function getReasonPhrase(): string
    {
        return self::REASON_PHRASES[$this->status_code] ?? '';
    }

    /*
     * |--------------------------------------------------------------------------
     * | Headers
     * |--------------------------------------------------------------------------
     */

    /**
     * Sets header names to be removed when the response is sent.
     * This removes headers which were set outside this class (e.g. X-Powered-By).
     *
     * @param list<string> $headers (Header names)
     * @return self
     * @throws InvalidHeaderException
     */
    public function removeHeaders(array $headers): self
    {

        foreach ($headers as $name) {

            $this->validateHeaderName($name);

            $this->remove_headers[strtolower($name)] = $name;

        }

        return $this;

    }

    /**
     * Sets headers to be sent with the response.
     *
     * Header names are case-insensitive: setting a header replaces any existing
     * header with the same name. Use an array of values to send the same header
     * more than once (e.g. Set-Cookie). Values containing CR, LF or NUL characters are rejected.
     *
     * @param array<string, string|array<string>> $headers (Header name => value, or array of values)
     * @return self
     * @throws InvalidHeaderException
     */
    public function setHeaders(array $headers): self
    {

        foreach ($headers as $name => $value) {

            $this->validateHeaderName($name); // Also rejects integer keys (a list instead of name => value)

            $values = is_array($value) ? array_values($value) : [$value];

            foreach ($values as $v) {
                $this->validateHeaderValue($name, $v);
            }

            $this->headers[strtolower($name)] = [
                'name' => $name,
                'values' => $values
            ];

        }

        return $this;

    }

    /**
     * Returns headers to be sent with the response, as header name => array of values.
     *
     * @return array<string, list<string>>
     */
    public function getHeaders(): array
    {

        $headers = [];

        foreach ($this->headers as $header) {
            $headers[$header['name']] = $header['values'];
        }

        return $headers;

    }

    /**
     * @param mixed $name
     * @return void
     * @throws InvalidHeaderException
     */
    private function validateHeaderName(mixed $name): void
    {

        if (!is_string($name) || !preg_match(self::HEADER_NAME_PATTERN, $name)) {
            throw new InvalidHeaderException('Invalid header name');
        }

    }

    /**
     * Rejects values which are not strings, or which contain CR, LF or NUL characters.
     *
     * @param string $name
     * @param mixed $value
     * @return void
     * @throws InvalidHeaderException
     */
    private function validateHeaderValue(string $name, mixed $value): void
    {

        if (!is_string($value) || strpbrk($value, "\r\n\0") !== false) {
            throw new InvalidHeaderException('Invalid value for header: ' . $name);
        }

    }

    /*
     * |--------------------------------------------------------------------------
     * | Body
     * |--------------------------------------------------------------------------
     */

    /**
     * Sets body to be sent with the response.
     *
     * @param string $body
     * @return self
     */
    public function setBody(string $body): self
    {

        $this->body = $body;

        return $this;

    }

    /**
     * Returns body to be sent with the response.
     *
     * @return string
     */
    public function getBody(): string
    {
        return $this->body;
    }

    /*
     * |--------------------------------------------------------------------------
     * | Response
     * |--------------------------------------------------------------------------
     */

    /**
     * Sends response.
     *
     * The body is not sent for 1xx, 204 and 304 responses, or for HEAD requests.
     *
     * @return void
     * @throws HeadersSentException
     */
    public function send(): void
    {

        $sent_at = $this->emitter->headersSentAt();

        if ($sent_at !== null) {
            throw new HeadersSentException('Unable to send response: headers already sent (output started at ' . $sent_at . ')');
        }

        $this->emitter->status($this->status_code);

        foreach ($this->remove_headers as $name) {
            $this->emitter->removeHeader($name);
        }

        foreach ($this->headers as $header) {

            $replace = true;

            foreach ($header['values'] as $value) {

                $this->emitter->header($header['name'] . ': ' . $value, $replace);

                $replace = false;

            }

        }

        if ($this->body !== '' && $this->allowsBody()) {
            $this->emitter->body($this->body);
        }

    }

    /**
     * Can the response include a body?
     *
     * @return bool
     */
    private function allowsBody(): bool
    {

        if ($this->status_code < 200 || $this->status_code === 204 || $this->status_code === 304) {
            return false;
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? '';

        return !is_string($method) || strtoupper($method) !== 'HEAD';

    }

    /**
     * Sets Content-Type as application/json; charset=utf-8, encodes the given data as the body,
     * and sends the response.
     *
     * By default, <, >, &, ' and " are escaped so the output is safe to embed in HTML.
     *
     * @param array<mixed>|JsonSerializable $data
     * @param int $flags (json_encode() flags; JSON_THROW_ON_ERROR is always added)
     * @return void
     * @throws HeadersSentException
     * @throws InvalidHeaderException
     * @throws JsonException
     */
    public function sendJson(array|JsonSerializable $data, int $flags = self::DEFAULT_JSON_FLAGS): void
    {

        $this->setHeaders([
            'Content-Type' => 'application/json; charset=utf-8'
        ])->setBody(json_encode($data, $flags | JSON_THROW_ON_ERROR))->send();

    }

    /**
     * Redirects to a given URL using a given status code.
     *
     * Existing headers (e.g. Set-Cookie) are kept and the body is cleared.
     * Execution is not stopped: call exit after this method if required.
     *
     * The URL is not checked: never pass user input to this method.
     * Use safeRedirect() for URLs which may come from user input.
     *
     * @param string $url
     * @param int $status (HTTP status code from 300 to 399)
     * @return void
     * @throws InvalidStatusCodeException
     * @throws InvalidHeaderException
     * @throws HeadersSentException
     */
    public function redirect(string $url, int $status = 302): void
    {

        if ($status < 300 || $status > 399) {
            throw new InvalidStatusCodeException('Unable to redirect: invalid status code (' . $status . ')');
        }

        $this->setStatusCode($status)
            ->setHeaders([
                'Location' => $url
            ])
            ->setBody('')
            ->send();

    }

    /**
     * Redirects to a relative path, or to an absolute http(s) URL whose host is allowed.
     *
     * Relative paths must begin with a single "/". Protocol-relative URLs (//host)
     * and other schemes (javascript:, data:, etc.) are rejected.
     *
     * @param string $url
     * @param list<string> $allowed_hosts (Hosts allowed for absolute URLs, case-insensitive)
     * @param int $status (HTTP status code from 300 to 399)
     * @return void
     * @throws InvalidUrlException
     * @throws InvalidStatusCodeException
     * @throws InvalidHeaderException
     * @throws HeadersSentException
     */
    public function safeRedirect(string $url, array $allowed_hosts = [], int $status = 302): void
    {

        if (!$this->isSafeRedirectUrl($url, $allowed_hosts)) {
            throw new InvalidUrlException('Unable to redirect: URL is not allowed');
        }

        $this->redirect($url, $status);

    }

    /**
     * @param string $url
     * @param list<string> $allowed_hosts
     * @return bool
     */
    private function isSafeRedirectUrl(string $url, array $allowed_hosts): bool
    {

        // Browsers ignore some control characters and treat "\" as "/"

        if ($url === '' || preg_match('/[\x00-\x20\x7F\\\\]/', $url)) {
            return false;
        }

        if ($url[0] === '/') {
            return !isset($url[1]) || $url[1] !== '/';
        }

        $parts = parse_url($url);

        if ($parts === false
            || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }

        return in_array(strtolower($parts['host']), array_map('strtolower', $allowed_hosts), true);

    }

}
