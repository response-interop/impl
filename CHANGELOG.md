# Change Log

## 1.1.0

Update to interface 1.1.0, and fix bugs found in review.

- Added _ResponseFactory_.
- Cookie values use `rawurlencode()`; cookie names are not encoded.
- Invalid cookie names and attributes, header field names, and header values
  now throw.
- Cookie attribute names are lower-cased.
- The status line is sent last, so a 200 with `location` stays 200.
- Write, read, encode, and file failures throw a _ResponseException_.
- _FileResponseBody_ sends an RFC 6266 `filename*`, and no more than its
  `content-length`.
- Requires interface `^1.1`; CI runs on `1.x`.

## 1.0.0

First stable release.

## 1.0.0-beta2

Updated to latest interface.

## 1.0.0-dev1

Initial release for private review.
