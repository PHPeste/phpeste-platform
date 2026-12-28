<?php

declare(strict_types=1);

namespace PHPeste\Program\Schedule;

use PHPeste\Program\Models\Session;
use PHPeste\Program\Models\SessionSpeaker;

/**
 * Os palestrantes de um conjunto de sessões, sem repetir ninguém.
 */
final class SpeakerIds
{
    /**
     * @param  iterable<Session>  $sessions
     * @return list<string>
     */
    public static function of(iterable $sessions): array
    {
        $ids = [];

        foreach ($sessions as $session) {
            foreach ($session->speakers as $speaker) {
                /** @var SessionSpeaker $speaker */
                $ids[$speaker->user_id] = $speaker->user_id;
            }
        }

        return array_values($ids);
    }
}
