## PHP HTTP response

Easily send HTTP responses.

- [License](#license)
- [Author](#author)
- [Requirements](#requirements)
- [Installation](#installation)
- [Tests](#tests)
- [Upgrading from v2](#upgrading-from-v2)
- [Usage](#usage)

## License

This project is open source and available under the [MIT License](LICENSE).

## Author

<img src="https://cdn1.onbayfront.com/bfm/brand/bfm-logo.svg" alt="Bayfront Media" width="250" />

- [Bayfront Media homepage](https://www.bayfrontmedia.com?utm_source=github&amp;utm_medium=direct)
- [Bayfront Media GitHub](https://github.com/bayfrontmedia)

## Requirements

* PHP `^8.4` (Tested up to `8.5`)
* JSON PHP extension
* `psr/http-message` (optional, only for [fromPsr7](#frompsr7))

## Installation

```shell
composer require bayfrontmedia/php-http-response
```

## Tests

```shell
composer install
composer test
composer analyse
```

## Upgrading from v2

v3 contains breaking changes:

- PHP `^8.4` is required.
- `getStatusCode()` returns an `int`. Use `getReasonPhrase()` for the reason phrase.
- `getHeaders()` returns each header's values as an array (`['Content-Type' => ['text/html']]`).
- Header values must be strings: `setHeaders(['X-Rate-Limit-Remaining' => 99])` throws, use `'99'`.
- Header names and values are validated, and invalid ones throw `InvalidHeaderException`.
- `setStatusCode()` accepts any code from 100 to 599, and the reason phrase list only contains IANA registered codes.
- `redirect()` no longer calls `exit`, no longer resets headers set beforehand, and clears the body. Call `exit` yourself if needed.
- `send()` throws `HeadersSentException` if output has already started, and does not send a body for 1xx, 204 and 304 responses or HEAD requests.
- `sendJson()` sends `application/json; charset=utf-8`, escapes HTML characters by default, and throws `JsonException` if encoding fails.
- All exceptions extend `Bayfront\HttpResponse\HttpResponseException`.

## Usage

```php
use Bayfront\HttpResponse\Response;

$response = new Response();

$response->setStatusCode(201)
    ->setHeaders(['X-Request-Id' => 'abc123'])
    ->setBody('Created')
    ->send();
```

### Emitters

The constructor accepts an optional `$emitter` (`EmitterInterface|null`), which defaults to PHP's native header functions and output.
To send responses another way (for example in a long-running runtime, or to record them in tests),
pass an implementation of `Bayfront\HttpResponse\Emitter\EmitterInterface`:

```php
$response = new Response(new MyEmitter());
```

### Public methods

- [fromPsr7](#frompsr7)
- [reset](#reset)
- [setStatusCode](#setstatuscode)
- [getStatusCode](#getstatuscode)
- [getReasonPhrase](#getreasonphrase)
- [removeHeaders](#removeheaders)
- [setHeaders](#setheaders)
- [getHeaders](#getheaders)
- [setBody](#setbody)
- [getBody](#getbody)
- [send](#send)
- [sendJson](#sendjson)
- [redirect](#redirect)
- [safeRedirect](#saferedirect)

## fromPsr7

**Description:**

Creates a response from a PSR-7 response. Requires the `psr/http-message` package.

**Parameters:**

- `$psr_response` (`Psr\Http\Message\ResponseInterface`)
- `$emitter = null` (`EmitterInterface|null`)

**Returns:**

- (self)

**Throws:**

- `Bayfront\HttpResponse\InvalidStatusCodeException`
- `Bayfront\HttpResponse\InvalidHeaderException`

**Example:**

```php
Response::fromPsr7($psr_response)->send();
```

## reset

**Description:**

Resets status code, headers, headers to be removed and body.

**Parameters:**

- None

**Returns:**

- (self)

**Example:**

```php
$response->reset();
```

## setStatusCode

**Description:**

Sets status code to be sent with response. Any code from 100 to 599 is accepted.

**Parameters:**

- `$code` (int)

**Returns:**

- (self)

**Throws:**

- `Bayfront\HttpResponse\InvalidStatusCodeException`

**Example:**

```php
$response->setStatusCode(429);
```

## getStatusCode

**Description:**

Returns the status code to be sent with response.

**Parameters:**

- None

**Returns:**

- (int)

**Example:**

```php
echo $response->getStatusCode(); // 200
```

## getReasonPhrase

**Description:**

Returns the IANA reason phrase for the status code to be sent with response,
or an empty string if the status code is not registered.

**Parameters:**

- None

**Returns:**

- (string)

**Example:**

```php
echo $response->getReasonPhrase(); // OK
```

## removeHeaders

**Description:**

Sets header names to be removed when the response is sent.
This removes headers which were set outside this class (e.g. `X-Powered-By`).

**Parameters:**

- `$headers` (array): Header names

**Returns:**

- (self)

**Throws:**

- `Bayfront\HttpResponse\InvalidHeaderException`

**Example:**

```php
$response->removeHeaders([
    'X-Powered-By'
]);
```

## setHeaders

**Description:**

Sets headers to be sent with the response.

Header names are case-insensitive: setting a header replaces any existing
header with the same name. Use an array of values to send the same header
more than once (e.g. `Set-Cookie`). Values containing CR, LF or NUL characters are rejected.

**Parameters:**

- `$headers` (array): Header name => value, or array of values

**Returns:**

- (self)

**Throws:**

- `Bayfront\HttpResponse\InvalidHeaderException`

**Example:**

```php
$response->setHeaders([
    'X-Rate-Limit-Limit' => '100',
    'X-Rate-Limit-Remaining' => '99',
    'Set-Cookie' => [
        'theme=dark; Path=/',
        'lang=en; Path=/'
    ]
]);
```

## getHeaders

**Description:**

Returns headers to be sent with the response, as header name => array of values.

**Parameters:**

- None

**Returns:**

- (array)

**Example:**

```php
print_r($response->getHeaders());
```

## setBody

**Description:**

Sets body to be sent with the response.

**Parameters:**

- `$body` (string)

**Returns:**

- (self)

**Example:**

```php
$response->setBody('This is the response body.');
```

## getBody

**Description:**

Returns body to be sent with the response.

**Parameters:**

- None

**Returns:**

- (string)

**Example:**

```php
echo $response->getBody();
```

## send

**Description:**

Sends response.
The body is not sent for 1xx, 204 and 304 responses, or for HEAD requests.

**Parameters:**

- None

**Returns:**

- (void)

**Throws:**

- `Bayfront\HttpResponse\HeadersSentException`

**Example:**

```php
$response->send();
```

## sendJson

**Description:**

Sets Content-Type as `application/json; charset=utf-8`, encodes the given data as the body,
and sends the response.

By default, `<`, `>`, `&`, `'` and `"` are escaped so the output is safe to embed in HTML.

**Parameters:**

- `$data` (array|JsonSerializable)
- `$flags = Response::DEFAULT_JSON_FLAGS` (int): `json_encode()` flags; `JSON_THROW_ON_ERROR` is always added

**Returns:**

- (void)

**Throws:**

- `JsonException`
- `Bayfront\HttpResponse\HeadersSentException`

**Example:**

```php
$response->sendJson([
    'results' => [
        'user_id' => 5,
        'username' => 'some_username'
    ],
    'status' => 'OK'
]);
```

## redirect

**Description:**

Redirects to a given URL using a given status code.

Existing headers (e.g. `Set-Cookie`) are kept and the body is cleared.
Execution is not stopped: call `exit` after this method if required.

> [!WARNING]
> The URL is not checked: never pass user input to this method.
> Use [safeRedirect](#saferedirect) for URLs which may come from user input.

**Parameters:**

- `$url` (string)
- `$status = 302` (int): HTTP status code from 300 to 399

**Returns:**

- (void)

**Throws:**

- `Bayfront\HttpResponse\InvalidStatusCodeException`
- `Bayfront\HttpResponse\InvalidHeaderException`
- `Bayfront\HttpResponse\HeadersSentException`

**Example:**

```php
$response->redirect('https://www.example.com', 301);
exit;
```

## safeRedirect

**Description:**

Redirects to a relative path, or to an absolute http(s) URL whose host is allowed.

Relative paths must begin with a single `/`. Protocol-relative URLs (`//host`)
and other schemes (`javascript:`, `data:`, etc.) are rejected.

**Parameters:**

- `$url` (string)
- `$allowed_hosts = []` (array): Hosts allowed for absolute URLs, case-insensitive
- `$status = 302` (int): HTTP status code from 300 to 399

**Returns:**

- (void)

**Throws:**

- `Bayfront\HttpResponse\InvalidUrlException`
- `Bayfront\HttpResponse\InvalidStatusCodeException`
- `Bayfront\HttpResponse\InvalidHeaderException`
- `Bayfront\HttpResponse\HeadersSentException`

**Example:**

```php
use Bayfront\HttpResponse\InvalidUrlException;

try {
    $response->safeRedirect($_GET['return_to'] ?? '/', ['www.example.com']);
} catch (InvalidUrlException) {
    $response->redirect('/');
}

exit;
```
