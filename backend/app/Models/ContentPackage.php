<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ContentPackage extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = "string";

    protected $fillable = [
        'course_id',
        'version_number',
        'title',
        'description',
        'language',
        'authoring_tool',
        'standard',
        'scorm_version',
        'storage_path',
        'entry_path',
        'activity_id',
        'au_id',
        'move_on',
        'mastery_score',
        'required_score',
        'score_policy',
        'lessons',
        'driver_config',
        'outline',
        'launch_method',
        'sha256',
        'status',
        'uploaded_by',
        'published_at',
        'change_notes',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'mastery_score' => 'float',
        'required_score' => 'float',
        'lessons' => 'array',
        'driver_config' => 'array',
        'outline' => 'array',
        'published_at' => 'datetime',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function sessions()
    {
        return $this->hasMany(ContentPackageSession::class);
    }

    /**
     * The pass mark this version is actually judged against.
     *
     * Ours first, the author's declaration second. cmi5 lets the LMS supply a
     * masteryScore in LMS.LaunchData and requires the AU to use it in place of
     * its own, so this is also the number the content is told to apply — the
     * same value decides the launch and the record.
     */
    /**
     * May a mark be worked out from the question statements when the content
     * sends none of its own?
     */
    public function gradesFromQuestions(): bool
    {
        return $this->score_policy === 'questions';
    }

    public function effectiveMasteryScore(): ?float
    {
        return $this->required_score ?? $this->mastery_score;
    }

    /**
     * Lesson id -> title, from the <objectives> block in cmi5.xml.
     *
     * Keyed on both the full objective IRI and its trailing id: the manifest
     * uses the IRI, the AU's bookmark and resume state use the bare id.
     */
    public function lessonTitles(): array
    {
        $titles = [];

        foreach ($this->lessons ?? [] as $lesson) {
            $title = $lesson['title'] ?? null;

            if (! is_string($title) || $title === '') {
                continue;
            }

            foreach ([$lesson['id'] ?? null, $lesson['short_id'] ?? null] as $key) {
                if (is_string($key) && $key !== '') {
                    $titles[$key] = $title;
                }
            }
        }

        return $titles;
    }

    /**
     * Rise output cannot be re-authored from anything we hold.
     *
     * Storyline keeps its editable source in a .story file the organisation
     * owns; Rise keeps it in Articulate's cloud and offers no download. For a
     * Rise package the published output is the only artifact that ever exists
     * on our side, so it has to be retained for the full record-retention
     * period and can never be regenerated.
     */
    public function sourceIsRetrievable(): bool
    {
        return $this->authoring_tool !== 'rise';
    }

    /**
     * The URL the learner's browser loads, before cmi5 parameters.
     *
     * Prefers config('cmi5.content_base_url') so the package can be served from
     * an origin that is not the application's — see the note in config/cmi5.php
     * about running third-party JavaScript on your own domain.
     *
     * The AU's url in cmi5.xml may already carry a query string, so it is split
     * off before the path is turned into a URL and re-attached afterwards;
     * url-encoding a '?' would break the launch.
     */
    public function launchBaseUrl(): string
    {
        [$entry, $query] = array_pad(explode('?', $this->entry_path, 2), 2, null);

        $path = trim($this->storage_path, '/').'/'.ltrim((string) $entry, '/');
        $override = config('cmi5.content_base_url');

        $url = $override
            ? rtrim($override, '/').'/'.$path
            : Storage::disk(config('cmi5.disk'))->url($path);

        return $query === null ? $url : "{$url}?{$query}";
    }
}
