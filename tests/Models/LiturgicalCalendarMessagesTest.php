<?php

namespace LiturgicalCalendar\Components\Tests\Models;

use LiturgicalCalendar\Components\Models\CalendarMessage;
use LiturgicalCalendar\Components\Models\LiturgicalCalendar;
use PHPUnit\Framework\TestCase;

/**
 * A /calendar response's messages: objects since API v6, strings before it.
 */
final class LiturgicalCalendarMessagesTest extends TestCase
{
    /**
     * @param list<mixed> $messages
     */
    private static function calendar(array $messages): LiturgicalCalendar
    {
        $json = json_encode(['litcal' => [], 'settings' => ['year' => 2027], 'metadata' => [], 'messages' => $messages], JSON_THROW_ON_ERROR);
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        self::assertIsObject($data);
        return LiturgicalCalendar::fromArrayOrObject($data);
    }

    public function testReadsAV6MessageObject(): void
    {
        $calendar = self::calendar([
            [
                'text'       => "The Memorial '<i>Saint Wenceslaus</i>' coincides with another Memorial.",
                'kind'       => 'coinciding',
                'date'       => '2027-09-28T00:00:00+00:00',
                'event_keys' => ['StWenceslaus', 'StsLawrenceRuiz'],
            ]
        ]);

        $this->assertCount(1, $calendar->messages);
        $message = $calendar->messages[0];
        $this->assertInstanceOf(CalendarMessage::class, $message);
        $this->assertSame("The Memorial '<i>Saint Wenceslaus</i>' coincides with another Memorial.", $message->text);
        $this->assertSame('coinciding', $message->kind);
        $this->assertSame('2027-09-28T00:00:00+00:00', $message->date);
        $this->assertSame(['StWenceslaus', 'StsLawrenceRuiz'], $message->eventKeys);
    }

    public function testAMessageWithoutADateHasNone(): void
    {
        $message = self::calendar([['text' => 'The Chrism Mass is celebrated on Holy Wednesday.', 'kind' => 'settings', 'event_keys' => []]])->messages[0];

        $this->assertNull($message->date);
        $this->assertSame([], $message->eventKeys);
    }

    public function testReadsAPreV6StringMessage(): void
    {
        $message = self::calendar(['Some message'])->messages[0];

        $this->assertSame('Some message', $message->text);
        $this->assertNull($message->kind);
        $this->assertNull($message->date);
        $this->assertSame([], $message->eventKeys);
        $this->assertSame('Some message', (string) $message);
    }

    public function testToArrayGivesTheApiShape(): void
    {
        $messages = self::calendar([
            ['text' => 'Moved.', 'kind' => 'moved', 'date' => '2027-03-22T00:00:00+00:00', 'event_keys' => ['StJoseph', 'PalmSun']],
            ['text' => 'Undated.', 'kind' => 'info', 'event_keys' => []],
        ])->toArray()['messages'];

        $this->assertSame([
            ['text' => 'Moved.', 'kind' => 'moved', 'date' => '2027-03-22T00:00:00+00:00', 'event_keys' => ['StJoseph', 'PalmSun']],
            ['text' => 'Undated.', 'kind' => 'info', 'event_keys' => []],
        ], $messages);
    }

    public function testTheConstructorReadsStringMessagesToo(): void
    {
        $settings = self::calendar([])->settings;
        $calendar = new LiturgicalCalendar([], $settings, new \stdClass(), ['Some message', new CalendarMessage('Kept.', 'info')]);

        $this->assertSame('Some message', $calendar->messages[0]->text);
        $this->assertSame('info', $calendar->messages[1]->kind);
        $this->assertSame([['text' => 'Some message', 'event_keys' => []], ['text' => 'Kept.', 'kind' => 'info', 'event_keys' => []]], $calendar->toArray()['messages']);
    }

    public function testRejectsAMessageWithoutText(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::calendar([['kind' => 'info', 'event_keys' => []]]);
    }
}
