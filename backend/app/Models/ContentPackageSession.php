<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ContentPackageSession extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = "string";

    protected $fillable = [
        'content_package_id',
        'user_id',
        'registration',
        'launch_mode',
        'launched_at',
        'initialized_at',
        'terminated_at',
        'completion',
        'success',
        'au_success',
        'success_source',
        'success_note',
        'score_scaled',
        'score_raw',
        'score_min',
        'score_max',
        'score_source',
        'progress_percent',
        'last_activity_at',
        'duration_seconds',
        'satisfied',
        'satisfied_at',
        'launch_ip',
        'user_agent',
    ];

    /*
    | The same defaults the table carries.
    |
    | A freshly created model does not read them back from the database, so
    | without this a brand-new attempt has null where the column says
    | 'unknown', and the first statement to arrive tries to write that null
    | into a NOT NULL column. Stating them here keeps the object and the row
    | agreeing from the moment the row is made.
    */
    protected $attributes = [
        'completion' => 'unknown',
        'success' => 'unknown',
        'au_success' => 'unknown',
        'success_source' => 'au',
        'duration_seconds' => 0,
        'satisfied' => false,
    ];

    protected $casts = [
        'launched_at' => 'datetime',
        'initialized_at' => 'datetime',
        'terminated_at' => 'datetime',
        'satisfied_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'score_scaled' => 'float',
        'score_raw' => 'float',
        'score_min' => 'float',
        'score_max' => 'float',
        'progress_percent' => 'integer',
        'duration_seconds' => 'integer',
        'satisfied' => 'boolean',
    ];

    public function package()
    {
        return $this->belongsTo(ContentPackage::class, 'content_package_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function statements()
    {
        return $this->hasMany(ContentPackageStatement::class);
    }

    public function tokens()
    {
        return $this->hasMany(ContentPackageLaunchToken::class);
    }

    public function progressEvents()
    {
        return $this->hasMany(ContentPackageProgressEvent::class);
    }

    /**
     * Wall-clock seconds this LMS observed, launch to last sign of life.
     *
     * Reported next to duration_seconds rather than instead of it. They measure
     * different things and the gap between them is informative: duration is the
     * authoring tool's own timer, which the LMS cannot verify, while this is
     * bounded by timestamps the LMS wrote itself.
     */
    /**
     * Record that the content is still talking to us.
     *
     * Called for every authenticated cmi5 call, not only for statements. That
     * distinction is the whole point: a learner working through a Rise course
     * sends almost no statements while they read — progress lives in the
     * resume document, which arrives as a State API write — so a session whose
     * liveness was measured in statements alone looked abandoned the moment it
     * started, and an attempt left half-finished reported no duration at all.
     *
     * Throttled, because these calls are frequent and this table is audited.
     * The cost is that the recorded figure can lag reality by up to the
     * throttle window, which makes it a lower bound rather than a measurement
     * — and a lower bound is what it was always documented to be.
     *
     * Compared on raw timestamps rather than through Carbon's diff helpers,
     * whose sign and return type have changed between major versions.
     */
    public function markActive(?\DateTimeInterface $at = null): bool
    {
        $at ??= now();
        $throttle = max(0, (int) config('cmi5.activity_throttle', 30));

        if (
            $this->last_activity_at !== null
            && abs($at->getTimestamp() - $this->last_activity_at->getTimestamp()) < $throttle
        ) {
            return false;
        }

        $this->forceFill(['last_activity_at' => $at])->save();

        return true;
    }

    /**
     * The duration to put in front of a person, and where it came from.
     *
     * `duration_seconds` is what the content's own timer reported, and it stays
     * that and only that — inventing a value there would collapse the
     * distinction the whole record rests on. But cmi5 only carries a duration
     * on `completed`, `passed`, `failed` and `terminated`, so a learner who
     * closes the tab half way through reports none, and rendering that as `0s`
     * tells the reader they spent no time on a course they are 29% through.
     *
     * So: the content's figure when there is one, our own observation when
     * there is not, and never silently mixed.
     *
     * @return array{seconds: int|null, source: string}
     */
    public function displayDuration(): array
    {
        $reported = (int) $this->duration_seconds;

        if ($reported > 0) {
            return ['seconds' => $reported, 'source' => 'content'];
        }

        $elapsed = $this->elapsedSeconds();

        return $elapsed !== null && $elapsed > 0
            ? ['seconds' => $elapsed, 'source' => 'observed']
            : ['seconds' => null, 'source' => 'unknown'];
    }

    public function elapsedSeconds(): ?int
    {
        $end = $this->terminated_at ?? $this->last_activity_at;

        if ($this->launched_at === null || $end === null) {
            return null;
        }

        return max(0, $end->getTimestamp() - $this->launched_at->getTimestamp());
    }
}
