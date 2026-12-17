import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Button from 'flarum/common/components/Button';
import LinkButton from 'flarum/common/components/LinkButton';
import PostControls from 'flarum/forum/utils/PostControls';
import UserPage from 'flarum/forum/components/UserPage';
import SessionDropdown from 'flarum/forum/components/SessionDropdown';
import type ItemList from 'flarum/common/utils/ItemList';
import type Post from 'flarum/common/models/Post';
import type CommentPost from 'flarum/forum/components/CommentPost';
import type Mithril from 'mithril';

import Layer, { showToolbar, showPopup, dismiss } from './components/Layer';
import BookmarkButton from './components/BookmarkButton';
import { describeSelection } from './utils/anchor';
import { paint } from './utils/paint';
import { toggleBookmark } from './utils/bookmark';
import { bookmarkOf, isLoaded, load } from './state';
import { bodyOf, postSubject, subjectFor, type Subject } from './subject';

export { default as extend } from './extend';

/**
 * For other extensions' content: stamp the element with
 * `data-marginalia-source` and `data-marginalia-id`, and call this from its
 * oncreate and onupdate. See README, "Adding a source".
 */
export function paintElement(element: HTMLElement): void {
  const subject = subjectFor(element);

  if (!subject || subject.post) return;

  load(subject);

  if (isLoaded(subject)) paint(element, subject);
}

/*
 * 🚨 The extends name a module PATH, not an imported component: CommentPost
 * and Syllabus's LessonPage are code-split, so an import resolves to a
 * registry lookup at boot, before the chunk exists, and
 * `extend(undefined.prototype, …)` takes the whole forum bundle down rather
 * than just this extension.
 */
app.initializers.add('ernestdefoe-marginalia', () => {
  mountLayer();
  extendPosts();
  extendLessons();
  extendProfile();
});

/** Marks painted on every comment post; bookmarks in its menu and header. */
function extendPosts(): void {
  extend('flarum/forum/components/CommentPost', ['oncreate', 'onupdate'], function (this: CommentPost, _: unknown, vnode: Mithril.VnodeDOM) {
    try {
      paint(vnode.dom as HTMLElement, postSubject(this.attrs.post));
    } catch {
      // Deliberately quiet: this runs inside a lifecycle hook on every
      // redraw, where a throw does not cost a highlight, it stops Mithril
      // and empties the page. A post whose body cannot be painted is shown
      // exactly as written, which is the right fallback, and an alert here
      // would repeat on every redraw.
    }
  });

  // A small bookmark in the post's header, so a kept post is recognisable.
  extend('flarum/forum/components/CommentPost', 'headerItems', function (this: CommentPost, items: ItemList<Mithril.Children>) {
    if (!bookmarkOf(postSubject(this.attrs.post))) return;

    items.add(
      'marginaliaBookmarked',
      <span className="Marginalia-bookmarked" title={app.translator.trans('ernestdefoe-marginalia.forum.bookmark.on') as string}>
        <i className="fas fa-bookmark" aria-hidden="true" />
        <span className="visually-hidden">{app.translator.trans('ernestdefoe-marginalia.forum.bookmark.on')}</span>
      </span>,
      -10
    );
  });

  extend(PostControls, 'userControls', function (items: ItemList<Mithril.Children>, post: Post) {
    if (!canMark() || post.contentType() !== 'comment') return;

    const on = !!bookmarkOf(postSubject(post));

    items.add(
      'marginaliaBookmark',
      <Button icon={on ? 'fas fa-bookmark' : 'far fa-bookmark'} onclick={() => toggleBookmark(postSubject(post))}>
        {app.translator.trans(on ? 'ernestdefoe-marginalia.forum.bookmark.remove' : 'ernestdefoe-marginalia.forum.bookmark.add')}
      </Button>
    );
  });
}

function extendLessons(): void {
  // Only with Syllabus enabled: its lesson page is the one place this reads
  // another extension's markup.
  if ('ernestdefoe-syllabus' in flarum.extensions) {
    extend('ext:ernestdefoe/syllabus/forum/pages/LessonPage', ['oncreate', 'onupdate'], function (this: any, _: unknown, ...args: unknown[]) {
      lessonHook((args[0] as Mithril.VnodeDOM).dom as HTMLElement, this.lesson);
    });
  }
}

/** "My highlights" on the reader's own profile and in the user menu. */
function extendProfile(): void {
  extend(UserPage.prototype, 'navItems', function (this: UserPage, items: ItemList<Mithril.Children>) {
    const user = this.user;

    if (!user || !app.session.user || user.id() !== app.session.user.id()) return;

    items.add(
      'marginalia',
      <LinkButton href={app.route('user.marginalia', { username: user.slug() })} icon="fas fa-highlighter">
        {app.translator.trans('ernestdefoe-marginalia.forum.page.nav')}
      </LinkButton>,
      80
    );
  });

  extend(SessionDropdown.prototype, 'items', function (items: ItemList<Mithril.Children>) {
    const user = app.session.user;

    if (!user) return;

    items.add(
      'marginalia',
      <LinkButton href={app.route('user.marginalia', { username: user.slug() })} icon="fas fa-highlighter">
        {app.translator.trans('ernestdefoe-marginalia.forum.page.nav')}
      </LinkButton>,
      90
    );
  });
}

/**
 * A Syllabus lesson: stamped as a subject, its marks fetched once (members
 * only), painted, and a Bookmark button put in its header.
 */
function lessonHook(dom: HTMLElement, lesson: { id: number; bodyHtml?: string | null } | null): void {
  if (!lesson || !app.session.user) return;

  const article = dom.querySelector<HTMLElement>('.SyllabusLesson');

  if (!article || !article.querySelector('.SyllabusProse')) return;

  article.dataset.marginaliaSource = 'syllabus-lesson';
  article.dataset.marginaliaId = String(lesson.id);

  const subject: Subject = { source: 'syllabus-lesson', id: String(lesson.id), post: null };

  load(subject);

  try {
    if (isLoaded(subject)) paint(article, subject);
  } catch {
    // Quiet, as for posts: the lesson stays readable as written.
  }

  const head = article.querySelector<HTMLElement>('.SyllabusLesson-head');

  if (!head || !canMark()) return;

  let host = head.querySelector<HTMLElement>(':scope > .Marginalia-lessonBookmark');

  if (!host) {
    host = document.createElement('div');
    host.className = 'Marginalia-lessonBookmark Marginalia-chrome';
    head.appendChild(host);
  }

  // m.render, not m.mount: it is drawn again on every lesson-page redraw, and
  // a lesson-to-lesson navigation reuses the page with a new subject.
  m.render(host, <BookmarkButton subject={subject} />);
}

function mountLayer(): void {
  const host = document.createElement('div');

  host.className = 'Marginalia-host';
  document.body.appendChild(host);
  m.mount(host, Layer);

  bindSelection();
  bindMarks();
}

/**
 * The toolbar follows the reader's selection, however it was made.
 */
function bindSelection(): void {
  let mouseDown = false;
  let pointer = 'mouse';
  document.addEventListener(
    'pointerdown',
    (e) => {
      pointer = e.pointerType || 'mouse';
      mouseDown = pointer === 'mouse';

      if (target(e)?.closest('.Marginalia-chrome, .Marginalia-mark')) return;

      dismiss();
    },
    true
  );

  document.addEventListener('pointerup', () => (mouseDown = false), true);

  // 🚨 `mouseup` on the document, not a handler per post. Posts come and go
  // as the stream scrolls, and a selection routinely starts in one element
  // and ends in another — the browser only settles it once the button is up.
  document.addEventListener('mouseup', (e) => {
    if (target(e)?.closest('.Marginalia-chrome')) return;

    // Let the browser finish resolving the selection first.
    setTimeout(() => onSelection(target(e)), 0);
  });

  followSelectionChanges(
    () => mouseDown,
    () => pointer
  );
}

function followSelectionChanges(mouseDown: () => boolean, pointer: () => string): void {
  /*
   * 🚨 Touch and keyboard selections never send a mouseup. A long-press on
   * iOS or Android, or shift+arrows, only changes the selection, so the bar
   * follows `selectionchange` too, once the reader stops adjusting the
   * handles. A collapsing selection is ignored here: on a phone, tapping the
   * bar's own button collapses the selection first, and dismissing then
   * would take the bar away from under the finger.
   */
  let timer: ReturnType<typeof setTimeout> | undefined;

  document.addEventListener('selectionchange', () => {
    clearTimeout(timer);

    timer = setTimeout(() => {
      const selection = window.getSelection();

      if (mouseDown() || !selection || selection.isCollapsed || selection.rangeCount === 0) return;

      const node = selection.getRangeAt(0).commonAncestorContainer;

      onSelection(node instanceof Element ? node : node.parentElement, pointer() !== 'mouse');
    }, 300);
  });
}

/** A click on a mark opens its card. */
function bindMarks(): void {
  document.addEventListener('click', (e) => {
    const mark = target(e)?.closest<HTMLElement>('.Marginalia-mark');
    const subject = mark ? subjectFor(mark) : null;

    if (!mark || !subject) return;

    e.preventDefault();
    showPopup(subject, (mark.dataset.marginaliaIds || '').split(',').filter(Boolean), anchorRect(mark.getBoundingClientRect(), false));
  });
}

function onSelection(origin: Element | null, touch = false): void {
  const selection = window.getSelection();

  if (!selection || selection.isCollapsed) {
    onCollapsed(origin);

    return;
  }

  const element = origin?.closest<HTMLElement>('.Post-body, [data-marginalia-body]');
  const subject = element ? subjectFor(element) : null;
  const body = element ? bodyOf(element) : null;
  const description = body && subject && canMark() && isLoaded(subject) ? describeSelection(body, selection) : null;

  if (!subject || !description) {
    // A reader who may not mark anything gets no toolbar, but an open one
    // from before still closes.
    dismiss();

    return;
  }

  showToolbar(subject, description, anchorRect(selection.getRangeAt(0).getBoundingClientRect(), touch), touch);
}

/*
 * 🚨 A collapsed selection on a MARK is somebody clicking that mark to
 * read its note — and this function is running late, on the timeout the
 * mouseup handler scheduled. By now the `click` listener in mountLayer()
 * has already opened the popup, so dismissing here closes the thing the
 * reader just asked for.
 *
 * What that looks like depends entirely on how fast the machine is.
 * Mithril batches redraws into an animation frame, so if the frame lands
 * between the two the popup appears and vanishes — reported as "it
 * appears and disappears like a flash, or a star twinkling" — and if it
 * does not, the popup never draws at all and the notes feature simply
 * looks unfinished. Same bug, two symptoms, neither of them near the
 * cause.
 */
function onCollapsed(origin: Element | null): void {
  if (!origin?.closest('.Marginalia-mark, .Marginalia-chrome')) {
    dismiss();
  }
}

function canMark(): boolean {
  return !!app.session.user && !!app.forum.attribute('canMarginaliaHighlight');
}

function target(e: Event): Element | null {
  return e.target instanceof Element ? e.target : null;
}

/**
 * Below the selection, in page coordinates. On a phone it sits lower: the
 * selection handles and the system's own Copy/Look Up bar take the space just
 * around the words.
 */
function anchorRect(rect: DOMRect, touch: boolean): { top: number; left: number; above: number } {
  return {
    top: rect.bottom + window.scrollY + (touch ? 28 : 8),
    left: Math.max(8, rect.left + window.scrollX),
    above: rect.top + window.scrollY - (touch ? 20 : 0),
  };
}
