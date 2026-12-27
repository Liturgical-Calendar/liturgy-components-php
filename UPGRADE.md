# Upgrade Guide

This guide helps you upgrade to use the new PSR-compliant HTTP client features in the Liturgical Calendar Components library.

## Table of Contents

- [Overview](#overview)
- [What's new in v4.5.0](#whats-new-in-v450)
- [What's new in v4.4.0](#whats-new-in-v440)
- [What's new in v4.3.0](#whats-new-in-v430)
- [What's new in v4.2.0](#whats-new-in-v420)
- [What's new in v4.1.0](#whats-new-in-v410)
- [Breaking Changes](#breaking-changes)
- [New Features](#new-features)
- [Migration Examples](#migration-examples)
  - [Basic Usage (No Changes Required)](#basic-usage-no-changes-required)
  - [Adding HTTP Caching](#adding-http-caching)
  - [Adding Logging](#adding-logging)
  - [Adding Retry Logic](#adding-retry-logic)
  - [Adding Circuit Breaker](#adding-circuit-breaker)
  - [Production-Ready Setup](#production-ready-setup)
- [Performance Improvements](#performance-improvements)
- [Troubleshooting](#troubleshooting)

---

## Overview

The library now implements **PSR-7** (HTTP Messages), **PSR-17** (HTTP Factories), **PSR-18** (HTTP Client), **PSR-3** (Logging), and **PSR-16** (Simple Cache) standards, providing:

- **HTTP Response Caching** - Reduce API calls and improve performance
- **Structured Logging** - Monitor and debug HTTP requests
- **Retry Logic** - Automatic retry of failed requests with exponential backoff
- **Circuit Breaker** - Prevent cascading failures when services are down
- **Flexible HTTP Clients** - Swap between Guzzle, native PHP, or custom implementations

**Good News:** Up to and including 3.x, all changes were **100% backward compatible** — existing code
continued to work without modification. **v4.0.0 is the first release that changes rendered output**; see
[Breaking Changes](#breaking-changes) below. For v4.1.0 to v4.5.0, which are mostly additive and corrective, see
[What's new in v4.5.0](#whats-new-in-v450), [What's new in v4.4.0](#whats-new-in-v440), [What's new in v4.3.0](#whats-new-in-v430),
[What's new in v4.2.0](#whats-new-in-v420) and [What's new in v4.1.0](#whats-new-in-v410).
One v4.4.0 change touches existing code: a calendar message is now a `CalendarMessage` rather than a string, so code
that tested `is_string()` on one reads `->text` instead (see [What's new in v4.4.0](#whats-new-in-v440)).

---

## What's new in v4.5.0

Translations only, from Weblate; no code changes.

- Italian: the WebCalendar caption reads "Calendario liturgico: …", and calendar and rite names follow Italian capitalisation
  ("Calendario Romano generale", "Rito romano", "Rito ambrosiano").
- Hungarian and Croatian: the column heading for the celebration ("Ünneplés", "Slavlje").

## What's new in v4.4.0

A small compatibility update: the library reads calendar messages in the shape the API sends from v6.

From API v6 each item of a `/calendar` response's `messages` is an object, `{text, kind, date?, event_keys}`, rather than a
string (LiturgicalCalendarAPI#1303). `Models\LiturgicalCalendar::$messages` is now a list of `Models\CalendarMessage`, whatever
API it reads:

- `text`: the translated message, which may contain HTML;
- `kind`: what it reports (`moved`, `suppressed`, `coinciding`, ...), or `null` for a string from an earlier API;
- `date`: the day it is about (RFC 3339), or `null`;
- `eventKeys`: the celebrations it is about, the one it is about first.

A `CalendarMessage` converts to its text, so `echo $message` and string concatenation keep working; code that tested
`is_string()` on a message, or passed one where a `string` is typed, reads `$message->text` instead.
`LiturgicalCalendar::toArray()` gives each message in the API's v6 shape.

## What's new in v4.3.0

Additive. `ApiClient::getInstance()` accepts a new `apiKey` option, `ApiClient::defaultApiKey()` reads the
`LITCAL_API_KEY` environment variable, and a new `Http\ApiKeyHttpClient` decorator does the sending. Code written
against 4.2 needs no changes.

The API requires a project key from v6. Pass `'apiKey' => '...'` (or set `LITCAL_API_KEY`) and every request,
metadata included, carries it as the `X-Api-Key` header. The key is wrapped around the client as the outermost
layer, so it also wraps a caller-supplied `httpClient`. Inner layers receive the header; the bundled
`CachingHttpClient` keeps it out of cache keys and `LoggingHttpClient` redacts it, and a custom cache or logging layer
must do the same. It is secret: server-side only, never printed into a page. The default API
address is unchanged.

---

## What's new in v4.2.0

Additive. `Year` gains two new methods, `Year::min()` and `Year::rite()`; `Rite` gains `Rite::resolve()`; and
`ApiOptions` accepts a new `rite` option. No method was removed and no existing signature changed. Code written
against 4.1 needs no changes, and an `ApiOptions` form that never mentions a rite renders exactly the markup it
rendered before.

### The year input knows the rite's floor

`ApiOptions`'s year input has always rendered `min="1970"`, the first year the API computes for the Roman rite. The
Ambrosian rite starts at 1976 — the first year of the reformed Ambrosian Missal — and the API refuses anything
earlier. Until now nothing in the PHP components said so, so an Ambrosian form happily offered years the request
built from it could not fetch.

`ApiOptions` takes a `rite` option for it, the same one `CalendarSelect` already takes, so a single options array
configures both and no caller has to reach through the form into its child input:

```php
use LiturgicalCalendar\Components\Rite;

$options = ['locale' => 'it-IT', 'rite' => Rite::AMBROSIAN];

$apiOptions     = new ApiOptions($options);      // year input renders min="1976"
$calendarSelect = new CalendarSelect($options);
```

The floor is settable on the input directly too, which is what the option does under the hood:

```php
$apiOptions->yearInput->rite(Rite::AMBROSIAN);   // renders min="1976"
$apiOptions->yearInput->rite(Rite::ROMAN);       // back to min="1970"
```

The floor is read from `Rite::minYear()` rather than restated, so a rite that gains a floor gains it in one place.
Both spellings take a `Rite` case or its string value and throw on any other string, matching `CalendarSelect::rite()`
and `CalendarRequest::rite()`. An options array that never mentions a rite gets the Roman rite, which is what every
release before this one did implicitly.

Note that the rite currently governs the year floor and nothing else. In particular `ApiOptions` does **not** disable
the Epiphany, Ascension, Corpus Christi and Eternal High Priest inputs under a rite that fixes them in its own books,
the way `liturgy-components-js` does — `Input::disabled()` is one-way, with no argument that puts an input back, so a
library that started disabling on rite grounds would leave a caller no way to recover. That is worth revisiting once
`disabled()` takes a boolean.

**A selected year below the new floor is clamped up to it.** Raising `min` alone would leave a re-rendered form
carrying, say, `1970` — valid under the Roman rite, below the Ambrosian floor — and the request built from it would
come back `400`. The input now renders `value="1976"` in that case. This is the one change in rendered output, and it
only ever fires for a year the API would have rejected. `liturgy-components-js` does the same thing on the same
transition, when a linked `RiteSelect` changes the rite.

Clamping applies only to a selected year that is a whole number within 1970–9999 — the range the API serves for some
rite. A value outside it, or one that is not a whole number, was never a servable year in the first place: it falls
back to the current year, as it has in every release, rather than being clamped to the floor.

### `Rite::resolve()`

Every method in the library that takes a rite takes `Rite|string`, and each one needed the same three lines to
normalize it. There were four byte-identical copies — `CalendarSelect::rite()`, `RiteSelect::selectedOption()`,
`CalendarRequest::rite()` and the new `Year::rite()` — so they now share one:

```php
Rite::resolve(Rite::AMBROSIAN);   // passes the case through
Rite::resolve('ambrosian');       // Rite::AMBROSIAN
Rite::resolve('byzantine');       // \Exception: Invalid rite: byzantine, valid values are: roman, ambrosian
```

Pure extraction: no signature changed, and the message is preserved verbatim, since each of those four components
has a test asserting it.

**Do not replace this with the built-in `Rite::from()`.** A backed enum already has one; it throws a `\ValueError`
that does not name the valid values, which is exactly why the four hand-rolled copies existed in the first place.

### `Year::min()`

The floor is also settable directly, for a range the rite does not dictate — an archive that begins later than the
API does, for instance:

```php
$apiOptions->yearInput->min(2000);
```

It accepts any year the API serves and throws for anything outside 1970–9999. There is no "already set" guard: the
floor is meant to be re-set whenever the rite changes, and the last call between `min()` and `rite()` wins. This
mirrors `YearInput.min()` in liturgy-components-js.

---

## What's new in v4.1.0

Additive and corrective: no method was removed, no signature changed, and nothing here alters the rendered output of a
component that was already resolving its locale successfully. Code written against 4.0 needs no changes.

### `CalendarRequest` understands rites

`CalendarSelect` became rite-aware in 4.0.0 and `CalendarRequest` did not, so the two halves of the library disagreed:
the select offered `lugano_ch`, and `$apiClient->calendar()->diocese('lugano_ch')` then built
`/calendar/diocese/lugano_ch`, which the API answers with a `400`.

```php
$calendar = $apiClient->calendar()
    ->rite(Rite::AMBROSIAN)
    ->diocese('lugano_ch')
    ->year(2026)
    ->get();
```

The API routes a rite as a bare segment named by the rite itself, between `calendar` and any nation or diocese pair —
`/calendar/ambrosian/diocese/lugano_ch/2026`. There is no `/calendar/rite/{rite}` spelling. The segment is emitted for
whichever rite you set, `roman` included; leave the rite unset and the URL keeps the prefix-free shape every earlier
release produced.

Requesting a nation under a rite with no national tier now throws an `InvalidArgumentException` rather than building
`/calendar/ambrosian/nation/CH` and failing at `get()`. The guard fires in either order, and only ever for a combination
the API cannot route — so no previously working call is affected.

### Components render in the locale you asked for

Two defects, both of which made a component fall back to the host process's locale without saying so.

**`en` never resolved.** The candidate ladder built its regional fallback by uppercasing the language, so `it` produced
`it_IT` and `fr` produced `fr_FR` — correct only because those are real locale names. English produced `en_EN`, which
exists on no system, so `setlocale()` returned false and the component rendered in whatever locale the process already
held. Region resolution now goes through CLDR likely subtags (`en` → `en_US`, `pt` → `pt_BR`), borrowed from the API's
`LocaleConfigurator`. An explicit region still wins: `pt_PT` is not rewritten to `pt_BR`.

**`LANGUAGE` was never set.** glibc's gettext reads it above `LC_MESSAGES`, so any host exporting `LANGUAGE` silently
overrode the library, and `LANGUAGE=C` switched translation off altogether. It is now pinned alongside the locale, and
restored with it by `CalendarSelect`, `RiteSelect` and `WebCalendar` — including the case where the host never set it,
and including the path where rendering throws.

If you were relying on a component rendering English because its locale silently failed to apply, it will now render the
locale you actually requested.

> [!IMPORTANT]
> `ApiOptions` is the exception, and this is the one behaviour worth checking before you upgrade. Its inputs translate
> when they render rather than when they are constructed, so it sets the locale and `LANGUAGE` and leaves both set. The
> locale half is long-standing; **the `LANGUAGE` pin is new in 4.1.0**, it overwrites whatever `LANGUAGE` the host had,
> and it is not restored. If your application relies on `LANGUAGE` for its own gettext output, set it again after
> rendering an `ApiOptions` form.

### Also in this release

- `WebCalendar::buildTable()` restores the process locale in a `finally`, so a render that throws part-way no longer
  strands the host in a locale it never chose.
- New `LocaleResolver` and `ScopedLocale` classes under `LiturgicalCalendar\Components\Locale`, should you want the
  same locale handling for your own gettext calls.
- `ApiOptions::resetForTesting()` and `Input::resetGlobals()` clear the process-global state those classes keep between
  instances. For tests only.

---

## Breaking Changes

### v4.0.0 — Rite awareness

Three changes to rendered output. None is opt-in, and no flag restores the old behaviour, which is why this is a
major rather than a minor with a note. No method was removed and no signature changed, so code that compiles
against 3.x still compiles against 4.0.

**1. `data-calendartype` values changed.** They now match liturgy-components-js:

| Before                                 | After                          |
| -------------------------------------- | ------------------------------ |
| `data-calendartype="nationalcalendar"` | `data-calendartype="national"` |
| `data-calendartype="diocesancalendar"` | `data-calendartype="diocesan"` |

The library emits this attribute and never reads it back, so this affects you only if your own CSS or JavaScript
selects on it. The API's `/calendar/nation/` and `/calendar/diocese/` route segments are a separate spelling and
are unchanged.

**2. Ambrosian dioceses no longer appear in the default diocese list.** `milano_it`, `bergam_it`, `novara_it` and
`lugano_ch` belong to the Ambrosian rite, and a `CalendarSelect` defaults to the Roman one. This is a correction —
they never belonged in the Roman list — but it is visible if you relied on the old rite-unaware list. To render
them, ask for the rite:

```php
$calendarSelect = new CalendarSelect(['locale' => 'it', 'rite' => 'ambrosian']);
```

Under a rite with no national tier the dioceses render as a flat list, with no national options and no
`<optgroup>` wrappers, because there is no national calendar to group them under.

**3. The empty option is named.** With `allowNull` set, its text changes from `---` to the rite-level calendar's
own localized name — "General Roman Calendar" or "Ambrosian Calendar". Selecting neither a nation nor a diocese
was never selecting nothing; the option now says what it selects.

**Also fixed in this release:** constructing a `CalendarSelect` against live metadata threw
`TypeError: hasNationalCalendarWithDioceses(): Argument #1 ($item) must be of type NationalCalendar, null given`.
The nation pass assumed every diocese's nation owns a national calendar, which is true only within the Roman
rite; `lugano_ch` sits in nation `CH`, which owns none. If you removed this component from a page because of that
crash, it can go back.

### Before v4.0.0

**None!** Those releases were fully backward compatible.

If you're using the library with default settings, no code changes are required.

### MetadataProvider Singleton Pattern (New Architecture)

**Starting from version 2.x**, the library introduced a centralized `MetadataProvider` singleton for all calendar metadata operations.

**Key Changes:**

- Metadata fetching and caching is now centralized through `MetadataProvider`
- API URL, HTTP client, cache, and logger are set **once** on first initialization and become **immutable**
- Validation methods are now **static** methods on `MetadataProvider`
- The `setUrl()` method has been removed from `CalendarSelect`
- `CalendarSelect::isValidDioceseForNation()` is now a static method

**Migration:**

Your existing code continues to work! However, for optimal use of the new architecture:

**Old Pattern** (still works):

```php
$calendar = new CalendarSelect(['url' => 'https://litcal.johnromanodorazio.com/api/dev']);
```

**New Pattern** (recommended):

```php
use LiturgicalCalendar\Components\Metadata\MetadataProvider;

// Initialize MetadataProvider once at application bootstrap
MetadataProvider::getInstance(
    apiUrl: 'https://litcal.johnromanodorazio.com/api/dev',
    httpClient: $httpClient,
    cache: $cache,
    logger: $logger
);

// Components automatically use the configured singleton
$calendar = new CalendarSelect();
```

**Validation Method Changes:**

```php
// Old (instance method - still works but deprecated pattern)
$calendar = new CalendarSelect();
$isValid = $calendar->isValidDioceseForNation('boston_us', 'US');

// New (static method - recommended)
$isValid = MetadataProvider::isValidDioceseForNation('boston_us', 'US');
// Or via CalendarSelect
$isValid = CalendarSelect::isValidDioceseForNation('boston_us', 'US');
```

See the **[MetadataProvider Architecture](#metadataprovider-architecture)** section below for complete documentation.

### ApiClient & CalendarRequest Pattern (New in v1.x)

**Starting from version 1.x**, the library introduced `ApiClient` as a centralized configuration point and `CalendarRequest` for fetching calendar data from the API.

**Key Changes:**

- `ApiClient` provides a singleton pattern for shared HTTP client, cache, logger, and API URL configuration
- `CalendarRequest` provides a fluent API for building calendar data requests
- Factory methods `$apiClient->calendar()` and `$apiClient->metadata()` are the recommended way to create requests
- All components automatically use the `ApiClient` configuration when available

**Migration:**

Your existing code continues to work! However, for optimal use of the new architecture:

**Old Pattern** (manual API calls):

```php
// Making raw API calls with curl or file_get_contents
$url = 'https://litcal.johnromanodorazio.com/api/dev/calendar/nation/IT/2024';
$response = file_get_contents($url);
$calendarData = json_decode($response);
```

**New Pattern** (recommended):

```php
use LiturgicalCalendar\Components\ApiClient;

// Initialize ApiClient once at application bootstrap
$apiClient = ApiClient::getInstance([
    'apiUrl' => 'https://litcal.johnromanodorazio.com/api/dev'
]);

// Use factory method to create calendar requests
$calendarData = $apiClient->calendar()
    ->nation('IT')
    ->year(2024)
    ->locale('it')
    ->get();
```

**Factory Methods:**

```php
// Fetch calendar data (returns fresh CalendarRequest instance each time)
$calendar = $apiClient->calendar()
    ->nation('US')
    ->year(2024)
    ->get();

// Access metadata (returns MetadataProvider singleton)
$metadata = $apiClient->metadata()->getMetadata();
```

**Direct Instantiation** (still supported):

```php
// CalendarRequest automatically uses ApiClient configuration if initialized
$request = new CalendarRequest();
$calendar = $request->nation('IT')->year(2024)->get();

// Or with explicit dependencies (for testing/custom configuration)
$request = new CalendarRequest($httpClient, $logger, $cache, $apiUrl);
```

**Benefits of Factory Method Pattern:**

- **Single entry point**: Only need to know about `ApiClient`
- **IDE autocomplete**: Typing `$apiClient->` shows all available endpoints
- **Type safety**: Return types ensure correct usage
- **Fresh instances**: `calendar()` returns new instances (no state pollution)
- **Consistent configuration**: All requests use the same HTTP client, cache, and logger

See the **[ApiClient Architecture](#apiclient-architecture)** section below for complete documentation.

---

## New Features

### 1. PSR-18 HTTP Client Support

Replace `file_get_contents()` with PSR-18 compliant HTTP clients (Guzzle, Symfony HTTP Client, etc.) for better performance and reliability.

### 2. HTTP Response Caching (PSR-16)

Cache API responses to reduce network calls and improve page load times.

**Supported Cache Backends:**

- **ArrayCache** (in-memory, included)
- **Symfony Cache** (Redis, Filesystem, APCu, Memcached)
- Any PSR-16 compatible cache

### 3. Logging (PSR-3)

Log all HTTP requests, responses, cache hits/misses, and errors for debugging and monitoring.

**Supported Loggers:**

- **Monolog** (recommended)
- **Symfony Logger**
- Any PSR-3 compatible logger

### 4. Retry Middleware

Automatically retry failed HTTP requests with exponential backoff.

**Features:**

- Configurable retry attempts (default: 3)
- Exponential or linear backoff
- Configurable status codes to retry (default: 408, 429, 500, 502, 503, 504)

### 5. Circuit Breaker Pattern

Prevent cascading failures by "opening" the circuit after too many consecutive failures.

**States:**

- **CLOSED**: Normal operation
- **OPEN**: Failing fast, blocking requests
- **HALF_OPEN**: Testing service recovery

### 6. Production-Ready Client

Pre-configured HTTP client with retry, circuit breaker, caching, and logging.

---

## Migration Examples

### Basic Usage (No Changes Required)

Your existing code continues to work:

```php
use LiturgicalCalendar\Components\CalendarSelect;

// Works exactly as before
$calendar = new CalendarSelect();
$html = $calendar->getSelect();
```

### Adding HTTP Caching

Reduce API calls by caching responses:

```php
use LiturgicalCalendar\Components\CalendarSelect;
use LiturgicalCalendar\Components\Metadata\MetadataProvider;
use LiturgicalCalendar\Components\Cache\ArrayCache;
use LiturgicalCalendar\Components\Http\HttpClientFactory;

// In-memory cache (request-scoped)
$cache = new ArrayCache();
$httpClient = HttpClientFactory::create();

// Initialize MetadataProvider with cache
MetadataProvider::getInstance(
    apiUrl: 'https://litcal.johnromanodorazio.com/api/dev',
    httpClient: $httpClient,
    cache: $cache,
    cacheTtl: 3600  // 1 hour
);

// Create component - uses MetadataProvider's cache
$calendar = new CalendarSelect();

// First call - fetches from API
$html1 = $calendar->getSelect();

// Second call - returns from cache (no API call!)
$html2 = $calendar->getSelect();
```

**With Persistent Cache (Symfony Cache):**

```php
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;
use LiturgicalCalendar\Components\Metadata\MetadataProvider;

// Persistent filesystem cache
$filesystemAdapter = new FilesystemAdapter('litcal', 3600, '/tmp/litcal-cache');
$cache = new Psr16Cache($filesystemAdapter);

// Initialize MetadataProvider with persistent cache
MetadataProvider::getInstance(
    apiUrl: 'https://litcal.johnromanodorazio.com/api/dev',
    cache: $cache,
    cacheTtl: 3600 * 24  // 24 hours
);

$calendar = new CalendarSelect();
```

### Adding Logging

Monitor HTTP requests and debug issues:

```php
use LiturgicalCalendar\Components\CalendarSelect;
use LiturgicalCalendar\Components\Metadata\MetadataProvider;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

// Create logger
$logger = new Logger('liturgical-calendar');
$logger->pushHandler(new StreamHandler('php://stderr', Logger::INFO));

// Initialize MetadataProvider with logger
MetadataProvider::getInstance(
    apiUrl: 'https://litcal.johnromanodorazio.com/api/dev',
    logger: $logger
);

// Create component - uses MetadataProvider's logger
$calendar = new CalendarSelect();

// All HTTP requests will be logged
$html = $calendar->getSelect();
```

**Example Log Output:**

```text
[2025-11-15 10:30:00] liturgical-calendar.INFO: HTTP GET request {"url":"https://litcal.johnromanodorazio.com/api/dev/calendars"}
[2025-11-15 10:30:01] liturgical-calendar.INFO: HTTP GET response {"status_code":200,"duration_ms":423.5}
```

### Adding Retry Logic

Automatically retry failed requests:

```php
use LiturgicalCalendar\Components\Http\HttpClientFactory;
use LiturgicalCalendar\Components\Metadata\MetadataProvider;
use LiturgicalCalendar\Components\CalendarSelect;

// Create HTTP client with retry support
$httpClient = HttpClientFactory::createWithRetry(
    maxRetries: 3,                        // Retry up to 3 times
    retryDelay: 1000,                     // Initial delay: 1 second
    useExponentialBackoff: true,          // Use exponential backoff
    retryStatusCodes: [500, 502, 503, 504] // Retry on these status codes
);

// Initialize MetadataProvider with retry-enabled client
MetadataProvider::getInstance(
    apiUrl: 'https://litcal.johnromanodorazio.com/api/dev',
    httpClient: $httpClient
);

$calendar = new CalendarSelect();
```

**Retry Behavior:**

- **Attempt 1**: Immediate request
- **Attempt 2**: Wait 1 second (2^0 * 1000ms)
- **Attempt 3**: Wait 2 seconds (2^1 * 1000ms)
- **Attempt 4**: Wait 4 seconds (2^2 * 1000ms)

### Adding Circuit Breaker

Prevent cascading failures:

```php
use LiturgicalCalendar\Components\Http\HttpClientFactory;
use LiturgicalCalendar\Components\Metadata\MetadataProvider;
use LiturgicalCalendar\Components\CalendarSelect;

// Create HTTP client with circuit breaker
$httpClient = HttpClientFactory::createWithCircuitBreaker(
    failureThreshold: 5,   // Open circuit after 5 failures
    recoveryTimeout: 60,   // Try recovery after 60 seconds
    successThreshold: 2    // Close circuit after 2 successes
);

// Initialize MetadataProvider with circuit breaker-enabled client
MetadataProvider::getInstance(
    apiUrl: 'https://litcal.johnromanodorazio.com/api/dev',
    httpClient: $httpClient
);

$calendar = new CalendarSelect();
```

**Circuit Breaker States:**

1. **CLOSED** (Normal): Requests pass through
1. **OPEN** (Failing): Blocks requests, fails immediately
1. **HALF_OPEN** (Testing): Allows limited requests to test recovery

### Production-Ready Setup

Combine all features for a robust production setup:

```php
use LiturgicalCalendar\Components\Http\HttpClientFactory;
use LiturgicalCalendar\Components\Metadata\MetadataProvider;
use LiturgicalCalendar\Components\CalendarSelect;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

// 1. Setup cache (Redis)
$redis = RedisAdapter::createConnection('redis://localhost');
$cache = new Psr16Cache(new RedisAdapter($redis, 'litcal', 3600));

// 2. Setup logger
$logger = new Logger('liturgical-calendar');
$logger->pushHandler(new StreamHandler('/var/log/litcal.log', Logger::WARNING));

// 3. Create production-ready HTTP client
// Includes: Circuit Breaker + Retry + Caching + Logging
$httpClient = HttpClientFactory::createProductionClient(
    cache: $cache,
    logger: $logger,
    cacheTtl: 3600,          // 1 hour cache
    maxRetries: 3,           // 3 retry attempts
    failureThreshold: 5      // Circuit breaker threshold
);

// 4. Initialize MetadataProvider with the already-decorated production client
// Note: Don't pass cache/logger again - they're already in the production client
MetadataProvider::getInstance(
    apiUrl: 'https://litcal.johnromanodorazio.com/api/dev',
    httpClient: $httpClient
);

// 5. Create components - they automatically use the configured MetadataProvider
$calendar = new CalendarSelect();
```

**Middleware Stack (innermost to outermost):**

1. Base HTTP Client (Guzzle or file_get_contents)
1. Circuit Breaker (protects against cascading failures)
1. Retry (retries failed requests)
1. Caching (caches successful responses)
1. Logging (logs all operations)

---

## Performance Improvements

### Cache Hit Rates

With caching enabled:

- **First request**: ~400ms (API call)
- **Cached requests**: <1ms (no network)
- **Typical cache hit rate**: 80-95% on production sites

### Recommended Cache TTLs

| Data Type          | Recommended TTL   | Rationale                                    |
| ------------------ | ----------------- | -------------------------------------------- |
| Calendar Metadata  | 24 hours (86400s) | Changes infrequently                         |
| Locale Information | 24 hours (86400s) | Very stable (supported locales per calendar) |
| Calendar Data      | 1 week (604800s)  | Liturgical calendar data is stable long-term |

### Example Performance Gains

**Before (without cache):**

- 10 page loads = 10 API calls = ~4 seconds total

**After (with cache):**

- 10 page loads = 1 API call + 9 cache hits = ~0.4 seconds total
- **90% faster!**

---

## Troubleshooting

### Cache Not Working

**Problem:** Responses not being cached

**Solutions:**

1. Verify cache is injected:

   ```php
   $calendar = new CalendarSelect([], null, null, $cache); // ✓ Correct
   $calendar = new CalendarSelect([], null, null);         // ✗ No cache
   ```

1. Check cache permissions (filesystem cache):

   ```bash
   chmod 777 /tmp/litcal-cache
   ```

1. Verify cache backend is working:

   ```php
   $cache->set('test', 'value', 60);
   var_dump($cache->get('test')); // Should print 'value'
   ```

### Logs Not Appearing

**Problem:** No log entries

**Solutions:**

1. Verify logger is injected:

   ```php
   $calendar = new CalendarSelect([], null, $logger); // ✓ Correct
   ```

1. Check log level:

   ```php
   // Too high - won't log INFO/DEBUG
   $logger->pushHandler(new StreamHandler('log.txt', Logger::ERROR));

   // Correct - logs everything
   $logger->pushHandler(new StreamHandler('log.txt', Logger::DEBUG));
   ```

1. Check file permissions:

   ```bash
   chmod 666 /var/log/litcal.log
   ```

### Circuit Breaker Opening Unexpectedly

**Problem:** Circuit breaker opens during normal operation

**Solutions:**

1. Increase failure threshold:

   ```php
   // More tolerant
   $httpClient = HttpClientFactory::createWithCircuitBreaker(
       failureThreshold: 10  // Was: 5
   );
   ```

1. Check underlying service health
1. Review logs for actual failures:

   ```php
   $logger->pushHandler(new StreamHandler('php://stderr', Logger::DEBUG));
   ```

### Retry Taking Too Long

**Problem:** Retries add too much latency

**Solutions:**

1. Reduce retry attempts:

   ```php
   $httpClient = HttpClientFactory::createWithRetry(
       maxRetries: 1,  // Was: 3
       retryDelay: 500 // Was: 1000
   );
   ```

1. Use linear backoff instead of exponential:

   ```php
   $httpClient = HttpClientFactory::createWithRetry(
       useExponentialBackoff: false
   );
   ```

1. Don't retry certain status codes:

   ```php
   $httpClient = HttpClientFactory::createWithRetry(
       retryStatusCodes: [503, 504] // Only retry 503/504
   );
   ```

---

## MetadataProvider Architecture

The `MetadataProvider` class provides centralized management of calendar metadata with the following features:

### Singleton Pattern with Immutable Configuration

All configuration is set **once** on first initialization and becomes **immutable** for the application lifetime:

```php
use LiturgicalCalendar\Components\Metadata\MetadataProvider;

// First call - initializes with configuration
MetadataProvider::getInstance(
    apiUrl: 'https://litcal.johnromanodorazio.com/api/dev',
    httpClient: $httpClient,
    cache: $cache,
    logger: $logger,
    cacheTtl: 86400  // 24 hours
);

// All subsequent calls return the same singleton (parameters ignored)
$provider = MetadataProvider::getInstance();
```

### Complete Example with Production Setup

```php
use LiturgicalCalendar\Components\Metadata\MetadataProvider;
use LiturgicalCalendar\Components\Http\HttpClientFactory;
use LiturgicalCalendar\Components\CalendarSelect;
use LiturgicalCalendar\Components\ApiOptions\Input\Locale;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

// 1. Setup cache and logger
$redis = RedisAdapter::createConnection('redis://localhost');
$cache = new Psr16Cache(new RedisAdapter($redis, 'litcal', 3600));
$logger = new Logger('litcal');
$logger->pushHandler(new StreamHandler('/var/log/litcal.log', Logger::WARNING));

// 2. Create HTTP client with all features
$httpClient = HttpClientFactory::createProductionClient(
    cache: $cache,
    logger: $logger,
    cacheTtl: 3600,
    maxRetries: 3,
    failureThreshold: 5
);

// 3. Initialize MetadataProvider ONCE at application bootstrap
// Note: Don't pass cache/logger again - they're already in the production client
MetadataProvider::getInstance(
    apiUrl: 'https://litcal.johnromanodorazio.com/api/dev',
    httpClient: $httpClient
);

// 4. Create components - they automatically use the configured singleton
$calendarSelect = new CalendarSelect();
$locale = new Locale();

// 5. Use static validation methods
$isValid = MetadataProvider::isValidDioceseForNation('boston_us', 'US');
```

### Static Validation Methods

No need to create instances or pass URLs:

```php
// Check if diocese belongs to nation
$isValid = MetadataProvider::isValidDioceseForNation('boston_us', 'US');

// Get configured API URL
$apiUrl = MetadataProvider::getApiUrl();

// Get metadata endpoint URL (API URL + /calendars)
$metadataUrl = MetadataProvider::getMetadataUrl();

// Check if metadata is cached
$isCached = MetadataProvider::isCached();
```

### Two-Tier Caching Strategy

1. **Process-wide cache** (static property) - Persists for PHP process lifetime, takes precedence
1. **PSR-16 cache** (optional) - Used only for initial HTTP fetch

```php
// First component - fetches from API
$calendar1 = new CalendarSelect();

// Second component - uses process-wide cache (no API call)
$calendar2 = new CalendarSelect();

// Long-running processes: manually clear cache when needed
MetadataProvider::clearCache();
```

### Component Integration

Components that use MetadataProvider:

- `CalendarSelect` - Calendar dropdown selection
- `Locale` (ApiOptions) - Locale dropdown selection

Both automatically use the globally configured singleton. The API URL is configured globally via MetadataProvider, not per component:

```php
// NO need to pass HTTP client, cache, logger, or URL
// The API URL is configured globally via MetadataProvider::getInstance()
$calendarSelect = new CalendarSelect([
    'locale' => 'en'
]);

// All component instances use the same MetadataProvider configuration
$anotherSelect = new CalendarSelect();
```

### Best Practices

1. **Initialize once at bootstrap**: Configure MetadataProvider in your application's initialization code
1. **Use static methods**: Prefer `MetadataProvider::isValidDioceseForNation()` over instance methods
1. **Long-running processes**: Call `clearCache()` periodically to refresh metadata
1. **Testing**: Use `resetForTesting()` in test setup for isolation

---

## ApiClient Architecture

The `ApiClient` class provides centralized management of API configuration with the following features:

### ApiClient - Singleton Pattern with Immutable Configuration

All configuration is set **once** on first initialization and becomes **immutable** for the application lifetime:

```php
use LiturgicalCalendar\Components\ApiClient;

// First call - initializes with configuration
$apiClient = ApiClient::getInstance([
    'apiUrl' => 'https://litcal.johnromanodorazio.com/api/dev',
    'httpClient' => $httpClient,
    'cache' => $cache,
    'logger' => $logger,
    'cacheTtl' => 86400  // 24 hours
]);

// All subsequent calls return the same singleton (parameters ignored)
$sameClient = ApiClient::getInstance();
```

### Factory Methods for API Endpoints

Use factory methods to create API request instances:

```php
// Calendar data requests (returns fresh CalendarRequest instance)
$calendarData = $apiClient->calendar()
    ->nation('IT')
    ->year(2024)
    ->locale('it')
    ->epiphany('JAN6')
    ->ascension('THURSDAY')
    ->get();

// Metadata access (returns MetadataProvider singleton)
$metadata = $apiClient->metadata()->getMetadata();
```

### CalendarRequest Fluent API

The `CalendarRequest` class provides a fluent API for building calendar data requests:

```php
use LiturgicalCalendar\Components\ApiClient;

$apiClient = ApiClient::getInstance([
    'apiUrl' => 'https://litcal.johnromanodorazio.com/api/dev'
]);

// General Roman Calendar
$calendar = $apiClient->calendar()
    ->year(2024)
    ->locale('en')
    ->epiphany('SUNDAY_JAN2_JAN8')
    ->ascension('SUNDAY')
    ->corpusChristi('SUNDAY')
    ->eternalHighPriest(true)
    ->get();

// National Calendar
$calendar = $apiClient->calendar()
    ->nation('US')
    ->year(2024)
    ->locale('en')
    ->get();

// Diocesan Calendar
$calendar = $apiClient->calendar()
    ->diocese('BOSTON_US')
    ->year(2024)
    ->locale('en')
    ->get();
```

### Complete Production Example with ApiClient

```php
use LiturgicalCalendar\Components\ApiClient;
use LiturgicalCalendar\Components\Http\HttpClientFactory;
use LiturgicalCalendar\Components\CalendarSelect;
use LiturgicalCalendar\Components\WebCalendar;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

// 1. Setup cache and logger
$redis = RedisAdapter::createConnection('redis://localhost');
$cache = new Psr16Cache(new RedisAdapter($redis, 'litcal', 3600));
$logger = new Logger('litcal');
$logger->pushHandler(new StreamHandler('/var/log/litcal.log', Logger::WARNING));

// 2. Create HTTP client with all features
$httpClient = HttpClientFactory::createProductionClient(
    cache: $cache,
    logger: $logger,
    cacheTtl: 3600,
    maxRetries: 3,
    failureThreshold: 5
);

// 3. Initialize ApiClient ONCE at application bootstrap
$apiClient = ApiClient::getInstance([
    'apiUrl' => 'https://litcal.johnromanodorazio.com/api/dev',
    'httpClient' => $httpClient
]);

// 4. Create UI components - they automatically use ApiClient configuration
$calendarSelect = new CalendarSelect();

// 5. Fetch calendar data via factory method
$calendarData = $apiClient->calendar()
    ->nation('US')
    ->year(2024)
    ->locale('en')
    ->get();

// 6. Display the calendar
$webCalendar = new WebCalendar($calendarData);
echo $webCalendar->buildTable();

// 7. Access metadata
$metadata = $apiClient->metadata()->getMetadata();
```

### Static Configuration Accessors

Access configuration without creating new instances:

```php
// Get configured HTTP client
$httpClient = ApiClient::getHttpClient();

// Get configured API URL
$apiUrl = ApiClient::getApiUrl();

// Get configured cache
$cache = ApiClient::getCache();

// Get configured logger
$logger = ApiClient::getLogger();

// Check if ApiClient is initialized
if (ApiClient::isInitialized()) {
    // Use shared config
}
```

### Configuration Patterns

#### Pattern 1: Provide Pre-Decorated HTTP Client (Recommended for Production)

```php
// Create production-ready HTTP client with all middleware
$httpClient = HttpClientFactory::createProductionClient(
    cache: $cache,
    logger: $logger,
    cacheTtl: 3600,
    maxRetries: 3,
    failureThreshold: 5
);

// Initialize ApiClient with decorated client
// Note: Don't also pass cache/logger - they're already in $httpClient
ApiClient::getInstance([
    'apiUrl' => 'https://litcal.johnromanodorazio.com/api/dev',
    'httpClient' => $httpClient  // Already decorated
]);
```

#### Pattern 2: Let ApiClient Create the HTTP Client

```php
// ApiClient creates production client using cache/logger
ApiClient::getInstance([
    'apiUrl' => 'https://litcal.johnromanodorazio.com/api/dev',
    'cache' => $cache,
    'logger' => $logger,
    'cacheTtl' => 86400
]);
```

### ApiClient - Best Practices

1. **Initialize once at bootstrap**: Configure ApiClient in your application's initialization code
1. **Use factory methods**: Prefer `$apiClient->calendar()` over `new CalendarRequest()`
1. **Avoid double-wrapping**: Don't pass both `httpClient` AND `cache`/`logger` to getInstance()
1. **Testing**: Use `ApiClient::resetForTesting()` in test setup for isolation
1. **Future endpoints**: The factory pattern makes it easy to add new endpoints like `$apiClient->events()` or `$apiClient->missals()`

---

## Questions?

- **GitHub Issues**: <https://github.com/Liturgical-Calendar/liturgy-components-php/issues>
- **Documentation**: See PSR_COMPATIBILITY.md for implementation details
- **Examples**: See examples/ directory for working code samples

---

**Generated with Claude Code**
**Last Updated**: 2025-11-18
