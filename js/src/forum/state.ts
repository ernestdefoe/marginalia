import app from 'flarum/forum/app';
import type Post from 'flarum/common/models/Post';

import type Bookmark from './models/Bookmark';
import type Highlight from './models/Highlight';
import { keyOf, type Subject } from './subject';

/**
 * The marks and bookmarks on each subject.
 *
 * Post marks arrive with the post itself — the API carries them as a
 * relationship — so there is nothing to load for a post. Any other subject (a
 * lesson) is fetched once, in one request that also says whether the reader
 * bookmarked it.
 *
 * What this also holds is the difference between what the server sent and
 * what the reader has done since: a mark made a moment ago is not in the
 * post's relationship, and one just removed still is.
 */
const added = new Map<string, Highlight[]>(); // subject key -> Highlight[]
const removed = new Set<string>(); // highlight id
const fetched = new Map<string, Highlight[]>(); // non-post subject key -> Highlight[]
const loading = new Set<string>();
const bookmarks = new Map<string, Bookmark | null>(); // subject key -> the reader's bookmark (local truth)
const versions = new Map<string, number>(); // subject key -> bumped whenever its marks change

/**
 * Changes whenever a subject's marks could look different: a mark made,
 * removed or edited here, its marks arriving, or (for a post) core
 * refreshing it. paint() skips a body whose version it has already drawn.
 */
export function versionOf(subject: Subject): string {
  return `${versions.get(keyOf(subject)) || 0}|${subject.post?.freshness?.getTime?.() ?? ''}`;
}

function bump(subject: Subject): void {
  const key = keyOf(subject);

  versions.set(key, (versions.get(key) || 0) + 1);
}

function relationship(post: Post): Highlight[] {
  return (post.marginaliaHighlights() || []).filter((highlight): highlight is Highlight => !!highlight);
}

export function highlightsFor(subject: Subject | null): Highlight[] {
  if (!subject) return [];

  const key = keyOf(subject);
  const server = subject.post ? relationship(subject.post) : fetched.get(key) || [];
  const local = added.get(key) || [];
  const seen = new Set<string>();

  return [...server, ...local].filter((highlight) => {
    const id = String(highlight.id());

    if (seen.has(id) || removed.has(id)) return false;

    seen.add(id);

    return true;
  });
}

/**
 * Fetch a non-post subject's marks, once. Members only: a guest has no marks
 * of their own and no lesson has public ones, so a guest never asks.
 */
export function load(subject: Subject): void {
  const key = keyOf(subject);

  if (subject.post || !app.session.user || fetched.has(key) || loading.has(key)) return;

  loading.add(key);

  app.store
    .find<Highlight[]>('marginalia-highlights', { filter: { source: subject.source, sourceId: subject.id }, page: { limit: 200, total: 0 } })
    .then((results) => {
      fetched.set(key, [...results]);
      bump(subject);

      const bookmarked = (results.payload as { meta?: { marginaliaBookmarked?: boolean | null } }).meta?.marginaliaBookmarked;

      if (!bookmarks.has(key) && typeof bookmarked === 'boolean') {
        // The id is not needed to show the state; removing one looks it up.
        bookmarks.set(
          key,
          bookmarked
            ? (app.store.createRecord('marginalia-bookmarks', { attributes: { source: subject.source, sourceId: Number(subject.id) } }) as Bookmark)
            : null
        );
      }
    })
    .catch(() => {
      // Quiet: a lesson whose marks could not be fetched is shown as written.
      fetched.set(key, []);
    })
    .finally(() => {
      loading.delete(key);
      m.redraw();
    });
}

export function isLoaded(subject: Subject): boolean {
  return !!subject.post || fetched.has(keyOf(subject));
}

export function remember(subject: Subject, highlight: Highlight): void {
  const key = keyOf(subject);

  if (!added.has(key)) added.set(key, []);

  added.get(key)!.push(highlight);
  repaint(subject);
}

export function forget(subject: Subject, highlight: Highlight): void {
  removed.add(String(highlight.id()));
  repaint(subject);
}

/**
 * Let the subject draw its marks again on the next redraw.
 *
 * 🚨 Core's Post component only re-renders when the post's `freshness`
 * changes, and painting happens in its `onupdate`. A mark added, removed or
 * made public changes nothing core tracks, so without this the post keeps
 * its old DOM and the change shows only after a reload.
 */
export function repaint(subject: Subject): void {
  bump(subject);

  if (subject.post) subject.post.freshness = new Date();

  m.redraw();
}

export function bookmarkOf(subject: Subject): Bookmark | null {
  const key = keyOf(subject);

  if (bookmarks.has(key)) return bookmarks.get(key) || null;

  if (subject.post) {
    return (subject.post.marginaliaBookmarks() || []).find((b): b is Bookmark => !!b) || null;
  }

  return null;
}

export function setBookmark(subject: Subject, bookmark: Bookmark | null): void {
  bookmarks.set(keyOf(subject), bookmark);
  repaint(subject);
}
