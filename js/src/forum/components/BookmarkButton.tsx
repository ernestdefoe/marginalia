import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';

import { bookmarkOf } from '../state';
import { toggleBookmark } from '../utils/bookmark';
import type { Subject } from '../subject';

export interface BookmarkButtonAttrs extends ComponentAttrs {
  subject: Subject;
}

/** Bookmark / Bookmarked, for a lesson's header (posts use the post menu). */
export default class BookmarkButton extends Component<BookmarkButtonAttrs> {
  view() {
    const on = !!bookmarkOf(this.attrs.subject);

    return (
      <Button
        className={'Button Marginalia-bookmarkButton' + (on ? ' is-on' : '')}
        icon={on ? 'fas fa-bookmark' : 'far fa-bookmark'}
        aria-pressed={on ? 'true' : 'false'}
        onclick={() => toggleBookmark(this.attrs.subject)}
      >
        {app.translator.trans(on ? 'ernestdefoe-marginalia.forum.bookmark.on' : 'ernestdefoe-marginalia.forum.bookmark.add')}
      </Button>
    );
  }
}
