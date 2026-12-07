<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

declare(strict_types=1);

namespace Bayfront\HttpResponse;

use Bayfront\HttpResponse\Emitter\EmitterInterface;
use Bayfront\HttpResponse\Emitter\NativeEmitter;
use Bayfront\HttpResponse\Exceptions\HeadersSentException;
use Bayfront\HttpResponse\Exceptions\InvalidFileException;
use Bayfront\HttpResponse\Exceptions\InvalidHeaderException;
use Bayfront\HttpResponse\Exceptions\InvalidStatusCodeException;
use Bayfront\HttpResponse\Exceptions\InvalidUrlException;
use Bayfront\HttpResponse\Exceptions\ResponseSentException;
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
     * Status codes which redirect to the Location header.
     */
    private const REDIRECT_STATUS_CODES = [301, 302, 303, 307, 308];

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

    private bool $sent = false;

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
     * This does not allow a response which has been sent to be sent again.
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
     * Removes headers from the response.
     *
     * Headers set with setHeaders() are removed, and headers which were set outside
     * this class (e.g. X-Powered-By) are removed when the response is sent.
     * Header names are case-insensitive. Headers set after this method is called are sent.
     *
     * @param list<string> $headers (Header names)
     * @return self
     * @throws InvalidHeaderException
     */
    public function removeHeaders(array $headers): self
    {

        foreach ($headers as $name) {
            $this->removeHeader($name);
        }

        return $this;

    }

    /**
     * Removes a header from the response.
     *
     * The header is removed if it was set with setHeaders(), and if it was set outside
     * this class (e.g. X-Powered-By) it is removed when the response is sent.
     * Header names are case-insensitive. Headers set after this method is called are sent.
     *
     * @param string $name
     * @return self
     * @throws InvalidHeaderException
     */
    public function removeHeader(string $name): self
    {

        $this->validateHeaderName($name);

        $key = strtolower($name);

        unset($this->headers[$key]);

        $this->remove_headers[$key] = $name;

        return $this;

    }

    /**
     * Sets headers to be sent with the response.
     *
     * Header names are case-insensitive: setting a header replaces any existing
     * header with the same name. Use an array of values to send the same header
     * more than once (e.g. Set-Cookie). Empty arrays, and values containing CR, LF or NUL characters,
     * are rejected. Use removeHeader() to remove a header.
     * If any header is rejected, no headers are set.
     *
     * @param array<string, string|array<string>> $headers (Header name => value, or array of values)
     * @return self
     * @throws InvalidHeaderException
     */
    public function setHeaders(array $headers): self
    {

        // Validate every header before setting any

        $valid = [];

        foreach ($headers as $name => $value) {

            $this->validateHeaderName($name); // Also rejects integer keys (a list instead of name => value)

            $values = is_array($value) ? array_values($value) : [$value];

            if ($values === []) {
                throw new InvalidHeaderException('No values given for header: ' . $name);
            }

            foreach ($values as $v) {
                $this->validateHeaderValue($name, $v);
            }

            $valid[strtolower($name)] = [
                'name' => $name,
                'values' => $values
            ];

        }

        foreach ($valid as $key => $header) {
            $this->headers[$key] = $header;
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
     * Checks if a header has been set to be sent with the response.
     *
     * Header names are case-insensitive. Headers set outside this class are not checked.
     *
     * @param string $name
     * @return bool
     */
    public function hasHeader(string $name): bool
    {
        return isset($this->headers[strtolower($name)]);
    }

    /**
     * Returns the values of a header to be sent with the response,
     * or an empty array if the header has not been set.
     *
     * Header names are case-insensitive. Headers set outside this class are not returned.
     *
     * @param string $name
     * @return list<string>
     */
    public function getHeader(string $name): array
    {
        return $this->headers[strtolower($name)]['values'] ?? [];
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
     * Has the response been sent?
     *
     * @return bool
     */
    public function isSent(): bool
    {
        return $this->sent;
    }

    /**
     * Sends response.
     *
     * The body is not sent for 1xx, 204 and 304 responses, or for HEAD requests.
     * A response can only be sent once.
     *
     * @return void
     * @throws HeadersSentException
     * @throws ResponseSentException
     */
    public function send(): void
    {

        $this->ensureSendable();

        $this->emitHead();

        if ($this->body !== '' && $this->allowsBody()) {
            $this->emitter->body($this->body);
        }

    }

    /**
     * Sends a file as the response body, without loading it into memory.
     *
     * When using the default emitter, end any output buffers started with ob_start() before calling this method,
     * otherwise the whole file is held in the buffer.
     *
     * Content-Type, Content-Length, Content-Disposition and X-Content-Type-Options: nosniff
     * headers are set. The filename is encoded so non-ASCII names are supported.
     * Any body which has been set is not sent.
     * The body is not sent for 1xx, 204 and 304 responses, or for HEAD requests.
     *
     * The path is not checked: never pass user input to this method.
     *
     * @param string $path
     * @param string|null $filename (Filename to show the client; defaults to the file's name)
     * @param string $content_type
     * @param bool $inline (Display in the browser instead of downloading)
     * @return void
     * @throws HeadersSentException
     * @throws InvalidFileException
     * @throws InvalidHeaderException
     * @throws ResponseSentException
     */
    public function sendFile(string $path, ?string $filename = null, string $content_type = 'application/octet-stream', bool $inline = false): void
    {

        $this->ensureSendable();

        $size = is_file($path) && is_readable($path) ? filesize($path) : false;

        if ($size === false) {
            throw new InvalidFileException('Unable to send file: file does not exist or is not readable');
        }

        if ($filename === null || $filename === '') {
            $filename = basename($path);
        }

        $this->setHeaders([
            'Content-Type' => $content_type,
            'Content-Length' => (string)$size,
            'Content-Disposition' => $this->contentDisposition($filename, $inline),
            'X-Content-Type-Options' => 'nosniff'
        ])->setBody('');

        $this->emitHead();

        if ($this->allowsBody()) {
            $this->emitter->file($path);
        }

    }

    /**
     * Builds a Content-Disposition value with an ASCII filename,
     * and a UTF-8 filename* if the filename contains other characters (RFC 6266).
     *
     * @param string $filename
     * @param bool $inline
     * @return string
     */
    private function contentDisposition(string $filename, bool $inline): string
    {

        $ascii = (string)preg_replace('/[^\x20-\x7E]|["\\\\%]/', '_', $filename);

        $value = ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"';

        if ($ascii !== $filename) {
            $value .= "; filename*=UTF-8''" . rawurlencode($filename);
        }

        return $value;

    }

    /**
     * @return void
     * @throws HeadersSentException
     * @throws ResponseSentException
     */
    private function ensureSendable(): void
    {

        if ($this->sent) {
            throw new ResponseSentException('Unable to send response: response has already been sent');
        }

        $sent_at = $this->emitter->headersSentAt();

        if ($sent_at !== null) {
            throw new HeadersSentException('Unable to send response: headers already sent (output started at ' . $sent_at . ')');
        }

    }

    /**
     * Sends status code and headers, and marks the response as sent.
     *
     * @return void
     */
    private function emitHead(): void
    {

        $this->sent = true;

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
     * @throws ResponseSentException
     */
    public function sendJson(array|JsonSerializable $data, int $flags = self::DEFAULT_JSON_FLAGS): void
    {

        $this->ensureSendable();

        // Encode first, so the response is unchanged if encoding fails

        $body = json_encode($data, $flags | JSON_THROW_ON_ERROR);

        $this->setHeaders([
            'Content-Type' => 'application/json; charset=utf-8'
        ])->setBody($body)->send();

    }

    /**
     * Redirects to a given URL using a given status code.
     *
     * Only 301, 302, 303, 307 and 308 are accepted: other 3xx codes (e.g. 304 Not Modified) do not redirect.
     *
     * Existing headers (e.g. Set-Cookie) are kept and the body is cleared.
     * Execution is not stopped: call exit after this method if required.
     *
     * The URL is not checked: never pass user input to this method.
     * Use safeRedirect() for URLs which may come from user input.
     *
     * @param string $url
     * @param int $status (HTTP status code: 301, 302, 303, 307 or 308)
     * @return void
     * @throws InvalidStatusCodeException
     * @throws InvalidHeaderException
     * @throws HeadersSentException
     * @throws ResponseSentException
     */
    public function redirect(string $url, int $status = 302): void
    {

        $this->ensureSendable();

        if (!in_array($status, self::REDIRECT_STATUS_CODES, true)) {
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
     * @param int $status (HTTP status code: 301, 302, 303, 307 or 308)
     * @return void
     * @throws InvalidUrlException
     * @throws InvalidStatusCodeException
     * @throws InvalidHeaderException
     * @throws HeadersSentException
     * @throws ResponseSentException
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
