<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\HttpResponse;

use Bayfront\HttpResponse\Exceptions\InvalidFileException;
use Bayfront\HttpResponse\Exceptions\InvalidUrlException;

class Response
{

    /**
     * Resets all headers (including status code) and body.
     *
     * @return self
     */

    public function reset(): self
    {

        $this->status_code = 200;
        $this->headers = [];
        $this->body = '';

        return $this;

    }

    /*
     * ############################################################
     * Status code
     * ############################################################
     */

    private int $status_code = 200;

    /*
     * See: https://en.wikipedia.org/wiki/List_of_HTTP_status_codes
     *
     * 1xx: Informational - Request received, continuing process
     * 2xx: Success - The action was successfully received, understood, and accepted
     * 3xx: Redirection - Further action must be taken in order to complete the request
     * 4xx: Client Error - The request contains bad syntax or cannot be fulfilled
     * 5xx: Server Error - The server failed to fulfill an apparently valid request
     */

    /**
     * @var array<int, string>
     */
    private array $valid_status_codes = [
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
        218 => 'This is fine',
        226 => 'IM Used',
        300 => 'Multiple Choices',
        301 => 'Moved Permanently',
        302 => 'Found',
        303 => 'See Other',
        304 => 'Not Modified',
        305 => 'Use Proxy',
        306 => 'Switch Proxy',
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
        413 => 'Payload Too Large',
        414 => 'URI Too Long',
        415 => 'Unsupported Media Type',
        416 => 'Range Not Satisfiable',
        417 => 'Expectation Failed',
        418 => 'I\'m a teapot',
        419 => 'Page Expired',
        420 => 'Enhance Your Calm',
        421 => 'Misdirected Request',
        422 => 'Unprocessable Entity',
        423 => 'Locked',
        424 => 'Failed Dependency',
        425 => 'Too Early',
        426 => 'Upgrade Required',
        428 => 'Precondition Required',
        429 => 'Too Many Requests',
        430 => 'Request Header Fields Too Large',
        431 => 'Request Header Fields Too Large',
        440 => 'Login Time-out',
        444 => 'No Response',
        449 => 'Retry With',
        450 => 'Blocked by Windows Parental Controls',
        451 => 'Unavailable For Legal Reasons',
        460 => 'Client Closed the Connection', // Verbiage mine
        463 => 'Too Many X-Forwarded-For Addresses', // Verbiage mine
        494 => 'Request header too large',
        495 => 'SSL Certificate Error',
        496 => 'SSL Certificate Required',
        497 => 'HTTP Request Sent to HTTPS Port',
        498 => 'Invalid Token',
        499 => 'Client Closed Request',
        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
        504 => 'Gateway Timeout',
        505 => 'HTTP Version Not Supported',
        506 => 'Variant Also Negotiates',
        507 => 'Insufficient Storage',
        508 => 'Loop Detected',
        509 => 'Bandwidth Limit Exceeded',
        510 => 'Not Extended',
        511 => 'Network Authentication Required',
        520 => 'Web Server Returned an Unknown Error',
        521 => 'Web Server Is Down',
        522 => 'Connection Timed Out',
        523 => 'Origin Is Unreachable',
        524 => 'A Timeout Occurred',
        525 => 'SSL Handshake Failed',
        526 => 'Invalid SSL Certificate',
        527 => 'Railgun Error',
        529 => 'Site is overloaded',
        530 => 'Site is frozen',
        561 => 'Unauthorized',
        598 => 'Network read timeout error'
    ];

    /**
     * Checks if a given status code is valid.
     *
     * @param int $status
     *
     * @return bool
     */

    private function _isValidStatusCode(int $status): bool
    {
        return isset($this->valid_status_codes[$status]);
    }

    /**
     * Sets status code to be sent with response.
     *
     * @param int $code
     *
     * @return self
     *
     * @throws InvalidStatusCodeException
     */

    public function setStatusCode(int $code): self
    {

        if ($this->_isValidStatusCode($code)) {

            $this->status_code = $code;

            return $this;

        }

        throw new InvalidStatusCodeException('Unable to set status code: invalid status code');

    }

    /**
     * Returns the status code and associated phrase to be sent with response.
     *
     * @return array{code: int, phrase: string}
     */

    public function getStatusCode(): array
    {

        return [
            'code' => $this->status_code,
            'phrase' => $this->getReasonPhrase()
        ];

    }

    /**
     * Returns the reason phrase associated with the status code to be sent with response.
     *
     * @return string
     */

    public function getReasonPhrase(): string
    {
        return $this->valid_status_codes[$this->status_code] ?? '';
    }

    /*
     * ############################################################
     * Headers
     * ############################################################
     */

    /**
     * @var array<array-key, string>
     */
    private array $remove_headers = [];

    /**
     * Sets header values to be removed with the response.
     *
     * @param array<array-key, string> $headers (Header names)
     *
     * @return self
     */

    public function removeHeaders(array $headers): self
    {

        foreach ($headers as $header => $value) {

            $this->remove_headers[$header] = $value;

        }

        return $this;

    }

    /**
     * @var array<string, string|int|float>
     */
    private array $headers = [];

    /**
     * Sets header values to be sent with the response.
     *
     * @param array<string, string|int|float> $headers (Header name => value)
     *
     * @return self
     */

    public function setHeaders(array $headers): self
    {

        foreach ($headers as $header => $value) {

            $this->headers[$header] = $value;

        }

        return $this;

    }

    /**
     * Returns array of headers to be sent with the response.
     *
     * @return array<string, string|int|float>
     */

    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Checks if a header has been set to be sent with the response.
     *
     * Header names are case-insensitive. Headers set outside this class are not checked.
     *
     * @param string $name
     *
     * @return bool
     */

    public function hasHeader(string $name): bool
    {
        return $this->getHeader($name) !== null;
    }

    /**
     * Returns the value of a header to be sent with the response,
     * or null if the header has not been set.
     *
     * Header names are case-insensitive. If the same header has been set more than once
     * using a different case, the value which will be sent (the last one set) is returned.
     * Headers set outside this class are not returned.
     *
     * @param string $name
     *
     * @return string|int|float|null
     */

    public function getHeader(string $name): string|int|float|null
    {

        $value = null;

        foreach ($this->headers as $header => $v) {

            if (strcasecmp((string)$header, $name) === 0) {
                $value = $v;
            }

        }

        return $value;

    }

    /*
     * ############################################################
     * Body
     * ############################################################
     */

    private string $body = '';

    /**
     * Sets body to be sent with the response.
     *
     * @param string $body
     *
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
     * ############################################################
     * Response
     * ############################################################
     */

    private bool $sent = false;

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
     * Sends status code and headers, and marks the response as sent.
     *
     * @return void
     */

    private function _sendHeaders(): void
    {

        $this->sent = true;

        // -------------------- Status code --------------------

        $protocol = $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1';

        if (!is_string($protocol)) {
            $protocol = 'HTTP/1.1';
        }

        $status = $this->getStatusCode();

        header(trim($protocol . ' ' . $status['code'] . ' ' . $status['phrase']));

        // -------------------- Headers --------------------

        // Remove

        foreach ($this->remove_headers as $remove) {

            header_remove($remove);

        }

        // Set

        foreach ($this->getHeaders() as $k => $v) {

            header($k . ': ' . $v);

        }

    }

    /**
     * Sends response.
     *
     * @return void
     */

    public function send(): void
    {

        $this->_sendHeaders();

        // -------------------- Body --------------------

        if ($this->getBody() != '') {
            echo $this->getBody();
        }

    }

    /**
     * Sends a file as the response body, without loading it into memory.
     *
     * End any output buffers started with ob_start() before calling this method,
     * otherwise the whole file is held in the buffer.
     *
     * Content-Type, Content-Length, Content-Disposition and X-Content-Type-Options: nosniff
     * headers are set. The filename is encoded so non-ASCII names are supported.
     * Any body which has been set is not sent.
     *
     * The path is not checked: never pass user input to this method.
     *
     * @param string $path
     * @param string|null $filename (Filename to show the client; defaults to the file's name)
     * @param string $content_type
     * @param bool $inline (Display in the browser instead of downloading)
     *
     * @return void
     *
     * @throws InvalidFileException
     */

    public function sendFile(string $path, ?string $filename = null, string $content_type = 'application/octet-stream', bool $inline = false): void
    {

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
            'Content-Disposition' => $this->_contentDisposition($filename, $inline),
            'X-Content-Type-Options' => 'nosniff'
        ])->setBody('');

        $this->_sendHeaders();

        readfile($path);

    }

    /**
     * Builds a Content-Disposition value with an ASCII filename,
     * and a UTF-8 filename* if the filename contains other characters (RFC 6266).
     *
     * @param string $filename
     * @param bool $inline
     *
     * @return string
     */

    private function _contentDisposition(string $filename, bool $inline): string
    {

        $ascii = (string)preg_replace('/[^\x20-\x7E]|["\\\\%]/', '_', $filename);

        $value = ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"';

        if ($ascii !== $filename) {
            $value .= "; filename*=UTF-8''" . rawurlencode($filename);
        }

        return $value;

    }

    /**
     * Sets Content-Type as application/json, and converts the given array to the JSON encoded body.
     *
     * If the array cannot be encoded, an empty body is sent.
     *
     * @param array<mixed> $array
     *
     * @return void
     */

    public function sendJson(array $array): void
    {

        $body = json_encode($array);

        $this->setHeaders([
            'Content-Type' => 'application/json'
        ])->setBody($body === false ? '' : $body)->send();

    }

    /**
     * Is given status code valid a valid redirect.
     *
     * @param int $status
     *
     * @return bool
     */

    private function _isValidRedirect(int $status): bool
    {
        return $status >= 300 && $status < 400;
    }

    /**
     * Redirects to a given URL using a given status code.
     *
     * The URL is not checked: never pass user input to this method.
     * Use safeRedirect() for URLs which may come from user input.
     *
     * @param string $url
     * @param int $status (HTTP status code to return)
     *
     * @return void
     *
     * @throws InvalidStatusCodeException
     */

    public function redirect(string $url, int $status = 302): void
    {

        if (!$this->_isValidRedirect($status)) {
            throw new InvalidStatusCodeException('Unable to redirect: invalid status code');
        }

        $this->reset(); // Reset anything that may be set

        /*
         * Set directly, as any 3xx code is accepted.
         * Previously, the status code was not set, so PHP always sent 302.
         */

        $this->status_code = $status;

        $this->setHeaders([
            'Location' => $url
        ])->send();

        exit; // Ensure nothing else loads, just to be safe

    }

    /**
     * Redirects to a relative path, or to an absolute http(s) URL whose host is allowed.
     *
     * Relative paths must begin with a single "/". Protocol-relative URLs (//host)
     * and other schemes (javascript:, data:, etc.) are rejected.
     *
     * @param string $url
     * @param array<string> $allowed_hosts (Hosts allowed for absolute URLs, case-insensitive)
     * @param int $status (HTTP status code to return)
     *
     * @return void
     *
     * @throws InvalidUrlException
     * @throws InvalidStatusCodeException
     */

    public function safeRedirect(string $url, array $allowed_hosts = [], int $status = 302): void
    {

        if (!$this->_isSafeRedirectUrl($url, $allowed_hosts)) {
            throw new InvalidUrlException('Unable to redirect: URL is not allowed');
        }

        $this->redirect($url, $status);

    }

    /**
     * Is URL a relative path, or an absolute http(s) URL whose host is allowed?
     *
     * @param string $url
     * @param array<string> $allowed_hosts (Hosts allowed for absolute URLs, case-insensitive)
     *
     * @return bool
     */

    private function _isSafeRedirectUrl(string $url, array $allowed_hosts): bool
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
