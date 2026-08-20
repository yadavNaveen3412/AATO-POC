# Articulate integration — cmi5 POC

Delivers published Articulate content (Storyline 360 / Rise 360) inside AATO and
turns what the content reports into a training record.

Authoring stays in Articulate. There is no public authoring API and no headless
publish path, so the handoff is a published package uploaded by hand. **AATO does
not replace Articulate; it wraps it** — owning the version, the approval, the
delivery and the evidence.

## Why cmi5 and not SCORM

| | SCORM | cmi5 |
|---|---|---|
| Resume state | `suspend_data`, capped at 4,096 chars (1.2) / 4,000 (2004 2nd ed) / 64,000 (3rd–4th) | a State API document, uncapped |
| Completion rule | Storyline reports whichever criterion is met **first** — a course can record completion before the assessment | declared as `moveOn` in `cmi5.xml`, evaluated by the LMS |
| Completion vs pass/fail | conflated in SCORM 1.2 | separate, so "finished but failed" is expressible |
| Origin | needs `window.parent.API`, so content must share the app's origin | plain HTTP, so content can be isolated on its own host |

The last row is why `CMI5_CONTENT_BASE_URL` exists. A published package is
third-party JavaScript; served from the app's own origin it can read app storage
and call the API as the signed-in user.

## The loop

```
  Articulate                 AATO
  ──────────                 ────
  author  ─┐
  publish  │  package.zip
  download ┴──────────────►  POST /courses/{course}/packages     → draft version
                             POST /packages/{package}/publish    → active (2nd person)
                             POST /packages/{package}/launch     → session + launch URL
                                        │
                             learner's browser loads the package
                                        │
                             POST /cmi5/fetch                    → auth token (single use)
                             GET  /cmi5/lrs/activities/state     → LMS.LaunchData
                             POST /cmi5/lrs/statements           → completed / passed / …
                                        │
                             content_package_sessions            → the training record
```

## Tables

| Table | Holds |
|---|---|
| `content_packages` | one immutable version per upload; entry path, activity id, `moveOn`, the author's mastery score and **our** pass mark, title/description/language, the lesson map from `<objectives>`, the export settings read out of the launch page, sha256 |
| `content_package_sessions` | one row per launch — the attempt record; holds both what the content claimed and what we found, why they differ, and whether the mark was reported or derived |
| `content_package_statements` | raw xAPI, verbatim, append-only — the evidence behind every derived number |
| `content_package_states` | `LMS.LaunchData` and the AU's resume document |
| `content_package_agent_profiles` | learner preferences — audio, speed, captions, language; cmi5 scopes these to the person, not the course |
| `content_package_launch_tokens` | fetch token → auth token, hashes only |
| `content_package_traffic` | every HTTP call the package made, as it was made — a diagnostic, not evidence |

`content_packages` and `content_package_sessions` are registered with the
database-native audit engine. `content_package_statements` deliberately is not:
it is already append-only and the highest-volume table here.

## Running it

Only MariaDB is containerised. The backend and frontend run on the host.

```bash
docker compose up -d                      # database
cd backend && php artisan migrate --seed  # first run only
cd ..
bash scripts/start.sh                     # api :8001 · app :5174
```

`scripts/start.sh` runs both and stops both on Ctrl-C. It preflights PHP version
and extensions, database reachability, schema presence and port availability, so
a misconfiguration reports itself instead of arriving later as a 500.

It also exports `PHP_INI_SCAN_DIR` so `backend/php/aato.ini` is loaded. That file
raises `upload_max_filesize` and `post_max_size` to 512M — **PHP's 2M default
rejects every real Articulate package before the application sees the request.**
Running `php artisan serve` by hand skips this and uploads will fail.

Relevant `backend/.env` keys:

```
APP_URL=http://localhost:8001
FRONTEND_URL=http://localhost:5174
DB_HOST=127.0.0.1
CMI5_CONTENT_BASE_URL=       # empty = same origin; set to a separate host in production
CMI5_FETCH_TOKEN_TTL=300
CMI5_SESSION_MAX_HOURS=24
```

```bash
cd backend && php artisan test --filter Cmi5PackageLoopTest
```

The suite runs on the sqlite connection `phpunit.xml` configures.
`create_audit_system_procedures` now skips itself on non-MySQL drivers — it is
stored functions, procedures, triggers and events, none of which sqlite has, so
there was nothing to translate. Anything that exercises the audit trail itself
still has to run against MariaDB.

## Using it

**Course Content** in the sidebar (`/content`), visible to anyone with
`content.view`.

1. Pick a course.
2. **Upload package** (needs `content.upload`) — pick the `.zip`, add change
   notes. The result screen shows what was read out of `cmi5.xml`: launch file,
   authoring tool, completion rule, mastery score, course identifier. Any
   warnings must be acknowledged before the dialog closes.
3. The version appears as **draft**. Learners still get the previous one.
4. Set the **pass mark** on the draft row (needs `content.approve`). See below —
   without one, pass and fail are whatever the content chose to say.
5. Press **Approve**, as a second person. The uploader cannot approve their own
   version — the API refuses it. The pass mark locks at the same moment.
6. **Launch** opens the package fullscreen. Everything it reports goes to the
   cmi5 endpoints as it plays.
7. The **history icon** on any version opens its attempts. Clicking one opens
   the attempt in full: when it started, how far through the course the learner
   got and which lesson they are on, every question with the answer given and
   whether it was right, and the statement-by-statement timeline underneath.

Seeded accounts, all with password `123456789`:

| Account | Can |
|---|---|
| `instructor@test.com` | upload |
| `examiner@test.com` | approve |
| `admin@test.com` | both — but still cannot approve its own upload |

## Capabilities

`content,view` · `content,upload` · `content,approve`

`upload` and `approve` are separate authorities, and `publish` additionally
refuses to let the uploader approve their own version — segregation of duties is
enforced in the code, not left to who holds which capability.

## The pass mark

**Set one on every version that carries an assessment.** It is the single
setting that decides whether the training record means anything.

The content's own `passed` is not a result. A Rise course published to track
course completion sends `passed` the moment the last page is viewed — no score,
no reference to the quiz, and with Passed/Incomplete reporting no way to send a
failure at all. A learner who answers every question wrong is reported
identically to one who answers them all right.

So AATO decides instead:

| Pass mark | Score reported | Recorded as |
|---|---|---|
| set | at or above | passed |
| set | below | **failed**, whatever the content claimed |
| set | none reported | **unknown**, with the reason on the record |
| not set | either | whatever the content said, marked as the content's finding |

The content's own claim is never overwritten — it is kept in `au_success`, and
where the two disagree both are shown with the reason. The mark also travels to
the content: cmi5 puts it in `LMS.LaunchData` as `masteryScore` and requires the
AU to use it in place of whatever was configured in Articulate, so the learner
and the register are held to the same standard.

It can only be set while a version is a draft. Moving the bar under a version
learners have already sat would silently re-decide records that were already
made.

### When the content sends no score

A pass mark cannot be applied to a number that never arrives, and a package
published to track pages viewed sends none. The fix is to republish — see below.
Where that is not possible, a version can be switched to **grade from the
recorded answers**: Articulate sends one `answered` statement per question with
the response and whether it was right, and a mark can be worked out of them.

It is off by default, and it is a fallback rather than a preference:

- A reported score always wins. Derivation only runs when none arrived.
- Question weightings are honoured where sent, and ungraded items — surveys,
  Likert questions — are listed but excluded from the mark.
- The result can still disagree with the authoring tool's own grading, over
  partial credit, over which retry counts, and over questions never reached.
  Articulate's grader knows those rules; we are reconstructing around them.
- Nothing is graded until the AU sends an end-of-course statement. A mark
  recomputed after each answer would read as a pass off the first correct one.

Every mark reached this way is stored with `score_source = derived` and carries
a **derived** badge everywhere it appears, including in the sentence explaining
the pass or fail. It is a reasonable figure. It is not the assessment engine's
finding, and the record never claims it is.

## Publishing rules for authors

These are choices made in Articulate that AATO cannot enforce, so they belong in
a controlled SOP:

1. Publish as **cmi5**, not SCORM or Web.
2. **Track the assessment, not the page count.** In Rise: Export → track using
   **quiz result**, reporting **Passed/Failed**, and set the quiz's passing
   score. The default — track by percentage of course viewed, reporting
   Passed/Incomplete — reports reaching the end and nothing else. AATO reads the
   published package's own export settings at upload and warns when this is how
   it was published, but it cannot fix it: the fix is a republish.
3. Storyline: configure **exactly one** completion criterion — the Course
   Completion Trigger. Storyline reports whichever criterion is satisfied first,
   so a second one can record a completion before the assessment is attempted.
4. On republish, leave the **course identifier unchanged**. AATO warns when it
   changes, because a changed identifier splits the learner history.
5. No externally hosted media — no YouTube/Vimeo embeds, no external fonts.
6. **Turn off usage telemetry.** Rise packages ship with
   `enableTelemetryCollection` on and POST to `https://metrics.articulate.com`
   on every launch, carrying browser, OS, screen, locale and a hash of the
   learner id. That is learner data leaving the organisation's control on every
   session, and it is a publish-time setting.
7. Storyline only: file the `.story` source. **Rise has no downloadable source**
   — for Rise content the published package is the only artifact that will ever
   exist, and it can never be regenerated.

## Known limits of this POC

- One AU per package. cmi5 allows several, including nested in `<block>`; the
  ingest takes the first.
- `GET /statements` returns an empty result. Content is not served query results.
- Activity **Profile** is not implemented — the document store keyed to an
  activity. Nothing has been observed asking for it. The Activities resource
  itself is implemented; the trace is what showed it was being asked for.
  Anything else appears in the attempt's HTTP tab as an unanswered call rather
  than disappearing.
- State documents are stored in a text column. Articulate sends text, but xAPI
  permits a binary state document and one would need a blob column. The trace
  handles non-UTF-8 by keeping it as labelled base64; the state store does not.
- Session time is recorded but **is not evidence of attention** — the authoring
  tool keeps counting while the learner switches tabs. Two figures are shown:
  what the content reported, and the wall-clock between launch and the last
  statement received. Neither is attention; the second at least comes from
  timestamps this LMS wrote.
- Per-lesson progress is read out of the AU's resume document, which is
  Articulate's own undocumented compressed format: LZW over JSON, lessons and
  the blocks inside them keyed by their **index** rather than by id, and every
  field abbreviated. There are two dictionaries and they disagree — at lesson
  level `v` is percentViewed (a number), at block level `v` is isViewed (a
  flag) — so the same document read at the wrong level silently turns "45%
  seen" into "seen: true". Both were taken from the runtime's own decoders.
  Lessons are matched to the manifest by ordinal, because position is the only
  thing the two sides share. The report distinguishes read, unreadable and
  absent: a lesson shows "not started" only when resume state was read and that
  lesson was genuinely missing from it. Nothing derived from it is treated as
  evidence; the statement journal is.
- Block *totals* are not available. The resume document records only the blocks
  a learner touched, and the number a lesson contains lives in Rise's own
  runtime data, which cmi5 does not expose. So the report says how many blocks
  were viewed and never "n of m".
- Choice answers are resolved across two id spaces. Articulate hangs a response
  identifier off the activity (`…/activity#cmsx737…`) while writing the same
  option's id bare in the definition, so the halves of one statement do not
  match on their face. Fill-in answers are literal text and need no resolving —
  that is the interaction type, not an inconsistency.
- Verified against a real Rise 360 cmi5 export: entry point `scormdriver/
  indexAPI.html`, `<objectives>` carrying the lesson titles, per-question
  `answered` statements with the question text and the learner's response, and
  cumulative durations on every end-of-course statement. Still unverified: a
  real Storyline export, strict-CSP behaviour, Rise identifier stability across
  republish, and resume across two sessions.
- Rise sends no progress statements in cmi5 mode. It sends them for plain xAPI
  publishes only, which is why progress has to come from the resume document.
- **An unfinished attempt reports no duration of its own.** cmi5 attaches
  `result.duration` to `completed`, `passed`, `failed` and `terminated` and to
  nothing else, so a learner who closes the tab half way through sends none.
  Combined with the point above — a learner reading a Rise chapter sends no
  statements at all, only resume-document writes — this used to leave an
  attempt sitting at 29% complete displaying `0s`.

  Two changes, and the split between them is the point. Liveness is now stamped
  on **every authenticated call the content makes**, not only on statements, so
  a State API write counts as the learner still being there; it is throttled
  (`CMI5_ACTIVITY_THROTTLE`, 30s) because this table is audited and Rise writes
  its resume document after almost every interaction. And where the content
  reported nothing, the screen shows the LMS's own observation marked with a
  tilde and named as such, rather than showing the content's absent figure as
  zero.

  `duration_seconds` still holds only what the content reported, and stays
  empty when it reported nothing. Backfilling it would destroy the distinction
  between a figure the assessment engine sent and one we inferred, which is the
  distinction the whole record rests on. The observed figure is a **lower
  bound**: it ends at the last sign of life, so a learner who sat reading a page
  for ten minutes and then closed the tab is credited only up to their last
  call.

## Seeing everything the package sends

Open an attempt and switch to **Everything the package sent**. Four things, none
of them summarised:

| | |
|---|---|
| Statements | exactly as received, including extensions this LMS makes no use of |
| State | the AU's resume documents, raw and — where the format is Articulate's own — decoded |
| Preferences | the Agent Profile documents cmi5 keeps against the learner |
| HTTP | every call, with headers, bodies, status and timing |

The HTTP tab is the one that answers a question the others cannot: **is the
package trying to do something we are ignoring?** A call answered with a 404
leaves no statement, no state and no trace of having been made, so a catch-all
route sits behind every `cmi5/*` path and records what reached it. Anything it
caught is listed at the top of the tab as an endpoint the content wanted and did
not get. An empty list is the answer worth having.

**Download JSON** hands the whole feed over as one file.

It has already earned its place. The first real launch showed
`GET /lrs/activities` going unanswered — the xAPI Activities resource, which
Articulate calls once at startup to ask what the activity is, then stamps onto
every statement it sends. A 404 there is survivable, and its client falls back
to an activity carrying nothing but an id, so the only symptom was that every
statement in the journal identified the course by IRI and never by name. That is
now answered from the manifest, and nothing about it would have been visible
without the trace.

The trace is a diagnostic. It duplicates every statement body, keeps whatever
the content put in one, and grows with every launch:

```
CMI5_TRACE=false        # before anything a real learner touches
```

Switching it off costs the trace and nothing else — statements, state and
preferences are stored either way.

## Repairing a record

Every figure on an attempt is derived from statements that are kept verbatim and
never modified, so a fault in how they were read is repairable:

```bash
php artisan cmi5:reproject --session=<id>     # one attempt
php artisan cmi5:reproject --package=<id>     # one version
php artisan cmi5:reproject --all
```

It clears the derived columns and replays the journal. The statements are not
touched. This is the reason the journal is worth its storage — without it the
only remedy for a projection bug would be asking learners to sit the course
again, which is not a remedy.
