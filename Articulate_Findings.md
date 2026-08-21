# What Rise and Storyline actually report

Everything here was established from real published packages and complete wire
traces of real learner attempts — not from documentation, and not from reading
the runtime and reasoning about it. Where a claim came from documentation it
says so. Where an earlier claim turned out to be wrong, it is recorded at the
bottom rather than quietly deleted, because the wrong ones cost the most time
and are the ones most likely to be assumed again.

**Read this before changing anything in `app/Services/Cmi5/`.** Several of the
corrections below were made twice.

---

## How to settle a question about a package

In rough order of how quickly they give an answer:

1. **The raw feed.** Attempt → *Everything the package sent* → Download JSON.
   Statement verbs, every HTTP call, every state document. This settled in one
   look what several rounds of reading minified JavaScript had got wrong.
2. **Articulate's own documentation.** The knowledge-check question was
   answered by one search after three rounds of reverse engineering.
3. **The package itself** — `cmi5.xml`, `runtime-data.js`, `data.js`. Static,
   authoritative about structure, says nothing about runtime behaviour.
4. **The minified runtime.** Last resort. It tells you what the code *can* do,
   which is not the same as what it *does* — see corrections 11 and 12.

---

## Rise 360

### Two different builds

The **Only load in LMS** setting switches the whole export pipeline, not a flag:

| | Only-load-in-LMS ON | OFF |
|---|---|---|
| Driver | modular `scormdriver/lms-interface.js` | classic Rustici driver |
| Content | `scormcontent/runtime-data.js` | `scormcontent/lib/lzwcompress.js` |
| Settings live in | `__DRIVER_CONFIG__` JSON in the launch page | plain `var`s in `scormcontent/index.html` |
| Guard | `__CONFIG__` → `"loadOnlyInLms": true` | `var allowOutsideDriver = true` |
| Assets | `assets/ai-generated-image-1.jpg` | `assets/<hash>/ai-generated-image.jpg` |

Both speak identical cmi5. `PackageIngestService` reads settings from both.

### Read from the package

- **`cmi5.xml`** — course id, AU id, `moveOn`, `masteryScore` (often absent),
  `<objectives>` giving lesson titles.
- **`runtime-data.js`** — `__jsonp("runtime-data.js","<base64 of JSON>")`.
  Contains `course.lessons[].items[]` with `family` / `type` / `variant`.
  This is the only source of block totals.
- **Export settings** — `quizId`, `storylineId`, `completionPercentage`,
  `reporting`, `coursePackageVersion`, `resetLearnerData`.

**Two block shapes carry questions, and they are not alike:**

- A **knowledge check** is a *wrapper*. `block.title` is null and `block.id` is
  not what statements reference; the question sits at `block.items[0]` with its
  own `id`, `title` and `answers[]`.
- A **quiz item** *is* the question — `id`, `title` and `answers[]` on the item.

`answers[].correct` is a **real boolean on a quiz item** and the **string
`"True"` / `"False"` on a knowledge check**. A cast marks every knowledge-check
option correct, because `"False"` is a non-empty string.

### Statements sent (cmi5)

`initialized` · `answered` (per graded quiz question) · `completed` ·
`passed` / `failed` · `terminated`

- `answered` carries `definition.choices` — **the full option list** — plus
  `interactionType`, `description`, `correctResponsesPattern`,
  `result.response`, `result.success`, `result.duration`.
- Response ids are written `<activityId>#<choiceId>` while the choice list
  gives ids **bare**. Comparison must normalise both.
- **No progress statements in cmi5 mode.** Rise sends those for plain xAPI
  publishes only, which is why progress has to come from the resume document.
- `result.duration` on `completed` / `passed` / `failed` / `terminated` is
  **cumulative since initialize** — a running total, not an increment.

### State documents

| Document | Contents |
|---|---|
| `generic_data` | LZW over JSON, `{"v":3,"d":[codes]}` |
| `bookmark` | `#/lessons/<id>`, rewritten on every move |
| `cumulative_time` | total across sittings — **written only on a clean exit** |
| agent profile | `cmi5LearnerPreferences` — audio, speed, captions, language |

**The resume document has two disagreeing key dictionaries:**

```
lesson level   v = percentViewed (a number)   p = percentComplete
item level     v = isViewed (a flag)          pv = percentViewed
```

Item keys: `c` complete · `k` correct · `is` submitted · `sr` response ·
`s` selected_index · `x` selected_indices · `sa` shuffled_answer_indices ·
`r` retry_attempts · `vp` video_position · `i` nested items.

**What is actually written, observed:** every block entry is `{"c": 1}` with
nested `{"c": 1}`. In a real completed attempt there was **no `k`, no `sr`, no
`s`** anywhere. The dictionary describes what the format *can* hold; the
document holds completion and little else.

### Hard limits

- **Knowledge checks cannot report.** Articulate documents this: only quizzes
  are scored and can report to an LMS; knowledge checks are formative by
  design. Rise evaluates them locally to draw the feedback and writes nothing
  but completion. Questions that must appear in the record have to be **Quiz
  blocks**.
- **No per-block timing.** The resume document holds no clock.
- **`reporting: "passed-incomplete"` cannot express a failure.** In the runtime
  the failure branch is literally empty — `SetFailed()` is unreachable. Publish
  as **Passed/Failed**.
- **`quizId: null` means the package tracks pages viewed, not the quiz.** It
  then sends no score at all, and reports `passed` when the last page is seen.

---

## Storyline 360

### Read from the package

- **`cmi5.xml`** — AU id, `moveOn`. **No `masteryScore`, and zero
  `<objectives>`**, so no lesson map from the manifest.
- **`meta.xml`** — title, slide count, author, duration estimate.
- **`html5/data/js/data.js`** — `globalProvideData('data','<json>')`:
  - `scenes[].slides[]` with the author's **real titles**, `lmsId`,
    `trackViews`, `includeInSlideCounts`
  - `slideMap.slideRefs` — the slide order the resume document indexes into
  - `quizzes[].passPercent` and `scorings[].passPercent` — **80 in the test
    package, despite `cmi5.xml` declaring no mastery score**

Storyline states its structure better than Rise: slides have names, blocks do
not.

**Playervars that exist and are never sent:** `slideElapsedTime`,
`sceneElapsedTime`, `projectElapsedTime`, `projectSlidesViewed`,
`projectTotalSlides`, `projectProgress`, `sceneSlidesViewed`. Every one is
declared `resume:!1` — computed every frame, never persisted, gone when the tab
closes. Each slide object also carries its own accumulating `elapsedTime`.

### Statements sent

`initialized` · `attempted` · `experienced` ×N · `leave` ×N · `answered` ×N ·
`completed` · `passed` / `failed`

- **`experienced` and `leave` name the MODULE, never a slide.** The player's own
  xAPI layer (`bootstrapper.min.js`) has exactly three verbs and two object
  types — `OBJECT_MODULE` and `OBJECT_COURSE`. There is no slide-level object
  in it.
- **`leave` carries a real `result.duration`** (`PT0.88S`, `PT5.53S` — the
  content's own sub-second timing) attached to the module, so it cannot be
  attributed to a slide.
- **`answered`** — `object.id` ends `#Scene{N}_Slide{M}_MultiChoice_0_0`, which
  is **the only thing tying a statement to a slide**. Carries `description`
  (question text), `correctResponsesPattern`, `result.response`,
  `result.success`, `result.duration`, weighting.
- **`choices` is `null`.** Storyline never sends the option list.
  `result.response` is `<activityId>#<the answer text>`, url-encoded — so the
  answer's words are in the fragment.

Scene numbering counts **authored** scenes from one; the player's own
resume-prompt scene is not counted.

### State documents

| Document | Contents |
|---|---|
| `generic_data` | Storyline's own chunk format — see below |
| per-interaction | `<activityId>#Scene3_Slide1_MultiChoice_0_0` → JSON with `type`, `timestamp`, `correctResponses`, `learnerResponses`, `weighting`, `result`, `latency` (ms), `description`. **Still no options.** |
| `status`, `cumulative_time` | as Rise |

**There is no `bookmark` document — but there IS a bookmark.** The position
lives *inside* `generic_data` and changes on every move. This was missed three
times by looking for the document instead of the data.

### The `generic_data` format

Reverse-engineered from the player's own encoder and verified against four real
documents (587–885 bytes).

```
alphabet   0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ_$
           64 chars, 6 bits each, least-significant character first

chunk      [~<ONE digit>]<lengthString><payload>
           the ~ marker appears only when the payload exceeds 63 characters,
           and the digit is the CHARACTER COUNT of the length string

document   chunk(lengthOf(payload)) + payload
           payload is a flat sequence of chunks and must consume exactly
```

**The single digit matters.** `~245` is a two-character length of `"45"`, not a
245-character length. Reading the digits greedily works until a length string
happens to begin with a digit — which three real captures never did and the
fourth did.

Payload layout, consistently across every document seen:

| chunk | contents |
|---|---|
| 1 | a single character |
| **2** | **visited slides** — one pair per slide, first char = 1-based index into `slideMap.slideRefs` |
| 3 | flags |
| **4** | contains **`_player.<sceneId>.<slideId>`** — the current position |
| 5–6 | empty |
| 7+ | per-scene state, with `_default_Visited` / `_default_Selected_Disabled` markers |

### Hard limits

- **No option lists.** `choices: null`, and the per-interaction state documents
  don't carry them either. The slide's own data file *does* contain the option
  text, but as anonymous `acctext` objects indistinguishable from the question,
  button labels and feedback — scraping them yields lists containing "Submit".
  Only the answer given and the answer expected are recoverable.
- **Per-slide duration is not reported.** Derivable only from the position
  trail, on our clock.

---

## Capability summary

`N` native · `D` derived by us · `—` not obtainable

| | Rise | Storyline |
|---|:--:|:--:|
| Completion, pass/fail claim | N | N |
| Score | N | N |
| Pass mark in the manifest | N | — (but `data.js` has it: **D**) |
| Question text / answer / verdict | N | N |
| Time per question | N | N |
| Full option list | N | — |
| In-page questions | — | N |
| Which parts reached | D | D |
| Time per part | D | D |
| Revisits per part | D | D |
| Where they stopped | N | D |
| Course structure & titles | D (no block titles) | D (real slide titles) |
| Launches / attempts | D | D |

Both derive per-part time and revisits from a **position trail** — Rise's
`bookmark` document, Storyline's position embedded in `generic_data` — measured
on our clock, between reports. Not attention: a tab left open accrues.

---

## Corrections — assumptions that were wrong

Kept deliberately. Each of these was believed, acted on, and disproved.

**Duration**

1. *Session duration is the sum of the reported durations.* No — cmi5 puts a
   **cumulative** duration on `completed`, `passed`, `failed` and `terminated`.
   Adding them multiplied a 3-minute session into 6m42s. Take the largest.

**Rise's resume document**

2. *Lesson-level `v` is isViewed.* No — at lesson level `v` is percentViewed and
   `p` is percentComplete; at **item** level `v` is isViewed. Two dictionaries
   that disagree.
3. *Rise records only trackable blocks.* No — `i` is an array of **every**
   block. Lesson counts of 15 and 18 matched the outline exactly.
4. *A block with no entry was never opened.* No — it means **not tracked**.
   Rendering that as "never opened" reported ~100 of 119 blocks as skipped for a
   learner who read every one. Absence is not evidence.
5. *Knowledge-check answers are in the resume document under a key we're not
   reading.* No — they are **not recorded at all**. Four fixes were made chasing
   this (wrapper vs question id, selected index, shuffle order, block filing);
   all were real latent bugs, none was the cause. One documentation search
   settled it.
6. *`selected_index` / nested `items` were never decoded.* Partly true and worth
   fixing — the decoder knew the keys and `item()` discarded them — but it was
   not why knowledge checks read as unanswered.

**Matching statements to blocks**

7. *Positional fallback is a safe last resort.* No — taking the nth graded
   answer for the nth block handed a knowledge check five blocks into a chapter
   the fifth answer from the final quiz, and reported it as answered and
   correct. Confident nonsense is worse than a visible gap. Match on identity;
   return nothing when it fails.
8. *A knowledge check's block id identifies it.* No — the block is a wrapper
   with a null title; statements reference the **inner question's** id.
9. *`answers[].correct` is a boolean.* Only on quiz items. Knowledge checks send
   the string `"True"` / `"False"`.

**Storyline**

10. *Storyline sends per-slide `experienced` statements.* The driver has that
    path (`CMI5_SetBookmark`), and it does not fire. What arrives comes from the
    player's own xAPI layer and names the module.
11. *Storyline writes no bookmark, so revisits and per-slide time are
    impossible.* Wrong three times over. It writes no bookmark **document**; the
    position is inside `generic_data` and changes on every move. Looking for the
    document instead of the data cost the most time of anything here.
12. *Storyline rewrites `generic_data` into something unreadable on submit.* No
    — the post-submit document parses perfectly. The real fault was the greedy
    digit bug below, which surfaced intermittently because it depends on whether
    a chunk length happens to start with a digit.
13. *The `~` marker is followed by a run of digits.* No — exactly one. Survived
    three real captures by luck.
14. *Scene numbering includes the player's prompt scene.* No — authored scenes
    only, counted from one.

**SCORM**

15. *A namespace-tolerant parser should walk every declared namespace.* That
    returns everything in the **default** namespace twice — a two-item
    organization read as four. Use XPath `local-name()`.

**Process**

16. Reading minified runtime code repeatedly produced answers that were *partly*
    right, which is the most expensive kind. The raw feed and the vendor's
    documentation each settled in minutes what code-reading had got wrong over
    several rounds. **Ask for the artifact first.**
