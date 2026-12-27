<?php

namespace LiturgicalCalendar\Components\Tests\Support;

use RuntimeException;

/**
 * Reads a translation from a committed `.po` catalog, so that a test expects
 * whatever the catalog says rather than a copy of it.
 *
 * The catalogs are edited in Weblate, and a test that spells out a translation
 * breaks on the next correction there, which says nothing about the code. Worse,
 * a probe that compares against a copy ("is Italian working here?") turns into
 * a silent skip once the wording changes.
 */
final class PoCatalog
{
    private const I18N = __DIR__ . '/../../src/i18n';

    /**
     * The translation of `$msgid` in a domain's catalog for a language.
     *
     * Only what the catalogs here use is read: a single-line or continued
     * `msgid`, its `msgstr`, and no context or plural forms.
     *
     * @throws RuntimeException When the catalog is missing, or holds no
     *                          non-empty translation of `$msgid`.
     */
    public static function translation(string $domain, string $language, string $msgid): string
    {
        $path = sprintf('%s/%s/LC_MESSAGES/%s.po', self::I18N, $language, $domain);
        $po   = @file_get_contents($path);
        if (false === $po) {
            throw new RuntimeException("No catalog at $path.");
        }

        $entries = preg_split('/\R\s*\R/', $po) ?: [];
        foreach ($entries as $entry) {
            if (self::field($entry, 'msgid') === $msgid) {
                $msgstr = self::field($entry, 'msgstr');
                if (null === $msgstr || '' === $msgstr) {
                    break;
                }
                return $msgstr;
            }
        }

        throw new RuntimeException(sprintf('%s has no translation of %s.', $path, var_export($msgid, true)));
    }

    /**
     * The value of a keyword in one catalog entry, continuation lines joined.
     */
    private static function field(string $entry, string $keyword): ?string
    {
        $pattern = '/^' . $keyword . ' ("(?:[^"\\\\]|\\\\.)*")((?:\R"(?:[^"\\\\]|\\\\.)*")*)/m';
        if (1 !== preg_match($pattern, $entry, $match)) {
            return null;
        }

        preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $match[1] . $match[2], $parts);

        return stripcslashes(implode('', $parts[1]));
    }
}
