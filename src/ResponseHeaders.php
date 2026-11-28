<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

use ResponseInterop\Interface\ResponseHeadersCollection;
use ResponseInterop\Interface\ResponseTypeAliases;

/**
 * This implementation keeps 2 copies of each cookie: a string representation in
 * `$fields['set-cookie']`, and an array representation in `$cookies`.
 *
 * @phpstan-import-type response_cookie_array from ResponseTypeAliases
 * @phpstan-import-type response_cookie_attributes_array from ResponseTypeAliases
 * @phpstan-import-type response_cookie_name_string from ResponseTypeAliases
 * @phpstan-import-type response_cookie_value_string from ResponseTypeAliases
 * @phpstan-import-type response_header_field_string from ResponseTypeAliases
 * @phpstan-import-type response_header_value_string from ResponseTypeAliases
 */
class ResponseHeaders implements ResponseHeadersCollection
{
    /**
     * @var array<
     *     int|response_header_field_string,
     *     array<response_header_value_string>
     * >
     */
    protected array $fields = [];

    /**
     * @var array<int|response_cookie_name_string,response_cookie_array>
     */
    protected array $cookies = [];

    public function __construct(
        protected ResponseCookieHelper $cookieHelper = new ResponseCookieHelper(),
    ) {
    }

    /**
     * @inheritdoc
     */
    public function setHeader(string $field, string $value) : void
    {
        $this->normalizeField($field);
        $this->assertNotStatusField($field);
        $this->assertValidValue($value);

        if ($field === 'set-cookie') {
            $cookie = $this->parseCookie($value);
            $this->unsetHeader($field);
            $this->fields['set-cookie'] = [];
            $this->retainCookie($value, $cookie);
            return;
        }

        $this->unsetHeader($field);
        $this->fields[$field] = [$value];
    }

    /**
     * @inheritdoc
     */
    public function addHeader(string $field, string $value) : void
    {
        if (! $this->hasHeader($field)) {
            $this->setHeader($field, $value);
            return;
        }

        $this->normalizeField($field);
        $this->assertValidValue($value);

        if ($field === 'set-cookie') {
            $this->retainCookie($value, $this->parseCookie($value));
            return;
        }

        $this->fields[$field][] = $value;
    }

    /**
     * @inheritdoc
     */
    public function hasHeader(string $field) : bool
    {
        $this->normalizeField($field);
        return isset($this->fields[$field]);
    }

    /**
     * @inheritdoc
     */
    public function getHeader(string $field) : null|string|array
    {
        $this->normalizeField($field);
        $values = $this->fields[$field] ?? [];

        /**
         * @var null
         *     |response_header_value_string
         *     |array<response_header_value_string>
         */
        $value = match (count($values)) {
            0 => null,
            1 => $values[key($values)],
            default => $values,
        };

        return $value;
    }

    /**
     * @inheritdoc
     */
    public function unsetHeader(string $field) : void
    {
        $this->normalizeField($field);
        unset($this->fields[$field]);

        if ($field === 'set-cookie') {
            $this->cookies = [];
        }
    }

    /**
     * @inheritdoc
     */
    public function hasHeaders() : bool
    {
        return (bool) $this->fields;
    }

    /**
     * @inheritdoc
     */
    public function getHeaders() : array
    {
        $headers = $this->fields;

        foreach ($headers as $field => $values) {
            if (count($values) === 1) {
                $headers[$field] = $values[key($values)];
            }
        }

        return $headers;
    }

    /**
     * @inheritdoc
     */
    public function unsetHeaders() : void
    {
        $this->fields = [];
        $this->unsetCookies();
    }

    /**
     * @inheritdoc
     */
    public function setCookie(
        string $name,
        string $value,
        array $attributes = [],
    ) : void
    {
        $this->assertValidCookieName($name);
        $this->assertValidCookieAttributes($attributes);

        // Lower-case the attribute names, as parsing does, so that the array
        // matches the composed string when parsed.

        /** @var response_cookie_attributes_array */
        $attributes = array_change_key_case($attributes, CASE_LOWER);

        $cookie = [
            'name' => $name,
            'value' => $value,
            'attributes' => $attributes,
        ];

        $string = $this->cookieHelper->composeResponseCookieString($cookie);
        $this->cookies[$cookie['name']] = $cookie;
        $this->fields['set-cookie'] ??= [];
        $this->fields['set-cookie'][$name] = $string;
    }

    /**
     * @inheritdoc
     */
    public function hasCookie(string $name) : bool
    {
        return isset($this->cookies[$name]);
    }

    /**
     * @inheritdoc
     */
    public function getCookieAsArray(string $name) : ?array
    {
        return $this->cookies[$name] ?? null;
    }

    /**
     * @inheritdoc
     */
    public function getCookieAsString(string $name) : ?string
    {
        return $this->fields['set-cookie'][$name] ?? null;
    }

    /**
     * @inheritdoc
     */
    public function unsetCookie(string $name) : void
    {
        unset($this->fields['set-cookie'][$name]);
        unset($this->cookies[$name]);

        if (($this->fields['set-cookie'] ?? null) === []) {
            unset($this->fields['set-cookie']);
        }
    }

    /**
     * @inheritdoc
     */
    public function hasCookies() : bool
    {
        return (bool) $this->cookies;
    }

    /**
     * @inheritdoc
     */
    public function getCookiesAsArrays() : array
    {
        return $this->cookies;
    }

    /**
     * @inheritdoc
     */
    public function getCookiesAsStrings() : array
    {
        /** @var array<int|response_cookie_name_string,response_header_value_string> */
        $strings = $this->fields['set-cookie'] ?? [];
        return $strings;
    }

    /**
     * @inheritdoc
     */
    public function unsetCookies() : void
    {
        $this->cookies = [];
        $this->unsetHeader('set-cookie');
    }

    protected function normalizeField(string &$field) : void
    {
        $field = strtolower($field);

        if (! preg_match('/^[a-z_][a-z0-9_-]*$/D', $field)) {
            throw new ResponseException(
                "Header field name '{$field}' contains invalid characters, or is empty.",
            );
        }
    }

    /**
     * Rejects the CGI `status` field. Under php-cgi it replaces the status
     * line, so the response would go out with its value instead of the
     * `statusCode`.
     */
    protected function assertNotStatusField(string $field) : void
    {
        if ($field === 'status') {
            throw new ResponseException(
                "Header field name 'status' is not allowed; set the statusCode instead.",
            );
        }
    }

    protected function assertNotBlank(string $string) : void
    {
        if (trim($string) === '') {
            throw new ResponseException(
                "Expected non-blank string, actually blank.",
            );
        }
    }

    /**
     * Rejects blank values, and values that header() would refuse.
     */
    protected function assertValidValue(string $value) : void
    {
        $this->assertNotBlank($value);

        if (strpbrk($value, "\r\n\0") !== false) {
            throw new ResponseException(
                "Header value must not contain CR, LF, or NUL.",
            );
        }
    }

    /**
     * Rejects attributes that would compose into a different or broken
     * set-cookie string (such as a flag with any value, which browsers treat
     * as present), names or values that would inject further attributes or
     * headers, and known attributes whose values do not fit
     * `response_cookie_attributes_array`.
     *
     * @param array<mixed> $attributes
     */
    protected function assertValidCookieAttributes(array $attributes) : void
    {
        foreach ($attributes as $name => $value) {
            if (
                ! is_string($name)
                || $name === ''
                || strpbrk($name, "=,; \t\r\n\x0B\x0C\0") !== false
            ) {
                throw new ResponseException(
                    "Invalid cookie attribute name: '{$name}'.",
                );
            }

            if ($value !== true && ! is_string($value)) {
                throw new ResponseException(
                    "Cookie attribute '{$name}' must be a string or true.",
                );
            }

            if (is_string($value) && strpbrk($value, ";\r\n\0") !== false) {
                throw new ResponseException(
                    "Cookie attribute '{$name}' must not contain ';', CR, LF, or NUL.",
                );
            }

            if (is_string($value) && $value !== trim($value, " \t")) {
                throw new ResponseException(
                    "Cookie attribute '{$name}' must not begin or end with SP or HTAB.",
                );
            }

            $fits = match (strtolower($name)) {
                'secure', 'httponly', 'partitioned' => $value === true,

                'max-age'
                    => is_string($value)
                        && preg_match('/^-?[0-9]+$/D', $value) === 1,

                'expires', 'path', 'domain', 'samesite' => is_string($value),
                default => true,
            };

            if (! $fits) {
                throw new ResponseException(
                    "Cookie attribute '{$name}' has a value of the wrong kind.",
                );
            }
        }
    }

    /**
     * Rejects the same cookie names that setcookie() rejects.
     */
    protected function assertValidCookieName(string $name) : void
    {
        if ($name === '' || strpbrk($name, "=,; \t\r\n\x0B\x0C\0") !== false) {
            throw new ResponseException("Invalid cookie name: '{$name}'.");
        }
    }

    /**
     * @param response_header_value_string $setCookieString
     * @return response_cookie_array
     */
    protected function parseCookie(string $setCookieString) : array
    {
        $cookie = $this->cookieHelper->parseResponseCookieString($setCookieString);

        if ($cookie === null) {
            throw new ResponseException(
                "Could not parse set-cookie string: '{$setCookieString}'",
            );
        }

        $this->assertValidCookieName($cookie['name']);
        return $cookie;
    }

    /**
     * @param response_header_value_string $setCookieString
     * @param response_cookie_array $cookie
     */
    protected function retainCookie(string $setCookieString, array $cookie) : void
    {
        $this->fields['set-cookie'][$cookie['name']] = $setCookieString;
        $this->cookies[$cookie['name']] = $cookie;
    }
}
