<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The credentials of one cmi5 launch.
 *
 * Two of them, in sequence: the fetch token travels in the launch URL and can
 * be spent once, and spending it yields the auth token the AU uses for the
 * rest of its session. Only hashes are stored, so reading this table gives an
 * attacker nothing usable.
 */
class ContentPackageLaunchToken extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = "string";

    protected $fillable = [
        'content_package_session_id',
        'token_hash',
        'expires_at',
        'consumed_at',
        'auth_token_hash',
        'auth_expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
        'auth_expires_at' => 'datetime',
    ];

    public function session()
    {
        return $this->belongsTo(ContentPackageSession::class, 'content_package_session_id');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function fetchTokenIsSpendable(): bool
    {
        return $this->consumed_at === null && $this->expires_at->isFuture();
    }

    public function authTokenIsValid(): bool
    {
        return $this->auth_token_hash !== null
            && $this->auth_expires_at !== null
            && $this->auth_expires_at->isFuture();
    }

    /**
     * Spend the fetch token and issue the auth token.
     *
     * Returns the plaintext auth token exactly once — it is never recoverable
     * afterwards, because only the hash is kept.
     */
    public function exchange(): string
    {
        $authToken = Str::random(64);

        $this->fill([
            'consumed_at' => now(),
            'auth_token_hash' => self::hash($authToken),
            'auth_expires_at' => now()->addHours((int) config('cmi5.session_max_hours')),
        ])->save();

        return $authToken;
    }
}
