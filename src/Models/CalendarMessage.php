<?php

namespace LiturgicalCalendar\Components\Models;

/**
 * One message of a `/calendar` response.
 *
 * Since API v6 a message is an object: `text` (translated, may contain HTML),
 * `kind` (what it reports: `added`, `moved`, `suppressed`, `reinstated`,
 * `coinciding`, `grade_changed`, `renamed`, `not_applied`, `settings`,
 * `data_issue` or `info`), `date` (RFC 3339, present when the message is about
 * one day) and `event_keys` (the celebrations it is about, the one it is about
 * first). Earlier APIs send a plain string, read here as a message with that
 * text, no kind, no date and no keys.
 *
 * `kind` is kept as the string the API sent, so a kind added by a later API
 * is not lost.
 *
 * @package LiturgicalCalendar\Components\Models
 */
final class CalendarMessage implements \Stringable
{
    /**
     * @param string $text The translated message; may contain HTML
     * @param string|null $kind What the message reports; null for a pre-v6 string message
     * @param string|null $date The day the message is about (RFC 3339), when it is about one day
     * @param list<string> $eventKeys The celebrations the message is about
     */
    public function __construct(
        public readonly string $text,
        public readonly ?string $kind = null,
        public readonly ?string $date = null,
        public readonly array $eventKeys = []
    ) {
    }

    /**
     * Create an instance from a message as the API sends it.
     *
     * @param mixed $message A v6 message (array or object) or a pre-v6 string
     * @throws \InvalidArgumentException If the message is neither, or has no text
     */
    public static function fromApi(mixed $message): self
    {
        if (is_string($message)) {
            return new self($message);
        }
        if (is_object($message)) {
            $message = get_object_vars($message);
        }
        if (!is_array($message)) {
            throw new \InvalidArgumentException('Expected a string, an array or an object for a calendar message, got ' . gettype($message));
        }
        if (!isset($message['text']) || !is_string($message['text'])) {
            throw new \InvalidArgumentException('A calendar message must have a string `text`');
        }

        $kind      = isset($message['kind']) && is_string($message['kind']) && '' !== $message['kind'] ? $message['kind'] : null;
        $date      = isset($message['date']) && is_string($message['date']) && '' !== $message['date'] ? $message['date'] : null;
        $eventKeys = [];
        if (isset($message['event_keys']) && is_array($message['event_keys'])) {
            foreach ($message['event_keys'] as $key) {
                if (is_string($key)) {
                    $eventKeys[] = $key;
                }
            }
        }

        return new self($message['text'], $kind, $date, $eventKeys);
    }

    /**
     * The message in the API's v6 shape; `date` only when there is one.
     *
     * A pre-v6 string message has no kind, so it has no `kind` key either.
     *
     * @return array{text: string, kind?: string, date?: string, event_keys: list<string>}
     */
    public function toArray(): array
    {
        $array = ['text' => $this->text];
        if (null !== $this->kind) {
            $array['kind'] = $this->kind;
        }
        if (null !== $this->date) {
            $array['date'] = $this->date;
        }
        $array['event_keys'] = $this->eventKeys;
        return $array;
    }

    /**
     * The message's text, so code that printed a pre-v6 string message keeps working.
     */
    public function __toString(): string
    {
        return $this->text;
    }
}
