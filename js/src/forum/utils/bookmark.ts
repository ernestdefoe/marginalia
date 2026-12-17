import app from 'flarum/forum/app';
import RequestError from 'flarum/common/utils/RequestError';

import type Bookmark from '../models/Bookmark';
import { bookmarkOf, setBookmark } from '../state';
import { keyOf, type Subject } from '../subject';

/**
 * Keep or drop a post or lesson. The state flips at once and is put back if
 * the server says no, so the button never waits on the network to answer a
 * tap.
 */
const busy = new Set<string>();

export async function toggleBookmark(subject: Subject): Promise<void> {
  // A second tap while the first is on its way would undo it.
  const key = keyOf(subject);

  if (busy.has(key)) return;

  busy.add(key);

  try {
    await flip(subject);
  } finally {
    busy.delete(key);
  }
}

async function flip(subject: Subject): Promise<void> {
  const current = bookmarkOf(subject);

  try {
    if (current) {
      setBookmark(subject, null);

      // A lesson's bookmark state arrives without the row's id; find it.
      const row = current.id()
        ? current
        : (
            await app.store.find<Bookmark[]>('marginalia-bookmarks', { filter: { source: subject.source, sourceId: subject.id }, page: { total: 0 } })
          )[0];

      await row?.delete();
    } else {
      const created = await app.store.createRecord<Bookmark>('marginalia-bookmarks').save({ source: subject.source, sourceId: Number(subject.id) });

      setBookmark(subject, created);
    }
  } catch (error) {
    setBookmark(subject, current);

    if (!(error instanceof RequestError)) {
      app.alerts.show({ type: 'error' }, app.translator.trans('ernestdefoe-marginalia.forum.error'));
    }
  }
}
