# Change Log

## 1.1.0

Update to interface 1.1.0, and fix bugs found by blind re-implementation and
conformance review.

- Added _ResponseFactory_.

- Cookie values use `rawurlencode()`/`rawurldecode()`, and names are no longer
  encoded, as with `setcookie()` and `$_COOKIE`.

- Cookie names that `setcookie()` would reject, and attribute names or values
  that would inject attributes, now throw, whether set, added as a
  `set-cookie` header, or composed, as do attribute values set with leading or
  trailing spaces or tabs. Attribute names are lower-cased, and parsed
  attributes are fitted to their types.

- Header field names must match `[a-z_][a-z0-9_-]*`, and a `status` field is
  refused; header values containing CR, LF, or NUL throw.

- _ResponseSender_ replaces headers PHP has already queued, except
  `set-cookie`; sends the status line last, so `location` no longer turns a
  200 into a 302; sends the body it prepared, even if `prepareResponse()`
  replaces it; throws on a short or failed write, and on an output that is not
  an open stream; skips forward, or throws, for an `$offset` on a stream that
  cannot seek; and calls `ob_flush()` in `flushResponse()` when writing to
  `php://output` through a flushable buffer. Write and read failures throw a
  _ResponseException_ even under an error handler that throws on warnings.

- _JsonResponseBody_ encodes while preparing, so an encoding failure throws a
  _ResponseException_ before any header is sent.

- _FileResponseBody_ throws a _ResponseException_ when it cannot size or open
  the file, and sends an ASCII `filename` plus an RFC 6266 `filename*`, instead
  of a percent-encoded `filename`. It sends no more than the `content-length`
  it announced, and throws if the file has shrunk since.

- Requires interface `^1.1`.

- Run CI on the `1.x` branch.

## 1.0.0

First stable release.

## 1.0.0-beta2

Updated to latest interface.

## 1.0.0-dev1

Initial release for private review.
