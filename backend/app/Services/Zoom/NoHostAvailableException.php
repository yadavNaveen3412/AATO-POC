<?php

namespace App\Services\Zoom;

use RuntimeException;

/**
 * Every active pool account is already at max_concurrent for the requested
 * window, so the class cannot be booked.
 *
 * ⚠️ THIS IS THE SAFEGUARD, NOT A FAULT. Refusing here — at booking, hours or
 * days early — is what GUARANTEES a free seat when the instructor presses
 * Start. With six accounts at max_concurrent = 1, the seventh 10:00-11:00
 * class is refused the moment someone tries to book it, rather than discovered
 * at 09:59 with learners waiting.
 *
 * And the ceiling behind it is real: six accounts at one meeting each is six
 * simultaneous online classes, full stop. No code removes that. If this
 * exception fires against genuine demand, the answer is more licences.
 *
 * Rendered as 409.
 */
class NoHostAvailableException extends RuntimeException
{
}
