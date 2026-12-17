# Marginalia

Highlight a passage in a **Flarum 2** post or a **Syllabus** lesson, in one of
five colours, with a private note. Bookmark posts and lessons. Find all of it
again on your own **My highlights** page: searchable, grouped by where it is,
with a link straight back to the passage. Or mark a passage publicly, and the
sentences people keep marking start to glow.

![License](https://img.shields.io/badge/license-MIT-blue.svg)
![Flarum](https://img.shields.io/badge/Flarum-%5E2.0-orange.svg)
![PHP](https://img.shields.io/badge/PHP-%5E8.3-777bb4.svg)

## What it looks like

Select any passage in a post and two actions appear:

![The selection toolbar](screenshots/toolbar.png)

Public marks aggregate. One reader's mark is a faint tint; the stretch three
readers all marked is unmistakable — and the reader's own private mark is a
dotted rule rather than a tint, because it is not heat, it is a bookmark.

![A sentence three readers marked, and one private mark](screenshots/heat.png)

Click a mark to see how many people marked it, write the note that only you can
read, change your mind about it being public, or take it back:

![The mark popup](screenshots/popup.png)

## Colours, notes and bookmarks

The toolbar offers five colours. Click one and the passage is highlighted
privately in it; **Note** does the same and opens the note at once. Click a
highlight to change its colour, write or edit its note, or remove it.

**Bookmark** a post from its **⋯** menu, or a lesson from its header. A
bookmarked post shows a small bookmark next to its date.

## My highlights

Your profile gets a **My highlights** tab (and the user menu a link to it). It
lists everything you highlighted, newest first and grouped by discussion or
lesson:

- search the passages and your notes (any language, any case);
- filter by colour, by where (posts or lessons) and to those with notes;
- edit a note or remove a highlight in place;
- **Go to it** opens the post or lesson, scrolls to the passage and makes it
  pulse once. If the passage has since been edited away, you are told so,
  and your highlight and note stay saved;
- a **Bookmarks** tab lists what you kept;
- **Export** downloads everything as Markdown or JSON. It is a plain download
  route (`/api/marginalia/export`) rather than a JSON:API resource, because
  its answer is a file; it takes no user id and always exports the signed-in
  reader's own rows.

It is only ever yours: the API lists the signed-in reader's own rows,
whichever profile the page is opened on.

## Syllabus lessons

With [Syllabus](https://github.com/ernestdefoe/syllabus) enabled, lessons work
the same way as posts. A lesson can only be highlighted or bookmarked by a
reader it is unlocked for (Syllabus's own enrolment and sequence rules), and
lesson highlights are always private. Opening a lesson costs one request for
its highlights and bookmark together. Without Syllabus none of this is loaded.

## The privacy model, which is the point

- **A private mark is its author's and nobody else's** — not moderators', not
  admins'. A reading aid other people can inspect is a surveillance feature.
- **The note is always private, whether or not the mark is public.** Publishing
  a mark says *where somebody looked*. It never publishes what they wrote about
  it — which is also what keeps this feature out of the moderation queue that a
  second public text channel would land it in.
- **Colours and bookmarks are private too**: a highlight's colour is sent to
  its author only, and bookmarks are never serialised to anyone else.
- With **flarum/gdpr**, highlights, notes and bookmarks are in the member's
  data export. Erasing deletes them; anonymising keeps public highlights in
  the heat without their notes or colours and deletes everything private.
- Both are enforced on the server twice over: the model scope decides what can
  be queried at all, and the post relationship decides what is serialised.
  `note` is serialised for its author alone.

## How a mark survives an edit

A highlight is an **anchor**, not a copy: an offset into the post's plain text,
the passage itself, and forty characters of context either side. Nothing of the
post's words is duplicated.

When the post is drawn, the passage is found again — at its old offset first,
then by its context, then by the nearest identical run of text. A passage that
has been edited away is **not drawn**, because the alternative is putting
somebody's mark on words they never marked.

| Piece | What it does |
|---|---|
| `anchor.js` | plain-text offsets ↔ DOM ranges, and the three-step re-anchor |
| `paint.js` | resolves every mark, merges overlaps into heat, draws them |
| `Layer.js` | the selection toolbar and the mark popup |
| `HighlightResource` | create, update, delete and the reader's own list; `note` and `color` visible to their author only |
| `BookmarkResource` | the reader's own bookmarks, scoped to them on every query |
| `Source\Sources` | the registry of things that can be highlighted (posts, lessons, yours) |

A passage that cannot be found again is **not drawn**, and on the highlights
page it still shows, with its saved quote, so nothing you wrote is lost.

Marks travel **with the post** as an API relationship rather than a separate
request, so they are painted on the first render instead of appearing a beat
later.

## Settings

**Allow public highlights** (on by default, and kept on for forums upgrading
from 1.0). Turn it off to make every new highlight private; existing public
highlights stay public.

## Permissions

| Permission | Default |
|---|---|
| `marginalia.highlight` — highlight, write notes and bookmark | Members |
| `marginalia.moderate` — remove someone else's **public** mark | Moderators |

Private marks are nobody's to remove but their author's, moderators included.

## Adding a source

Any extension can make its own content highlightable.

1. A class implementing `ErnestDefoe\Marginalia\Source\Source`: a `name()`,
   `canMark($actor, $id)` (may this reader mark it now?) and
   `labels($actor, $ids)` (titles and forum routes for many items in one or
   two queries; leave out what the reader can no longer open).
2. Register it, without requiring Marginalia:

```php
(new Extend\Conditional())
    ->whenExtensionEnabled('ernestdefoe-marginalia', fn () => [
        (new \ErnestDefoe\Marginalia\Extend\Source())->add(MySource::class),
    ]),
```

3. On the frontend, stamp the element that holds the text with
   `data-marginalia-source="<name>"` and `data-marginalia-id="<id>"` (the text
   itself in a `.Post-body` or `[data-marginalia-body]` inside it), and call
   `flarum.reg.get('ernestdefoe-marginalia', 'forum/index').paintElement(el)`
   from its `oncreate` and `onupdate`.

Highlights on other sources are always private.

## Planned: sharing

Not built yet. The plan: a per-highlight "share" switch that publishes a
highlight (never its note unless the reader opts in separately) to a link or
to a group, reusing the public-mark path that exists for posts.

## Installation

```bash
composer require ernestdefoe/marginalia
```

## Support

- **Support forum:** [Marginalia on ernestdefoe.online](https://ernestdefoe.online/d/94)
- **Flarum community:** [Marginalia on discuss.flarum.org](https://discuss.flarum.org/d/39848-marginalia-highlight-a-passage-privately-or-publicly-built-using-ai)
- **Bug reports:** [GitHub issues](https://github.com/ernestdefoe/marginalia/issues)

## Licence

MIT
