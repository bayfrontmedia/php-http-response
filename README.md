## PHP HTTP response

Easily send HTTP responses.

- [License](#license)
- [Author](#author)
- [Requirements](#requirements)
- [Installation](#installation)
- [Tests](#tests)
- [Usage](#usage)

## License

This project is open source and available under the [MIT License](LICENSE).

## Author

<img src="https://cdn1.onbayfront.com/bfm/brand/bfm-logo.svg" alt="Bayfront Media" width="250" />

- [Bayfront Media homepage](https://www.bayfrontmedia.com?utm_source=github&amp;utm_medium=direct)
- [Bayfront Media GitHub](https://github.com/bayfrontmedia)

## Requirements

- PHP `^8.0` (Tested up to `8.5`)
- JSON PHP extension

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

## Usage

### Exceptions

All exceptions thrown by this library extend `Bayfront\HttpResponse\Exceptions\HttpResponseException`,
so you can catch exceptions as narrowly or broadly as you like.

### Public methods

- [reset](#reset)
- [setStatusCode](#setstatuscode)
- [getStatusCode](#getstatuscode)
- [getReasonPhrase](#getreasonphrase)
- [removeHeaders](#removeheaders)
- [setHeaders](#setheaders)
- [getHeaders](#getheaders)
- [hasHeader](#hasheader)
- [getHeader](#getheader)
- [setBody](#setbody)
- [getBody](#getbody)
- [isSent](#issent)
- [send](#send)
- [sendFile](#sendfile)
- [sendJson](#sendjson)
- [redirect](#redirect)
- [safeRedirect](#saferedirect)

<hr />

### reset

**Description:**

Resets all headers (including status code) and body.

**Parameters:**

- None

**Returns:**

- (self)

**Example:**

```php
$response->reset();
```

<hr />

### setStatusCode

**Description:**

Sets status code to be sent with response.

**Parameters:**

- `$status` (int)

**Returns:**

- (self)

**Throws:**

- `Bayfront\HttpResponse\InvalidStatusCodeException`

**Example:**

```php
use Bayfront\HttpResponse\InvalidStatusCodeException;
use Bayfront\HttpResponse\Response;

$response = new Response();

try {
    
    $response->setStatusCode(429);
    
} catch (InvalidStatusCodeException $e) {
    die($e->getMessage());
}
```

<hr />

### getStatusCode

**Description:**

Returns the status code and associated phrase to be sent with response.

**Parameters:**

- None

**Returns:**

- (array)

**Example:**

```php
print_r($response->getStatusCode());
```

<hr />

### getReasonPhrase

**Description:**

Returns the reason phrase associated with the status code to be sent with response.

**Parameters:**

- None

**Returns:**

- (string)

**Example:**

```php
echo $response->getReasonPhrase();
```

<hr />

### removeHeaders

**Description:**

Sets header values to be removed with the response.

**Parameters:**

- `$headers` (array)

**Returns:**

- (self)

**Example:**

```php
$response->removeHeaders([
    'X-Powered-By'
]);
```

<hr />

### setHeaders

**Description:**

Sets header values to be sent with the response.

**Parameters:**

- `$headers` (array)

**Returns:**

- (self)

**Example:**

```php
$response->setHeaders([
    'X-Rate-Limit-Limit' => 100,
    'X-Rate-Limit-Remaining' => 99
]);
```

<hr />

### getHeaders

**Description:**

Returns array of headers to be sent with the response.

**Parameters:**

- None

**Returns:**

- (array)

**Example:**

```php
print_r($response->getHeaders());
```

<hr />

### hasHeader

**Description:**

Checks if a header has been set to be sent with the response.

Header names are case-insensitive. Headers set outside this class are not checked.

**Parameters:**

- `$name` (string)

**Returns:**

- (bool)

**Example:**

```php
if ($response->hasHeader('Content-Type')) {
    // Do something
}
```

<hr />

### getHeader

**Description:**

Returns the value of a header to be sent with the response, or `null` if the header has not been set.

Header names are case-insensitive. If the same header has been set more than once using a different case,
the value which will be sent (the last one set) is returned.
Headers set outside this class are not returned.

**Parameters:**

- `$name` (string)

**Returns:**

- (string|int|float|null)

**Example:**

```php
echo $response->getHeader('Content-Type');
```

<hr />

### setBody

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

<hr />

### getBody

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

<hr />

### isSent

**Description:**

Has the response been sent?

**Parameters:**

- None

**Returns:**

- (bool)

**Example:**

```php
if (!$response->isSent()) {
    $response->send();
}
```

<hr />

### send

**Description:**

Sends response.

**Parameters:**

- None

**Returns:**

- (void)

**Example:**

```php
$response->send();
```

<hr />

### sendFile

**Description:**

Sends a file as the response body, without loading it into memory.

End any output buffers started with `ob_start()` before calling this method,
otherwise the whole file is held in the buffer.

`Content-Type`, `Content-Length`, `Content-Disposition` and `X-Content-Type-Options: nosniff`
headers are set. The filename is encoded so non-ASCII names are supported.
Any body which has been set is not sent.

> [!WARNING]
> The path is not checked: never pass user input to this method.

**Parameters:**

- `$path` (string)
- `$filename = null` (string|null): Filename to show the client; defaults to the file's name
- `$content_type = 'application/octet-stream'` (string)
- `$inline = false` (bool): Display in the browser instead of downloading

**Returns:**

- (void)

**Throws:**

- `Bayfront\HttpResponse\Exceptions\InvalidFileException`

**Example:**

```php
$response->sendFile('/var/reports/2026-12.csv', 'December report.csv', 'text/csv');
```

<hr />

### sendJson

**Description:**

Sets Content-Type as `application/json`, and converts the given array to the JSON encoded body.

**Parameters:**

- `$array` (array)

**Returns:**

- (void)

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

<hr />

### redirect

**Description:**

Redirects to a given URL using a given status code.

> [!WARNING]
> The URL is not checked: never pass user input to this method.
> Use [safeRedirect](#saferedirect) for URLs which may come from user input.

**Parameters:**

- `$url` (string)
- `$status = 302` (int): HTTP status code to return

**Returns:**

- (void)

**Throws:**

- `Bayfront\HttpResponse\InvalidStatusCodeException`

**Example:**

```php
use Bayfront\HttpResponse\InvalidStatusCodeException;
use Bayfront\HttpResponse\Response;

$response = new Response();

try {

    $response->redirect('https://www.google.com', 301);

} catch (InvalidStatusCodeException $e) {
    die($e->getMessage());
}
```

<hr />

### safeRedirect

**Description:**

Redirects to a relative path, or to an absolute http(s) URL whose host is allowed.

Relative paths must begin with a single `/`. Protocol-relative URLs (`//host`)
and other schemes (`javascript:`, `data:`, etc.) are rejected.

**Parameters:**

- `$url` (string)
- `$allowed_hosts = []` (array): Hosts allowed for absolute URLs, case-insensitive
- `$status = 302` (int): HTTP status code to return

**Returns:**

- (void)

**Throws:**

- `Bayfront\HttpResponse\Exceptions\InvalidUrlException`
- `Bayfront\HttpResponse\InvalidStatusCodeException`

**Example:**

```php
use Bayfront\HttpResponse\Exceptions\InvalidUrlException;

// Query parameters can be arrays (e.g. ?return_to[]=x), so check the type first
$return_to = $_GET['return_to'] ?? '/';

try {
    $response->safeRedirect(is_string($return_to) ? $return_to : '/', ['www.example.com']);
} catch (InvalidUrlException) {
    $response->redirect('/');
}
```
