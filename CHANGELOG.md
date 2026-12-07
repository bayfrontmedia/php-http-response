# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

- `Added` for new features.
- `Changed` for changes in existing functionality.
- `Deprecated` for soon-to-be removed features.
- `Removed` for now removed features.
- `Fixed` for any bug fixes.
- `Security` in case of vulnerabilities

## [3.0.0] - 2026.12.07

### Upgrading from v2

v3 contains breaking changes:

- PHP `^8.4` is required.
- `getStatusCode()` returns an `int`. Use `getReasonPhrase()` for the reason phrase.
- `getHeaders()` returns each header's values as an array (`['Content-Type' => ['text/html']]`).
- Header values must be strings: `setHeaders(['X-Rate-Limit-Remaining' => 99])` throws, use `'99'`.
- Header names and values are validated, and invalid ones (including an empty array of values) throw `InvalidHeaderException`.
- `setStatusCode()` accepts any code from 100 to 599, and the reason phrase list only contains IANA registered codes.
- `redirect()` no longer calls `exit`, no longer resets headers set beforehand, and clears the body. Call `exit` yourself if needed.
- `redirect()` only accepts status codes 301, 302, 303, 307 and 308. Other 3xx codes throw `InvalidStatusCodeException`.
- `send()` throws `HeadersSentException` if output has already started, and does not send a body for 1xx, 204 and 304 responses or HEAD requests.
- `sendJson()` sends `application/json; charset=utf-8`, escapes HTML characters by default, and throws `JsonException` if encoding fails.
- `removeHeaders()` also removes headers set with `setHeaders()`. Previously, a header set with `setHeaders()` was still sent.
- A response can only be sent once: sending it again throws `ResponseSentException`, even after `reset()`.
- `EmitterInterface` implementations must implement `file()`.
- Exceptions have moved to the `Bayfront\HttpResponse\Exceptions` namespace, 
  e.g. `Bayfront\HttpResponse\InvalidStatusCodeException` is now `Bayfront\HttpResponse\Exceptions\InvalidStatusCodeException`.
- All exceptions extend `Bayfront\HttpResponse\Exceptions\HttpResponseException`.

### Added

- Added `getReasonPhrase` method
- Added `safeRedirect` method, which only allows relative paths and allowed hosts
- Added `fromPsr7` method to create a response from a PSR-7 response
- Added `hasHeader`, `getHeader` and `removeHeader` methods
- Added `sendFile` method, which streams a file without loading it into memory
- Added `isSent` method, and protection against sending a response more than once
- Added `EmitterInterface` and `NativeEmitter`, so responses can be sent without PHP's native functions
- Added support for multiple values for a header (e.g. `Set-Cookie`)
- Added `$flags` parameter to `sendJson`, which now also accepts `JsonSerializable`
- Added `HttpResponseException` base exception, plus `HeadersSentException`, `InvalidFileException`, 
  `InvalidHeaderException`, `InvalidUrlException` and `ResponseSentException`
- Added PHPUnit tests, PHPStan (level 9) and a GitHub Actions workflow which runs `composer analyse` 
  and `composer test` on PHP 8.4 and 8.5

### Changed

- Requires PHP `^8.4`
- `getStatusCode` returns an `int`
- `getHeaders` returns an array of values for each header
- Header names are case-insensitive
- `setStatusCode` accepts any code from 100 to 599
- Status code phrases now only include IANA registered codes
- `redirect` no longer calls `exit` or resets headers, and clears the body
- `redirect` only accepts status codes 301, 302, 303, 307 and 308
- `setHeaders` sets no headers if any header is rejected
- `send` throws `HeadersSentException` if output has already started
- `send`, `sendJson`, `redirect` and `safeRedirect` throw `ResponseSentException` if the response has already been sent
- `removeHeaders` also removes headers set with `setHeaders`
- `send` does not send a body for 1xx, 204 and 304 responses or HEAD requests
- `sendJson` sends `charset=utf-8` and escapes HTML characters by default
- `Response` is now `final`, and uses strict types

### Fixed

- Fixed status code 205 phrase (`Reset Content`), and added 206 (`Partial Content`)
- Fixed `reset` not clearing headers to be removed
- Fixed `removeHeaders` overwriting names from previous calls
- Fixed `sendJson` sending an empty body when encoding fails

### Security

- Header names and values are validated to prevent header injection

## [2.0.3] - 2024.12.26

### Fixed

- Fixed bug in `send` method resetting response

## [2.0.2] - 2024.12.23

### Added

- Tested up to PHP v8.4.
- Updated GitHub issue templates

## [2.0.1] - 2023.02.03

### Fixed

- Fixed uninitialized typed property for `getBody` method

## [2.0.0] - 2023.01.23

### Added

- Added support for PHP 8

## [1.4.0] - 2022.01.23

### Changed

- Updated `sendJson` method to return `Content-Type` of `application/json`
- Miscellaneous code cleanup

## [1.3.0] - 2021.04.21

### Added

- Added support for additional status codes.

## [1.2.1] - 2021.02.28

### Fixed

- Fixed bug in `send` method where unnecessary `exit()` was causing destructors not to be called.

## [1.2.0] - 2020.11.27

### Added

- Added `removeHeaders` method.

## [1.1.1] - 2020.11.23

### Fixed

- Fixed bug in `send` method where `$_SERVER` may not be set.

## [1.1.0] - 2020.10.20

### Added

- Added `reset` method.

## [1.0.0] - 2020.08.10

### Added

- Initial release.