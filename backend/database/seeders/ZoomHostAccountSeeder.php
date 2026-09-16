<?php

namespace Database\Seeders;

use App\Models\ZoomHostAccount;
use Illuminate\Database\Seeder;

/**
 * The pool — ONE row, deliberately.
 *
 * ── WHY THE SECOND ZOOM ACCOUNT IS NOT IN HERE
 *
 * AATO has two Zoom accounts, and the second one's job in this POC is to play
 * the INSTRUCTOR, not a second licence. That test needs it kept OUT of the
 * pool:
 *
 *   Sign into Zoom in the browser as the second account. Then press Start in
 *   AATO. If the ZAK still lands you in the meeting as host of "AATO Zoom
 *   Host 1" — while the browser is signed in as somebody else entirely — the
 *   hand-off survives the messiest real case there is.
 *
 * That is the realistic instructor: a person with their own Zoom login, who has
 * never been given a licence, hosting on one belonging to the organisation.
 * Putting the account in this table would make it a pool licence and destroy
 * the test.
 *
 * ── ⚠️ BOTH LIMITS OF A ONE-ROW POOL, SO NEITHER IS A SURPRISE
 *
 * 1. Basic cuts every meeting at 40 minutes. A two-hour class cannot be
 *    demonstrated; production accounts are licensed, these are not.
 *
 * 2. One account at max_concurrent = 1 still demonstrates the over-booking
 *    guard — book 10:00-11:00, then try 10:30-11:30, and the second is refused
 *    because the only licence is taken. What it CANNOT show is re-allocation:
 *    §5A's "reserved account busy, move the class to a free one" needs
 *    somewhere to move TO. That branch needs a second licence, which means a
 *    third Zoom account, or a separate run with this account added as a host.
 */
class ZoomHostAccountSeeder extends Seeder
{
    public function run(): void
    {
        ZoomHostAccount::updateOrCreate(
            ['zoom_user_id' => 'naveen.yadav@argusoft.com'],
            [
                'label' => 'AATO Zoom Host 1',
                'max_concurrent' => 1,
                'is_active' => true,
            ],
        );
    }
}
