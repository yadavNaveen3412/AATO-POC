<?php

namespace App\Services\Zoom;

use RuntimeException;

/**
 * The instructor pressed Start and every pool account is observably running a
 * class right now — typically because an earlier class overran past its
 * scheduled end.
 *
 * Distinct from NoHostAvailableException, which is about the SCHEDULE. This one
 * is about the world: the booking was valid, and reality did not cooperate.
 *
 * It carries a message the instructor can act on ("Host 1 is still running
 * Avionics Theory, which overran — press Start again in a few minutes"), and
 * the action it asks for already exists: the try-again button was built for the
 * browser-sign-in case and serves this one unchanged.
 *
 * Rendered as 409.
 */
class HostBusyException extends RuntimeException
{
}
